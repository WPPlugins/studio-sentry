<?php
/**
 * Settings › Export (Studio Sentry 2.4.3): the studio's Studio Sentry data in one file, to move the studio to
 * another site, for example to the Studio Sentry Platform (studiosentry.net), whose import reads this format.
 *
 * The file (gzip-compressed JSON) holds: the Studio Sentry tables (with Studio Sentry Pro's when present), the
 * Studio Sentry settings (wp_options sentry_*), a few WordPress settings (name, time zone, date format), and the
 * media library files those settings point to (logo, documents' PDFs, homepage videos). It leaves out what belongs
 * to this site only: the payments service's site secret, licence keys, mail passwords, version markers and caches.
 * It holds families' personal information, so it is only for the studio's administrators.
 *
 *   wp studio-sentry export [--file=<path>]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Export {

    const FORMAT  = 'studio-sentry-export';
    const VERSION = 1;

    /** Studio Sentry's tables and Studio Sentry Pro's (without the prefix). Missing ones are skipped. */
    const TABLES = [
        'settings', 'classes', 'sessions', 'students', 'contacts', 'student_answers', 'registrations', 'email_log',
        'merge_log', 'contact_submissions', 'document_agreements', 'instructors', 'payments', 'payment_events',
        'calendar_tokens', 'events', 'preregistrations', 'waitlist', 'import_log', 'styles', 'tuition_signups',
    ];

    /** Settings left out of the file: this site's own keys. */
    const SKIP_SETTINGS = [ 'turnstile_site_key', 'turnstile_secret_key' ];

    /** wp_options sentry_* that belong to this site only (prefixes). */
    const SKIP_OPTIONS = [
        'sentry_db_', 'sentry_pay_', 'sentry_platform_', 'sentry_portal_', 'sentry_staff_',
        'sentry_health', 'sentry_pro_health_',
        // Studio Sentry Pro's site-only settings (2.9.0 and older do not use the sentry_export_skip_options filter).
        'sentry_license_', 'sentry_direct_update', 'sentry_update_info', 'sentry_pro_bridge',
        'sentry_mail', 'sentry_away_ms', 'sentry_away_token', 'sentry_setup_', 'sentry_tuition_sync',
        'sentry_google_font_previews', 'sentry_pro_prompt_dismissed',
    ];

    /** Option names ending in _db are version markers (sentry_documents_db, sentry_pro_styles_db, ...). */
    public static function option_included( $name ) {
        if ( strpos( $name, 'sentry_' ) !== 0 || substr( $name, -3 ) === '_db' ) return false;
        // 2.4.10: add-ons name their own site-only options (Studio Sentry Pro: its licence and updates).
        foreach ( (array) apply_filters( 'sentry_export_skip_options', self::SKIP_OPTIONS ) as $p ) if ( strpos( $name, (string) $p ) === 0 ) return false;
        return true;
    }

    /** WordPress settings that go with the studio. */
    const WP_OPTIONS = [ 'blogname', 'blogdescription', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'start_of_week' ];

    /** Keys in settings that hold a media library id. */
    const MEDIA_KEY = '/(^|_)(id|logo|logo_id|image|image_id|video|video_id|poster|pdf|pdf_id|icon|attachment|attachment_id|file_id)$/i';

    /** Largest total size of media files in one export (bytes); bigger files are listed, not included. */
    const MEDIA_LIMIT = 64 * 1024 * 1024;

    public static function init() {
        add_filter( 'sentry_settings_tabs', [ __CLASS__, 'tab' ], 90 );
        add_action( 'sentry_settings_tab_export', [ __CLASS__, 'render' ] );
        add_action( 'admin_post_sentry_export', [ __CLASS__, 'download' ] );
    }

    public static function tab( $tabs ) {
        $tabs['export'] = 'Export';
        return $tabs;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $n = self::counts();
        ?>
        <div class="sentry-card" style="max-width:820px;"><h2>Export this studio</h2>
            <p>One file with this studio’s Studio Sentry information, to move the studio to another site, for example to the Studio Sentry Platform: classes and sessions, families and students, registrations, payments and tuition records, emails sent, documents, events and settings, with the logo and other files the settings use.</p>
            <p><strong>The file holds families’ personal information.</strong> Keep it private, send it only to the people moving the studio, and delete it when the move is done.</p>
            <p>Not in the file: website pages and posts (WordPress’s own Tools › Export does those), user accounts, the payments service’s connection for this site, licence keys, Turnstile keys and email passwords.</p>
            <p class="description"><?php echo esc_html( sprintf( '%d classes, %d students, %d registrations, %d payments.', $n['classes'], $n['students'], $n['registrations'], $n['payments'] ) ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="sentry_export"><?php wp_nonce_field( 'sentry_export' ); ?>
                <p><button class="button button-primary" type="submit">Download the export file</button></p></form>
        </div>
        <?php
    }

    private static function counts() {
        global $wpdb;
        $out = [];
        foreach ( [ 'classes', 'students', 'registrations', 'payments' ] as $t ) {
            $out[ $t ] = self::table_exists( $t ) ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Sentry_DB::name( $t ) ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        return $out;
    }

    private static function table_exists( $t ) {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Sentry_DB::name( $t ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
        check_admin_referer( 'sentry_export' );
        $gz = gzencode( wp_json_encode( self::build() ), 6 );
        $host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
        nocache_headers();
        header( 'Content-Type: application/gzip' );
        header( 'Content-Disposition: attachment; filename="studio-sentry-export-' . sanitize_file_name( $host ) . '-' . gmdate( 'Ymd-His' ) . '.json.gz"' );
        header( 'Content-Length: ' . strlen( $gz ) );
        echo $gz; // phpcs:ignore WordPress.Security.EscapeOutput -- a file download
        exit;
    }

    /** Writes the export to a file (WP-CLI). @return int bytes */
    public static function write( $path ) {
        $gz = gzencode( wp_json_encode( self::build() ), 6 );
        return (int) file_put_contents( $path, $gz ); // phpcs:ignore WordPress.WP.AlternativeFunctions
    }

    /** @return array the export */
    public static function build() {
        global $wpdb;
        $out = [
            'format'     => self::FORMAT,
            'version'    => self::VERSION,
            'created_at' => gmdate( 'c' ),
            'site_url'   => home_url( '/' ),
            'plugins'    => [ 'studio-sentry' => defined( 'SENTRY_VERSION' ) ? SENTRY_VERSION : '', 'studio-sentry-pro' => defined( 'SENTRY_PRO_VERSION' ) ? SENTRY_PRO_VERSION : '' ],
            'db_version' => (string) get_option( 'sentry_db_version', '' ),
            'pay'        => null,
            'tables'     => [],
            'options'    => [],
            'wp_options' => [],
            'media'      => [],
            'media_skipped' => [],
        ];
        if ( class_exists( 'Sentry_Pay_Client' ) && Sentry_Pay_Client::site_id() !== '' ) {
            $out['pay'] = [ 'site_id' => Sentry_Pay_Client::site_id(), 'livemode' => ! empty( Sentry_Pay_Client::site()['livemode'] ) ];
        }
        foreach ( self::TABLES as $t ) {
            if ( ! self::table_exists( $t ) ) continue;
            $full = Sentry_DB::name( $t );
            $cols = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $full ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $rows = [];
            for ( $off = 0; ; $off += 2000 ) {
                $chunk = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d, 2000', $full, $off ), ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                if ( ! $chunk ) break;
                foreach ( $chunk as $r ) $rows[] = $r;
                if ( count( $chunk ) < 2000 ) break;
            }
            // The table's structure, so an import can create a table the new site has not made yet (some are made
            // only when the dashboard is first opened).
            if ( $t === 'settings' ) {   // 2.5.0: keys that belong to this site only
                $k    = array_search( 'setting_key', $cols, true );
                $rows = array_values( array_filter( $rows, function ( $r ) use ( $k ) { return ! in_array( $r[ $k ], self::SKIP_SETTINGS, true ); } ) );
            }
            $create = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $full ), ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $out['tables'][ $t ] = [ 'columns' => $cols, 'create' => is_array( $create ) ? (string) ( $create[1] ?? '' ) : '', 'rows' => $rows ];
        }
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM %i WHERE option_name LIKE %s", $wpdb->options, $wpdb->esc_like( 'sentry_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach ( $names as $name ) {
            if ( self::option_included( $name ) ) $out['options'][ $name ] = get_option( $name );
        }
        foreach ( self::WP_OPTIONS as $name ) $out['wp_options'][ $name ] = get_option( $name );

        $ids = [];
        array_walk( $out['options'], function ( $v ) use ( &$ids ) { self::find_media( $v, '', $ids ); } );
        $total = 0;
        foreach ( array_keys( $ids ) as $id ) {
            $file = get_attached_file( $id );
            if ( ! $file || ! is_readable( $file ) ) continue;
            $size = (int) filesize( $file );
            if ( $total + $size > self::MEDIA_LIMIT ) { $out['media_skipped'][] = [ 'id' => $id, 'file' => basename( $file ), 'bytes' => $size ]; continue; }
            $total += $size;
            $out['media'][] = [
                'id'    => $id,
                'file'  => basename( $file ),
                'mime'  => (string) get_post_mime_type( $id ),
                'title' => get_the_title( $id ),
                'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
                'data'  => base64_encode( (string) file_get_contents( $file ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions,WordPress.WP.AlternativeFunctions
            ];
        }
        return $out;
    }

    /** Media library ids in a setting's value: numbers under keys like logo, image, video, pdf, *_id. */
    public static function find_media( $v, $key, array &$ids ) {
        if ( is_array( $v ) ) {
            foreach ( $v as $k => $x ) self::find_media( $x, (string) $k, $ids );
            return;
        }
        if ( $key !== '' && preg_match( self::MEDIA_KEY, $key ) && is_scalar( $v ) && ctype_digit( (string) $v ) && (int) $v > 0 && get_post_type( (int) $v ) === 'attachment' ) {
            $ids[ (int) $v ] = true;
        }
    }
}
