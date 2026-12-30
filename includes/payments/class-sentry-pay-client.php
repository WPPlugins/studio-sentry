<?php
/**
 * Studio Sentry Pay client (1.21.0): this site's link to DCT's central payments service.
 *
 * "Payments through Studio Sentry" never puts a Stripe secret key on the studio's site. The site
 * talks to the central service (Stripe Connect platform), which holds the keys. Every request is
 * signed with a per-site secret the service issues at enrolment:
 *   X-SSPay-Site, X-SSPay-Timestamp, X-SSPay-Signature = hex HMAC-SHA256(secret, timestamp . "." . body)
 * The same scheme signs the payment events the service forwards back to this site.
 *
 * The service address is SENTRY_PAY_API (wp-config.php) or the default below.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Pay_Client {

    const OPTION    = 'sentry_pay_site';     // { site_id, secret (encrypted), livemode, enrolled_at }
    const DEFAULT_API = 'https://pay.studiosentry.com';
    const TOLERANCE = 300;
    // The studio enrols by accepting the Studio Sentry Pay terms. This version must match the
    // service's free.terms_version; when the terms change, so does this.
    const TERMS_VERSION = '2026-11-19';
    const TERMS_URL     = 'https://studiosentry.com/terms.html#pay';
    const TERMS_OPTION  = 'sentry_pay_terms';   // { version, accepted_at, user_id }
    const VERIFY_KEY    = 'sentry_pay_verify';  // transient: sha256 of the one-time site check token

    public static function api_base() {
        $base = defined( 'SENTRY_PAY_API' ) ? SENTRY_PAY_API : self::DEFAULT_API;
        return rtrim( (string) apply_filters( 'sentry_pay_api', $base ), '/' );
    }

    /* ─── This site's identity at the service ───────────────────────── */

    public static function site() {
        $s = get_option( self::OPTION, [] );
        return is_array( $s ) ? $s : [];
    }

    public static function is_enrolled() {
        $s = self::site();
        return ! empty( $s['site_id'] ) && self::secret() !== '';
    }

    public static function site_id() {
        return (string) ( self::site()['site_id'] ?? '' );
    }

    public static function secret() {
        $enc = (string) ( self::site()['secret'] ?? '' );
        return $enc === '' ? '' : (string) self::decrypt( $enc );
    }

    public static function forget() {
        delete_option( self::OPTION );
    }

    /**
     * True when the studio has accepted the Studio Sentry Pay terms, or when an add-on that has its own
     * agreement with the service says that agreement covers them (sentry_pay_terms_covered).
     */
    public static function terms_covered() {
        return self::terms_accepted() || (bool) apply_filters( 'sentry_pay_terms_covered', false );
    }

    /** Studio Sentry's fee on each payment, in hundredths of a percent (the service's plan; an add-on on another plan filters it). */
    public static function fee_bps() {
        return (int) apply_filters( 'sentry_pay_fee_bps', 100 );
    }

    public static function fee_label() {
        return (string) apply_filters( 'sentry_pay_fee_label', '1%' );
    }

    /** The fee in full, as the Payments settings show it. */
    public static function fee_text() {
        return (string) apply_filters( 'sentry_pay_fee_text', '1% of every payment, card or bank' );
    }

    public static function terms_accepted() {
        $t = get_option( self::TERMS_OPTION, [] );
        return is_array( $t ) && ( $t['version'] ?? '' ) === self::TERMS_VERSION;
    }

    public static function accept_terms() {
        update_option( self::TERMS_OPTION, [ 'version' => self::TERMS_VERSION, 'accepted_at' => time(), 'user_id' => get_current_user_id() ], false );
    }

    /**
     * GET /wp-json/sentry/v1/pay-verify?check=<sha256 hex>: the service asks whether this site made the token
     * sent in its enrol request. Answers yes or no only; the token itself is never shown.
     */
    public static function verify_route( WP_REST_Request $req ) {
        $want = (string) get_transient( self::VERIFY_KEY );
        $check = strtolower( (string) $req->get_param( 'check' ) );
        $ok = $want !== '' && preg_match( '/^[0-9a-f]{64}$/', $check ) && hash_equals( $want, $check );
        return new WP_REST_Response( [ 'ok' => (bool) $ok ], 200 );
    }

    /**
     * Registers this site with the service (or re-registers it, which issues a new secret).
     * @return true|WP_Error
     */
    public static function enrol() {
        if ( ! self::terms_covered() ) {
            return new WP_Error( 'sspay_terms_not_accepted', 'Accept the Studio Sentry Pay terms first (Settings > Payments).' );
        }
        // A one-time token the service confirms with this site (pay-verify), so only this site can enrol itself.
        $token = wp_generate_password( 48, false, false );
        set_transient( self::VERIFY_KEY, hash( 'sha256', $token ), 5 * MINUTE_IN_SECONDS );
        $body = [
            'site_url'     => home_url( '/' ),
            'studio_name'  => Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) ),
            'admin_email'  => get_option( 'admin_email' ),
            'verify_token' => $token,
        ];
        if ( self::terms_accepted() ) {
            $body['accept_terms'] = self::TERMS_VERSION;
        }
        // An add-on with its own agreement with the service adds its fields here.
        $body = (array) apply_filters( 'sentry_pay_enrol_body', $body );
        $r = self::request( 'POST', '/v1/sites/enrol', $body, false );
        delete_transient( self::VERIFY_KEY );
        if ( is_wp_error( $r ) ) return $r;
        // 2.5.3: the reply's fields, checked. The secret is kept apart: it is only encrypted and saved, exactly as sent. "alias" and
        // "alias_error" are for Studio Sentry Platform; another add-on declares its own with sentry_form_fields ('pay_enrolled').
        $secret = $r['secret'] ?? '';
        if ( Sentry_Guard::clean( $secret, 'secret' ) !== $secret ) $secret = '';   // not letters and digits
        $r = (array) Sentry_Guard::clean( $r, [ 'fields' => Sentry_Guard::fields( [
            'site_id' => 'text', 'livemode' => 'bool', 'plan' => 'text', 'fee_bps' => 'int', 'alias' => 'text', 'alias_error' => 'text',
        ], 'pay_enrolled' ) ] );
        if ( empty( $r['site_id'] ) || $secret === '' ) {
            return new WP_Error( 'sspay_bad_reply', 'The payments service did not return a site id.' );
        }
        update_option( self::OPTION, [
            'site_id'     => $r['site_id'],
            'secret'      => self::encrypt( $secret ),
            'livemode'    => ! empty( $r['livemode'] ),
            'enrolled_at' => time(),
        ], false );
        /** After the service registered this site; $r is its reply: the fields declared above, never the secret. */
        do_action( 'sentry_pay_enrolled', $r );
        return true;
    }

    /* ─── Calls ─────────────────────────────────────────────────────── */

    /** Signed call to the service. Enrols first when needed. @return array|WP_Error */
    public static function call( $path, array $body = [] ) {
        // An add-on can add fields of its own to a request (sentry_pay_request_body).
        $body = (array) apply_filters( 'sentry_pay_request_body', $body, $path );
        if ( ! self::is_enrolled() ) {
            $ok = self::enrol();
            if ( is_wp_error( $ok ) ) return $ok;
        }
        $r = self::request( 'POST', $path, $body, true );
        // The service no longer knows this site (for example after a reinstall there): enrol again once.
        if ( is_wp_error( $r ) && $r->get_error_code() === 'sspay_unknown_site' ) {
            $ok = self::enrol();
            if ( is_wp_error( $ok ) ) return $ok;
            $r = self::request( 'POST', $path, $body, true );
        }
        // An add-on can ask for one fresh enrolment and retry on an error code of its own.
        if ( is_wp_error( $r ) && in_array( $r->get_error_code(), (array) apply_filters( 'sentry_pay_reenrol_errors', [] ), true ) ) {
            $ok = self::enrol();
            if ( is_wp_error( $ok ) ) return $ok;
            $r = self::request( 'POST', $path, $body, true );
        }
        return $r;
    }

    private static function request( $method, $path, array $body, $signed ) {
        $raw = wp_json_encode( (object) $body );
        $headers = [ 'Content-Type' => 'application/json' ];
        if ( $signed ) {
            $headers += self::sign_headers( $raw );
        }
        $res = wp_remote_request( self::api_base() . $path, [
            'method'  => $method,
            'headers' => $headers,
            'body'    => $raw,
            'timeout' => 30,
        ] );
        if ( is_wp_error( $res ) ) {
            return new WP_Error( 'sspay_unreachable', 'Could not reach the Studio Sentry payments service: ' . $res->get_error_message() );
        }
        $code = (int) wp_remote_retrieve_response_code( $res );
        $data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
        if ( ! is_array( $data ) ) {
            return new WP_Error( 'sspay_bad_reply', 'The payments service sent an unexpected reply (HTTP ' . $code . ').' );
        }
        if ( $code >= 400 ) {
            $e   = (array) Sentry_Guard::clean( $data, [ 'fields' => [ 'error' => 'key', 'message' => 'text' ] ] );   // 2.5.3
            $err = ( $e['error'] ?? '' ) !== '' ? $e['error'] : 'error';
            return new WP_Error( 'sspay_' . $err, $e['message'] ?? $err, [ 'status' => $code ] );
        }
        return $data;
    }

    public static function sign_headers( $raw, $ts = null ) {
        $ts = $ts ?: time();
        return [
            'X-SSPay-Site'      => self::site_id(),
            'X-SSPay-Timestamp' => (string) $ts,
            'X-SSPay-Signature' => hash_hmac( 'sha256', $ts . '.' . $raw, self::secret() ),
        ];
    }

    /**
     * Checks a request the service sent to this site (forwarded payment events).
     * @return true|WP_Error
     */
    public static function verify( WP_REST_Request $req ) {
        $site = (string) $req->get_header( 'X-SSPay-Site' );
        $ts   = (string) $req->get_header( 'X-SSPay-Timestamp' );
        $sig  = strtolower( (string) $req->get_header( 'X-SSPay-Signature' ) );
        if ( ! self::is_enrolled() || $site === '' || ! hash_equals( self::site_id(), $site ) ) {
            return new WP_Error( 'sspay_unknown_site', 'Unknown site.', [ 'status' => 401 ] );
        }
        if ( ! ctype_digit( $ts ) || abs( time() - (int) $ts ) > self::TOLERANCE ) {
            return new WP_Error( 'sspay_stale', 'Stale request.', [ 'status' => 401 ] );
        }
        $expected = hash_hmac( 'sha256', $ts . '.' . $req->get_body(), self::secret() );
        if ( ! hash_equals( $expected, $sig ) ) {
            return new WP_Error( 'sspay_bad_signature', 'Bad signature.', [ 'status' => 401 ] );
        }
        return true;
    }

    /* ─── Secret at rest: AES-256-GCM with a key derived from this site's WordPress salts ── */

    private static function key() {
        return hash( 'sha256', wp_salt( 'auth' ) . '|sentry-pay', true );
    }

    public static function encrypt( $plain ) {
        $iv  = random_bytes( 12 );
        $tag = '';
        $ct  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
        return $ct === false ? '' : base64_encode( 'v1' . $iv . $tag . $ct );
    }

    public static function decrypt( $sealed ) {
        $raw = base64_decode( $sealed, true );
        if ( $raw === false || strlen( $raw ) < 30 || substr( $raw, 0, 2 ) !== 'v1' ) return '';
        $p = openssl_decrypt( substr( $raw, 30 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 2, 12 ), substr( $raw, 14, 16 ) );
        return $p === false ? '' : $p;
    }
}
