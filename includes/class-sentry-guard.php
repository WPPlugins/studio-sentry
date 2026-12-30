<?php
/**
 * Protection for the public forms (Studio Sentry 1.15.0): the visitor's address and
 * per-address limits on how often the registration, pre-registration and contact
 * endpoints can be used.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Guard {

    /**
     * The visitor's IP address. REMOTE_ADDR only, because headers such as X-Forwarded-For
     * are sent by the visitor and can be anything. A site behind a proxy that sets them
     * (Cloudflare, a load balancer) can trust them with define( 'SENTRY_TRUST_PROXY_HEADERS', true )
     * in wp-config.php or the sentry_trust_proxy_headers filter.
     */
    public static function client_ip() {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

        $trust = defined( 'SENTRY_TRUST_PROXY_HEADERS' ) && SENTRY_TRUST_PROXY_HEADERS;
        if ( apply_filters( 'sentry_trust_proxy_headers', $trust ) ) {
            foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ] as $key ) {
                if ( empty( $_SERVER[ $key ] ) ) continue;
                $first = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) )[0] );
                if ( filter_var( $first, FILTER_VALIDATE_IP ) ) {
                    $ip = $first;
                    break;
                }
            }
        }

        if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) $ip = '0.0.0.0';
        return (string) apply_filters( 'sentry_client_ip', $ip );
    }

    /** Studio staff signed in to WordPress are never limited (front desk entering families). */
    public static function is_staff() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Count one use of $bucket from this address. Returns true, or a 429 WP_Error once
     * $max uses have been made in the last $seconds. The sentry_rate_limit filter changes
     * $max per bucket (0 switches the limit off).
     */
    public static function limit( $bucket, $max, $seconds, $message ) {
        if ( self::is_staff() ) return true;

        $max = (int) apply_filters( 'sentry_rate_limit', $max, $bucket );
        if ( $max <= 0 ) return true;

        $key  = 'sentry_rl_' . $bucket . '_' . md5( self::client_ip() );
        $now  = time();
        $hits = get_transient( $key );
        $hits = is_array( $hits ) ? $hits : [];
        $hits = array_values( array_filter( $hits, function ( $t ) use ( $now, $seconds ) {
            return (int) $t > $now - $seconds;
        } ) );

        if ( count( $hits ) >= $max ) {
            return new WP_Error( 'too_many', $message, [ 'status' => 429 ] );
        }

        $hits[] = $now;
        set_transient( $key, $hits, $seconds );
        return true;
    }

    /**
     * A real calendar date in Y-m-d, or null. Used for birth dates sent by the public forms.
     */
    public static function date_or_null( $value ) {
        $value = trim( (string) $value );
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) return null;
        return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $value : null;
    }

    /* ─── Submitted fields (2.5.2) ──────────────────────────────────────────────────────────────── */

    /** The types a field that holds one value can have (see clean()). */
    const TYPES = [ 'text', 'textarea', 'html', 'email', 'url', 'int', 'id', 'bool', 'key', 'date', 'secret' ];

    /** The most entries kept of a list or a map that does not say how many it can have. */
    const MAX_ITEMS = 1000;

    /** Declared fields the last posted() or clean() could not read: their paths, such as "session_ids.0". */
    private static $bad = [];

    /**
     * The fields of a form post, sanitized. Callers check the nonce and capability first.
     *
     * $fields says exactly what the form has: field name => type (see clean()). Only those names are looked up in
     * $_POST. What was posted is never listed or matched against a pattern, so a field that is not declared is never
     * read and a name chosen by the browser never becomes an array key. A field that was not posted, or that has the
     * wrong shape (an array where one value belongs), is left out. A box that is posted as "off" is left out too, like
     * one that is not ticked. Callers that save ask refused() first, so a form that arrives damaged changes nothing.
     *
     * @param array  $fields  Field name => type.
     * @param string $context The form, for add-ons' own fields on it (see fields()).
     * @return array Field name => sanitized, unslashed value.
     */
    public static function posted( array $fields, $context = '' ) {
        self::$bad = [];
        $out = [];
        foreach ( self::fields( $fields, $context ) as $name => $type ) {
            if ( ! isset( $_POST[ $name ] ) ) continue; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- each caller has checked its nonce
            $value = self::value( wp_unslash( $_POST[ $name ] ), $type, $name ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by the caller; value() sanitizes by the field's declared type
            if ( $value !== null && ! ( $type === 'bool' && ! $value ) ) $out[ $name ] = $value;
        }
        return $out;
    }

    /**
     * A form's fields plus the ones add-ons put on it. An add-on declares its own with the sentry_form_fields filter:
     * exact names and types, no patterns. It cannot change the type of a field that is already declared. The payments
     * service's messages are read the same way (2.5.3): 'payment_event' and 'pay_enrolled'.
     */
    public static function fields( array $fields, $context ) {
        if ( (string) $context === '' ) return $fields;
        foreach ( (array) apply_filters( 'sentry_form_fields', [], (string) $context ) as $name => $type ) {
            if ( is_string( $name ) && preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $name ) && ! isset( $fields[ $name ] ) ) $fields[ $name ] = $type;
        }
        return $fields;
    }

    /** Declared fields the last posted() or clean() could not read. */
    public static function bad() {
        return self::$bad;
    }

    /**
     * Why a form that was just read must not be saved, or ''. A value that is not what its field holds, or a field in
     * $required that is not there, means the form arrived damaged: saving it would empty or change things nobody asked for.
     *
     * @param array    $in       What posted() or clean() returned.
     * @param string[] $required Fields the form always sends (a tick box is only sent when ticked, so it is never one).
     */
    public static function refused( array $in, array $required = [] ) {
        $bad = self::$bad;
        foreach ( $required as $name ) if ( ! array_key_exists( $name, $in ) ) $bad[] = $name;
        if ( ! $bad ) return '';
        return sprintf(
            /* translators: %s: names of form fields */
            __( 'Nothing was saved, because part of the form could not be read (%s). Please reload the page and try again.', 'studio-sentry' ),
            implode( ', ', array_slice( array_unique( $bad ), 0, 5 ) )
        );
    }

    /** The same for a request from the website: a WP_Error (status 400), or null when every field was read. */
    public static function request_error() {
        return self::$bad ? new WP_Error( 'bad_fields', __( 'Something in the form could not be read. Please reload the page and try again.', 'studio-sentry' ), [ 'status' => 400, 'fields' => self::$bad ] ) : null;
    }

    /**
     * One submitted value, sanitized for its declared type. null means "not this type": it is left out, and bad() names it.
     *
     * One value: text, textarea, html (what a post may contain), email, url, int (whole number), id (0 or more), bool,
     * key (a-z 0-9 _ -), date (Y-m-d) or secret. Nothing is guessed: "12abc" is not a number and "maybe" is not a yes.
     * One of a few: [ 'one_of' => [ 'auto', 'closed' ] ], kept exactly as it is written there.
     * More than one:
     *   [ 'list' => type ]                          the values only; the submitted keys are dropped
     *   [ 'map' => type, 'keys' => 'int' | 'key' ]  each key must be a whole number, or a key in a-z 0-9 _ -
     *   [ 'fields' => [ name => type ] ]            these names only
     * with an optional 'max' for how many entries are kept. These can hold each other, so keys are checked at every level.
     *
     * @param mixed        $value Unslashed.
     * @param string|array $type
     * @return mixed|null
     */
    public static function clean( $value, $type ) {
        self::$bad = [];
        return self::value( $value, $type, '' );
    }

    private static function value( $value, $type, $path ) {
        if ( isset( $type['one_of'] ) && is_array( $type ) ) $out = is_scalar( $value ) && in_array( (string) $value, array_map( 'strval', (array) $type['one_of'] ), true ) ? (string) $value : null;
        elseif ( is_array( $type ) ) $out = is_array( $value ) ? self::items( $value, $type, $path ) : null;
        else $out = is_scalar( $value ) ? self::scalar( $value, $type ) : null;
        if ( $out === null && $value !== null ) self::$bad[] = sanitize_text_field( $path );
        return $out;
    }

    private static function scalar( $value, $type ) {
        $text = (string) $value;
        // Text that is not valid UTF-8 would be sanitized to nothing.
        if ( $text !== '' && wp_check_invalid_utf8( $text ) === '' ) return null;
        switch ( $type ) {
            case 'text':     return sanitize_text_field( $text );
            case 'textarea': return sanitize_textarea_field( $text );
            case 'html':     return wp_kses_post( $text );
            case 'key':      return sanitize_key( $text ) === $text ? $text : null;
            case 'int':
            case 'id':
                $text = trim( $text );   // an empty box stays empty: it often means "the default"
                return $text === '' ? '' : ( preg_match( $type === 'id' ? '/^\d{1,18}$/D' : '/^-?\d{1,18}$/D', $text ) ? (int) $text : null );
            case 'bool':
                // What the forms send: true/false from a script, "on" or "1" from a ticked box, "" or "0" for one that is not.
                if ( $value === true || in_array( $text, [ '1', 'on', 'true' ], true ) ) return 1;
                return in_array( $text, [ '', '0', 'off', 'false' ], true ) ? 0 : null;
            case 'date':
                $text = trim( $text );
                return $text === '' ? '' : self::date_or_null( $text );
            case 'secret':   return (string) preg_replace( '/[^A-Za-z0-9_.\-]/', '', $text );
            case 'email':
                // An address that is not valid stays (as plain text), so the form can say what is wrong with it.
                $email = sanitize_email( $text );
                if ( $email === trim( $text ) ) return $email;
                $text = sanitize_text_field( $text );
                return $text === '' ? null : $text;   // only markup: not a blank box
            case 'url':
                $text = trim( $text );
                if ( $text === '' || strpos( $text, '__' ) === 0 ) return '';   // "__custom": nothing chosen in a list of pages
                $url = esc_url_raw( $text );
                return $url === '' ? null : $url;   // javascript: and the like are not addresses, and do not empty a saved one
        }
        return null;
    }

    private static function items( array $value, array $type, $path ) {
        $at  = $path === '' ? '' : $path . '.';
        $out = [];
        if ( isset( $type['fields'] ) ) {
            foreach ( (array) $type['fields'] as $name => $t ) {
                $v = isset( $value[ $name ] ) ? self::value( $value[ $name ], $t, $at . $name ) : null;
                if ( $v !== null ) $out[ $name ] = $v;
            }
            return $out;
        }
        $map = isset( $type['map'] );
        $of  = $map ? $type['map'] : ( $type['list'] ?? null );
        $max = (int) ( $type['max'] ?? self::MAX_ITEMS );
        $key = ( $type['keys'] ?? '' ) === 'int' ? '/^\d{1,18}$/D' : '/^[a-z0-9_-]{1,64}$/D';
        foreach ( $value as $k => $v ) {
            if ( count( $out ) >= $max || ( $map && ! preg_match( $key, (string) $k ) ) ) {
                self::$bad[] = $path;   // too many, or a key that is not one: not cut short in silence
                break;
            }
            $v = self::value( $v, $of, $at . ( $map ? $k : count( $out ) ) );
            if ( $v === null ) continue;
            if ( $map ) $out[ $k ] = $v;
            else $out[] = $v;
        }
        return $out;
    }
}
