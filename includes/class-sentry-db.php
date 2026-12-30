<?php
/**
 * The names of Studio Sentry's database tables (2.5.0).
 *
 * Every table is named {prefix}sentry_<name>. Until 2.4.x the names had no "sentry_" ({prefix}classes), which
 * another plugin could also use; a site that has those tables keeps working with them until rename() has moved
 * them, in one RENAME TABLE statement (all of them or none).
 *
 * Code uses $wpdb->sentry_classes, $wpdb->sentry_sessions and so on. They hold the name in use now, for the
 * current site of a network, so nothing else needs to know whether a site has been moved. The tables decide
 * which name that is; the option only saves looking once it is settled, so a request that stops half way
 * leaves nothing to repair.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_DB {

    /** [ name => 1 ]: the tables known to use their sentry_ name. */
    const OPTION = 'sentry_db_names';

    /** [ 'at', 'why', 'tables' ]: the last move that could not be made. */
    const ERROR = 'sentry_db_names_error';

    /** Each table and its first columns, which tell this plugin's table from another plugin's of the same name. */
    const TABLES = [
        'classes'             => 'id,title,description,age_min',
        'sessions'            => 'id,class_id,day_of_week,start_time',
        'students'            => 'id,first_name,last_name,birth_date',
        'contacts'            => 'id,student_id,email,street_address',
        'registrations'       => 'id,student_id,contact_id,session_id',
        'email_log'           => 'id,recipient_email,email_type,subject',
        'settings'            => 'id,setting_key,setting_value,updated_at',
        'merge_log'           => 'id,surviving_dancer_id,archived_dancer_id,archived_dancer_data',
        'contact_submissions' => 'id,name,email,phone',
        'instructors'         => 'id,name,role,experience',
        'student_answers'     => 'id,student_id,registration_id,contact_id',
        'payments'            => 'id,reference,mode,registration_ids',
        'payment_events'      => 'event_id,type,received_at',
        'document_agreements' => 'id,doc_id,doc_title,doc_text',
    ];

    /** name => [ first columns, option that shows an add-on made it before ('' = Studio Sentry itself) ] */
    private static $known = [];

    /** Runs as the plugin file loads, before anything reads a table (activation included). */
    public static function init() {
        self::add( self::TABLES );
        add_action( 'switch_blog', [ __CLASS__, 'point' ], 1, 0 );
        add_action( 'admin_notices', [ __CLASS__, 'notice' ] );
    }

    /**
     * Adds tables: [ name => first columns ]. An add-on calls this before it uses or creates its own.
     *
     * @param string[] $tables    Names without a prefix, and their first columns.
     * @param string   $installed Option the add-on saves once it has made these tables.
     */
    public static function add( array $tables, $installed = '' ) {
        foreach ( $tables as $name => $first ) self::$known[ $name ] = [ $first, $installed ];
        self::point( array_keys( $tables ) );
    }

    /** Sets $wpdb->sentry_<name> for the current site. */
    public static function point( $names = null ) {
        global $wpdb;
        $settled = [];
        foreach ( is_array( $names ) ? $names : array_keys( self::$known ) as $name ) {
            $wpdb->{ 'sentry_' . $name } = self::name( $name, $settled );
        }
        if ( $settled ) self::settle( $settled );
    }

    /**
     * The full name of a table on the current site, for a name that is not known until it runs.
     *
     * @param string[] $settled Filled with the name when it is certain from now on.
     */
    public static function name( $name, &$settled = [] ) {
        global $wpdb;
        $new  = $wpdb->prefix . 'sentry_' . $name;
        $old  = $wpdb->prefix . $name;
        $done = get_option( self::OPTION );
        if ( ! empty( $done[ $name ] ) ) return $new;
        if ( get_option( 'sentry_db_version' ) === false ) return $new;   // a new site: the old names were never used

        if ( ! self::known( $name ) ) {   // an add-on's table while the add-on is off (Settings › Export)
            return self::exists( $new ) || ! self::exists( $old ) || get_option( 'sentry_pro_tables_db' ) === false ? $new : $old;
        }
        if ( self::uses_old( $name ) ) return $old;
        $settled[] = $name;
        return $new;
    }

    /** [ first columns, option ] of a table, or null. The plugin's own are known before init() too (the Platform's import). */
    private static function known( $name ) {
        return self::$known[ $name ] ?? ( isset( self::TABLES[ $name ] ) ? [ self::TABLES[ $name ], '' ] : null );
    }

    /** Is this site's data still in the table with the old name? */
    private static function uses_old( $name ) {
        global $wpdb;
        $old = $wpdb->prefix . $name;
        $new = $wpdb->prefix . 'sentry_' . $name;
        if ( ! self::exists( $old ) ) return false;
        if ( ! self::is_ours( $name ) ) {
            // Another plugin's table. It is only in use here when this plugin (or the add-on) ran before 2.5.0.
            $by = self::known( $name )[1];
            return ! self::exists( $new ) && ( $by === '' || get_option( $by ) !== false );
        }
        return ! self::exists( $new ) || ( ! self::has_rows( $new ) && self::has_rows( $old ) );
    }

    /** Does the table with the old name start with this plugin's columns? */
    private static function is_ours( $name ) {
        global $wpdb;
        $first = explode( ',', self::known( $name )[0] );
        $cols  = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $wpdb->prefix . $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the schema, nothing to cache
        return array_slice( $cols, 0, count( $first ) ) === $first;
    }

    public static function exists( $table ) {
        global $wpdb;
        return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the schema, nothing to cache
    }

    private static function has_rows( $table ) {
        global $wpdb;
        return $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', $table ) ) !== null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the schema, nothing to cache
    }

    /** Remembers that these tables use their sentry_ name. */
    public static function settle( array $names ) {
        $done = array_filter( (array) get_option( self::OPTION, [] ) );
        update_option( self::OPTION, $done + array_fill_keys( $names, 1 ) );
    }

    /**
     * Moves this site's tables to their sentry_ names. Does nothing when there is nothing to move. Runs in the
     * dashboard, cron and WP-CLI, never on a visitor's request.
     *
     * @return bool false when a table still has its old name.
     */
    public static function rename() {
        global $wpdb;
        $old = [];
        foreach ( array_keys( self::$known ) as $name ) {
            if ( $wpdb->{ 'sentry_' . $name } === $wpdb->prefix . $name ) $old[] = $name;
        }
        if ( ! $old ) return true;
        if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) return false;
        if ( wp_doing_ajax() || get_transient( 'sentry_db_names_wait' ) ) return false;

        // Older versions of Studio Sentry Pro and the Platform have the old names written in their queries. One that is
        // installed but switched off counts too: it may be switched on again.
        if ( self::older( 'SENTRY_PRO_VERSION', 'studio-sentry-pro', '2.10.0' ) || self::older( 'SENTRY_PLATFORM_VERSION', 'studio-sentry-platform', '0.29.0' ) ) {
            return false;
        }

        // One request at a time. The database lets go of the lock when a request ends, however it ends.
        $lock = 'sentry_names_' . md5( DB_NAME . $wpdb->prefix );
        if ( $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) === '0' ) return false; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock

        $move = [];   // [ from, to ]
        $stop = [];
        foreach ( $old as $name ) {
            if ( ! self::uses_old( $name ) ) continue;   // another request has just moved it
            if ( ! self::is_ours( $name ) ) { $stop[] = $wpdb->prefix . $name; continue; }
            $to = $wpdb->prefix . 'sentry_' . $name;
            if ( self::exists( $to ) ) {   // an empty table in the way is set aside, not deleted
                $move[] = [ $to, $to . '_empty_' . gmdate( 'YmdHis' ) ];
            }
            $move[] = [ $wpdb->prefix . $name, $to ];
        }
        $ok = true;
        if ( $move ) {
            $names = array_merge( ...$move );
            $ok = $wpdb->query( $wpdb->prepare( 'RENAME TABLE ' . implode( ', ', array_fill( 0, count( $move ), '%i TO %i' ) ), $names ) ) !== false; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- a schema change, nothing to cache; one '%i TO %i' and two names for each table
        }
        $why = $ok ? '' : (string) $wpdb->last_error;
        if ( $ok ) self::settle( array_diff( $old, array_map( function ( $t ) { global $wpdb; return substr( $t, strlen( $wpdb->prefix ) ); }, $stop ) ) );
        self::point();
        $wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a lock

        if ( $ok && ! $stop ) {
            delete_option( self::ERROR );
            return true;
        }
        update_option( self::ERROR, [ 'at' => time(), 'why' => $why, 'tables' => $stop ], false );
        set_transient( 'sentry_db_names_wait', 1, 5 * MINUTE_IN_SECONDS );
        return false;
    }

    /** True when that plugin is running, or only installed, in a version before $needs. */
    private static function older( $constant, $folder, $needs ) {
        if ( defined( $constant ) ) return version_compare( (string) constant( $constant ), $needs, '<' );
        $file = WP_PLUGIN_DIR . '/' . $folder . '/' . $folder . '.php';
        if ( ! is_readable( $file ) ) return false;
        $v = get_file_data( $file, [ 'v' => 'Version' ] )['v'];
        return $v !== '' && version_compare( $v, $needs, '<' );
    }

    /** The move could not be made: say so, and that nothing is lost. Goes away once it has been made. */
    public static function notice() {
        if ( ! current_user_can( 'activate_plugins' ) ) return;
        $e = get_option( self::ERROR );
        if ( ! is_array( $e ) ) return;
        echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Studio Sentry could not finish updating its database tables.', 'studio-sentry' ) . '</strong> '
           . esc_html__( 'Your information is safe and the site keeps working. Studio Sentry tries again every few minutes.', 'studio-sentry' ) . '</p>';
        if ( ! empty( $e['tables'] ) ) {
            /* translators: %s: names of database tables */
            echo '<p>' . esc_html( sprintf( __( 'Another plugin may be using these tables too: %s. Contact Studio Sentry support before you change them.', 'studio-sentry' ), implode( ', ', (array) $e['tables'] ) ) ) . '</p>';
        }
        if ( ! empty( $e['why'] ) ) {
            /* translators: %s: error message from the database */
            echo '<p>' . esc_html( sprintf( __( 'The database said: %s. If this stays, ask your host to let the site rename its tables.', 'studio-sentry' ), (string) $e['why'] ) ) . '</p>';
        }
        echo '</div>';
    }
}
