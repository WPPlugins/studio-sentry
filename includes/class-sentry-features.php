<?php
/**
 * Studio Sentry Pro, if it is installed (2.0.0; 2.4.1: only this check is left).
 *
 * The free plugin has no licence, no trial and nothing locked: every screen, route, email and
 * shortcode in it works for every site. Studio Sentry Pro is a separate plugin with its own code;
 * it adds its features through the free plugin's actions and filters.
 * The free plugin only asks whether Pro is active, to leave out its "Try Pro" notes.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Features {

    /** Is Studio Sentry Pro installed and active on this site? */
    public static function pro_active() {
        return (bool) apply_filters( 'sentry_pro_active', false );
    }
}
