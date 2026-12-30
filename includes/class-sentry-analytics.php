<?php
/**
 * Settings › Analytics (2.4.0): the studio's own Google Analytics 4 and Meta Pixel IDs, in one place.
 *
 * - The tags load only after a visitor chooses Allow in the cookie notice (Studio Documents › Cookie Policy;
 *   Sentry_Documents::cookie_notice() reads the IDs from here). With the cookie notice off, nothing loads
 *   (2.4.4, plugin review: no tracking without the visitor's opt-in).
 * - Logged-in staff (anyone who can edit posts) are not counted unless the studio turns that off.
 *
 * Google tag: Google's current snippet, https://developers.google.com/tag-platform/gtagjs/install
 * (gtm.js?id=TAG_ID, then dataLayer and gtag('js', new Date())). Checked 2026-12-01.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Analytics {

    const OPTION = 'sentry_analytics';

    public static function init() {
        add_action( 'admin_post_sentry_analytics_save', [ __CLASS__, 'handle_save' ] );
        add_filter( 'sentry_settings_tabs', [ __CLASS__, 'tab' ], 5 );
        add_action( 'sentry_settings_tab_analytics', [ __CLASS__, 'render' ] );
    }

    public static function tab( $tabs ) {
        $out = [];
        foreach ( $tabs as $k => $v ) {
            $out[ $k ] = $v;
            if ( $k === 'payments' ) $out['analytics'] = 'Analytics';
        }
        if ( ! isset( $out['analytics'] ) ) $out['analytics'] = 'Analytics';
        return $out;
    }

    /** A Google tag ID: G-… (Google Analytics 4) or GT-… (Google tag). '' when not valid. */
    public static function clean_ga( $v ) {
        $v = strtoupper( trim( (string) $v ) );
        return preg_match( '/^GT?-[A-Z0-9]{4,20}$/', $v ) ? $v : '';
    }

    public static function clean_pixel( $v ) {
        $v = trim( (string) $v );
        return preg_match( '/^\d{6,20}$/', $v ) ? $v : '';
    }

    /**
     * @return array{ga4:string, pixel:string, skip_staff:int}
     * Before 2.4.0 the IDs lived on the Cookie Policy document; they are moved here the first time.
     */
    public static function get() {
        $o = get_option( self::OPTION, null );
        if ( ! is_array( $o ) ) {
            $o = [ 'ga4' => '', 'pixel' => '', 'skip_staff' => 1 ];
            if ( class_exists( 'Sentry_Documents' ) ) {
                $c = Sentry_Documents::get( 'cookie' );
                if ( $c ) {
                    $o['ga4']   = self::clean_ga( $c['ga4'] ?? '' );
                    $o['pixel'] = self::clean_pixel( $c['pixel'] ?? '' );
                }
            }
            update_option( self::OPTION, $o, true );
        }
        return [
            'ga4'        => self::clean_ga( $o['ga4'] ?? '' ),
            'pixel'      => self::clean_pixel( $o['pixel'] ?? '' ),
            'skip_staff' => empty( $o['skip_staff'] ) ? 0 : 1,
        ];
    }

    /** True when this visitor is staff the studio does not want counted. */
    public static function skip_visitor() {
        return self::get()['skip_staff'] && is_user_logged_in() && current_user_can( 'edit_posts' );
    }

    /** True when the cookie notice decides when the tags load. */
    public static function consent_first() {
        if ( ! class_exists( 'Sentry_Documents' ) ) return false;
        $c = Sentry_Documents::get( 'cookie' );
        return $c && ! empty( $c['enabled'] ) && ! empty( $c['banner'] );
    }

    /** The IDs to load for this page view ('' for each when nothing should load). */
    public static function ids_for_visitor() {
        $o = self::get();
        if ( self::skip_visitor() ) return [ 'ga4' => '', 'pixel' => '' ];
        return [ 'ga4' => $o['ga4'], 'pixel' => $o['pixel'] ];
    }

    /** The inline code that starts each tag (shared with the cookie notice, which runs it after Allow). */
    public static function ga_boot_js() {
        return 'window.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments);};gtag("js",new Date());';
    }

    public static function pixel_js( $px ) {
        return '!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version="2.0";n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,"script","https://connect.facebook.net/en_US/fbevents.js");fbq("init",' . wp_json_encode( (string) $px ) . ');fbq("track","PageView");';
    }

    public static function handle_save() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
        check_admin_referer( 'sentry_analytics_save' );
        $in = Sentry_Guard::posted( [ 'ga4' => 'text', 'pixel' => 'text', 'skip_staff' => 'bool' ] ); // nonce checked above
        $why = Sentry_Guard::refused( $in, [ 'ga4', 'pixel' ] );
        if ( $why !== '' ) wp_die( esc_html( $why ), '', [ 'response' => 400, 'back_link' => true ] );
        $raw_ga = $in['ga4'];
        $raw_px = $in['pixel'];
        $o = [
            'ga4'        => self::clean_ga( $raw_ga ),
            'pixel'      => self::clean_pixel( $raw_px ),
            'skip_staff' => empty( $in['skip_staff'] ) ? 0 : 1,
        ];
        update_option( self::OPTION, $o, true );
        $bad = [];
        if ( trim( $raw_ga ) !== '' && $o['ga4'] === '' ) $bad[] = 'ga4';
        if ( trim( $raw_px ) !== '' && $o['pixel'] === '' ) $bad[] = 'pixel';
        wp_safe_redirect( add_query_arg( [ 'page' => 'sentry-settings', 'tab' => 'analytics', 'saved' => 1, 'bad' => implode( ',', $bad ) ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function render() {
        $o   = self::get();
        $bad = explode( ',', sanitize_text_field( wp_unslash( $_GET['bad'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar; nothing is changed
        $consent = self::consent_first();
        $docs = admin_url( 'admin.php?page=sentry-documents' );
        ?>
        <div class="sentry-notice info" style="font-size:14px; line-height:1.8;">
            <strong>📈 Analytics</strong><br>
            See how many people visit your website and which pages they use, with your own Google Analytics 4 account.
            You can also add a Meta (Facebook) Pixel. Studio Sentry adds the code to every page of your website for you.
        </div>
        <?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar; nothing is changed ?>
            <div class="sentry-notice success">Analytics settings saved.</div>
        <?php endif; ?>
        <?php if ( in_array( 'ga4', $bad, true ) ) : ?>
            <div class="sentry-notice error">That Google Analytics ID doesn't look right, so it was not saved. It starts with G- followed by letters and numbers, for example G-AB12CD34EF.</div>
        <?php endif; ?>
        <?php if ( in_array( 'pixel', $bad, true ) ) : ?>
            <div class="sentry-notice error">That Meta Pixel ID doesn't look right, so it was not saved. It is numbers only.</div>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="sentry_analytics_save">
            <?php wp_nonce_field( 'sentry_analytics_save' ); ?>
            <div class="sentry-settings-form">
                <h2>Google Analytics 4</h2>
                <div class="sentry-form-row">
                    <label for="sentry-ga4">Measurement ID</label>
                    <input type="text" id="sentry-ga4" name="ga4" value="<?php echo esc_attr( $o['ga4'] ); ?>" placeholder="G-XXXXXXXXXX" style="max-width:260px;" autocomplete="off">
                </div>
                <p class="description" style="margin-left:0;">
                    Where to find it: in Google Analytics, open <strong>Admin</strong>. Under <strong>Data collection and modification</strong>, click
                    <strong>Data streams</strong>, choose the <strong>Web</strong> tab and click your website's stream. The Measurement ID is in the first
                    row of the stream details and starts with <strong>G-</strong>. Paste only the ID, not the whole code.
                </p>

                <h2 style="margin-top:28px;">Meta (Facebook) Pixel</h2>
                <div class="sentry-form-row">
                    <label for="sentry-pixel">Pixel ID</label>
                    <input type="text" id="sentry-pixel" name="pixel" value="<?php echo esc_attr( $o['pixel'] ); ?>" placeholder="Numbers only" style="max-width:260px;" autocomplete="off" inputmode="numeric">
                </div>
                <p class="description" style="margin-left:0;">Optional. Only if you advertise on Facebook or Instagram.</p>

                <h2 style="margin-top:28px;">Who is counted</h2>
                <label style="display:flex;gap:8px;align-items:flex-start;">
                    <input type="checkbox" name="skip_staff" value="1" <?php checked( $o['skip_staff'] ); ?> style="margin-top:3px;">
                    <span><strong>Don't count my staff</strong><br>Visits from anyone logged in to this website who can edit pages are left out, so your own clicks don't count as visitors.</span>
                </label>

                <h2 style="margin-top:28px;">Visitor privacy</h2>
                <?php if ( $consent ) : ?>
                    <p style="margin:0;">Your <strong>cookie notice is on</strong>, so analytics load only after a visitor chooses <strong>Allow</strong>.
                    <a href="<?php echo esc_url( $docs ); ?>">Cookie notice settings &rarr;</a></p>
                <?php else : ?>
                    <div class="sentry-notice warning" style="margin:0;">Your <strong>cookie notice is off</strong>, so analytics <strong>do not load</strong>:
                    Studio Sentry only loads them after a visitor chooses <strong>Allow</strong>. Switch on the cookie notice in Studio Documents › Cookie Policy.
                    <a href="<?php echo esc_url( $docs ); ?>">Cookie notice settings &rarr;</a></div>
                <?php endif; ?>
                <p class="description" style="margin:12px 0 0;">If your theme or another plugin already adds Google Analytics, leave the ID empty here so visits aren't counted twice.</p>
            </div>
            <p><button type="submit" class="button button-primary">Save Analytics</button></p>
        </form>
        <?php
    }
}
