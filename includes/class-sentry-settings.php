<?php
/**
 * Plugin settings management.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Settings {

    private static $cache = [];

    public static function init() {
        // Settings are loaded on demand via get()
    }

    /**
     * Get a single setting value.
     */
    public static function get( $key, $default = null ) {
        if ( isset( self::$cache[ $key ] ) ) {
            return self::$cache[ $key ];
        }

        global $wpdb;
        $value = $wpdb->get_var(
            $wpdb->prepare( "SELECT setting_value FROM %i WHERE setting_key = %s", $wpdb->sentry_settings, $key )
        );

        if ( $value !== null ) {
            self::$cache[ $key ] = $value;
            return $value;
        }

        return $default;
    }

    /**
     * Get a setting, using $fallback when it is missing or blank.
     * For studio identity (name, email, website), which the activator seeds as '' until setup.
     */
    public static function get_or( $key, $fallback ) {
        $value = self::get( $key, '' );
        return ( $value === null || trim( (string) $value ) === '' ) ? $fallback : $value;
    }

    /**
     * The settings the Studio Settings form may save (1.15.0). Anything else posted is ignored:
     * the AJAX save used to store every key it was sent.
     */
    const FORM_FIELDS = [
        'season_override', 'season_name', 'season_start_month',
        'registration_open_date', 'registration_close_date',
        'max_classes_per_reg', 'default_capacity',
        'studio_name', 'studio_address1', 'studio_address2', 'studio_city', 'studio_state', 'studio_zip', 'studio_phone', 'studio_email', 'studio_website',
        'studio_hours', 'waiver_title', 'waiver_text', 'social_facebook', 'social_instagram', 'social_youtube', 'social_tiktok', 'social_x',
        'sicon_size', 'sicon_shape', 'sicon_colors', 'sicon_hfx', 'sicon_hmove',
        'sicon_color', 'sicon_fill', 'sicon_bg', 'sicon_border', 'sicon_bcolor', 'sicon_hover', 'sicon_hbg', 'sicon_hbd',
        'sicon_d_color', 'sicon_d_fill', 'sicon_d_bg', 'sicon_d_border', 'sicon_d_bcolor', 'sicon_d_hover', 'sicon_d_hbg', 'sicon_d_hbd',
        'timezone', 'from_email_name', 'notification_email',
        'turnstile_site_key',
        'allow_adult_signup',   // 2.1.0: "Let adults register themselves"
    ];

    const DATE_FIELDS = [ 'registration_open_date', 'registration_close_date' ];

    /** 2.5.2: whole numbers on the form, with the lowest and highest the form allows. */
    const NUMBER_FIELDS = [ 'season_start_month' => [ 1, 12 ], 'max_classes_per_reg' => [ 1, 20 ], 'default_capacity' => [ 1, 200 ] ];
    const EMAIL_FIELDS  = [ 'studio_email', 'notification_email' ];
    /** Saved as 1 or 0. The second is Studio Sentry Pro's reminder choice, for Pro versions that only give its name. */
    const YES_NO_FIELDS = [ 'allow_adult_signup', 'june_reminder_auto_send' ];

    /** Every date on the form, including add-ons'. */
    private static function date_fields() {
        return array_unique( array_merge( self::DATE_FIELDS, array_map( 'sanitize_key', (array) apply_filters( 'sentry_settings_date_fields', [] ) ) ) );
    }

    /**
     * 2.4.10: form fields save_form() handles itself rather than storing as posted: the Turnstile
     * secret key (a blank box keeps the saved key) and the "remove both keys" checkbox.
     */
    const SPECIAL_FIELDS = [ 'turnstile_secret_key', 'turnstile_remove' ];

    /** 2.4.10: every field the Studio Settings form saves, including add-ons' (sentry_settings_form_fields). */
    public static function form_fields() {
        return array_values( array_unique( array_merge( self::FORM_FIELDS, array_map( 'sanitize_key', (array) apply_filters( 'sentry_settings_form_fields', [] ) ) ) ) );
    }

    /** 2.5.2: every field either settings save reads (form_fields() plus SPECIAL_FIELDS) and its type, for Sentry_Guard. */
    public static function posted_fields() {
        $out = [];
        $dates = self::date_fields();
        foreach ( array_merge( self::form_fields(), self::SPECIAL_FIELDS ) as $f ) {
            if ( in_array( $f, $dates, true ) )                  $out[ $f ] = 'date';
            elseif ( isset( self::NUMBER_FIELDS[ $f ] ) )        $out[ $f ] = 'int';
            elseif ( in_array( $f, self::EMAIL_FIELDS, true ) )  $out[ $f ] = 'email';
            elseif ( in_array( $f, self::YES_NO_FIELDS, true ) ) $out[ $f ] = [ 'one_of' => [ '1', '0', '' ] ];   // "0" is an answer here, so not 'bool'
            elseif ( $f === 'season_override' )                  $out[ $f ] = [ 'one_of' => self::season_modes() ];
            elseif ( $f === 'studio_hours' || $f === 'waiver_text' ) $out[ $f ] = 'textarea';
            elseif ( strpos( $f, 'social_' ) === 0 )             $out[ $f ] = 'url';
            elseif ( $f === 'turnstile_secret_key' )             $out[ $f ] = 'secret';
            elseif ( $f === 'turnstile_remove' )                 $out[ $f ] = 'bool';
            else                                                 $out[ $f ] = 'text';
        }
        return $out;
    }

    /**
     * 2.5.2: what is wrong with a submitted Studio Settings form, before anything is saved ([] when nothing is).
     * Both saves ask this first: one value that cannot be right stops the whole save, and every saved value stays.
     */
    public static function check_form( array $posted ) {
        $wrong = [];
        $label = function ( $f ) { return str_replace( '_', ' ', $f ); };
        foreach ( self::form_fields() as $f ) {
            if ( ! array_key_exists( $f, $posted ) ) continue;
            $v = is_scalar( $posted[ $f ] ) ? trim( (string) $posted[ $f ] ) : '';
            if ( isset( self::NUMBER_FIELDS[ $f ] ) ) {
                list( $min, $max ) = self::NUMBER_FIELDS[ $f ];
                /* translators: 1: setting name, 2: lowest number, 3: highest number */
                if ( ! preg_match( '/^\d{1,9}$/D', $v ) || (int) $v < $min || (int) $v > $max ) $wrong[] = sprintf( __( '%1$s must be a whole number from %2$d to %3$d.', 'studio-sentry' ), ucfirst( $label( $f ) ), $min, $max );
            } elseif ( $v === '' ) {
                continue;   // blank clears every other setting
            } elseif ( in_array( $f, self::EMAIL_FIELDS, true ) ) {
                /* translators: %s: setting name */
                if ( ! is_email( $v ) ) $wrong[] = sprintf( __( '%s is not a valid email address.', 'studio-sentry' ), ucfirst( $label( $f ) ) );
            } elseif ( in_array( $f, self::date_fields(), true ) ) {
                /* translators: %s: setting name */
                if ( self::valid_date( $v ) === null ) $wrong[] = sprintf( __( '%s is not a real date.', 'studio-sentry' ), ucfirst( $label( $f ) ) );
            } elseif ( strpos( $f, 'social_' ) === 0 ) {
                /* translators: %s: setting name */
                if ( self::clean( $f, $v ) === '' ) $wrong[] = sprintf( __( '%s is not a web address.', 'studio-sentry' ), ucfirst( $label( $f ) ) );
            } elseif ( strpos( $f, 'sicon_' ) === 0 && class_exists( 'Sentry_Social' ) ) {
                /* translators: %s: setting name */
                if ( strtolower( (string) Sentry_Social::clean_one( substr( $f, 6 ), $v ) ) !== strtolower( $v ) ) $wrong[] = sprintf( __( '%s is not one of the choices.', 'studio-sentry' ), ucfirst( $label( $f ) ) );
            }
        }
        if ( $wrong ) array_unshift( $wrong, __( 'Nothing was saved.', 'studio-sentry' ) );
        return $wrong;
    }

    /**
     * Save the Studio Settings form. $posted comes from Sentry_Guard::posted() with posted_fields(): keyed without
     * the "sentry_" prefix, unslashed and sanitized. Returns a list of problems to show (may be empty).
     */
    public static function save_form( array $posted ) {
        $errors = self::check_form( $posted );   // the saves have asked already; nothing else may skip it
        if ( $errors ) return $errors;
        // 2.4.1: other plugins add their own settings to this form (Studio Sentry Pro: pre-registration dates)
        $fields = self::form_fields();
        foreach ( $fields as $field ) {
            if ( ! array_key_exists( $field, $posted ) ) continue;
            $val = self::clean( $field, $posted[ $field ] );
            if ( isset( self::NUMBER_FIELDS[ $field ] ) )        $val = (string) (int) $val;
            if ( in_array( $field, self::YES_NO_FIELDS, true ) ) $val = $val === '1' ? '1' : '0';   // the script sends "" for a box that is not ticked
            self::set( $field, $val );
        }
        if ( array_key_exists( 'studio_address1', $posted ) ) self::compose_address();

        // 1.16.0: Turnstile secret key. Never shown in the page, so a blank box keeps the saved key;
        // the Remove box clears both keys and switches Turnstile off.
        if ( ! empty( $posted['turnstile_remove'] ) ) {
            self::set( 'turnstile_site_key', '' );
            self::set( 'turnstile_secret_key', '' );
        } elseif ( isset( $posted['turnstile_secret_key'] ) ) {
            $secret = preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $posted['turnstile_secret_key'] );
            if ( $secret !== '' ) self::set( 'turnstile_secret_key', $secret );
        }
        if ( array_key_exists( 'turnstile_site_key', $posted ) || isset( $posted['turnstile_secret_key'] ) ) {
            $site = trim( (string) self::get( 'turnstile_site_key', '' ) );
            $sec  = trim( (string) self::get( 'turnstile_secret_key', '' ) );
            if ( ( $site === '' ) !== ( $sec === '' ) ) {
                $errors[] = 'Turnstile stays off until both the site key and the secret key are entered.';
            }
        }

        // Windows must run forwards
        foreach ( array_unique( array_merge( [ 'registration' ], (array) apply_filters( 'sentry_settings_windows', [] ) ) ) as $w ) {
            $o = self::get( $w . '_open_date', '' );
            $c = self::get( $w . '_close_date', '' );
            if ( $o && $c && $c < $o ) $errors[] = ucfirst( $w ) . ' closes before it opens — please check those dates.';
        }
        return $errors;
    }

    /**
     * Clean a value before saving (1.9.0): hours keep their line breaks, social links must be
     * web addresses, everything else is plain one-line text.
     */
    public static function clean( $key, $value ) {
        $value = is_scalar( $value ) ? (string) $value : '';
        if ( $key === 'studio_hours' || $key === 'waiver_text' ) return sanitize_textarea_field( $value );
        if ( strpos( $key, 'social_' ) === 0 ) return esc_url_raw( trim( $value ), [ 'http', 'https' ] );
        // 1.10.13: how the social icons look (sizes, shapes and colors the renderer understands)
        if ( strpos( $key, 'sicon_' ) === 0 && class_exists( 'Sentry_Social' ) && isset( Sentry_Social::DEFAULTS[ substr( $key, 6 ) ] ) ) {
            $k = substr( $key, 6 );
            $v = Sentry_Social::clean_one( $k, $value );
            // 1.13.0: a color left at its Brand default is stored blank, so it keeps following Pages › Brand
            return in_array( $k, Sentry_Social::COLOR_KEYS, true ) && $v === Sentry_Social::defaults()[ $k ] ? '' : $v;
        }
        return sanitize_text_field( $value );
    }

    /**
     * Registration waiver (Studio Sentry 1.9.1). The studio's own text from Settings › Registration
     * Waiver, or this standard text while that box is empty. {studio} and {website} are filled in.
     */
    const WAIVER_DEFAULT = "Registration is complete only after the first payment is received. I understand that physical activities carry an inherent risk of injury and, being fully aware of the risks, I consent to my child taking part in the classes and activities offered by {studio}. I confirm that my student is in good health and able to take part in classes and studio events. I understand that instructors may need to make physical contact with students for proper instruction and safety. I release {studio} from any and all liability and assume the risks of taking part. I accept responsibility for paying tuition, the registration fee and any uniform, costume or materials charges, and I have read and agree to the studio's policies, which are on our website, {website}. I give {studio} permission to photograph and video my child and to use that material for advertising, marketing and promotion.";

    public static function waiver_title() {
        return self::get_or( 'waiver_title', 'Acknowledgment & Release' );
    }

    /** The waiver as parents see it, placeholders filled in. */
    public static function waiver_text() {
        $text = self::get_or( 'waiver_text', self::WAIVER_DEFAULT );
        $site = preg_replace( '#^https?://|/$#', '', (string) self::get_or( 'studio_website', home_url() ) );
        return strtr( $text, [
            '{studio}'  => self::get_or( 'studio_name', get_bloginfo( 'name' ) ),
            '{website}' => $site !== '' ? $site : 'our website',
        ] );
    }

    /** The separate address boxes on Settings › Studio Information (1.9.0). */
    const ADDRESS_KEYS = [ 'studio_address1', 'studio_address2', 'studio_city', 'studio_state', 'studio_zip' ];

    /**
     * Address in parts: line1, line2, city, state, zip (1.9.0). Before the parts are saved the
     * first time, they are read from the old one-line address (studio_address).
     */
    public static function address_parts() {
        $p = [
            'line1' => trim( (string) self::get( 'studio_address1', '' ) ),
            'line2' => trim( (string) self::get( 'studio_address2', '' ) ),
            'city'  => trim( (string) self::get( 'studio_city', '' ) ),
            'state' => trim( (string) self::get( 'studio_state', '' ) ),
            'zip'   => trim( (string) self::get( 'studio_zip', '' ) ),
        ];
        if ( implode( '', $p ) !== '' ) return $p;
        $one = trim( (string) self::get( 'studio_address', '' ) );
        if ( $one === '' ) return $p;
        $bits = array_map( 'trim', explode( ',', $one ) );
        $last = count( $bits ) > 1 ? array_pop( $bits ) : '';
        if ( preg_match( '/^([A-Za-z .]+?)\s+([0-9][0-9A-Za-z -]*)$/', $last, $m ) ) {   // "CT 06905"
            $p['state'] = trim( $m[1] );
            $p['zip']   = trim( $m[2] );
        } else {
            $p['state'] = $last;
        }
        if ( count( $bits ) > 1 ) $p['city'] = array_pop( $bits );
        $p['line1'] = array_shift( $bits ) ?? '';
        $p['line2'] = implode( ', ', $bits );
        return $p;
    }

    /** "Springfield, CT 06901" */
    public static function address_city_line( $p = null ) {
        $p  = $p ?: self::address_parts();
        $sz = trim( $p['state'] . ' ' . $p['zip'] );
        return trim( $p['city'] . ( $p['city'] !== '' && $sz !== '' ? ', ' : '' ) . $sz );
    }

    /** Address lines for display: street, second line (if any), city/state/zip. */
    public static function address_lines() {
        $p = self::address_parts();
        return array_values( array_filter( [ $p['line1'], $p['line2'], self::address_city_line( $p ) ], 'strlen' ) );
    }

    /**
     * After the address boxes are saved, rebuild the one-line address that emails, calendar
     * files and map links use (studio_address).
     */
    public static function compose_address() {
        $one = implode( ', ', self::address_lines() );
        self::set( 'studio_address', $one );
        return $one;
    }

    /**
     * Social links that are filled in, in display order (1.9.0).
     */
    public static function social_links() {
        $out = [];
        foreach ( [ 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'x' => 'X' ] as $k => $label ) {
            $u = trim( (string) self::get( 'social_' . $k, '' ) );
            if ( $u !== '' ) $out[ $k ] = [ 'url' => $u, 'label' => $label ];
        }
        return $out;
    }

    /**
     * 2.5.2: the studio's public email address as entered in Studio Sentry, or '' when it is blank or not an
     * address. Pages and documents show this one only, never the WordPress administrator's.
     */
    public static function public_email() {
        $email = trim( (string) self::get( 'studio_email', '' ) );
        return is_email( $email ) ? $email : '';
    }

    /**
     * Update or insert a setting.
     */
    public static function set( $key, $value ) {
        global $wpdb;
        $table = $wpdb->sentry_settings;

        $exists = $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE setting_key = %s", $wpdb->sentry_settings, $key )
        );

        if ( $exists ) {
            $wpdb->update( $table, [ 'setting_value' => $value ], [ 'setting_key' => $key ] );
        } else {
            $wpdb->insert( $table, [ 'setting_key' => $key, 'setting_value' => $value ] );
        }

        self::$cache[ $key ] = $value;
        // 1.17.0: every class without its own Class Capacity uses the default
        if ( $key === 'default_capacity' && class_exists( 'Sentry_Registration' ) ) Sentry_Registration::sync_capacity();
    }

    /* ─────────────────────────────────────────────────────────────
     * Registration windows (full dates, since 1.6.0)
     *
     * Keys (Y-m-d):  registration_open_date, registration_close_date,
     * Legacy keys (month/day/year, ≤1.5.x) are used as a fallback when the
     * date keys have not been saved yet, so existing installs keep working.
     * ───────────────────────────────────────────────────────────── */

    /**
     * Get a window as ['open' => 'Y-m-d', 'close' => 'Y-m-d'].
     * $which is 'registration' (another plugin may keep its own window, e.g. Studio Sentry Pro's 'prereg').
     */
    public static function get_window( $which ) {
        $open  = self::valid_date( self::get( $which . '_open_date', '' ) );
        $close = self::valid_date( self::get( $which . '_close_date', '' ) );
        if ( $open && $close ) {
            return [ 'open' => $open, 'close' => $close ];
        }

        // Legacy fallback — reconstruct from month/day/year settings.
        $defaults = $which === 'registration'
            ? [ 'open' => 6, 'close' => 1, 'day' => 31 ]
            : [ 'open' => 2, 'close' => 5, 'day' => 31 ];
        $open_m  = (int) self::get( $which . '_open_month',  $defaults['open'] );
        $close_m = (int) self::get( $which . '_close_month', $defaults['close'] );
        $close_d = (int) self::get( $which . '_close_day',   $defaults['day'] );
        $close_y = (int) self::get( $which . '_close_year',  0 );

        $now = current_time( 'timestamp' );
        if ( ! $close_y ) {
            // No year saved: assume the window containing (or next after) today
            $y = (int) gmdate( 'Y', $now );
            $close_y = ( $close_m < $open_m && (int) gmdate( 'n', $now ) >= $open_m ) ? $y + 1 : $y;
            // Today is after this year's window has closed: the next one ends a year later.
            $last = min( $close_d, (int) gmdate( 't', mktime( 0, 0, 0, $close_m, 1, $close_y ) ) );
            if ( gmdate( 'Y-m-d', $now ) > sprintf( '%04d-%02d-%02d', $close_y, $close_m, $last ) ) {
                $close_y++;
            }
        }
        $open_y  = ( $close_m < $open_m ) ? $close_y - 1 : $close_y;
        $close_d = min( $close_d, (int) gmdate( 't', mktime( 0, 0, 0, $close_m, 1, $close_y ) ) );

        return [
            'open'  => sprintf( '%04d-%02d-01', $open_y, $open_m ),
            'close' => sprintf( '%04d-%02d-%02d', $close_y, $close_m, $close_d ),
        ];
    }

    /** Return the date string if it is a valid Y-m-d, else null. */
    private static function valid_date( $s ) {
        $s = trim( (string) $s );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s ) ) return null;
        list( $y, $m, $d ) = array_map( 'intval', explode( '-', $s ) );
        return checkdate( $m, $d, $y ) ? $s : null;
    }

    /** True if today (site timezone) is within the window, inclusive. */
    public static function in_window( $w ) {
        if ( empty( $w['open'] ) || empty( $w['close'] ) ) return false;
        $today = gmdate( 'Y-m-d', current_time( 'timestamp' ) );
        return $today >= $w['open'] && $today <= $w['close'];
    }

    /** The Season Mode choices in Settings: 'auto' (follow the dates), plus each mode (2.4.1: other plugins add theirs). */
    public static function season_modes() {
        return array_values( array_unique( array_merge( [ 'auto', 'registration', 'closed' ], array_map( 'sanitize_key', (array) apply_filters( 'sentry_season_modes', [] ) ) ) ) );
    }

    /**
     * Get the current registration season mode: 'registration' or 'closed'.
     * Admin override first; otherwise today's date against the registration window.
     * 2.4.1: other plugins can add their own modes through sentry_season_mode (Studio Sentry Pro: 'prereg').
     */
    public static function get_season_mode() {
        $override = (string) self::get( 'season_override', 'auto' );
        if ( $override === 'registration' || $override === 'closed' ) {
            $mode = $override;
        } else {
            $mode = self::in_window( self::get_window( 'registration' ) ) ? 'registration' : 'closed';
        }
        return (string) apply_filters( 'sentry_season_mode', $mode, $override );
    }

    /**
     * The season families are registering for, e.g. "2026-27" (used in emails and screens).
     *
     * 1.15.0: the studio's own Season Name wins. Otherwise it is worked out from the month the
     * season starts (Settings, default September) and the date registration opens (or another date a plugin
     * gives through sentry_season_reference_date, or today): a date in the six months before the start (March to August for a September start) belongs to the coming season, any other date
     * to the season it falls in. The old version changed to next year's season on 1 January, so mid-season
     * registrations in January were labelled with the wrong year. A studio whose season starts in January
     * gets a plain year ("2027").
     */
    public static function get_season_label() {
        $name = trim( (string) self::get( 'season_name', '' ) );
        if ( $name !== '' ) return $name;

        $ref = self::valid_date( (string) self::get( 'registration_open_date', '' ) )
            ?: self::valid_date( (string) apply_filters( 'sentry_season_reference_date', '' ) )
            ?: current_time( 'Y-m-d' );
        return self::season_label_for( $ref, (int) self::get( 'season_start_month', 9 ) );
    }

    /** The season label for a Y-m-d date when seasons start in $start_month (1–12). */
    public static function season_label_for( $ymd, $start_month = 9 ) {
        $start_month = ( $start_month >= 1 && $start_month <= 12 ) ? (int) $start_month : 9;
        $year  = (int) substr( $ymd, 0, 4 );
        $month = (int) substr( $ymd, 5, 2 );

        // Months from this date to the next season start (0 = the start month itself)
        $until = ( $start_month - $month + 12 ) % 12;
        $first = ( $month >= $start_month ) ? $year : $year - 1;   // season this date falls in
        if ( $until >= 1 && $until <= 6 ) $first++;                // registering for the coming season

        if ( $start_month === 1 ) return (string) $first;
        return $first . '-' . substr( (string) ( $first + 1 ), 2 );
    }

    /**
     * The registration page: the published page with the [sentry_register] form, or
     * the studio website's /registration/ when there isn't one.
     */
    public static function registration_url() {
        global $wpdb;
        $id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY menu_order, ID LIMIT 1",
            $wpdb->posts, '%' . $wpdb->esc_like( '[sentry_register' ) . '%'
        ) );
        if ( $id ) return get_permalink( $id );
        return trailingslashit( self::get_or( 'studio_website', home_url() ) ) . 'registration/';
    }

    /**
     * The page that lists every class: a published page holding [sentry_classes] other than the homepage
     * (whose preview has a limit), or /classes/.
     */
    public static function classes_url() {
        global $wpdb;
        $front = (int) get_option( 'page_on_front' );
        $id = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND ID <> %d AND post_content LIKE %s ORDER BY menu_order, ID LIMIT 1",
            $wpdb->posts, $front, '%' . $wpdb->esc_like( '[sentry_classes' ) . '%'
        ) );
        return $id ? get_permalink( $id ) : home_url( '/classes/' );
    }

    /** Human date, e.g. "June 1, 2027". */
    public static function format_date( $ymd ) {
        return $ymd ? date_i18n( 'F j, Y', strtotime( $ymd . ' 12:00:00' ) ) : '';
    }

    /**
     * Settings safe for exposing to the front-end (no secrets).
     */
    public static function get_public_settings() {
        $reg  = self::get_window( 'registration' );
        $mode = self::get_season_mode();

        return apply_filters( 'sentry_public_config', [
            'season_mode'         => $mode,
            'register_button'     => $mode === 'registration' ? 'Register' : '',   // 2.4.1: the class lists' button
            'season_label'        => self::get_season_label(),
            'max_classes_per_reg' => (int) self::get( 'max_classes_per_reg', 5 ),
            'default_capacity'    => (int) self::get( 'default_capacity', 14 ),
            'studio_name'         => self::get( 'studio_name' ),
            'studio_phone'        => self::get( 'studio_phone' ),
            'studio_email'        => self::public_email(),
            'studio_website'      => self::get_or( 'studio_website', home_url() ),
            'waiver_title'        => self::waiver_title(),
            'waiver_text'         => self::waiver_text(),
            // 1.20.0: the studio type's words ("Previous Dance Training", "Type of dance"...)
            'labels'              => class_exists( 'Sentry_Studio_Type' ) ? Sentry_Studio_Type::labels() : [],
            // 2.1.0: the form's questions (Sentry_Fields): who can register, labels, required, steps
            'form'                => class_exists( 'Sentry_Fields' ) ? Sentry_Fields::public_schema() : null,
            // Full dates (Y-m-d) and display strings
            'registration_open_date'  => $reg['open'],
            'registration_close_date' => $reg['close'],
            'registration_opens'  => self::format_date( $reg['open'] ),
            'registration_closes' => self::format_date( $reg['close'] ),
            'registration_url'    => self::registration_url(),
            // 1.14.0: forms families tick at the end of registration (Studio Documents)
            'documents'           => class_exists( 'Sentry_Documents' ) ? array_map( function ( $d ) { unset( $d['text'] ); return $d; }, Sentry_Documents::for_registration() ) : [],
        ] );
    }
}
