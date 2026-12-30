<?php
/**
 * Plugin Name: Studio Sentry
 * Plugin URI: https://studiosentry.com/wordpress-plugin.html
 * Description: Online registration, class schedules and a complete website for dance, yoga, martial arts, music, pilates and arts studios.
 * Version: 2.5.3
 * Author: DotComTek
 * Author URI: https://www.dotcomtek.com
 * Text Domain: studio-sentry
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SENTRY_VERSION', '2.5.3' );
define( 'SENTRY_DB_SCHEMA', 2 );   // 2.4.0: raise when a table changes (1: parent2_email, 2: payments.paid_at in 2.4.10)
define( 'SENTRY_ASSET_VER', SENTRY_VERSION . '-20261228b' );   // bump to refresh browser caches of public CSS/JS
define( 'SENTRY_PATH', plugin_dir_path( __FILE__ ) );
define( 'SENTRY_URL', plugin_dir_url( __FILE__ ) );
define( 'SENTRY_BASENAME', plugin_basename( __FILE__ ) );

// ─── Includes ───────────────────────────────────────────────────────
require_once SENTRY_PATH . 'includes/class-sentry-db.php';   // 2.5.0: the names of the plugin's tables
Sentry_DB::init();
require_once SENTRY_PATH . 'includes/class-sentry-activator.php';
require_once SENTRY_PATH . 'includes/class-sentry-inline.php';   // 2.4.1: inline CSS and JS through the script queue
require_once SENTRY_PATH . 'includes/class-sentry-features.php';   // 2.0.0: extension points for Studio Sentry Pro
require_once SENTRY_PATH . 'includes/class-sentry-settings.php';
require_once SENTRY_PATH . 'includes/class-sentry-kses.php';
require_once SENTRY_PATH . 'includes/class-sentry-studio-type.php';   // 1.20.0: the words and presets for each kind of studio
require_once SENTRY_PATH . 'includes/class-sentry-guard.php';
require_once SENTRY_PATH . 'includes/class-sentry-turnstile.php';
require_once SENTRY_PATH . 'includes/class-sentry-email-templates.php';
require_once SENTRY_PATH . 'includes/class-sentry-email.php';
require_once SENTRY_PATH . 'includes/class-sentry-fields.php';   // 2.1.0: the registration form's questions
require_once SENTRY_PATH . 'includes/class-sentry-registration.php';
require_once SENTRY_PATH . 'includes/class-sentry-student-merge.php';   // 2.5.1
require_once SENTRY_PATH . 'includes/class-sentry-api.php';
require_once SENTRY_PATH . 'includes/class-sentry-duplicate-detector.php';
require_once SENTRY_PATH . 'includes/class-sentry-homepage-shortcodes.php';
require_once SENTRY_PATH . 'includes/class-sentry-contact-form.php';
require_once SENTRY_PATH . 'includes/class-sentry-dashboard-widget.php';
require_once SENTRY_PATH . 'includes/class-sentry-header-nav-settings.php';
require_once SENTRY_PATH . 'includes/class-sentry-header-nav.php';
require_once SENTRY_PATH . 'includes/class-sentry-homepage.php';
require_once SENTRY_PATH . 'includes/class-sentry-pages.php';
require_once SENTRY_PATH . 'includes/class-sentry-brand.php';
require_once SENTRY_PATH . 'includes/class-sentry-health.php';
require_once SENTRY_PATH . 'includes/class-sentry-social.php';
require_once SENTRY_PATH . 'includes/class-sentry-analytics.php';   // 2.4.0: Settings › Analytics (GA4, Meta Pixel)
require_once SENTRY_PATH . 'includes/class-sentry-export.php';   // 2.4.3: Settings › Export (move the studio to another site)
require_once SENTRY_PATH . 'includes/payments/class-sentry-pay-client.php';   // 1.21.0: online payments
require_once SENTRY_PATH . 'includes/payments/class-sentry-payments.php';
require_once SENTRY_PATH . 'includes/class-sentry-pro-prompts.php';   // 2.0.1: try Pro free for 7 days (admins, Pro not on)
Sentry_Pro_Prompts::init();

if ( is_admin() ) {
    require_once SENTRY_PATH . 'admin/class-sentry-admin.php';
}

// ─── Activation / Deactivation ──────────────────────────────────────
register_activation_hook( __FILE__, [ 'Sentry_Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Sentry_Activator', 'deactivate' ] );

// ─── Init ───────────────────────────────────────────────────────────
add_action( 'plugins_loaded', function () {
    Sentry_DB::rename();   // 2.5.0: tables from before 2.5.0 get their sentry_ names
    // Auto-upgrade: run table creation if version changed
    $db_version = get_option( 'sentry_db_version', '0' );
    // 2.4.0: a schema number as well, so a table change reaches sites before the version number changes.
    // 2.4.5: create_tables() saves the version and schema only once every table exists; after a failure it
    // is tried again at most every five minutes, and admins see a notice (Sentry_Activator::db_notice()).
    if ( ( version_compare( $db_version, SENTRY_VERSION, '<' ) || (int) get_option( 'sentry_db_schema', 0 ) < SENTRY_DB_SCHEMA )
         && ! get_transient( 'sentry_db_retry' ) ) {
        if ( Sentry_Activator::create_tables() ) {
            // 1.17.0: capacity is set on the class (or the studio default), spots are always counted
            if ( version_compare( $db_version, '1.17.0', '<' ) ) Sentry_Activator::migrate_class_capacity();
        } else {
            set_transient( 'sentry_db_retry', 1, 5 * MINUTE_IN_SECONDS );
        }
    }
    add_action( 'admin_notices', [ 'Sentry_Activator', 'db_notice' ] );

    Sentry_Settings::init();
    Sentry_API::init();
    Sentry_Email::init();
    Sentry_Homepage_Shortcodes::register();
    Sentry_Contact_Form::init();
    Sentry_Dashboard_Widget::init();
    Sentry_Homepage::init();
    new Sentry_Header_Nav();
    Sentry_Pages::init();
    Sentry_Brand::init();
    Sentry_Health::init();
    Sentry_Social::init();
    Sentry_Analytics::init();
    Sentry_Export::init();
    Sentry_Payments::init();

    // 2.0.0: Studio Sentry Pro, when installed, loads its screens, routes, emails and shortcodes here.
    do_action( 'sentry_loaded' );

});

// 2.4.1: Studio Sentry Pro older than 2.4.1 still expects the pre-registration code this version moved into
// Pro, so it needs updating too. Admins are told until it is.
add_action( 'admin_notices', function () {
    if ( ! defined( 'SENTRY_PRO_VERSION' ) || version_compare( SENTRY_PRO_VERSION, '2.10.0', '>=' ) || ! current_user_can( 'update_plugins' ) ) return;
    echo '<div class="notice notice-warning"><p>' . esc_html( sprintf(
        /* translators: %s: the installed Studio Sentry Pro version */
        __( 'Studio Sentry Pro %s needs updating to 2.10.0 or later to work with this version of Studio Sentry. Until then, some Pro screens may not work. Update it in Plugins.', 'studio-sentry' ),
        SENTRY_PRO_VERSION
    ) ) . '</p></div>';
} );

// ─── REST API routes ────────────────────────────────────────────────
add_action( 'rest_api_init', function () {
    Sentry_Contact_Form::register_routes();
});

// ─── AJAX: Save settings ────────────────────────────────────────────
add_action( 'wp_ajax_sentry_save_settings', function() {
    check_ajax_referer( 'sentry_admin_settings', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }
    // 1.15.0: only the Studio Settings fields are saved (was: every key posted), with the same
    // date and window checks as the form post
    $in     = Sentry_Guard::posted( [ 'settings' => [ 'fields' => Sentry_Settings::posted_fields() ] ] ); // nonce checked above
    $why    = Sentry_Guard::refused( $in, [ 'settings' ] );
    if ( $why !== '' ) wp_send_json_error( $why );
    $wrong = Sentry_Settings::check_form( $in['settings'] );
    if ( $wrong ) wp_send_json_error( implode( ' ', $wrong ) );
    $errors = Sentry_Settings::save_form( $in['settings'] );
    wp_send_json_success( [ 'warnings' => $errors ] );
});

// ─── Enqueue public assets ──────────────────────────────────────────
add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style( 'sentry-scheduler-public', SENTRY_URL . 'public/css/public.css', [], SENTRY_ASSET_VER );
    wp_register_script( 'sentry-scheduler-config', false, [], SENTRY_ASSET_VER, true );
    wp_enqueue_script( 'sentry-scheduler-config' );
    wp_localize_script( 'sentry-scheduler-config', 'sentryConfig', [
        'restUrl'   => rest_url( 'sentry/v1/' ),
        'nonce'     => wp_create_nonce( 'wp_rest' ),
        'pluginUrl' => SENTRY_URL,
        'settings'  => Sentry_Settings::get_public_settings(),
    ]);
});

// ─── Admin enqueue: add settings nonce ──────────────────────────────
add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( strpos( $hook, 'sentry-' ) === false ) return;
    wp_localize_script( 'sentry-admin', 'sentryAdmin', [
        'restUrl'       => rest_url( 'sentry/v1/' ),
        'nonce'         => wp_create_nonce( 'wp_rest' ),
        'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
        'settingsNonce' => wp_create_nonce( 'sentry_admin_settings' ),
    ]);
}, 20 );

// ─── React screens: compiled files (1.10.6; 1.21.1 no CDN) ──────────
// public/js/dist/*.min.js are built from public/js/*-app.js by tools/build/build-js.sh in the repo (the readable source
// ships beside them). They run on the React that WordPress itself bundles (script handles 'react' and
// 'react-dom', WordPress 6.2 and later), so nothing is loaded from a CDN and there is no Babel fallback.
function sentry_enqueue_app( $handle, $name ) {
    $dist = 'public/js/dist/' . $name . '.min.js';
    if ( ! file_exists( SENTRY_PATH . $dist ) ) {
        return;   // a broken install: the mount point keeps its "Loading..." text
    }
    wp_enqueue_script( $handle, SENTRY_URL . $dist, [ 'react', 'react-dom', 'sentry-scheduler-config' ], SENTRY_ASSET_VER, true );
    do_action( 'sentry_enqueue_app', $handle, $name );   // 2.4.1: add-on scripts load after it (window.SentryRegister)
}

// Lexend and Libre Franklin, bundled (SIL OFL 1.1): one handle each for every screen that uses them.
// 2.4.5: Lora, Playfair Display and Oswald too (the studio-type presets' heading fonts).
add_action( 'init', function () {
    wp_register_style( 'sentry-lexend', SENTRY_URL . 'assets/css/lexend.css', [], SENTRY_ASSET_VER );
    wp_register_style( 'sentry-libre-franklin', SENTRY_URL . 'assets/css/libre-franklin.css', [], SENTRY_ASSET_VER );
    foreach ( [ 'lora', 'playfair-display', 'oswald' ] as $f ) {
        wp_register_style( 'sentry-' . $f, SENTRY_URL . 'assets/css/' . $f . '.css', [], SENTRY_ASSET_VER );
    }
} );

/**
 * 2.0.0: the bundled stylesheet for a font the plugin ships, so no request goes to Google Fonts.
 * $url is a font stylesheet URL (or '' for none) and $family the font name. Returns the bundled
 * stylesheet's URL, '' when there is nothing to load, or null when $url is something else to keep.
 */
function sentry_bundled_font_css( $url, $family = '' ) {
    $map = [ 'libre franklin' => 'libre-franklin.css', 'lexend' => 'lexend.css', 'lora' => 'lora.css',
             'playfair display' => 'playfair-display.css', 'oswald' => 'oswald.css' ];   // 2.4.5: + Lora, Playfair Display, Oswald
    $url = (string) $url;
    if ( $url === '' ) {
        $k = strtolower( trim( (string) $family, " '\"" ) );
        return isset( $map[ $k ] ) ? SENTRY_URL . 'assets/css/' . $map[ $k ] . '?ver=' . SENTRY_ASSET_VER : '';
    }
    if ( strpos( $url, 'fonts.googleapis.com/' ) === false || ! preg_match_all( '/[?&]family=([^:&]+)/', $url, $m ) || count( $m[1] ) !== 1 ) {
        return null;
    }
    $k = strtolower( urldecode( str_replace( '+', ' ', $m[1][0] ) ) );
    return isset( $map[ $k ] ) ? SENTRY_URL . 'assets/css/' . $map[ $k ] . '?ver=' . SENTRY_ASSET_VER : null;
}

// ─── Shared React/Babel enqueue helper ──────────────────────────────
/**
 * Does the theme already serve the fonts (1.13.0, from Center Stage 1.10.6)? True when the theme declares
 * add_theme_support( 'sentry-local-fonts' ) or is the Studio Sentry theme, which bundles Lexend and Inter.
 * Then the plugin does not ask Google Fonts for them again.
 */
function sentry_theme_serves_fonts() {
    return current_theme_supports( 'sentry-local-fonts' ) || sentry_is_studio_sentry_theme();
}

/**
 * Is the active (parent) theme the Studio Sentry theme (2.3.1)? From WordPress.org it is in the folder
 * studio-sentry (theme 2.0.0+); earlier copies from studiosentry.com are in studio-sentry-theme.
 */
function sentry_is_studio_sentry_theme() {
    return in_array( get_template(), [ 'studio-sentry', 'studio-sentry-theme' ], true );
}

function sentry_enqueue_react() {
    static $enqueued = false;
    if ( $enqueued ) return;
    $enqueued = true;

    if ( ! sentry_theme_serves_fonts() ) {   // 1.13.0: no second copy when the theme serves the font
        wp_enqueue_style( 'sentry-lexend' );
    }
    // WordPress's own React (registered by core); 1.21.1 no longer loads React from cdnjs.
    wp_enqueue_script( 'react' );
    wp_enqueue_script( 'react-dom' );
}

// ─── Registration Shortcode ─────────────────────────────────────────
add_shortcode( 'sentry_register', function ( $atts ) {
    // 2.4.0: back from Stripe: a receipt and next steps, with a link to register another student, not the form.
    $return_page = Sentry_Payments::return_page_html();
    if ( $return_page !== '' ) return wp_kses_post( $return_page );
    sentry_enqueue_react();
    sentry_enqueue_app( 'sentry-register-app', 'register-app' );
    Sentry_Turnstile::enqueue();   // 1.16.0
    return wp_kses_post( Sentry_Payments::return_notice_html() ) . '<div id="sentry-register-app" class="sentry-app-mount"><div class="sentry-app-loading" style="text-align:center;padding:40px;color:#888;">Loading registration form...</div></div>';
});

/**
 * 2.4.0: the page families come back to from Stripe is titled for what happened ("Thank you"), not "Register".
 * Only the main page's own title changes: menus and page lists that show the same page keep "Register".
 */
function sentry_return_page_title() {
    $state = Sentry_Payments::return_args()['state'];   // 2.4.10: only a return link with a valid nonce changes the title
    if ( ! in_array( $state, [ 'done', 'cancelled' ], true ) || ! is_singular() ) return '';
    $post = get_queried_object();
    if ( ! $post instanceof WP_Post || ! has_shortcode( (string) $post->post_content, 'sentry_register' ) ) return '';
    return $state === 'done' ? 'Thank you' : 'Payment not finished';
}
// Block themes: the Title block for this page. Added only on a return page, so other requests' titles are not touched.
add_action( 'wp', function () {
    if ( ! wp_is_block_theme() || sentry_return_page_title() === '' ) return;
    add_filter( 'render_block_core/post-title', function ( $html, $block, $instance = null ) {
        $id = $instance && isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0;
        if ( $id !== (int) get_queried_object_id() ) return wp_kses_post( $html );
        $safe = esc_html( sentry_return_page_title() );
        if ( strpos( $html, '<a ' ) !== false ) return wp_kses_post( preg_replace( '#(<a\b[^>]*>).*?(</a>)#s', '${1}' . $safe . '${2}', $html, 1 ) );
        return wp_kses_post( preg_replace( '#^(\s*<([a-z0-9]+)\b[^>]*>).*(</\2>\s*)$#s', '${1}' . $safe . '${3}', $html, 1 ) );
    }, 10, 3 );
} );
// Classic themes: the title printed inside the main loop.
// Added only on a return page, so other requests' titles are not touched.
add_action( 'wp', function () {
    if ( wp_is_block_theme() || sentry_return_page_title() === '' ) return;
    add_filter( 'the_title', function ( $t, $id = 0 ) {
        if ( ! in_the_loop() || ! is_main_query() || (int) $id !== (int) get_queried_object_id() ) return wp_kses_post( $t );
        return esc_html( sentry_return_page_title() );
    }, 10, 2 );
} );
// The browser tab.
add_filter( 'document_title_parts', function ( $parts ) {
    $title = sentry_return_page_title();
    if ( $title !== '' ) $parts['title'] = $title;
    return $parts;
} );

// ─── Schedule Shortcode ─────────────────────────────────────────────
add_shortcode( 'sentry_schedule', function ( $atts ) {
    sentry_enqueue_react();
    sentry_enqueue_app( 'sentry-schedule-app', 'schedule-app' );
    $defaults = shortcode_atts( [ 'view' => 'week', 'category' => '' ], $atts );
    $json = esc_attr( wp_json_encode( $defaults ) );
    return '<div id="sentry-schedule-app" class="sentry-app-mount" data-config=\'' . $json . '\'><div class="sentry-app-loading" style="text-align:center;padding:40px;color:#888;">Loading schedule...</div></div>';
});

// ─── Classes Shortcode ──────────────────────────────────────────────
add_shortcode( 'sentry_classes', function ( $atts ) {
    sentry_enqueue_react();
    sentry_enqueue_app( 'sentry-classes-app', 'classes-app' );
    // 1.10.7: layout="list" (one class under another, A to Z by default), sort="name|style|age", show_count="0"
    $defaults = shortcode_atts( [ 'columns' => '3', 'category' => '', 'age' => '', 'limit' => '0', 'open_only' => '0', 'layout' => 'cards', 'sort' => '', 'show_count' => '1', 'show_sort' => '', 'filters' => '1', 'more_url' => '' ], $atts );
    $defaults['more_url'] = esc_url_raw( $defaults['more_url'] );
    $json = esc_attr( wp_json_encode( $defaults ) );
    return '<div id="sentry-classes-app" class="sentry-app-mount" data-config=\'' . $json . '\'><div class="sentry-app-loading" style="text-align:center;padding:40px;color:#888;">Loading classes...</div></div>';
});

// ─── Footer (1.9.0, from Center Stage Studio Manager 1.9.0) ─────────
// [sentry_footer], edited in Studio Sentry › Pages › Footer.
require_once SENTRY_PATH . 'modules/footer/footer.php';

// ─── Studio Documents (1.14.0): tuition, dress code, policies, release forms, legal pages, cookie notice ─
require_once SENTRY_PATH . 'modules/documents/documents.php';

// ─── Instructors (1.18.0): optional section, on or off in Studio Sentry › Instructors (every plan) ─
require_once SENTRY_PATH . 'modules/instructors/instructors.php';

// ─── Setup (1.20.0): build the site from the studio type (Studio Sentry › Setup, wp studio-sentry) ─
require_once SENTRY_PATH . 'modules/setup/setup.php';
