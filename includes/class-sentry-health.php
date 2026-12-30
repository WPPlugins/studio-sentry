<?php
/**
 * Site Health meter (Studio Sentry dashboard), Studio Sentry 1.11.0.
 *
 * Checks the things that quietly break a studio's site: updates, the security certificate, email
 * delivery, a site hidden from Google, a schedule that has run out, missing studio details. Runs twice a
 * day by WP-Cron and on demand ("Check now"), keeps the last result, and emails the studio when a check
 * newly fails.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Health {

    const OPTION = 'sentry_health';
    const HOOK   = 'sentry_health_check';

    public static function init() {
        add_action( self::HOOK, [ __CLASS__, 'scheduled' ] );
        add_action( 'admin_post_sentry_health_run', [ __CLASS__, 'handle_run' ] );
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + 300, 'twicedaily', self::HOOK );
        }
    }

    public static function last() {
        $h = get_option( self::OPTION );
        return is_array( $h ) ? $h : null;
    }

    public static function scheduled() {
        $before = self::last();
        $now    = self::run( 'auto' );
        self::alert( $before, $now );
    }

    public static function handle_run() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to do this.' );
        check_admin_referer( 'sentry_health_run' );
        self::run( 'manual' );
        wp_safe_redirect( admin_url( 'admin.php?page=sentry-scheduler&health=1#sentry-health' ) );
        exit;
    }

    /**
     * Run every check and save the result.
     *
     * @return array [ time, trigger, score, checks => [ [ id, label, status good|warn|bad, message, fix_url, weight ], ... ] ]
     */
    public static function run( $trigger = 'manual' ) {
        $checks = [];
        foreach ( [ 'updates', 'php', 'https', 'mail', 'search', 'site', 'schedule', 'studio', 'security' ] as $group ) {
            try {
                foreach ( (array) call_user_func( [ __CLASS__, 'check_' . $group ] ) as $c ) {
                    $checks[] = $c;
                }
            } catch ( Throwable $e ) {
                $checks[] = self::c( $group, ucfirst( $group ), 'warn', 'This check could not run: ' . $e->getMessage(), '', 1 );
            }
        }
        // 2.0.0: Studio Sentry Pro adds its checks (email delivery, the wait list).
        $checks = (array) apply_filters( 'sentry_health_checks', $checks );
        $total = 0; $got = 0;
        foreach ( $checks as $c ) {
            $total += $c[5];
            $got   += $c[5] * [ 'good' => 1, 'warn' => 0.5, 'bad' => 0 ][ $c[2] ];
        }
        $res = [
            'time'    => time(),
            'trigger' => $trigger,
            'score'   => $total ? (int) round( 100 * $got / $total ) : 100,
            'checks'  => $checks,
        ];
        update_option( self::OPTION, $res, false );
        return $res;
    }

    public static function c( $id, $label, $status, $message, $fix = '', $weight = 2 ) {
        return [ $id, $label, $status, $message, $fix, $weight ];
    }

    /* ─── Checks ────────────────────────────────────────────────── */

    private static function check_updates() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $fix = admin_url( 'update-core.php' );
        $out = [];

        $core = get_site_transient( 'update_core' );
        $new  = '';
        foreach ( (array) ( $core->updates ?? [] ) as $u ) {
            if ( ( $u->response ?? '' ) === 'upgrade' ) { $new = $u->current ?? ''; break; }
        }
        $out[] = $new
            ? self::c( 'core', 'WordPress', 'bad', 'WordPress ' . $new . ' is available (you have ' . get_bloginfo( 'version' ) . '). Updates fix security holes.', $fix, 3 )
            : self::c( 'core', 'WordPress', 'good', 'WordPress ' . get_bloginfo( 'version' ) . ' is up to date.', '', 3 );

        $plugins = (array) ( get_site_transient( 'update_plugins' )->response ?? [] );
        $themes  = (array) ( get_site_transient( 'update_themes' )->response ?? [] );
        $names = [];
        foreach ( array_keys( $plugins ) as $file ) {
            $d = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
            $names[] = $d['Name'] ?: $file;
        }
        foreach ( array_keys( $themes ) as $slug ) {
            $names[] = wp_get_theme( $slug )->get( 'Name' ) . ' (theme)';
        }
        $out[] = $names
            ? self::c( 'plugins', 'Plugin and theme updates', count( $names ) > 3 ? 'bad' : 'warn', count( $names ) . ' waiting: ' . implode( ', ', $names ) . '.', $fix, 3 )
            : self::c( 'plugins', 'Plugin and theme updates', 'good', 'All plugins and themes are up to date.', '', 3 );

        $inactive = array_diff( array_keys( get_plugins() ), (array) get_option( 'active_plugins', [] ) );
        $out[] = count( $inactive ) > 0
            ? self::c( 'inactive', 'Unused plugins', 'warn', count( $inactive ) . ' installed but switched off. Unused plugins can still be attacked: delete the ones you don\'t need.', admin_url( 'plugins.php?plugin_status=inactive' ), 1 )
            : self::c( 'inactive', 'Unused plugins', 'good', 'No unused plugins installed.', '', 1 );
        return $out;
    }

    private static function check_php() {
        $v = PHP_VERSION;
        if ( version_compare( $v, '8.1', '>=' ) ) return [ self::c( 'php', 'PHP version', 'good', 'PHP ' . $v . '.', '', 2 ) ];
        if ( version_compare( $v, '7.4', '>=' ) ) return [ self::c( 'php', 'PHP version', 'warn', 'PHP ' . $v . ' no longer gets security fixes. Ask your web host to move the site to PHP 8.2 or newer.', '', 2 ) ];
        return [ self::c( 'php', 'PHP version', 'bad', 'PHP ' . $v . ' is very old and unsupported. Ask your web host to move the site to PHP 8.2 or newer.', '', 2 ) ];
    }

    private static function check_https() {
        $url = home_url( '/' );
        if ( stripos( $url, 'https://' ) !== 0 ) {
            return [ self::c( 'https', 'Secure connection (HTTPS)', 'bad', 'The site address starts with http://, so browsers mark it "Not secure" and the registration form is not encrypted. Turn on SSL with your web host, then change the addresses in Settings › General.', admin_url( 'options-general.php' ), 3 ) ];
        }
        $host = wp_parse_url( $url, PHP_URL_HOST );
        $ctx  = stream_context_create( [ 'ssl' => [ 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host ] ] );
        $s    = @stream_socket_client( 'ssl://' . $host . ':443', $en, $es, 8, STREAM_CLIENT_CONNECT, $ctx );
        if ( ! $s ) {
            return [ self::c( 'https', 'Secure connection (HTTPS)', 'warn', 'The certificate could not be checked from the server (' . ( $es ?: 'no answer' ) . ').', '', 3 ) ];
        }
        $cert = openssl_x509_parse( stream_context_get_params( $s )['options']['ssl']['peer_certificate'] ?? null );
        fclose( $s ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the TLS socket opened to read the certificate.
        $days = $cert ? (int) floor( ( $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS ) : null;
        if ( $days === null ) return [ self::c( 'https', 'Secure connection (HTTPS)', 'warn', 'The certificate could not be read.', '', 3 ) ];
        if ( $days < 0 ) return [ self::c( 'https', 'Secure connection (HTTPS)', 'bad', 'The security certificate expired ' . abs( $days ) . ' days ago. Visitors see a warning instead of your site. Contact your web host now.', '', 3 ) ];
        if ( $days < 10 ) return [ self::c( 'https', 'Secure connection (HTTPS)', 'warn', 'The security certificate expires in ' . $days . ' days and has not renewed yet. Most hosts renew automatically; if it hasn\'t renewed in a few days, contact your host.', '', 3 ) ];
        return [ self::c( 'https', 'Secure connection (HTTPS)', 'good', 'Certificate valid for another ' . $days . ' days.', '', 3 ) ];
    }

    private static function check_mail() {
        global $wpdb;
        $t = $wpdb->sentry_email_log;
        $failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'FAILED' AND sent_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)", $wpdb->sentry_email_log ) );
        $sent   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'SENT' AND sent_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)", $wpdb->sentry_email_log ) );
        if ( $failed ) {
            $log = (string) apply_filters( 'sentry_email_log_url', '' );   // 2.4.1: another plugin's email log (Studio Sentry Pro)
            return [ self::c( 'mail_failed', 'Emails that failed', $sent ? 'warn' : 'bad', $failed . ' emails failed to send in the last 3 days' . ( $sent ? " ({$sent} were sent)" : ' and none were sent' ) . '. Check that this site can send email (ask your web host, or use an SMTP plugin).', $log, 3 ) ];
        }
        return [ self::c( 'mail_failed', 'Emails that failed', 'good', $sent ? "All {$sent} emails in the last 3 days were sent." : 'No emails failed in the last 3 days.', '', 3 ) ];
    }

    private static function check_search() {
        return [ get_option( 'blog_public' ) === '0'
            ? self::c( 'search', 'Visible to Google', 'bad', 'Search engines are told not to list this site ("Discourage search engines" is ticked). Families searching for you won\'t find it. Untick it in Settings › Reading once the site is ready.', admin_url( 'options-reading.php' ), 3 )
            : self::c( 'search', 'Visible to Google', 'good', 'Search engines may list the site.', '', 3 ) ];
    }

    private static function check_site() {
        $out = [];
        $t0 = microtime( true );
        // 2.3.2: requests to this site check its certificate the way WordPress's own loopback requests do (filter https_local_ssl_verify)
        $r  = wp_remote_get( home_url( '/' ), [ 'timeout' => 15, 'redirection' => 3, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ), 'headers' => [ 'Cache-Control' => 'no-cache' ] ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own loopback filter.
        $ms = (int) ( ( microtime( true ) - $t0 ) * 1000 );
        if ( is_wp_error( $r ) ) {
            $out[] = self::c( 'home', 'Home page', 'warn', 'The site could not load its own home page from the server (' . $r->get_error_message() . '). It may still work for visitors; some hosts block this.', '', 2 );
        } else {
            $code = wp_remote_retrieve_response_code( $r );
            $body = wp_remote_retrieve_body( $r );
            if ( $code >= 500 || stripos( $body, 'critical error' ) !== false || stripos( $body, 'Fatal error' ) !== false ) {
                $out[] = self::c( 'home', 'Home page', 'bad', 'The home page shows an error (HTTP ' . $code . '). Check it now.', home_url( '/' ), 3 );
            } elseif ( $code >= 400 ) {
                $out[] = self::c( 'home', 'Home page', 'bad', 'The home page answers HTTP ' . $code . '.', home_url( '/' ), 3 );
            } else {
                $out[] = $ms > 4000
                    ? self::c( 'home', 'Home page', 'warn', 'The home page loads, but took ' . round( $ms / 1000, 1 ) . ' seconds. Slow pages lose visitors; check caching with your host and image sizes.', '', 2 )
                    : self::c( 'home', 'Home page', 'good', 'Loads in ' . round( $ms / 1000, 1 ) . ' seconds.', '', 2 );
            }
        }

        $api = wp_remote_get( rest_url( 'sentry/v1/classes' ), [ 'timeout' => 15, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own loopback filter.
        $ok  = ! is_wp_error( $api ) && wp_remote_retrieve_response_code( $api ) === 200;
        $out[] = $ok
            ? self::c( 'api', 'Class schedule service', 'good', 'The schedule and registration forms can load classes.', '', 3 )
            : self::c( 'api', 'Class schedule service', 'bad', 'The service the schedule and registration forms use did not answer (' . ( is_wp_error( $api ) ? $api->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $api ) ) . '). A security plugin or the host may be blocking the WordPress REST API.', '', 3 );

        foreach ( [ 'sentry_register' => 'Registration page', 'sentry_schedule' => 'Schedule page' ] as $sc => $label ) {
            global $wpdb;
            $found = $wpdb->get_row( $wpdb->prepare(
                "SELECT ID, post_type FROM %i WHERE post_status = 'publish' AND post_type IN ('page','wp_template','wp_block') AND post_content LIKE %s LIMIT 1",
                $wpdb->posts, '%' . $wpdb->esc_like( '[' . $sc ) . '%'
            ) );
            $out[] = $found
                ? self::c( 'page_' . $sc, $label, 'good', $found->post_type === 'page' ? 'Published: ' . get_the_title( $found->ID ) . '.' : 'In a site template.', '', 2 )
                : self::c( 'page_' . $sc, $label, 'bad', 'No published page has the [' . $sc . '] shortcode, so families can\'t reach it.', admin_url( 'admin.php?page=sentry-pages' ), 2 );
        }
        return $out;
    }

    private static function check_schedule() {
        global $wpdb;
        $fix = admin_url( 'admin.php?page=sentry-classes' );
        $active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_active = 1", $wpdb->sentry_classes ) );
        if ( ! $active ) {
            return [ self::c( 'classes', 'Classes', 'bad', 'There are no active classes, so the schedule and registration are empty.', $fix, 3 ) ];
        }
        $today   = current_time( 'Y-m-d' );
        $current = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i s JOIN %i c ON c.id = s.class_id WHERE c.is_active = 1 AND s.end_date >= %s", $wpdb->sentry_sessions, $wpdb->sentry_classes, $today ) );
        if ( ! $current ) {
            return [ self::c( 'classes', 'Classes', 'warn', 'Every class\'s last date has passed. Set up next season\'s schedule.', $fix, 2 ) ];
        }
        // Dates entered for one season don't roll over: once every window has passed, registration stays closed.
        // 2.4.1: other plugins' windows (Studio Sentry Pro's pre-registration) count too.
        $windows = array_unique( array_merge( [ 'registration' ], (array) apply_filters( 'sentry_settings_windows', [] ) ) );
        $passed  = true;
        foreach ( $windows as $w ) {
            if ( Sentry_Settings::get_window( $w )['close'] >= $today ) $passed = false;
        }
        if ( Sentry_Settings::get( 'season_override', 'auto' ) === 'auto' && $passed ) {
            return [ self::c( 'dates', 'Registration dates', 'warn', 'The registration dates in Settings have passed, so the registration page says "closed". Set next season\'s dates.', admin_url( 'admin.php?page=sentry-settings' ), 2 ) ];
        }
        $nosession = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i c WHERE c.is_active = 1 AND NOT EXISTS (SELECT 1 FROM %i s WHERE s.class_id = c.id)", $wpdb->sentry_classes, $wpdb->sentry_sessions ) );
        return [ $nosession
            ? self::c( 'classes', 'Classes', 'warn', $nosession . ' active classes have no day or time, so they can\'t be registered for.', $fix, 2 )
            : self::c( 'classes', 'Classes', 'good', $active . ' active classes with current dates.', '', 2 ) ];
    }

    private static function check_studio() {
        $need = [ 'studio_name' => 'studio name', 'studio_email' => 'email', 'studio_phone' => 'phone', 'studio_address1' => 'street address', 'studio_city' => 'city' ];
        $missing = [];
        foreach ( $need as $k => $label ) {
            if ( trim( (string) Sentry_Settings::get( $k, '' ) ) === '' ) $missing[] = $label;
        }
        return [ $missing
            ? self::c( 'studio', 'Studio details', 'warn', 'Missing from Settings: ' . implode( ', ', $missing ) . '. They appear in emails, the footer and on Google.', admin_url( 'admin.php?page=sentry-settings' ), 1 )
            : self::c( 'studio', 'Studio details', 'good', 'Name, email, phone and address are filled in.', '', 1 ) ];
    }

    private static function check_security() {
        $out = [];
        $admin = get_user_by( 'login', 'admin' );
        $out[] = $admin && user_can( $admin, 'manage_options' )
            ? self::c( 'admin_user', 'Administrator usernames', 'warn', 'An administrator is called "admin", the first name attackers try. Create a new administrator with another name and delete this one (give its content to the new user).', admin_url( 'users.php' ), 1 )
            : self::c( 'admin_user', 'Administrator usernames', 'good', 'No administrator called "admin".', '', 1 );
        $out[] = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) && ini_get( 'display_errors' )
            ? self::c( 'debug', 'Error messages', 'warn', 'PHP error messages are shown to visitors (WP_DEBUG is on). They can reveal how the site is built. Ask your developer to turn off WP_DEBUG_DISPLAY.', '', 1 )
            : self::c( 'debug', 'Error messages', 'good', 'Error messages are hidden from visitors.', '', 1 );
        $up = wp_upload_dir();
        $out[] = empty( $up['error'] ) && wp_is_writable( $up['basedir'] )
            ? self::c( 'uploads', 'Uploads folder', 'good', 'Photos and files can be uploaded.', '', 1 )
            : self::c( 'uploads', 'Uploads folder', 'bad', 'The uploads folder can\'t be written to, so photos and PDFs fail. Ask your web host to fix the folder permissions.', '', 2 );
        return $out;
    }

    /* ─── Alerts ────────────────────────────────────────────────── */

    /**
     * Email the studio when a scheduled check finds a problem that wasn't there last time. 2.5.3: only to the alert address
     * saved in Settings (never the WordPress administrator's), and not for the first check, when everything would be new.
     */
    private static function alert( $before, $now ) {
        $to = trim( (string) Sentry_Settings::get( 'notification_email', '' ) );
        if ( ! $before || ! is_email( $to ) ) return;
        $was = [];
        foreach ( (array) ( $before['checks'] ?? [] ) as $c ) $was[ $c[0] ] = $c[2];
        $new = array_filter( $now['checks'], function ( $c ) use ( $was ) { return $c[2] === 'bad' && ( $was[ $c[0] ] ?? '' ) !== 'bad'; } );
        if ( ! $new || ! class_exists( 'Sentry_Email' ) ) return;
        $html = '<p>Studio Sentry\'s twice-daily check found ' . ( count( $new ) === 1 ? 'a new problem' : count( $new ) . ' new problems' ) . ' with your website (health score ' . (int) $now['score'] . '/100):</p><ul>';
        foreach ( $new as $c ) {
            $html .= '<li><strong>' . esc_html( $c[1] ) . ':</strong> ' . esc_html( $c[3] ) . '</li>';
        }
        $html .= '</ul><p>' . Sentry_Email::button( admin_url( 'admin.php?page=sentry-scheduler#sentry-health' ), 'See the site health' ) . '</p>';
        Sentry_Email::send_raw( $to, 'Website check: ' . count( $new ) . ' new problem' . ( count( $new ) === 1 ? '' : 's' ), $html );
    }

    /* ─── Dashboard card ────────────────────────────────────────── */

    public static function render_card() {
        $h = self::last();
        $order = [ 'bad' => 0, 'warn' => 1, 'good' => 2 ];
        $score = $h ? (int) $h['score'] : null;
        $color = $score === null ? '#8c8f94' : ( $score >= 90 ? '#00a32a' : ( $score >= 70 ? '#dba617' : '#d63638' ) );
        $word  = $score === null ? 'Not checked yet' : ( $score >= 90 ? 'Healthy' : ( $score >= 70 ? 'Needs attention' : 'Problems found' ) );
        $checks = $h ? $h['checks'] : [];
        usort( $checks, function ( $a, $b ) use ( $order ) { return $order[ $a[2] ] <=> $order[ $b[2] ] ?: $b[5] <=> $a[5]; } );
        $issues = array_filter( $checks, function ( $c ) { return $c[2] !== 'good'; } );
        $next   = wp_next_scheduled( self::HOOK );
        // Half-circle gauge: arc length 126 (π × 40).
        $dash = $score === null ? 0 : round( 126 * $score / 100, 1 );
        ?>
        
        <div id="sentry-health" class="sentry-settings-form" style="display:grid; gap:20px; grid-template-columns:minmax(180px, 220px) 1fr; align-items:start;">
            <div style="text-align:center;">
                <svg viewBox="0 0 100 60" width="180" height="108" role="img" aria-label="Site health <?php echo $score === null ? 'not checked' : (int) $score . ' out of 100'; ?>">
                    <path d="M10 50 A40 40 0 0 1 90 50" fill="none" stroke="#e0e0e0" stroke-width="10" stroke-linecap="round"/>
                    <path d="M10 50 A40 40 0 0 1 90 50" fill="none" stroke="<?php echo esc_attr( $color ); ?>" stroke-width="10" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr( $dash ); ?> 200"/>
                    <text x="50" y="48" text-anchor="middle" font-size="20" font-weight="700" fill="#1d2327"><?php echo $score === null ? '–' : (int) $score; ?></text>
                </svg>
                <div style="font-weight:700; color:<?php echo esc_attr( $color ); ?>;"><?php echo esc_html( $word ); ?></div>
                <div style="font-size:12px; color:#646970; margin:4px 0 10px;">
                    <?php echo $h ? 'Checked ' . esc_html( human_time_diff( $h['time'] ) ) . ' ago' . ( $h['trigger'] === 'manual' ? ' (by hand)' : '' ) : 'Checks run twice a day.'; ?>
                    <?php if ( $next ) echo '<br>Next automatic check in ' . esc_html( human_time_diff( $next ) ) . '.'; ?>
                </div>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'sentry_health_run' ); ?>
                    <input type="hidden" name="action" value="sentry_health_run">
                    <button type="submit" class="sentry-btn sentry-btn-primary" data-sentry-busy-text="Checking…">Check now</button>
                </form>
            </div>
            <div>
                <h2 style="margin-top:0;">Site Health</h2>
                <?php if ( ! $h ) : ?>
                    <p>Press <strong>Check now</strong> for the first check. After that it runs twice a day, and if something new goes wrong an email goes to the Studio Notification Email saved in Settings.</p>
                <?php elseif ( ! $issues ) : ?>
                    <p>All <?php echo count( $checks ); ?> checks passed.</p>
                <?php else : ?>
                    <ul style="margin:0; padding:0; list-style:none;">
                        <?php foreach ( $issues as $c ) : ?>
                            <li style="padding:8px 0; border-bottom:1px solid #f0f0f1; font-size:13px;">
                                <?php echo $c[2] === 'bad' ? '❌' : '⚠️'; ?> <strong><?php echo esc_html( $c[1] ); ?>:</strong> <?php echo esc_html( $c[3] ); ?>
                                <?php if ( $c[4] ) : ?> <a href="<?php echo esc_url( $c[4] ); ?>">Fix this →</a><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ( $h && count( $checks ) > count( $issues ) ) : ?>
                    <details style="margin-top:10px;"><summary style="cursor:pointer; font-size:13px;"><?php echo count( $checks ) - count( $issues ); ?> checks passed</summary>
                        <ul style="margin:6px 0 0; padding:0; list-style:none; font-size:13px; color:#50575e;">
                            <?php foreach ( $checks as $c ) : if ( $c[2] !== 'good' ) continue; ?>
                                <li style="padding:3px 0;">✅ <strong><?php echo esc_html( $c[1] ); ?>:</strong> <?php echo esc_html( $c[3] ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
