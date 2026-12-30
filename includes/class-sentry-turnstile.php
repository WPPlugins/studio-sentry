<?php
/**
 * Cloudflare Turnstile on the public forms (Studio Sentry 1.16.0): registration, pre-registration,
 * wait list, contact and online document signing.
 *
 * Off until both keys are entered in Settings › Studio › Spam Protection. While it is off the forms
 * work exactly as before (rate limits and honeypots only). Signed-in staff are never asked.
 *
 * The widget works on cached pages: the site key is public and the token is made in the visitor's
 * browser when the form is shown, so it does not go stale the way a nonce printed in the page does.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Turnstile {

    // Cloudflare Turnstile is an outside service the studio switches on with its own keys (documented in readme.txt,
    // External services). Cloudflare requires its script to load from its own server; it can't be bundled.
    const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Turnstile service endpoint, see above.
    const API_URL    = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=sentryTurnstileLoaded'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Turnstile's script must come from Cloudflare, see above.

    public static function site_key() {
        return trim( (string) Sentry_Settings::get( 'turnstile_site_key', '' ) );
    }

    private static function secret() {
        return trim( (string) Sentry_Settings::get( 'turnstile_secret_key', '' ) );
    }

    public static function has_secret() {
        return self::secret() !== '';
    }

    /** On only when both keys are set. */
    public static function enabled() {
        return self::site_key() !== '' && self::secret() !== '';
    }

    /**
     * Load the widget on this page. Called by each shortcode that shows a public form.
     * Does nothing while Turnstile is off, so those pages make no request to Cloudflare.
     */
    public static function enqueue() {
        if ( ! self::enabled() ) return;
        if ( wp_script_is( 'sentry-turnstile', 'enqueued' ) ) return;

        wp_enqueue_script( 'sentry-turnstile', SENTRY_URL . 'public/js/turnstile.js', [], SENTRY_ASSET_VER, true );
        wp_localize_script( 'sentry-turnstile', 'sentryTurnstile', [ 'siteKey' => self::site_key() ] );
        // Cloudflare's script must load after ours, which defines the onload callback it calls
        wp_enqueue_script( 'sentry-cf-turnstile', self::API_URL, [ 'sentry-turnstile' ], null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Cloudflare versions its own script; a ?ver would only defeat its caching.
    }

    /**
     * Check the token a form sent. Returns true, or a WP_Error (403) to send back to the visitor.
     * True when Turnstile is off or the visitor is signed-in staff.
     *
     * If Cloudflare cannot be reached the form is let through (and the problem logged), so an
     * outage does not stop families registering; the rate limits still apply. A site that would
     * rather refuse can return false from the sentry_turnstile_fail_open filter.
     */
    public static function check( $token ) {
        if ( ! self::enabled() || Sentry_Guard::is_staff() ) return true;

        $token = is_string( $token ) ? trim( $token ) : '';
        if ( $token === '' || strlen( $token ) > 2048 ) {
            return new WP_Error( 'captcha_missing', 'Please complete the security check above the button, then try again.', [ 'status' => 403 ] );
        }

        $res = wp_remote_post( self::VERIFY_URL, [
            'timeout' => 8,
            'body'    => [ 'secret' => self::secret(), 'response' => $token ],
        ] );

        if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
            if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) error_log( 'Studio Sentry: Turnstile check could not reach Cloudflare: ' . ( is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG_LOG on, for the site owner.
            if ( apply_filters( 'sentry_turnstile_fail_open', true ) ) return true;
            return new WP_Error( 'captcha_unavailable', 'The security check is not available right now. Please try again in a few minutes or contact the studio.', [ 'status' => 503 ] );
        }

        $body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
        if ( is_array( $body ) && ! empty( $body['success'] ) ) return true;

        $codes = is_array( $body ) && ! empty( $body['error-codes'] ) ? implode( ',', (array) $body['error-codes'] ) : 'unknown';
        if ( strpos( $codes, 'invalid-input-secret' ) !== false ) {
            // The studio's secret key is wrong: tell the log, and do not lock families out over it
            if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) error_log( 'Studio Sentry: the Turnstile secret key was refused by Cloudflare. Check Settings › Spam Protection.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG_LOG on, for the site owner.
            if ( apply_filters( 'sentry_turnstile_fail_open', true ) ) return true;
        }
        return new WP_Error( 'captcha_failed', 'The security check did not pass. Please try it again.', [ 'status' => 403 ] );
    }
}
