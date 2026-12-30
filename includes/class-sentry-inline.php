<?php
/**
 * Inline CSS and JavaScript through WordPress's script and style queue (2.4.1).
 *
 * A screen or shortcode that needs a few lines of its own CSS or JavaScript writes them between
 * Sentry_Inline::start() and Sentry_Inline::style( 'handle' ) or Sentry_Inline::script( 'handle' ).
 * They are added with wp_add_inline_style() / wp_add_inline_script() to a handle of their own, so
 * WordPress prints them: CSS in the page head when it has not been printed yet (otherwise with the
 * late styles in the footer), JavaScript in the footer. The same text added twice is printed once.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Inline {

    private static $seen = [];

    /** Start collecting the CSS or JavaScript that follows. */
    public static function start() {
        ob_start();
    }

    /** Strip a style or script wrapper tag, if the collected text has one. */
    private static function body( $text ) {
        $text = (string) $text;
        $text = preg_replace( '#^\s*<(style|script)\b[^>]*>#i', '', $text );
        $text = preg_replace( '#</(style|script)>\s*$#i', '', $text );
        return trim( $text );
    }

    private static function first_time( $handle, $text ) {
        $key = $handle . ':' . md5( $text );
        if ( isset( self::$seen[ $key ] ) || $text === '' ) return false;
        self::$seen[ $key ] = true;
        return true;
    }

    /** End collecting and add it as CSS ($css given instead: add that). */
    public static function style( $handle, $css = null ) {
        $css = self::body( $css === null ? ob_get_clean() : $css );
        if ( ! self::first_time( $handle, $css ) ) return;
        if ( ! wp_style_is( $handle, 'registered' ) ) wp_register_style( $handle, false, [], SENTRY_ASSET_VER );
        wp_enqueue_style( $handle );
        wp_add_inline_style( $handle, $css );
    }

    /** End collecting and add it as JavaScript, in the footer, after $deps ($js given instead: add that). */
    public static function script( $handle, $deps = [], $js = null ) {
        $js = self::body( $js === null ? ob_get_clean() : $js );
        if ( ! self::first_time( $handle, $js ) ) return;
        if ( ! wp_script_is( $handle, 'registered' ) ) wp_register_script( $handle, false, (array) $deps, SENTRY_ASSET_VER, true );
        wp_enqueue_script( $handle );
        wp_add_inline_script( $handle, $js );
    }
}
