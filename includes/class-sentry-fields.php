<?php
/**
 * Registration field registry (Studio Sentry 2.1.0).
 *
 * One list of the questions the registration form asks, used by the form (as JSON), the server
 * (validation) and the admin screens. Base fields describe today's form: most are stored in the
 * existing students / contacts columns, so no data moves. Fields with storage 'answer' (emergency
 * contact, and any field a pack adds) are saved per submission in {prefix}student_answers.
 *
 * Field definition keys:
 *   key        unique, a-z 0-9 _ (max 64)
 *   label      shown on the form and in admin
 *   type       text|textarea|select|multi|yesno_details|date|number|email|tel|consent
 *   required   bool
 *   audience   child|adult|both  (child = a parent registering a child; adult = an adult registering themselves)
 *   step       the form step it shows on: student|details|health (step 1), contact|emergency|consent (step 2)
 *   options    value => label (select, multi)
 *   conditions list of [ 'field' => key, 'equals' => value ] or [ 'field' => key, 'in' => [ ... ] ], or
 *              [ 'age_under' => N ] / [ 'age_at_least' => N ] (the student's age from the birth date); all must match
 *   sensitive  bool: health information (shown under Health information in admin)
 *   badges     value => short label for class rosters ("No sparring"); for yesno_details use 'yes' / 'no',
 *              for multi each ticked value, for consent '1' / '0'
 *   storage    'column' (an existing students/contacts column) or 'answer' (student_answers)
 *   param      the request key the form sends it as (column fields; answer fields come in $data['answers'][ key ])
 *   column     table.column for column fields, for reference
 *   locked     bool: the studio cannot switch it off or change whether it is required
 *   placeholder, max, min (number), help
 *
 * Filters:
 *   sentry_field_packs                  ( array $packs ) studio type => list of field definitions
 *   sentry_registration_fields          ( array $fields, string $studio_type ) the whole list
 *   sentry_registration_field_overrides ( array $overrides ) key => [ 'on' => bool, 'required' => bool ]
 *                                       (Studio Sentry Pro's Settings › Registration form)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Fields {

    const TYPES     = [ 'text', 'textarea', 'select', 'multi', 'yesno_details', 'date', 'number', 'email', 'tel', 'consent' ];
    const AUDIENCES = [ 'child', 'adult', 'both' ];
    const ADULT_AGE = 18;

    /** Per-request cache of the finished list. */
    private static $cache = null;

    public static function table() {
        global $wpdb;
        return $wpdb->sentry_student_answers;
    }

    /** Clear the cache (after the overrides or the studio type change). */
    public static function flush() {
        self::$cache = null;
    }

    /** "Let adults register themselves" (Settings › Studio Settings › Registration form). Default on. */
    public static function adult_signup_allowed() {
        return (string) Sentry_Settings::get( 'allow_adult_signup', '1' ) !== '0';
    }

    /** The base fields: today's form plus the emergency contact. */
    public static function base_fields() {
        $f = [];
        $col = function ( $key, $label, $type, $column, $args = [] ) use ( &$f ) {
            $f[] = array_merge( [
                'key' => $key, 'label' => $label, 'type' => $type, 'storage' => 'column',
                'param' => $key, 'column' => $column,
            ], $args );
        };

        // Student
        $col( 'first_name', __( 'First Name', 'studio-sentry' ), 'text', 'students.first_name', [ 'required' => true, 'locked' => true, 'step' => 'student', 'max' => 100 ] );
        $col( 'last_name', __( 'Last Name', 'studio-sentry' ), 'text', 'students.last_name', [ 'required' => true, 'locked' => true, 'step' => 'student', 'max' => 100 ] );
        $col( 'birth_date', __( 'Birth Date', 'studio-sentry' ), 'date', 'students.birth_date', [ 'required' => true, 'locked' => true, 'step' => 'student' ] );
        $col( 'grade_as_sept', __( 'Grade as of September', 'studio-sentry' ), 'text', 'students.grade_as_sept', [ 'audience' => 'child', 'step' => 'student', 'max' => 20 ] );
        $col( 'school_hours', __( 'School Hours', 'studio-sentry' ), 'text', 'students.school_hours', [ 'audience' => 'child', 'step' => 'student', 'max' => 100 ] );
        $col( 'physical_limitations', __( 'Physical Limitations', 'studio-sentry' ), 'textarea', 'students.physical_limitations', [ 'step' => 'student' ] );
        $col( 'referred_by', __( 'Referred By', 'studio-sentry' ), 'text', 'students.referred_by', [ 'step' => 'student' ] );
        $col( 'previous_training', class_exists( 'Sentry_Studio_Type' ) ? Sentry_Studio_Type::label( 'training' ) : __( 'Previous Experience', 'studio-sentry' ), 'textarea', 'students.previous_training', [ 'step' => 'student' ] );

        // Contact
        $col( 'email', __( 'Email Address', 'studio-sentry' ), 'email', 'contacts.email', [ 'required' => true, 'locked' => true, 'step' => 'contact' ] );
        $col( 'street', __( 'Street Address', 'studio-sentry' ), 'text', 'contacts.street_address', [ 'step' => 'contact' ] );
        $col( 'city', __( 'City', 'studio-sentry' ), 'text', 'contacts.city', [ 'step' => 'contact', 'max' => 100 ] );
        $col( 'state', __( 'State', 'studio-sentry' ), 'text', 'contacts.state', [ 'step' => 'contact', 'max' => 50 ] );
        $col( 'zip', __( 'Zip', 'studio-sentry' ), 'text', 'contacts.zip', [ 'step' => 'contact', 'max' => 20 ] );
        $col( 'home_phone', __( 'Home Phone', 'studio-sentry' ), 'tel', 'contacts.home_phone', [ 'step' => 'contact' ] );
        // An adult registering themselves: their own phone goes in the parent 1 cell column
        $col( 'self_phone', __( 'Your Cell Phone', 'studio-sentry' ), 'tel', 'contacts.parent1_cell_phone', [ 'required' => true, 'locked' => true, 'audience' => 'adult', 'step' => 'contact' ] );
        $col( 'parent1_name', __( 'Parent / Guardian 1 Name', 'studio-sentry' ), 'text', 'contacts.parent1_name', [ 'required' => true, 'locked' => true, 'audience' => 'child', 'step' => 'contact' ] );
        $col( 'parent1_work', __( 'Parent / Guardian 1 Work Phone', 'studio-sentry' ), 'tel', 'contacts.parent1_work_phone', [ 'audience' => 'child', 'step' => 'contact' ] );
        $col( 'parent1_cell', __( 'Parent / Guardian 1 Cell Phone', 'studio-sentry' ), 'tel', 'contacts.parent1_cell_phone', [ 'required' => true, 'locked' => true, 'audience' => 'child', 'step' => 'contact' ] );
        $col( 'parent2_name', __( 'Parent / Guardian 2 Name', 'studio-sentry' ), 'text', 'contacts.parent2_name', [ 'audience' => 'child', 'step' => 'contact' ] );
        // 2.4.0: the second parent's email, so they get the studio's emails too
        $col( 'parent2_email', __( 'Parent / Guardian 2 Email', 'studio-sentry' ), 'email', 'contacts.parent2_email', [ 'audience' => 'child', 'step' => 'contact' ] );
        $col( 'parent2_work', __( 'Parent / Guardian 2 Work Phone', 'studio-sentry' ), 'tel', 'contacts.parent2_work_phone', [ 'audience' => 'child', 'step' => 'contact' ] );
        $col( 'parent2_cell', __( 'Parent / Guardian 2 Cell Phone', 'studio-sentry' ), 'tel', 'contacts.parent2_cell_phone', [ 'audience' => 'child', 'step' => 'contact' ] );

        // Emergency contact (2.1.0): someone to call who is not the parent on the form
        $em = [ 'storage' => 'answer', 'step' => 'emergency', 'required' => true, 'locked' => true ];
        $f[] = array_merge( $em, [ 'key' => 'emergency_name', 'label' => __( 'Emergency Contact Name', 'studio-sentry' ), 'type' => 'text', 'max' => 100 ] );
        $f[] = array_merge( $em, [ 'key' => 'emergency_phone', 'label' => __( 'Emergency Contact Phone', 'studio-sentry' ), 'type' => 'tel' ] );
        $f[] = array_merge( $em, [ 'key' => 'emergency_relationship', 'label' => __( 'Relationship', 'studio-sentry' ), 'type' => 'text', 'max' => 60, 'placeholder' => __( 'e.g. Grandparent, neighbour, partner', 'studio-sentry' ) ] );

        return $f;
    }

    /** Fill in defaults and drop anything malformed. */
    public static function normalize( $def ) {
        if ( ! is_array( $def ) ) return null;
        $key = isset( $def['key'] ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $def['key'] ) ) : '';
        if ( $key === '' || strlen( $key ) > 64 ) return null;
        $type = isset( $def['type'] ) && in_array( $def['type'], self::TYPES, true ) ? $def['type'] : 'text';
        $aud  = isset( $def['audience'] ) && in_array( $def['audience'], self::AUDIENCES, true ) ? $def['audience'] : 'both';
        $storage = ( $def['storage'] ?? 'answer' ) === 'column' ? 'column' : 'answer';
        $out = [
            'key'         => $key,
            'label'       => (string) ( $def['label'] ?? $key ),
            'type'        => $type,
            'required'    => ! empty( $def['required'] ),
            'audience'    => $aud,
            'step'        => (string) ( $def['step'] ?? 'details' ),
            'options'     => isset( $def['options'] ) && is_array( $def['options'] ) ? array_map( 'strval', $def['options'] ) : [],
            'conditions'  => isset( $def['conditions'] ) && is_array( $def['conditions'] ) ? array_values( $def['conditions'] ) : [],
            'sensitive'   => ! empty( $def['sensitive'] ),
            'storage'     => $storage,
            'param'       => $storage === 'column' ? (string) ( $def['param'] ?? $key ) : $key,
            'column'      => (string) ( $def['column'] ?? '' ),
            'locked'      => ! empty( $def['locked'] ),
            'enabled'     => ! isset( $def['enabled'] ) || ! empty( $def['enabled'] ),
            'placeholder' => (string) ( $def['placeholder'] ?? '' ),
            'help'        => (string) ( $def['help'] ?? '' ),
            'pack'        => (string) ( $def['pack'] ?? '' ),
            'badges'      => isset( $def['badges'] ) && is_array( $def['badges'] ) ? array_map( 'strval', $def['badges'] ) : [],
        ];
        foreach ( [ 'max', 'min' ] as $n ) {
            if ( isset( $def[ $n ] ) && is_numeric( $def[ $n ] ) ) $out[ $n ] = $def[ $n ] + 0;
        }
        return $out;
    }

    /** Every field (base + the studio type's pack), filtered, normalised, with the studio's on/off/required choices applied. */
    public static function all() {
        if ( self::$cache !== null ) return self::$cache;

        $type  = class_exists( 'Sentry_Studio_Type' ) ? ( Sentry_Studio_Type::current() ?: Sentry_Studio_Type::FALLBACK ) : 'general';
        $packs = (array) apply_filters( 'sentry_field_packs', [] );
        $list  = self::base_fields();
        if ( ! empty( $packs[ $type ] ) && is_array( $packs[ $type ] ) ) {
            foreach ( $packs[ $type ] as $def ) {
                if ( is_array( $def ) ) {
                    $def['pack']    = $def['pack'] ?? $type;
                    $def['storage'] = 'answer';   // packs never write to the fixed columns
                    $list[] = $def;
                }
            }
        }
        $list = (array) apply_filters( 'sentry_registration_fields', $list, $type );

        $overrides = (array) apply_filters( 'sentry_registration_field_overrides', [] );
        $out = [];
        foreach ( $list as $def ) {
            $n = self::normalize( $def );
            if ( ! $n || isset( $out[ $n['key'] ] ) ) continue;
            if ( ! $n['locked'] && isset( $overrides[ $n['key'] ] ) && is_array( $overrides[ $n['key'] ] ) ) {
                $o = $overrides[ $n['key'] ];
                if ( array_key_exists( 'on', $o ) ) $n['enabled'] = (bool) $o['on'];
                if ( array_key_exists( 'required', $o ) ) $n['required'] = (bool) $o['required'];
            }
            if ( ! $n['enabled'] ) $n['required'] = false;
            $out[ $n['key'] ] = $n;
        }
        return self::$cache = $out;
    }

    public static function get( $key ) {
        $all = self::all();
        return $all[ $key ] ?? null;
    }

    /** 'child' or 'adult'. */
    public static function clean_audience( $audience ) {
        return $audience === 'adult' ? 'adult' : 'child';
    }

    /** Switched-on fields shown to this audience (child|adult), in order. */
    public static function get_fields_for( $audience ) {
        $audience = self::clean_audience( $audience );
        return array_values( array_filter( self::all(), function ( $f ) use ( $audience ) {
            return $f['enabled'] && ( $f['audience'] === 'both' || $f['audience'] === $audience );
        } ) );
    }

    /**
     * 2.5.2: what a registration may contain, for Sentry_Guard::clean(): the form's questions by their type, the
     * fields around them, and Studio Sentry Pro's. Other add-ons declare theirs with sentry_form_fields ('registration').
     */
    public static function request_fields() {
        $types  = [ 'textarea' => 'textarea', 'email' => 'email', 'consent' => 'bool', 'multi' => [ 'list' => 'text' ],
                    'yesno_details' => [ 'fields' => [ 'answer' => 'key', 'details' => 'textarea' ] ] ];   // the rest are text, checked by validate()
        $fields = [
            'registering' => 'key', 'age' => 'int', 'session_ids' => [ 'list' => 'id' ], 'signature_name' => 'text', 'agreed_docs' => [ 'list' => 'key' ],
            'parent1_sms' => 'bool', 'parent2_sms' => 'bool', 'turnstile_token' => 'text', 'return_url' => 'url',
            // Studio Sentry Pro: late-arrival texts, tuition, the wait list and pre-registration
            'parent1_late' => 'bool', 'parent2_late' => 'bool', 'tuition_plan' => 'key', 'waitlist_code' => 'text',
            'prereg_id' => 'id', 'prereg_token' => 'text', 'prereg_email' => 'email',
        ];
        $answers = [];
        foreach ( self::all() as $f ) {
            $type = $types[ $f['type'] ] ?? 'text';
            if ( $f['storage'] === 'answer' ) $answers[ $f['key'] ] = $type;
            elseif ( ! isset( $fields[ $f['param'] ] ) ) $fields[ $f['param'] ] = $type;
        }
        $fields['answers'] = [ 'fields' => $answers ];
        return Sentry_Guard::fields( $fields, 'registration' );
    }

    /** 2.5.2: a registration with only the fields above, each sanitized. Everything after this, add-ons included, uses the result. */
    public static function clean_request( $data ) {
        return (array) Sentry_Guard::clean( (array) $data, [ 'fields' => self::request_fields() ] );
    }

    /** The raw value a submission holds for a field. */
    public static function raw_value( array $data, array $f ) {
        if ( $f['storage'] === 'answer' ) {
            $answers = isset( $data['answers'] ) && is_array( $data['answers'] ) ? $data['answers'] : [];
            return $answers[ $f['key'] ] ?? null;
        }
        return $data[ $f['param'] ] ?? null;
    }

    /** 2.5.2: a real yes to a consent question, as the forms send it; anything else is not one. */
    private static function agreed( $v ) {
        return $v === true || ( is_scalar( $v ) && in_array( (string) $v, [ '1', 'on', 'true' ], true ) );
    }

    /** Is this value empty for the field's type? */
    private static function blank( $f, $v ) {
        if ( $v === null ) return true;
        if ( $f['type'] === 'multi' ) return ! is_array( $v ) || ! array_filter( $v, function ( $x ) { return trim( (string) $x ) !== ''; } );
        if ( $f['type'] === 'yesno_details' ) return ! is_array( $v ) || ! in_array( $v['answer'] ?? '', [ 'yes', 'no' ], true );
        if ( $f['type'] === 'consent' ) return ! self::agreed( $v );
        if ( is_array( $v ) ) return true;
        return trim( (string) $v ) === '';
    }

    /** Do the field's conditions hold for this submission? */
    public static function conditions_met( array $f, array $data ) {
        foreach ( $f['conditions'] as $c ) {
            if ( ! is_array( $c ) ) continue;
            // 2.3.0: age conditions. The form counts age in the family's time zone, so the server only
            // treats the condition as met when every age the student could be today agrees.
            if ( isset( $c['age_under'] ) || isset( $c['age_at_least'] ) ) {
                $b = $data['birth_date'] ?? '';
                if ( ! $b || ! Sentry_Guard::date_or_null( (string) $b ) ) return false;
                list( , $ages ) = self::ages_now( $b );
                if ( ! $ages ) return false;
                if ( isset( $c['age_under'] ) && max( $ages ) >= (int) $c['age_under'] ) return false;
                if ( isset( $c['age_at_least'] ) && min( $ages ) < (int) $c['age_at_least'] ) return false;
                continue;
            }
            if ( empty( $c['field'] ) ) continue;
            $other = self::get( (string) $c['field'] );
            $val   = $other ? self::raw_value( $data, $other ) : ( $data[ $c['field'] ] ?? null );
            if ( is_array( $val ) && isset( $val['answer'] ) ) $val = $val['answer'];
            if ( array_key_exists( 'equals', $c ) && ( is_array( $val ) ? ! in_array( (string) $c['equals'], array_map( 'strval', $val ), true ) : (string) $val !== (string) $c['equals'] ) ) return false;
            if ( isset( $c['in'] ) && is_array( $c['in'] ) && ! in_array( (string) ( is_array( $val ) ? '' : $val ), array_map( 'strval', $c['in'] ), true ) ) return false;
        }
        return true;
    }

    /**
     * Check a submission against the fields for its audience. Returns true, or a WP_Error
     * ('invalid_fields', status 400) whose message lists every problem (the form shows err.message)
     * and whose data has 'fields' => [ key => message ]. $steps limits the check to fields on those
     * form steps (pre-registration and the wait list check only 'emergency').
     */
    public static function validate( array $data, $audience, $steps = null ) {
        $errors = [];
        foreach ( self::get_fields_for( $audience ) as $f ) {
            if ( is_array( $steps ) && ! in_array( $f['step'], $steps, true ) ) continue;
            if ( ! self::conditions_met( $f, $data ) ) continue;
            $v = self::raw_value( $data, $f );
            $label = wp_strip_all_tags( $f['label'] );
            if ( self::blank( $f, $v ) ) {
                if ( $f['required'] ) {
                    /* translators: %s: the name of a form field */
                    $errors[ $f['key'] ] = sprintf( __( '%s is required.', 'studio-sentry' ), $label );
                }
                continue;
            }
            $msg = self::check_value( $f, $v, $label );
            if ( $msg ) $errors[ $f['key'] ] = $msg;
        }
        if ( ! $errors ) return true;
        return new WP_Error( 'invalid_fields', implode( ' ', $errors ), [ 'status' => 400, 'fields' => $errors ] );
    }

    /** Type check for a non-empty value; a message, or '' when it is fine. */
    private static function check_value( $f, $v, $label ) {
        /* translators: %s: the name of a form field */
        $bad = sprintf( __( 'Please check %s.', 'studio-sentry' ), $label );
        switch ( $f['type'] ) {
            case 'email':
                return is_scalar( $v ) && is_email( (string) $v ) ? '' : __( 'Please enter a valid email address.', 'studio-sentry' );
            case 'date':
                return is_scalar( $v ) && Sentry_Guard::date_or_null( (string) $v ) ? '' : $bad;
            case 'number':
                if ( ! is_numeric( $v ) ) return $bad;
                if ( isset( $f['min'] ) && $v + 0 < $f['min'] ) return $bad;
                if ( isset( $f['max'] ) && $v + 0 > $f['max'] ) return $bad;
                return '';
            case 'tel':
                return is_scalar( $v ) && strlen( preg_replace( '/\D/', '', (string) $v ) ) >= 7 ? '' : sprintf(
                    /* translators: %s: the name of a phone number field */
                    __( 'Please enter a full phone number for %s.', 'studio-sentry' ), $label );
            case 'select':
                return is_scalar( $v ) && isset( $f['options'][ (string) $v ] ) ? '' : $bad;
            case 'multi':
                foreach ( (array) $v as $x ) {
                    if ( ! is_scalar( $x ) || ! isset( $f['options'][ (string) $x ] ) ) return $bad;
                }
                return '';
            case 'yesno_details':
                if ( ( $v['answer'] ?? '' ) === 'yes' && trim( (string) ( $v['details'] ?? '' ) ) === '' ) {
                    /* translators: %s: the name of a form field */
                    return sprintf( __( 'Please add details for %s.', 'studio-sentry' ), $label );
                }
                return '';
            case 'consent':
                return '';
            default: // text, textarea
                if ( ! is_scalar( $v ) ) return $bad;
                $max = isset( $f['max'] ) ? (int) $f['max'] : ( $f['type'] === 'textarea' ? 5000 : 255 );
                return mb_strlen( (string) $v ) <= $max ? '' : sprintf(
                    /* translators: 1: the name of a form field, 2: a number of characters */
                    __( '%1$s is too long (at most %2$d characters).', 'studio-sentry' ), $label, $max );
        }
    }

    /** A value cleaned for storage as a string. */
    public static function clean_value( array $f, $v ) {
        switch ( $f['type'] ) {
            case 'textarea':
                return sanitize_textarea_field( (string) $v );
            case 'email':
                return sanitize_email( (string) $v );
            case 'multi':
                return wp_json_encode( array_values( array_map( 'sanitize_text_field', array_map( 'strval', (array) $v ) ) ) );
            case 'yesno_details':
                return wp_json_encode( [
                    'answer'  => ( $v['answer'] ?? '' ) === 'yes' ? 'yes' : 'no',
                    'details' => sanitize_textarea_field( (string) ( $v['details'] ?? '' ) ),
                ] );
            case 'consent':
                return self::agreed( $v ) ? '1' : '0';
            default:
                return sanitize_text_field( is_scalar( $v ) ? (string) $v : '' );
        }
    }

    /** The answer-storage values of a (validated) submission: key => string. Hidden and empty fields are left out. */
    public static function answer_values( array $data, $audience, $steps = null ) {
        $out = [];
        foreach ( self::get_fields_for( $audience ) as $f ) {
            if ( is_array( $steps ) && ! in_array( $f['step'], $steps, true ) ) continue;
            if ( $f['storage'] !== 'answer' || ! self::conditions_met( $f, $data ) ) continue;
            $v = self::raw_value( $data, $f );
            if ( self::blank( $f, $v ) ) continue;
            $out[ $f['key'] ] = self::clean_value( $f, $v );
        }
        return $out;
    }

    /**
     * Answers held on a pre-registration or wait list entry until the family registers: JSON of
     * answer_values(), or null when there are none.
     */
    public static function answers_json( array $data, $audience = 'child', $steps = null ) {
        $v = self::answer_values( $data, $audience, $steps );
        return $v ? wp_json_encode( $v ) : null;
    }

    /** The answers stored by answers_json(), as key => string ([] when none). */
    public static function decode_answers( $json ) {
        $v = is_string( $json ) && $json !== '' ? json_decode( $json, true ) : null;
        return is_array( $v ) ? array_map( 'strval', array_filter( $v, 'is_scalar' ) ) : [];
    }

    /** Save answers for one submission. */
    public static function save_answers( $student_id, array $values, $registration_id = null, $contact_id = null ) {
        global $wpdb;
        $now = current_time( 'mysql' );
        foreach ( $values as $key => $value ) {
            $key = substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $key ) ), 0, 64 );
            if ( $key === '' ) continue;
            $wpdb->insert( self::table(), [
                'student_id'      => (int) $student_id,
                'registration_id' => $registration_id ? (int) $registration_id : null,
                'contact_id'      => $contact_id ? (int) $contact_id : null,
                'field_key'       => $key,
                'value'           => (string) $value,
                'created_at'      => $now,
            ] );
        }
    }

    /**
     * The latest answers for a student: key => value. $contact_id narrows them to one submission
     * (each registration form makes a new contacts row), falling back to the student's latest.
     */
    public static function get_answers( $student_id, $contact_id = null ) {
        global $wpdb;
        $rows = [];
        if ( $contact_id ) {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_key, value FROM %i WHERE student_id = %d AND contact_id = %d ORDER BY id ASC', self::table(), (int) $student_id, (int) $contact_id ) );
        }
        if ( ! $rows ) {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_key, value FROM %i WHERE student_id = %d ORDER BY id ASC', self::table(), (int) $student_id ) );
        }
        $out = [];
        foreach ( (array) $rows as $r ) $out[ $r->field_key ] = $r->value;   // later rows win
        return $out;
    }

    /** A stored answer as staff read it: option labels, "Yes: details", lists joined. */
    public static function display_value( array $f, $v ) {
        $v = (string) $v;
        $j = ( $v !== '' && ( $v[0] === '{' || $v[0] === '[' ) ) ? json_decode( $v, true ) : null;
        $label = function ( $x ) use ( $f ) { return $f['options'][ (string) $x ] ?? (string) $x; };
        if ( $f['type'] === 'yesno_details' && is_array( $j ) ) {
            $a = ( $j['answer'] ?? '' ) === 'yes' ? __( 'Yes', 'studio-sentry' ) : __( 'No', 'studio-sentry' );
            return $a . ( ! empty( $j['details'] ) ? ': ' . $j['details'] : '' );
        }
        if ( is_array( $j ) ) return implode( ', ', array_map( $label, $j ) );
        if ( $f['type'] === 'consent' ) return $v === '1' ? __( 'Yes', 'studio-sentry' ) : __( 'No', 'studio-sentry' );
        return $label( $v );
    }

    /** Roster badges for a set of answers (key => stored value), from each field's 'badges'. */
    public static function badges( array $answers ) {
        $out = [];
        foreach ( self::all() as $f ) {
            if ( ! $f['badges'] || ! isset( $answers[ $f['key'] ] ) ) continue;
            $v = (string) $answers[ $f['key'] ];
            $j = ( $v !== '' && ( $v[0] === '{' || $v[0] === '[' ) ) ? json_decode( $v, true ) : null;
            $vals = $f['type'] === 'yesno_details' && is_array( $j ) ? [ $j['answer'] ?? '' ] : ( is_array( $j ) ? $j : [ $v ] );
            foreach ( $vals as $x ) {
                if ( is_scalar( $x ) && isset( $f['badges'][ (string) $x ] ) ) $out[] = $f['badges'][ (string) $x ];
            }
        }
        return array_values( array_unique( $out ) );
    }

    /** "Name (relationship), phone", or '' when there is no emergency contact on file. */
    public static function emergency_line( array $answers ) {
        $name = trim( (string) ( $answers['emergency_name'] ?? '' ) );
        if ( $name === '' ) return '';
        $rel   = trim( (string) ( $answers['emergency_relationship'] ?? '' ) );
        $phone = trim( (string) ( $answers['emergency_phone'] ?? '' ) );
        return $name . ( $rel !== '' ? ' (' . $rel . ')' : '' ) . ( $phone !== '' ? ', ' . $phone : '' );
    }

    /** Fields the studio may switch on/off or make required (Studio Sentry Pro's Registration form screen). */
    public static function optional_fields() {
        $out = [];
        foreach ( self::all() as $f ) {
            if ( ! $f['locked'] ) $out[ $f['key'] ] = $f;
        }
        return $out;
    }

    /** What the form is given (sentryConfig.settings.form). Nothing secret: labels, types and rules. */
    public static function public_schema() {
        $fields = [];
        foreach ( self::all() as $f ) {
            if ( ! $f['enabled'] ) continue;
            $item = [
                'key'      => $f['key'],
                'label'    => $f['label'],
                'type'     => $f['type'],
                'required' => $f['required'],
                'audience' => $f['audience'],
                'step'     => $f['step'],
                'storage'  => $f['storage'],
                'param'    => $f['param'],
            ];
            foreach ( [ 'placeholder', 'help' ] as $k ) {
                if ( $f[ $k ] !== '' ) $item[ $k ] = $f[ $k ];
            }
            if ( $f['options'] ) {
                $item['options'] = [];
                foreach ( $f['options'] as $v => $l ) $item['options'][] = [ 'value' => (string) $v, 'label' => $l ];
            }
            if ( $f['conditions'] ) $item['conditions'] = $f['conditions'];
            foreach ( [ 'min', 'max' ] as $k ) {
                if ( isset( $f[ $k ] ) ) $item[ $k ] = $f[ $k ];
            }
            $fields[] = $item;
        }
        return [
            'version'     => 1,
            'allow_adult' => self::adult_signup_allowed(),
            'adult_age'   => self::ADULT_AGE,
            'fields'      => $fields,
        ];
    }

    /**
     * Age on a date (Y-m-d), counted the way the registration form counts it (register-app.js calcAge:
     * whole years, one less until the birthday comes round). null for a bad date.
     */
    public static function age_on( $birth_date, $on ) {
        $b = Sentry_Guard::date_or_null( (string) $birth_date );
        if ( ! $b || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $on, $t ) ) return null;
        list( $by, $bm, $bd ) = array_map( 'intval', explode( '-', $b ) );
        $age = (int) $t[1] - $by;
        $m   = (int) $t[2] - $bm;
        if ( $m < 0 || ( $m === 0 && (int) $t[3] < $bd ) ) $age--;
        return $age >= 0 ? $age : null;
    }

    /**
     * The ages the student may be "today": the form counts in the family's own time zone, which can be a
     * calendar day ahead of or behind the site's, so yesterday, today and tomorrow (site time) all count.
     * Returns [ today's age, list of acceptable ages ].
     */
    public static function ages_now( $birth_date ) {
        $now   = new DateTimeImmutable( 'now', wp_timezone() );
        $today = self::age_on( $birth_date, $now->format( 'Y-m-d' ) );
        $ok    = [];
        foreach ( [ '-1 day', '+0 days', '+1 day' ] as $shift ) {
            $a = self::age_on( $birth_date, $now->modify( $shift )->format( 'Y-m-d' ) );
            if ( $a !== null ) $ok[] = $a;
        }
        return [ $today, array_values( array_unique( $ok ) ) ];
    }

    /**
     * Class age check: a WP_Error naming each chosen class whose ages leave the student out, or true.
     * Blank age limits mean no limit.
     */
    public static function check_class_ages( $birth_date, array $session_ids, $first_name = '' ) {
        global $wpdb;
        list( $age, $ok_ages ) = self::ages_now( $birth_date );
        if ( $age === null ) {
            return new WP_Error( 'bad_birth_date', __( 'Please enter the birth date as a real date.', 'studio-sentry' ), [ 'status' => 400 ] );
        }
        $ids = array_values( array_filter( array_map( 'intval', $session_ids ) ) );
        if ( ! $ids ) return true;
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT s.id, c.title, c.age_min, c.age_max FROM %i s JOIN %i c ON c.id = s.class_id WHERE s.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %d per id.
            array_merge( [ $wpdb->sentry_sessions, $wpdb->sentry_classes ], $ids )
        ) );
        $who  = $first_name !== '' ? $first_name : __( 'The student', 'studio-sentry' );
        $bad  = [];
        $list = [];
        foreach ( (array) $rows as $r ) {
            $min = ( $r->age_min === null || $r->age_min === '' ) ? null : (int) $r->age_min;
            $max = ( $r->age_max === null || $r->age_max === '' ) ? null : (int) $r->age_max;
            $fits = false;
            foreach ( $ok_ages as $a ) {
                if ( ( $min === null || $a >= $min ) && ( $max === null || $a <= $max ) ) { $fits = true; break; }
            }
            if ( $fits ) continue;
            if ( $min !== null && $max !== null ) {
                $range = $min === $max ? (string) $min : $min . '–' . $max;
                /* translators: 1: class name, 2: age range such as 6–8, 3: student's first name, 4: student's age */
                $bad[] = sprintf( __( '%1$s is for ages %2$s; %3$s is %4$d.', 'studio-sentry' ), $r->title, $range, $who, $age );
            } elseif ( $min !== null ) {
                /* translators: 1: class name, 2: youngest age, 3: student's first name, 4: student's age */
                $bad[] = sprintf( __( '%1$s is for ages %2$d and up; %3$s is %4$d.', 'studio-sentry' ), $r->title, $min, $who, $age );
            } else {
                /* translators: 1: class name, 2: oldest age, 3: student's first name, 4: student's age */
                $bad[] = sprintf( __( '%1$s is for ages up to %2$d; %3$s is %4$d.', 'studio-sentry' ), $r->title, $max, $who, $age );
            }
            $list[] = [ 'session_id' => (int) $r->id, 'class' => $r->title, 'age_min' => $min, 'age_max' => $max ];
        }
        if ( ! $bad ) return true;
        return new WP_Error( 'class_age', implode( ' ', $bad ) . ' ' . __( 'Please remove that class and try again.', 'studio-sentry' ), [ 'status' => 400, 'classes' => $list, 'age' => $age ] );
    }
}
