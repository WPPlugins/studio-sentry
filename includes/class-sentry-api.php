<?php
/**
 * WP REST API endpoints.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_API {

    public static function init() {
        add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
    }

    // The routes with '__return_true' are open on purpose: visitors who are not signed in read the class list and send
    // the registration form. Each says what protects it.
    public static function register_routes() {
        $ns = 'sentry/v1';

        // ─── Public endpoints ────────────────────────────────────

        // GET classes: public class information, as shown on the website
        register_rest_route( $ns, '/classes', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_classes' ],
            'permission_callback' => '__return_true',
        ]);

        // GET single class with sessions
        register_rest_route( $ns, '/classes/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_class' ],
            'permission_callback' => '__return_true',
        ]);

        // GET schedule (all active sessions for calendar)
        register_rest_route( $ns, '/schedule', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_schedule' ],
            'permission_callback' => '__return_true',
        ]);

        // POST registration: open while registration is open; limited per address, Turnstile when set up, every field checked
        register_rest_route( $ns, '/register', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'submit_registration' ],
            'permission_callback' => '__return_true',
        ]);

        // GET settings (public-safe subset)
        register_rest_route( $ns, '/settings', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'get_public_settings' ],
            'permission_callback' => '__return_true',
        ]);

        // POST prefill (2.4.1): the family's details for the registration form, from a short-lived token that a
        // family account plugin issued. Answered by the sentry_register_prefill filter, so the route exists only
        // when a plugin answers it.
        if ( has_filter( 'sentry_register_prefill' ) ) {
            register_rest_route( $ns, '/prefill', [
                'methods'             => 'POST',
                'callback'            => [ __CLASS__, 'prefill' ],
                'permission_callback' => '__return_true',
            ]);
        }

        // ─── Admin endpoints ─────────────────────────────────────

        // GET all registrations
        register_rest_route( $ns, '/admin/registrations', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'admin_get_registrations' ],
            'permission_callback' => [ __CLASS__, 'is_admin' ],
        ]);

        // PUT registration status
        register_rest_route( $ns, '/admin/registrations/(?P<id>\d+)', [
            'methods'             => 'PUT',
            'callback'            => [ __CLASS__, 'admin_update_registration' ],
            'permission_callback' => [ __CLASS__, 'is_admin' ],
        ]);

    }

    /**
     * Admin permission check.
     */
    public static function is_admin( $request ) {
        return current_user_can( 'manage_options' );
    }

    // ═════════════════════════════════════════════════════════════════
    //  PUBLIC CALLBACKS
    // ═════════════════════════════════════════════════════════════════

    // The columns are named one by one, so that a column added later is not public by accident.
    public static function get_classes( $request ) {
        global $wpdb;

        $classes = $wpdb->get_results(
            $wpdb->prepare( "SELECT c.id, c.title, c.description, c.age_min, c.age_max, c.category, c.image_url,
                    c.audition_required, c.is_active, c.waitlist_enabled, c.waitlist_size, c.capacity, c.instructor_id, c.price_cents,
                    c.price_label, c.registration_fee_cents, c.style_id, c.level, 
                    COUNT(s.id) AS session_count
             FROM %i c
             LEFT JOIN %i s ON c.id = s.class_id
             WHERE c.is_active = 1
             GROUP BY c.id
             ORDER BY c.category, c.title", $wpdb->sentry_classes, $wpdb->sentry_sessions )
        );

        return rest_ensure_response( $classes );
    }

    public static function get_class( $request ) {
        global $wpdb;
        $id = (int) $request['id'];

        $class = $wpdb->get_row( $wpdb->prepare(
            "SELECT c.id, c.title, c.description, c.age_min, c.age_max, c.category, c.image_url,
                    c.audition_required, c.is_active, c.waitlist_enabled, c.waitlist_size, c.capacity, c.instructor_id, c.price_cents,
                    c.price_label, c.registration_fee_cents, c.style_id, c.level FROM %i c WHERE c.id = %d AND c.is_active = 1",
            $wpdb->sentry_classes, $id
        ) );

        if ( ! $class ) {
            return new WP_Error( 'not_found', 'Class not found.', [ 'status' => 404 ] );
        }

        $class->sessions = array_map( [ 'Sentry_Registration', 'public_session' ], (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT s.id, s.class_id, s.day_of_week, s.start_time, s.end_time, s.semester, s.start_date,
                    s.end_date, s.max_capacity, s.current_enrolled, s.spots_left, s.location, s.sort_order FROM %i s WHERE s.class_id = %d ORDER BY s.day_of_week, s.start_time",
            $wpdb->sentry_sessions, $id
        ) ) );

        return rest_ensure_response( $class );
    }

    public static function get_schedule( $request ) {
        global $wpdb;

        $sessions = $wpdb->get_results(
            $wpdb->prepare( "SELECT s.id, s.class_id, s.day_of_week, s.start_time, s.end_time, s.semester, s.start_date,
                    s.end_date, s.max_capacity, s.current_enrolled, s.spots_left, s.location, s.sort_order, c.title, c.category, c.age_min, c.age_max, c.audition_required,
                    c.description
             FROM %i s
             JOIN %i c ON s.class_id = c.id
             WHERE c.is_active = 1
             ORDER BY s.day_of_week, s.start_time, s.sort_order, c.title", $wpdb->sentry_sessions, $wpdb->sentry_classes )
        );

        $sessions = array_map( [ 'Sentry_Registration', 'public_session' ], (array) $sessions );
        $sessions = apply_filters( 'sentry_schedule_sessions', $sessions );   // 2.0.0: Studio Sentry Pro adds wait list details
        if ( class_exists( 'Sentry_Instructors' ) ) $sessions = Sentry_Instructors::decorate_sessions( $sessions );   // 1.18.0
        return rest_ensure_response( $sessions );
    }

    public static function submit_registration( $request ) {
        $data = Sentry_Fields::clean_request( $request->get_json_params() );   // 2.5.2: declared fields only, sanitized
        $bad  = Sentry_Guard::request_error();   // a consent that is not a yes or no, a class that is not a number: nothing is registered
        if ( $bad ) return $bad;

        // 1.15.0: the form is only shown while registration is open, so the server checks it too
        // (a direct request could register at any time). Signed-in staff may register families any time.
        if ( Sentry_Settings::get_season_mode() !== 'registration' && ! Sentry_Guard::is_staff() ) {
            return new WP_Error( 'closed', 'Registration is not open right now. Please contact the studio.', [ 'status' => 403 ] );
        }

        // 1.15.0: at most 10 registrations an hour from one address (a family with several children fits easily)
        $ok = Sentry_Guard::limit( 'register', 10, HOUR_IN_SECONDS, 'Too many registrations from this connection. Please wait an hour or contact the studio.' );
        if ( is_wp_error( $ok ) ) return $ok;

        // 1.16.0: Cloudflare Turnstile, when the studio has switched it on
        $ok = Sentry_Turnstile::check( $data['turnstile_token'] ?? '' );
        if ( is_wp_error( $ok ) ) return $ok;

        // 2.1.0: who is being registered: a parent's child (as before) or an adult registering themselves
        $audience = ( $data['registering'] ?? '' ) === 'adult' ? 'adult' : 'child';
        if ( $audience === 'adult' && ! Sentry_Fields::adult_signup_allowed() ) {
            return new WP_Error( 'adult_off', __( 'This studio takes registrations from parents only. Please choose "My child", or contact the studio.', 'studio-sentry' ), [ 'status' => 400 ] );
        }
        $data['registering'] = $audience;

        // Fields outside the registry
        foreach ( [ 'session_ids', 'signature_name' ] as $field ) {
            if ( empty( $data[ $field ] ) ) {
                return new WP_Error( 'missing_field', "Missing required field: {$field}", [ 'status' => 400 ] );
            }
        }
        if ( ! is_array( $data['session_ids'] ) ) {
            return new WP_Error( 'no_classes', 'At least one class must be selected.', [ 'status' => 400 ] );
        }

        // 2.1.0: every question checked against the field registry (required, type, the studio's choices)
        $ok = Sentry_Fields::validate( $data, $audience );
        if ( is_wp_error( $ok ) ) return $ok;

        // 2.4.8: add-ons check their own rules (Studio Sentry Pro's attendance: each parent of a student under 18
        // who gives a cell number agrees to texts about studio notices).
        $ok = apply_filters( 'sentry_registration_check', true, $data, $audience );
        if ( is_wp_error( $ok ) ) return $ok;

        $data['birth_date'] = Sentry_Guard::date_or_null( $data['birth_date'] );
        if ( ! $data['birth_date'] ) {
            return new WP_Error( 'bad_birth_date', 'Please enter the birth date as a real date.', [ 'status' => 400 ] );
        }

        // 2.1.0: the age is worked out here, the same way the form does (whole years as of today),
        // instead of trusting the number the browser sent
        list( $age, $ok_ages ) = Sentry_Fields::ages_now( $data['birth_date'] );
        if ( $age === null ) {
            return new WP_Error( 'bad_birth_date', __( 'The birth date cannot be in the future.', 'studio-sentry' ), [ 'status' => 400 ] );
        }
        $data['age'] = $age;
        if ( $audience === 'adult' && max( $ok_ages ) < Sentry_Fields::ADULT_AGE ) {
            return new WP_Error( 'under_18', sprintf(
                /* translators: %d: the adult age, 18 */
                __( 'Adults registering themselves must be %d or older. To register someone younger, choose "My child" and fill in the parent or guardian details.', 'studio-sentry' ),
                Sentry_Fields::ADULT_AGE
            ), [ 'status' => 400 ] );
        }
        if ( $audience === 'adult' ) {
            // The adult is their own contact: existing emails and admin screens read parent 1
            $data['parent1_name'] = trim( sanitize_text_field( $data['first_name'] ) . ' ' . sanitize_text_field( $data['last_name'] ) );
            $data['parent1_cell'] = $data['self_phone'] ?? '';
            foreach ( [ 'grade_as_sept', 'school_hours', 'parent1_work', 'parent2_name', 'parent2_email', 'parent2_work', 'parent2_cell', 'parent2_sms' ] as $k ) unset( $data[ $k ] );
        }

        // 2.1.0: server-side class age check (the form greys out classes outside the student's ages)
        // A place the studio offered from the wait list is the studio's own choice, so it is not checked.
        $check_ids = $data['session_ids'];
        if ( ! empty( $data['waitlist_code'] ) ) {
            $offer = apply_filters( 'sentry_registration_waitlist_offer', null, sanitize_text_field( (string) $data['waitlist_code'] ), sanitize_email( (string) ( $data['email'] ?? '' ) ) );
            if ( $offer && ! empty( $offer->session_id ) ) {
                $check_ids = array_diff( array_map( 'intval', $check_ids ), [ (int) $offer->session_id ] );
            }
        }
        $ok = Sentry_Fields::check_class_ages( $data['birth_date'], $check_ids, sanitize_text_field( $data['first_name'] ) );
        if ( is_wp_error( $ok ) ) return $ok;

        // 1.14.0: release forms the studio asks families to tick at the end of registration
        if ( class_exists( 'Sentry_Documents' ) ) {
            $ok = Sentry_Documents::check_agreements( $data );
            if ( is_wp_error( $ok ) ) return $ok;
        }

        $result = Sentry_Registration::submit( $data );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Keep the exact wording agreed to (waiver and ticked forms) with the registration
        if ( class_exists( 'Sentry_Documents' ) ) {
            Sentry_Documents::record_agreements( 'registration', $result['registrations'][0] ?? 0, $data );
        }

        // 1.21.0: online payment. The form sends the family to Stripe Checkout when payment is
        // required, or offers a Pay button when it is optional. Amounts come from the class prices.
        // 2.4.0: Studio Sentry Pro's tuition billing (monthly or paid in full) can take over this step.
        $payment = apply_filters( 'sentry_registration_payment', null, (array) ( $result['registrations'] ?? [] ), $data );
        if ( $payment === null ) {
            $payment = Sentry_Payments::start_for_registration( (array) ( $result['registrations'] ?? [] ), $data );
        }
        if ( $payment ) {
            $result['payment'] = $payment;
        }

        return rest_ensure_response( $result );
    }

    public static function get_public_settings( $request ) {
        return rest_ensure_response( Sentry_Settings::get_public_settings() );
    }

    // ═════════════════════════════════════════════════════════════════
    //  ADMIN CALLBACKS
    // ═════════════════════════════════════════════════════════════════

    public static function admin_get_registrations( $request ) {
        global $wpdb;

        $registrations = $wpdb->get_results(
            $wpdb->prepare( "SELECT r.*,
                    d.first_name, d.last_name, d.age, d.birth_date,
                    co.email, co.parent1_name, co.parent1_cell_phone,
                    s.day_of_week, s.start_time, s.end_time,
                    c.title AS class_title, c.category
             FROM %i r
             JOIN %i d ON r.student_id = d.id
             JOIN %i co ON r.contact_id = co.id
             JOIN %i s ON r.session_id = s.id
             JOIN %i c ON s.class_id = c.id
             ORDER BY r.created_at DESC", $wpdb->sentry_registrations, $wpdb->sentry_students, $wpdb->sentry_contacts, $wpdb->sentry_sessions, $wpdb->sentry_classes )
        );

        return rest_ensure_response( $registrations );
    }

    public static function prefill( $request ) {
        $in    = Sentry_Guard::clean( (array) $request->get_json_params(), [ 'fields' => [ 'token' => 'text' ] ] );
        $token = $in['token'] ?? '';
        $data  = $token !== '' ? apply_filters( 'sentry_register_prefill', null, $token ) : null;
        if ( ! is_array( $data ) ) {
            return new WP_Error( 'prefill_expired', 'This link has expired. Please open it again from the Parent Portal.', [ 'status' => 404 ] );
        }
        $res = rest_ensure_response( $data );
        $res->header( 'Cache-Control', 'no-store, private' );
        return $res;
    }

    public static function admin_update_registration( $request ) {
        global $wpdb;
        $id = (int) $request['id'];

        $data       = Sentry_Guard::clean( (array) $request->get_json_params(), [ 'fields' => [ 'status' => 'text' ] ] );
        $new_status = $data['status'] ?? '';

        $valid = [ 'PENDING', 'CONFIRMED', 'WAITLISTED', 'CANCELLED' ];
        if ( ! in_array( $new_status, $valid, true ) ) {
            return new WP_Error( 'invalid_status', 'Invalid status value.', [ 'status' => 400 ] );
        }

        // Get the registration with related data for email
        $reg = $wpdb->get_row( $wpdb->prepare(
            "SELECT r.*, d.first_name, d.last_name, co.email, co.parent2_email, co.parent1_name,
                    s.day_of_week, s.start_time, s.end_time, s.id AS sid,
                    c.title AS class_title
             FROM %i r
             JOIN %i d ON r.student_id = d.id
             JOIN %i co ON r.contact_id = co.id
             JOIN %i s ON r.session_id = s.id
             JOIN %i c ON s.class_id = c.id
             WHERE r.id = %d",
            $wpdb->sentry_registrations, $wpdb->sentry_students, $wpdb->sentry_contacts, $wpdb->sentry_sessions, $wpdb->sentry_classes, $id
        ) );

        if ( ! $reg ) {
            return new WP_Error( 'not_found', 'Registration not found.', [ 'status' => 404 ] );
        }

        $old_status = $reg->status;

        // Update status
        $update_data = [ 'status' => $new_status ];
        if ( $new_status === 'CONFIRMED' ) {
            $update_data['confirmed_at'] = current_time( 'mysql' );
        }

        $wpdb->update( $wpdb->sentry_registrations, $update_data, [ 'id' => $id ] );

        // Seats taken follow the status: Cancelled frees the spot, moving it back takes it again.
        if ( $new_status !== $old_status ) {
            Sentry_Registration::recount_session( $reg->sid );
            // 1.16.1: a hand-set "Spots left" follows too
            if ( $new_status === 'CANCELLED' ) Sentry_Registration::adjust_hand_spots( $reg->sid, 1 );
            elseif ( $old_status === 'CANCELLED' ) Sentry_Registration::adjust_hand_spots( $reg->sid, -1 );
            /**
             * A registration's status changed in the admin (2.4.2).
             *
             * @param int    $id         Registration ID.
             * @param string $new_status PENDING, CONFIRMED, WAITLISTED or CANCELLED.
             * @param string $old_status The status before.
             */
            do_action( 'sentry_registration_status_changed', $id, $new_status, (string) $old_status );
        }

        // Send status email
        $email_types = [
            'CONFIRMED'  => 'registration_confirmed',
            'WAITLISTED' => 'registration_waitlisted',
            'CANCELLED'  => 'registration_cancelled',
        ];

        if ( isset( $email_types[ $new_status ] ) ) {
            Sentry_Email::send(
                Sentry_Email::family_to( $reg->email, $reg->parent2_email ?? '' ),
                $email_types[ $new_status ],
                [
                    'dancer_name' => $reg->first_name . ' ' . $reg->last_name,
                    'parent_name' => $reg->parent1_name,
                    'class_title' => $reg->class_title,
                    'classes'     => [
                        [
                            'title' => $reg->class_title,
                            'day'   => [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ][ $reg->day_of_week ] ?? '',
                            'time'  => gmdate( 'g:i A', strtotime( $reg->start_time ) ) . '–' . gmdate( 'g:i A', strtotime( $reg->end_time ) ),
                        ],
                    ],
                ],
                $id,
                'registration'
            );
        }

        return rest_ensure_response( [ 'id' => $id, 'status' => $new_status ] );
    }

}
