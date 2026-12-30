<?php
/**
 * Sentry_Homepage_Shortcodes — v4
 *
 * [sentry_todays_classes]  → Informational: today's class schedule (no registration)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Homepage_Shortcodes {

    private static $css_loaded = false;

    public static function register() {
        add_shortcode( 'sentry_todays_classes', array( __CLASS__, 'todays_classes' ) );
    }

    /* ═══════════════════════════════════════════
       [sentry_todays_classes]

       Informational only — shows what's happening today.
       No spots, no buttons, no registration.
       ═══════════════════════════════════════════ */

    public static function todays_classes( $atts ) {
        $atts = shortcode_atts( array(
            'schedule_url' => '/schedule/',   // 1.13.0: was /class-schedule; the Studio Sentry theme makes a Schedule page at /schedule/
        ), $atts );

        global $wpdb;

        $today_num  = (int) current_time( 'w' );   // 1.15.0: the site's timezone, not the server's (UTC)
        $today_name = wp_date( 'l' );

        $classes = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.title, c.category,
                    s.start_time, s.end_time, s.location
             FROM %i s
             JOIN %i c ON s.class_id = c.id
             WHERE s.day_of_week = %d AND c.is_active = 1
             ORDER BY s.start_time ASC, s.sort_order ASC, c.title ASC",
            $wpdb->sentry_sessions, $wpdb->sentry_classes, $today_num
        ), ARRAY_A );

        ob_start();
        self::load_css();
        ?>
        <div class="sentry-today-wrap">
            <div class="sentry-today-header">
                <span class="sentry-today-day"><?php echo esc_html( $today_name ); ?></span>
                <span class="sentry-today-count">
                    <?php echo ! empty( $classes ) ? count( $classes ) . ' class' . ( count( $classes ) !== 1 ? 'es' : '' ) : 'No classes'; ?>
                </span>
            </div>

            <?php if ( empty( $classes ) ) : ?>
                <div class="sentry-today-empty">
                    <div class="sentry-today-empty-icon">
                        <svg width="32" height="32" viewBox="0 0 24 24" style="fill:var(--wp--preset--color--primary,#7C3AED)"><path d="M11.99 2C6.47 2 2 6.48 2 12s4.47 10 9.99 10C17.52 22 22 17.52 22 12S17.52 2 11.99 2zM12 20c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8zm.5-13H11v6l5.25 3.15.75-1.23-4.5-2.67z"/></svg>
                    </div>
                    <p class="sentry-today-empty-title">No classes today</p>
                    <p class="sentry-today-empty-sub">Enjoy your <?php echo esc_html( $today_name ); ?>! Classes resume tomorrow.</p>
                </div>
            <?php else : ?>
                <div class="sentry-today-list">
                    <?php foreach ( $classes as $cls ) :
                        $start = gmdate( 'g:i A', strtotime( $cls['start_time'] ) );
                        $end   = gmdate( 'g:i A', strtotime( $cls['end_time'] ) );
                    ?>
                        <div class="sentry-today-row">
                            <div class="sentry-today-time">
                                <span class="sentry-today-start"><?php echo esc_html( $start ); ?></span>
                                <span class="sentry-today-end"><?php echo esc_html( $end ); ?></span>
                            </div>
                            <div class="sentry-today-info">
                                <span class="sentry-today-title"><?php echo esc_html( $cls['title'] ); ?></span>
                                <span class="sentry-today-meta">
                                    <span class="sentry-today-cat"><?php echo esc_html( $cls['category'] ); ?></span>
                                    <?php if ( $cls['location'] ) : ?>
                                        <span class="sentry-today-loc"><?php echo esc_html( $cls['location'] ); ?></span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="sentry-today-footer">
                <a href="<?php echo esc_url( $atts['schedule_url'] ); ?>" class="sentry-today-link">
                    View Full Schedule
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M10 6L8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z"/></svg>
                </a>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /* ═══════════════════════════════════════════
       CSS
       ═══════════════════════════════════════════ */

    public static function load_css() {
        if ( self::$css_loaded ) return;
        self::$css_loaded = true;
        ?>
        <?php Sentry_Inline::start(); ?>
        /* TODAY'S CLASSES */
        .sentry-today-wrap { font-family: 'Lexend', sans-serif; }
        .sentry-today-header { display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 16px; padding-bottom: 10px; border-bottom: 2px solid var(--wp--preset--color--primary,#7C3AED); }
        .sentry-today-day { font-size: 1.1rem; font-weight: 600; color: #333; }
        .sentry-today-count { font-size: 0.8rem; font-weight: 500; color: #888; }
        .sentry-today-list { display: flex; flex-direction: column; gap: 2px; }
        .sentry-today-row { display: grid; grid-template-columns: 90px 1fr; gap: 14px; align-items: center; padding: 12px 14px; background: #fff; border-radius: 5px; border: 1px solid #f0f0f0; transition: box-shadow 0.15s; }
        .sentry-today-row:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        .sentry-today-time { text-align: right; }
        .sentry-today-start { display: block; font-size: 0.85rem; font-weight: 600; color: #333; }
        .sentry-today-end { display: block; font-size: 0.72rem; color: #999; }
        .sentry-today-info { min-width: 0; }
        .sentry-today-title { display: block; font-size: 0.9rem; font-weight: 600; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sentry-today-meta { display: flex; gap: 8px; margin-top: 2px; }
        .sentry-today-cat { font-size: 0.72rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--wp--preset--color--primary,#7C3AED); background: rgba(181,0,107,0.06); padding: 1px 6px; border-radius: 3px; }
        .sentry-today-loc { font-size: 0.72rem; color: #888; }
        .sentry-today-empty { text-align: center; padding: 32px 16px; }
        .sentry-today-empty-icon { margin-bottom: 12px; }
        .sentry-today-empty-title { font-size: 1rem; font-weight: 600; color: #333; margin-bottom: 4px; }
        .sentry-today-empty-sub { font-size: 0.85rem; color: #888; }
        .sentry-today-footer { margin-top: 16px; text-align: center; }
        .sentry-today-link { display: inline-flex; align-items: center; gap: 4px; font-size: 0.8rem; font-weight: 500; color: var(--wp--preset--color--primary,#7C3AED); text-decoration: none; text-transform: uppercase; letter-spacing: 0.06em; transition: color 0.2s; }
        .sentry-today-link:hover { color: #6D28D9; }
        .sentry-today-link svg { fill: currentColor; }


        /* MOBILE */
        @media (max-width: 767px) {
            .sentry-today-row { grid-template-columns: 80px 1fr; gap: 10px; padding: 10px 12px; }
            .sentry-today-start { font-size: 0.8rem; }
        }
        <?php Sentry_Inline::style( 'sentry-homepage-shortcodes-css1' ); ?>
        <?php
    }
}
