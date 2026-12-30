<?php
/**
 * WordPress admin menu pages for Studio Manager.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Admin {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu_pages' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    public function add_menu_pages() {
        // Main menu
        add_menu_page(
            'Studio Sentry',
            'Studio Sentry',
            'manage_options',
            'sentry-scheduler',
            [ $this, 'render_dashboard' ],
            'dashicons-calendar-alt',
            30
        );

        // Submenu pages
        add_submenu_page( 'sentry-scheduler', 'Dashboard',            'Dashboard',            'manage_options', 'sentry-scheduler',         [ $this, 'render_dashboard' ] );
        add_submenu_page( 'sentry-scheduler', 'Registrations',        'Registrations',        'manage_options', 'sentry-registrations',     [ $this, 'render_registrations' ] );
        add_submenu_page( 'sentry-scheduler', 'Classes',              'Classes',              'manage_options', 'sentry-classes',            [ $this, 'render_classes' ] );
        add_submenu_page( 'sentry-scheduler', 'Contact Submissions',  'Contact Messages',     'manage_options', 'sentry-contact',           [ $this, 'render_contact_submissions' ] );
        add_submenu_page( 'sentry-scheduler', 'Payments',             'Payments',             'manage_options', 'sentry-payments',          [ $this, 'render_payments' ] );   // 1.21.0
        // Studio Sentry Pro adds its screens between these (2.0.0).
        add_submenu_page( 'sentry-scheduler', 'Settings',             'Settings',             'manage_options', 'sentry-settings',          [ $this, 'render_settings' ] );
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'sentry-' ) === false && strpos( $hook, 'sentry_' ) === false ) {
            return;
        }

        wp_enqueue_style( 'sentry-admin', SENTRY_URL . 'admin/css/admin.css', [], SENTRY_ASSET_VER );
        wp_enqueue_script( 'sentry-admin', SENTRY_URL . 'admin/js/admin.js', [ 'jquery' ], SENTRY_ASSET_VER, true );
        wp_enqueue_script( 'sentry-actions', SENTRY_URL . 'admin/js/sentry-actions.js', [], SENTRY_ASSET_VER, true );   // 2.4.10: confirm and other small actions (were inline handlers)
        wp_localize_script( 'sentry-admin', 'sentryAdmin', [
            'restUrl' => rest_url( 'sentry/v1/' ),
            'nonce'   => wp_create_nonce( 'wp_rest' ),
        ]);
    }

    // ─── Page renderers ──────────────────────────────────────────

    public function render_dashboard() {
        include SENTRY_PATH . 'admin/views/dashboard.php';
    }

    public function render_registrations() {
        include SENTRY_PATH . 'admin/views/registrations.php';
    }

    public function render_classes() {
        include SENTRY_PATH . 'admin/views/classes.php';
    }

    public function render_contact_submissions() {
        include SENTRY_PATH . 'admin/views/contact-submissions.php';
    }

    public function render_payments() {
        include SENTRY_PATH . 'admin/views/payments.php';
    }

    public function render_settings() {
        include SENTRY_PATH . 'admin/views/settings.php';
    }
}

// Initialize admin
new Sentry_Admin();
