<?php
/**
 * 2.0.1: links to Studio Sentry Pro, a separate paid add-on (2.4.10: plain "Learn about Pro" wording; "Not now" is permanent).
 *
 * Only for administrators and only when Studio Sentry Pro is not on. Three places, none of them a
 * site-wide notice:
 *  - a card on the Studio Sentry dashboard, with "Not now" (hidden for that user from then on);
 *  - one link in the Studio Sentry widget on the WordPress dashboard;
 *  - a "Studio Sentry Pro" link next to the plugin on the Plugins screen.
 * Nothing in the free plugin is locked or changes behaviour; the links only open studiosentry.com.
 *
 * @package StudioSentry
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Pro_Prompts {

    const TRIAL_URL   = 'https://studiosentry.com/trial.html';
    const DISMISS_KEY = 'sentry_pro_prompt_dismissed';   // user meta: time of "Not now"; once set, the card stays hidden

    public static function init() {
        add_filter( 'plugin_action_links_' . SENTRY_BASENAME, [ __CLASS__, 'plugin_link' ] );
        add_action( 'admin_post_sentry_pro_prompt_dismiss', [ __CLASS__, 'handle_dismiss' ] );
    }

    /** Should this user see an invitation at all? */
    public static function show() {
        if ( ! current_user_can( 'manage_options' ) || Sentry_Features::pro_active() ) {
            return false;
        }
        return (bool) apply_filters( 'sentry_show_pro_prompts', true );
    }

    /** The trial page, tagged with where the click came from (no site or personal details). */
    public static function url( $place ) {
        return add_query_arg( [
            'utm_source'   => 'plugin',
            'utm_medium'   => sanitize_key( $place ),
            'utm_campaign' => 'pro-trial',
        ], self::TRIAL_URL );
    }

    /** Plugins screen: "Try Pro free" next to Deactivate. */
    public static function plugin_link( $links ) {
        if ( self::show() ) {
            $links['sentry_pro_trial'] = '<a href="' . esc_url( self::url( 'plugins' ) ) . '" target="_blank" rel="noopener" style="font-weight:600;color:#7C3AED;">'
                . esc_html__( 'Studio Sentry Pro', 'studio-sentry' ) . '</a>';
        }
        return $links;
    }

    /** Studio Sentry dashboard card (admin/views/dashboard.php). */
    public static function dashboard_card() {
        if ( ! self::show() ) {
            return;
        }
        if ( (int) get_user_meta( get_current_user_id(), self::DISMISS_KEY, true ) ) {
            return;
        }
        $dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=sentry_pro_prompt_dismiss' ), 'sentry_pro_prompt_dismiss' );
        ?>
        <div class="sentry-pro-prompt" style="display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px;margin:4px 0 20px;padding:16px 20px;background:#F5F3FF;border:1px solid #DDD6FE;border-left:4px solid #7C3AED;border-radius:6px;">
            <div style="flex:1 1 420px;min-width:0;">
                <strong style="display:block;font-size:15px;margin-bottom:4px;"><?php esc_html_e( 'Studio Sentry Pro, a separate add-on', 'studio-sentry' ); ?></strong>
                <span style="color:#3f3f46;"><?php esc_html_e( 'Adds wait lists and pre-registration, an editor for the wording of every email, exports and imports, events and recital. Everything in Studio Sentry keeps working without it.', 'studio-sentry' ); ?></span>
            </div>
            <div style="display:flex;align-items:center;gap:14px;">
                <a class="button button-primary" href="<?php echo esc_url( self::url( 'dashboard' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn about Pro', 'studio-sentry' ); ?></a>
                <a href="<?php echo esc_url( $dismiss ); ?>" style="color:#6b7280;"><?php esc_html_e( 'Not now', 'studio-sentry' ); ?></a>
            </div>
        </div>
        <?php
    }

    /** One line for the Studio Sentry widget on the WordPress dashboard. */
    public static function widget_link() {
        if ( ! self::show() ) {
            return;
        }
        echo '<a href="' . esc_url( self::url( 'widget' ) ) . '" target="_blank" rel="noopener" style="color:#7C3AED;font-weight:600;">'
            . esc_html__( 'Learn about Studio Sentry Pro', 'studio-sentry' ) . '</a>';
    }

    public static function handle_dismiss() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do that.', 'studio-sentry' ) );
        }
        check_admin_referer( 'sentry_pro_prompt_dismiss' );
        update_user_meta( get_current_user_id(), self::DISMISS_KEY, time() );
        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=sentry-scheduler' ) );
        exit;
    }
}
