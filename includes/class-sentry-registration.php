<?php
/**
 * Full registration processing.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Registration {

    /**
     * Seats taken in a session = its registrations that are not CANCELLED.
     * Recomputed from the registrations table (not +1 / -1) so cancelling,
     * reinstating and deleting registrations all leave "spots left" correct,
     * and any earlier drift corrects itself. Waitlisted registrations still
     * count as taken, as before.
     */
    /**
     * Spots left in a session (1.9.1). The studio can set it by hand in Classes ("Spots left",
     * or "Full" = 0) because most enrolment happens outside the website; blank means it is
     * counted from capacity and website registrations.
     */
    public static function spots_left( $s ) {
        if ( isset( $s->spots_left ) && $s->spots_left !== null && $s->spots_left !== '' ) {
            return max( 0, (int) $s->spots_left );
        }
        return max( 0, (int) $s->max_capacity - (int) $s->current_enrolled );
    }

    /**
     * A session row for the public pages: when spots are set by hand, capacity and enrolled are
     * expressed so that "capacity - enrolled" equals the spots left, so the website apps
     * (classes, schedule, registration) need no change.
     */
    public static function public_session( $s ) {
        if ( isset( $s->spots_left ) && $s->spots_left !== null && $s->spots_left !== '' ) {
            $left = max( 0, (int) $s->spots_left );
            $s->max_capacity     = max( (int) $s->max_capacity, $left );
            $s->current_enrolled = $s->max_capacity - $left;
        }
        return $s;
    }

    /** The studio's default class capacity (Settings › Class Settings), 1.17.0. */
    public static function default_capacity() {
        return max( 0, (int) Sentry_Settings::get( 'default_capacity', 14 ) );
    }

    /** A class's capacity (1.17.0): its own Class Capacity, or the studio default when that is blank. */
    public static function class_capacity( $cls ) {
        if ( $cls && isset( $cls->capacity ) && $cls->capacity !== null && $cls->capacity !== '' ) return max( 0, (int) $cls->capacity );
        return self::default_capacity();
    }

    /**
     * Copy each class's capacity onto its sessions (1.17.0). Every session of a class has the class's
     * Class Capacity, or the studio default when that is blank; spots left are always Capacity minus
     * registrations, so any hand-set Spots left is cleared. $class_id null = every class.
     */
    public static function sync_capacity( $class_id = null ) {
        global $wpdb;
        if ( $class_id ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE %i
                    SET max_capacity = COALESCE( ( SELECT c.capacity FROM %i c WHERE c.id = class_id ), %d ), spots_left = NULL
                  WHERE class_id = %d",
                $wpdb->sentry_sessions, $wpdb->sentry_classes, self::default_capacity(), (int) $class_id
            ) );
        } else {
            $wpdb->query( $wpdb->prepare(
                "UPDATE %i
                    SET max_capacity = COALESCE( ( SELECT c.capacity FROM %i c WHERE c.id = class_id ), %d ), spots_left = NULL",
                $wpdb->sentry_sessions, $wpdb->sentry_classes, self::default_capacity()
            ) );
        }
    }

    public static function recount_session( $session_id ) {
        global $wpdb;
        $session_id = (int) $session_id;
        if ( ! $session_id ) return;
        $wpdb->query( $wpdb->prepare(
            "UPDATE %i
                SET current_enrolled = ( SELECT COUNT(*) FROM %i
                                          WHERE session_id = %d AND status <> 'CANCELLED' )
              WHERE id = %d",
            $wpdb->sentry_sessions, $wpdb->sentry_registrations, $session_id, $session_id
        ) );
    }

    /**
     * Move a hand-set "Spots left" by $delta (1.16.1): +n gives back seats when registrations that
     * held them are deleted or cancelled, -n takes one when a cancelled registration is reinstated.
     * recount_session() only recomputes current_enrolled, so without this a class with its spots set
     * by hand stayed a place short after every delete or cancel. Automatic counts (NULL) are untouched.
     */
    public static function adjust_hand_spots( $session_id, $delta ) {
        global $wpdb;
        $session_id = (int) $session_id;
        $delta      = (int) $delta;
        if ( ! $session_id || ! $delta ) return;
        $wpdb->query( $wpdb->prepare(
            "UPDATE %i SET spots_left = GREATEST( spots_left + %d, 0 )
              WHERE id = %d AND spots_left IS NOT NULL",
            $wpdb->sentry_sessions, $delta, $session_id
        ) );
    }

    /**
     * Take one seat in a session (1.15.0). Spots set by hand count down `spots_left`; otherwise
     * `current_enrolled` counts up against `max_capacity`. The condition is in the UPDATE itself,
     * so the check and the booking happen in one step. $force books even when full (wait list offer).
     *
     * @return bool True when a seat was taken.
     */
    public static function take_seat( $session_id, $force = false ) {
        global $wpdb;
        $t = $wpdb->sentry_sessions;
        if ( $force ) {
            return (int) $wpdb->query( $wpdb->prepare(
                "UPDATE %i SET current_enrolled = current_enrolled + 1,
                           spots_left = IF( spots_left IS NULL, NULL, GREATEST( spots_left - 1, 0 ) )
                     WHERE id = %d",
                $t, (int) $session_id
            ) ) === 1;
        }
        return (int) $wpdb->query( $wpdb->prepare(
            "UPDATE %i SET current_enrolled = current_enrolled + 1,
                           spots_left = IF( spots_left IS NULL, NULL, spots_left - 1 )
                     WHERE id = %d
                       AND ( ( spots_left IS NOT NULL AND spots_left > 0 )
                          OR ( spots_left IS NULL AND current_enrolled < max_capacity ) )",
            $t, (int) $session_id
        ) ) === 1;
    }

    /** Give back a seat taken by take_seat() when the registration could not be saved. */
    public static function release_seat( $session_id ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE %i SET current_enrolled = GREATEST( current_enrolled - 1, 0 ),
                    spots_left = IF( spots_left IS NULL, NULL, spots_left + 1 )
              WHERE id = %d",
            $wpdb->sentry_sessions, (int) $session_id
        ) );
    }

    /**
     * Process a full registration submission.
     *
     * @param array $data Validated form data.
     * @return array|WP_Error Result with registration IDs or error.
     */
    public static function submit( $data ) {
        global $wpdb;
        $data = Sentry_Fields::clean_request( $data );   // 2.5.2: whoever calls this, add-ons, emails and the database get declared, sanitized fields only
        if ( Sentry_Guard::bad() ) return Sentry_Guard::request_error();

        // An earlier record of this family (another plugin's, such as Studio Sentry Pro's pre-registration) is
        // linked only when its token and email match: a bare id from the browser could otherwise claim another family's.
        $prereg = ! empty( $data['prereg_token'] )
            ? apply_filters( 'sentry_registration_prereg', null, sanitize_email( (string) ( $data['prereg_email'] ?? ( $data['email'] ?? '' ) ) ), sanitize_text_field( (string) $data['prereg_token'] ) )
            : null;
        $data['prereg_id'] = $prereg && ! $prereg->converted_to_registration ? (int) $prereg->id : null;

        // ─── 0. A held place: another plugin (Studio Sentry Pro's wait list) may let this family take a class
        // even while it is full, and returns that offer here.
        $wl_offer = ! empty( $data['waitlist_code'] )
            ? apply_filters( 'sentry_registration_waitlist_offer', null, sanitize_text_field( (string) $data['waitlist_code'] ), sanitize_email( (string) ( $data['email'] ?? '' ) ) ) : null;
        $wl_reg_id = null;

        // 2.5.2: every class chosen must be one this family can register for, before anything is saved. (A class number
        // that did not exist, or a hidden class, used to be skipped: the family was saved, and thanked, without it.)
        $ids   = array_values( array_unique( array_map( 'intval', (array) ( $data['session_ids'] ?? [] ) ) ) );
        $found = $ids ? $wpdb->get_results( $wpdb->prepare(
            'SELECT s.id, c.is_active FROM %i s JOIN %i c ON c.id = s.class_id WHERE s.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d per id.
            array_merge( [ $wpdb->sentry_sessions, $wpdb->sentry_classes ], $ids )
        ), OBJECT_K ) : [];
        foreach ( $ids ?: [ 0 ] as $id ) {
            $open = isset( $found[ $id ] ) && ( (int) $found[ $id ]->is_active || Sentry_Guard::is_staff() || ( $wl_offer && (int) $wl_offer->session_id === $id ) );
            if ( ! $open ) return new WP_Error( 'class_unavailable', __( 'A class you chose is not open for registration any more. Please reload the page and choose again.', 'studio-sentry' ), [ 'status' => 400 ] );
        }

        // ─── 1. Find or create student ────────────────────────────
        $student_id = Sentry_Duplicate_Detector::find_dancer(
            $data['first_name'],
            $data['last_name'],
            $data['birth_date'],
            $data['email'] ?? ''
        );

        if ( ! $student_id ) {
            $wpdb->insert( $wpdb->sentry_students, [
                'first_name'          => sanitize_text_field( $data['first_name'] ),
                'last_name'           => sanitize_text_field( $data['last_name'] ),
                'birth_date'          => $data['birth_date'],
                'age'                 => (int) $data['age'],
                'grade_as_sept'       => sanitize_text_field( $data['grade_as_sept'] ?? '' ),
                'school_hours'        => sanitize_text_field( $data['school_hours'] ?? '' ),
                'physical_limitations' => sanitize_textarea_field( $data['physical_limitations'] ?? '' ),
                'referred_by'         => sanitize_text_field( $data['referred_by'] ?? '' ),
                'previous_training'   => sanitize_textarea_field( $data['previous_training'] ?? '' ),
            ]);
            $student_id = $wpdb->insert_id;

            if ( ! $student_id ) {
                return new WP_Error( 'db_error', 'Failed to create student record.', [ 'status' => 500 ] );
            }
        }

        // ─── 2. Create contact record ────────────────────────────
        $wpdb->insert( $wpdb->sentry_contacts, [
            'student_id'          => $student_id,
            'email'              => sanitize_email( $data['email'] ),
            'street_address'     => sanitize_text_field( $data['street'] ?? '' ),
            'city'               => sanitize_text_field( $data['city'] ?? '' ),
            'state'              => sanitize_text_field( $data['state'] ?? '' ),
            'zip'                => sanitize_text_field( $data['zip'] ?? '' ),
            'home_phone'         => sanitize_text_field( $data['home_phone'] ?? '' ),
            'parent1_name'       => sanitize_text_field( $data['parent1_name'] ?? '' ),
            'parent1_work_phone' => sanitize_text_field( $data['parent1_work'] ?? '' ),
            'parent1_cell_phone' => sanitize_text_field( $data['parent1_cell'] ?? '' ),
            'parent1_sms_consent' => ! empty( $data['parent1_sms'] ) ? 1 : 0,
            'parent2_name'       => sanitize_text_field( $data['parent2_name'] ?? '' ),
            'parent2_email'      => sanitize_email( $data['parent2_email'] ?? '' ),
            'parent2_work_phone' => sanitize_text_field( $data['parent2_work'] ?? '' ),
            'parent2_cell_phone' => sanitize_text_field( $data['parent2_cell'] ?? '' ),
            'parent2_sms_consent' => ! empty( $data['parent2_sms'] ) ? 1 : 0,
        ]);
        $contact_id = $wpdb->insert_id;

        if ( ! $contact_id ) {
            return new WP_Error( 'db_error', 'Failed to create contact record.', [ 'status' => 500 ] );
        }

        // ─── 3. Register for each selected session ───────────────
        $session_ids     = $data['session_ids'] ?? [];
        $max_classes     = (int) Sentry_Settings::get( 'max_classes_per_reg', 5 );
        $session_ids     = array_slice( $session_ids, 0, $max_classes ); // enforce limit

        $registrations   = [];
        $duplicates      = [];
        $capacity_errors = [];
        $classes_for_email = [];

        $days = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];

        foreach ( $session_ids as $session_id ) {
            $session_id = (int) $session_id;

            // Look up the session/class for this id (used for both dup + new)
            $session = $wpdb->get_row( $wpdb->prepare(
                "SELECT s.*, c.title AS class_title, c.category, c.is_active AS class_active 
                 FROM %i s
                 JOIN %i c ON s.class_id = c.id
                 WHERE s.id = %d",
                $wpdb->sentry_sessions, $wpdb->sentry_classes, $session_id
            ) );

            if ( ! $session ) {
                continue;
            }
            // 2.5.0: a class the studio has hidden takes no registrations from the website, only from staff or a held place
            if ( ! (int) $session->class_active && ! Sentry_Guard::is_staff() && ! ( $wl_offer && (int) $wl_offer->session_id === $session_id ) ) {
                continue;
            }

            // Check duplicate
            $existing = Sentry_Duplicate_Detector::check_registration( $student_id, $session_id );
            if ( $existing ) {
                $duplicates[] = $session_id;
                // Still include in the confirmation so the family sees the full list
                $classes_for_email[] = [
                    'title' => $session->class_title,
                    'day'   => $days[ $session->day_of_week ] ?? '',
                    'time'  => gmdate( 'g:i A', strtotime( $session->start_time ) ) . '–' . gmdate( 'g:i A', strtotime( $session->end_time ) ),
                ];
                continue;
            }

            // Take a seat (1.15.0): one conditional UPDATE, so two families submitting at the same
            // moment cannot both get the last spot. A wait list offer holds a seat of its own.
            $is_offer = $wl_offer && (int) $wl_offer->session_id === (int) $session_id;
            if ( ! self::take_seat( $session_id, $is_offer ) ) {
                $capacity_errors[] = $session->class_title;
                continue;
            }

            $row = [
                'student_id'     => $student_id,
                'contact_id'     => $contact_id,
                'session_id'     => $session_id,
                'status'         => 'PENDING',
                'signature_name' => sanitize_text_field( $data['signature_name'] ),
                'signature_date' => current_time( 'mysql' ),
                'prereg_id'      => $data['prereg_id'] ?? null,
            ];

            // 1.15.0: a family registering again after a cancellation. The table allows one row per
            // student and class, so the insert used to fail silently; the cancelled row is reused.
            $cancelled_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM %i WHERE student_id = %d AND session_id = %d AND status = 'CANCELLED' LIMIT 1",
                $wpdb->sentry_registrations, $student_id, $session_id
            ) );
            if ( $cancelled_id ) {
                $row['notes']        = null;
                $row['confirmed_at'] = null;
                $reg_id = $wpdb->update( $wpdb->sentry_registrations, $row, [ 'id' => $cancelled_id ] ) !== false ? $cancelled_id : 0;
            } else {
                $wpdb->insert( $wpdb->sentry_registrations, $row );
                $reg_id = (int) $wpdb->insert_id;
            }

            if ( ! $reg_id ) {
                self::release_seat( $session_id );
                // The same form sent twice at once: the other request saved it first
                if ( Sentry_Duplicate_Detector::check_registration( $student_id, $session_id ) ) {
                    $duplicates[] = $session_id;
                } else {
                    $capacity_errors[] = $session->class_title;
                }
                continue;
            }

            if ( $reg_id ) {
                $registrations[] = $reg_id;
                if ( $is_offer ) $wl_reg_id = $reg_id;

                // Build email class list
                $classes_for_email[] = [
                    'title' => $session->class_title,
                    'day'   => $days[ $session->day_of_week ] ?? '',
                    'time'  => gmdate( 'g:i A', strtotime( $session->start_time ) ) . '–' . gmdate( 'g:i A', strtotime( $session->end_time ) ),
                ];
            }
        }

        // ─── 3b. Answers with no column of their own (2.1.0): emergency contact, studio-type questions ─
        $audience = Sentry_Fields::clean_audience( $data['registering'] ?? 'child' );
        $answers  = Sentry_Fields::answer_values( $data, $audience );
        if ( $audience === 'adult' ) $answers['self_registered'] = '1';
        $answers  = (array) apply_filters( 'sentry_registration_answers', $answers, $data, $student_id );
        if ( $answers ) {
            Sentry_Fields::save_answers( $student_id, $answers, $registrations[0] ?? null, $contact_id );
        }

        // ─── 4. Send confirmation email ──────────────────────────
        // Fire whenever the submission resolved to at least one class —
        // including when every class was already on file (duplicate re-submit),
        // so the family always gets a confirmation and the studio is notified.
        if ( ! empty( $classes_for_email ) ) {
            $related = $registrations[0] ?? null;
            Sentry_Email::send(
                Sentry_Email::family_to( $data['email'], $data['parent2_email'] ?? '' ),
                'registration_pending',
                [
                    'dancer_name' => $data['first_name'] . ' ' . $data['last_name'],
                    'parent_name' => $data['parent1_name'],
                    'classes'     => $classes_for_email,
                ],
                $related,
                'registration'
            );

            // ─── 4b. Notify the studio of the new registration ───
            $studio_to = Sentry_Email::get_notification_recipient();
            if ( $studio_to ) {
                $studio_name = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
                $note = empty( $registrations ) ? 'Note: this family was already registered for these classes (re-submission).' : '';
                Sentry_Email::send_raw(
                    $studio_to,
                    'New Registration: ' . $data['first_name'] . ' ' . $data['last_name'] . ' — ' . $studio_name,
                    Sentry_Email::studio_notice_html( [
                        'kind'        => 'Registration',
                        'dancer_name' => $data['first_name'] . ' ' . $data['last_name'],
                        'parent_name' => $data['parent1_name'],
                        'email'       => $data['email'],
                        'phone'       => $data['parent1_cell'] ?? '',
                        'classes'     => $classes_for_email,
                        'extra_note'  => $note,
                    ] ),
                    'registration_studio_notice',
                    $related,
                    'registration'
                );
            }
        }

        // ─── 4c. Close the wait list entry the family registered from ─
        if ( $wl_offer && $wl_reg_id ) {
            do_action( 'sentry_registration_from_waitlist', $wl_offer->id, $wl_reg_id );
        }

        // ─── 5. 2.4.1: other plugins follow up on the new registrations (Studio Sentry Pro marks a pre-registration used) ─
        do_action( 'sentry_registration_submitted', $registrations, $data );

        return [
            'student_id'       => $student_id,
            'contact_id'      => $contact_id,
            'registrations'   => $registrations,
            'duplicates'      => $duplicates,
            'capacity_errors' => $capacity_errors,
        ];
    }
}
