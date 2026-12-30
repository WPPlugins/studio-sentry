<?php
/**
 * Studio type: the words, starter content and look for each kind of studio (Studio Sentry 1.20.0).
 *
 * Each type is a preset file in modules/setup/presets/ (dance, yoga, martial-arts, general). The
 * setup wizard (modules/setup/) builds a site from one; the rest of the plugin asks this class for
 * the studio's own words ("student", "Recital" / "Showcase" / "Belt Testing", "Dance Year" / "Training Year").
 *
 * The type is the studio_type setting. A site that has none (every install before 1.20.0 that never
 * ran a setup) gets the general words, which read correctly for any studio.
 *
 * Add a type: put a preset file in modules/setup/presets/, or use the sentry_studio_types filter
 * ( [ 'key' => '/path/to/preset.php' ] ).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Studio_Type {

    const FALLBACK = 'general';

    private static $presets = [];

    /** Words a site gets when its type has no word of its own. */
    const BASE_LABELS = [
        'student'       => 'student',
        'students'      => 'students',
        'Student'       => 'Student',
        'Students'      => 'Students',
        'year'          => 'Season',                 // dashboard "Season: 2026-27"
        'show'          => 'Showcase',               // the big event of the season (Recital page in the menu)
        'show_page'     => 'Showcase',               // title of the page made from the Recital editor
        'style'         => 'Style',                  // class list "Sort by: Style"
        'training'      => 'Previous Experience',    // registration form
        'see_you_again' => "We're looking forward to seeing you again next season!",
        'in_class'      => 'in class',               // "We can't wait to see Sam in class!"
    ];

    /** Preset files: key => path. */
    public static function files() {
        $files = [];
        foreach ( (array) glob( SENTRY_PATH . 'modules/setup/presets/*.php' ) as $f ) {
            $files[ basename( $f, '.php' ) ] = $f;
        }
        $files = (array) apply_filters( 'sentry_studio_types', $files );
        // Studio types first in a fixed order, the general one last
        $order = [ 'dance' => 1, 'yoga' => 2, 'martial-arts' => 3 ];
        uksort( $files, function ( $a, $b ) use ( $order ) {
            $oa = $a === self::FALLBACK ? 99 : ( $order[ $a ] ?? 50 );
            $ob = $b === self::FALLBACK ? 99 : ( $order[ $b ] ?? 50 );
            return $oa === $ob ? strcmp( $a, $b ) : $oa - $ob;
        } );
        return $files;
    }

    /** Types the wizard offers: key => label. */
    public static function choices() {
        $out = [];
        foreach ( array_keys( self::files() ) as $k ) {
            $p = self::preset( $k );
            if ( $p ) $out[ $k ] = $p['label'];
        }
        return $out;
    }

    /** Normalise a type key ("martial_arts", "Martial Arts" -> "martial-arts"). Unknown types become ''. */
    public static function clean( $type ) {
        $type = strtolower( trim( str_replace( [ '_', ' ' ], '-', (string) $type ) ) );
        return isset( self::files()[ $type ] ) ? $type : '';
    }

    /** The studio's type, or '' when none is set. */
    public static function current() {
        return class_exists( 'Sentry_Settings' ) ? self::clean( Sentry_Settings::get( 'studio_type', '' ) ) : '';
    }

    /** A preset as an array, or null. $type '' = the current type (or the general one). */
    public static function preset( $type = '' ) {
        $type = $type === '' ? ( self::current() ?: self::FALLBACK ) : self::clean( $type );
        if ( $type === '' ) return null;
        if ( ! array_key_exists( $type, self::$presets ) ) {
            $file = self::files()[ $type ] ?? '';
            $p = $file && is_readable( $file ) ? include $file : null;
            if ( is_array( $p ) ) {
                $p['key']    = $type;
                $p['labels'] = array_merge( self::BASE_LABELS, (array) ( $p['labels'] ?? [] ) );
            }
            self::$presets[ $type ] = is_array( $p ) ? $p : null;
        }
        return self::$presets[ $type ];
    }

    /** All the words for the current type. */
    public static function labels() {
        $p = self::preset();
        return $p ? $p['labels'] : self::BASE_LABELS;
    }

    /** One word for the current type, e.g. label( 'show' ) -> "Recital". */
    public static function label( $key, $default = '' ) {
        $l = self::labels();
        return isset( $l[ $key ] ) && $l[ $key ] !== '' ? $l[ $key ] : ( $default !== '' ? $default : ( self::BASE_LABELS[ $key ] ?? '' ) );
    }
}
