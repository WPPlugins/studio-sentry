<?php
/**
 * WordPress Dashboard Widget: Studio at a Glance.
 *
 * Shows new registrations, pre-registrations, contact form messages,
 * upcoming events, and today's class schedule.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Dashboard_Widget {

    public static function init() {
        if ( ! is_admin() ) return;
        add_action( 'wp_dashboard_setup', [ __CLASS__, 'register_widget' ] );
        add_action( 'admin_enqueue_scripts', function ( $hook ) {   // 2.4.1: the widget's styles (were inline)
            if ( $hook === 'index.php' ) wp_enqueue_style( 'sentry-dashboard-widget', SENTRY_URL . 'admin/css/dashboard-widget.css', [], SENTRY_ASSET_VER );
        } );

    }
    

    /**
     * Register the dashboard widget.
     */
    public static function register_widget() {
        if ( ! current_user_can( 'manage_options' ) ) return;   // 2.4.10: studio figures and email addresses are for administrators only
        wp_add_dashboard_widget(
            'sentry_studio_at_a_glance',
            '⭐ Studio at a Glance',
            [ __CLASS__, 'render_widget' ]
        );
    }

    /**
     * Render the widget content.
     */
    public static function render_widget() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;
        $p = $wpdb->prefix;

        // ─── Counts (last 7 days) ───────────────────────────────
        $seven_days_ago = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );

        $new_regs = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE created_at >= %s",
            $wpdb->sentry_registrations, $seven_days_ago
        ) );

        // 2.4.1: other plugins add their own counts (Studio Sentry Pro: pre-registrations).
        // Each is [ 'num' => int, 'label' => string, 'sub' => string, 'color' => '#hex' ].
        $extra_stats = (array) apply_filters( 'sentry_glance_stats', [], $seven_days_ago );

        $contact_table = $wpdb->sentry_contact_submissions;
        $table_exists  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $contact_table ) );
        $new_messages  = 0;
        $unread_messages = 0;
        if ( $table_exists ) {
            $new_messages = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE created_at >= %s",
                $wpdb->sentry_contact_submissions, $seven_days_ago
            ) );
            $unread_messages = (int) $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_read = 0", $wpdb->sentry_contact_submissions )
            );
        }

        // ─── Today's classes ────────────────────────────────────
        $today_dow = (int) current_time( 'w' ); // 0=Sun, 6=Sat, site timezone (1.15.0)
        $todays_classes = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.title, s.start_time, s.end_time, s.location, c.category
             FROM %i s
             JOIN %i c ON s.class_id = c.id
             WHERE s.day_of_week = %d AND c.is_active = 1
             ORDER BY s.start_time ASC",
            $wpdb->sentry_sessions, $wpdb->sentry_classes, $today_dow
        ) );

        // ─── Email problems (last 30 days) ──────────────────────
        // Studio Manager's own log (did wp_mail accept it) plus the Graph transport log
        // (did Microsoft accept it), when the shared mailer's table is in this database.
        $since_30 = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
        $failed_emails = $wpdb->get_results( $wpdb->prepare(
            "SELECT recipient_email, email_type, subject, error_message, sent_at
             FROM %i WHERE status = 'FAILED' AND sent_at >= %s
             ORDER BY sent_at DESC LIMIT 5",
            $wpdb->sentry_email_log, $since_30
        ) );
        $failed_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = 'FAILED' AND sent_at >= %s",
            $wpdb->sentry_email_log, $since_30
        ) );
        $graph_failed = [];
        $graph_failed_count = 0;
        foreach ( [ $p . 'mail_log', 'sentry_mail_log', 'mail_log' ] as $mail_table ) {
            if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $mail_table ) ) ) ) continue;
            // 2.5.3: only the log of the mailer this knows; another plugin's table of the same name is not read
            if ( array_diff( [ 'to_email', 'subject', 'error_message', 'status', 'created_at' ], $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $mail_table ) ) ) ) continue;
            $graph_failed = $wpdb->get_results( $wpdb->prepare(
                "SELECT to_email, subject, error_message, created_at FROM %i
                 WHERE status <> 'accepted' AND created_at >= %s ORDER BY created_at DESC LIMIT 5",
                $mail_table, $since_30
            ) );
            $graph_failed_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE status <> 'accepted' AND created_at >= %s", $mail_table, $since_30
            ) );
            break;
        }
        $email_problems = $failed_count + $graph_failed_count;

        // ─── Season mode ────────────────────────────────────────
        $season_mode = 'unknown';
        if ( class_exists( 'Sentry_Settings' ) && method_exists( 'Sentry_Settings', 'get_season_mode' ) ) {
            $season_mode = Sentry_Settings::get_season_mode();
        }

        // 2.4.1: other plugins name their own modes (Studio Sentry Pro: 'prereg')
        $mode_labels = (array) apply_filters( 'sentry_glance_mode_labels', [
            'registration' => [ 'label' => 'Registration Open',   'color' => '#27ae60' ],
            'closed'       => [ 'label' => 'Registration Closed', 'color' => '#888888' ],
        ] );
        $mode_info = $mode_labels[ $season_mode ] ?? [ 'label' => 'Unknown', 'color' => '#888' ];

        $day_names = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];

        // ─── Render ─────────────────────────────────────────────
        ?>
        

        <div class="sentry-glance">
            <!-- Season Status -->
            <div class="sentry-glance-mode">
                <span class="sentry-glance-mode-dot" style="background:<?php echo esc_attr( $mode_info['color'] ); ?>;"></span>
                <strong><?php echo esc_html( $mode_info['label'] ); ?></strong>
            </div>

            <!-- Stats Grid -->
            <div class="sentry-glance-grid">
                <div class="sentry-glance-stat">
                    <div class="num" style="color:<?php echo $new_regs > 0 ? '#7C3AED' : '#333'; ?>;">
                        <?php echo (int) $new_regs; ?>
                    </div>
                    <div class="label">New Registrations</div>
                    <div class="label" style="color:#aaa;">last 7 days</div>
                </div>
                <?php foreach ( $extra_stats as $st ) : $st = (array) $st; ?>
                <div class="sentry-glance-stat">
                    <div class="num" style="color:<?php echo esc_attr( ! empty( $st['num'] ) && ! empty( $st['color'] ) ? sanitize_hex_color( $st['color'] ) : '#333' ); ?>;">
                        <?php echo (int) ( $st['num'] ?? 0 ); ?>
                    </div>
                    <div class="label"><?php echo esc_html( $st['label'] ?? '' ); ?></div>
                    <div class="label" style="color:#aaa;"><?php echo esc_html( $st['sub'] ?? '' ); ?></div>
                </div>
                <?php endforeach; ?>
                <div class="sentry-glance-stat">
                    <div class="num" style="color:<?php echo $unread_messages > 0 ? '#e67e22' : '#333'; ?>;">
                        <?php echo (int) $unread_messages; ?>
                    </div>
                    <div class="label">Unread Messages</div>
                    <div class="label" style="color:#aaa;">
                        <?php if ( $new_messages > 0 ) : ?>
                            <?php echo (int) $new_messages; ?> this week
                        <?php else : ?>
                            contact form
                        <?php endif; ?>
                    </div>
                </div>
                <div class="sentry-glance-stat">
                    <div class="num"><?php echo count( $todays_classes ); ?></div>
                    <div class="label">Classes Today</div>
                    <div class="label" style="color:#aaa;"><?php echo esc_html( $day_names[ $today_dow ] ); ?></div>
                </div>
                <div class="sentry-glance-stat">
                    <div class="num" style="color:<?php echo $email_problems > 0 ? '#C62828' : '#333'; ?>;"><?php echo (int) $email_problems; ?></div>
                    <div class="label">Failed Emails</div>
                    <div class="label" style="color:#aaa;">last 30 days</div>
                </div>
            </div>
            <!-- Email problems: shown only when something failed, so it is noticed right away -->
            <?php if ( $email_problems > 0 ) : ?>
            <div class="sentry-glance-section sentry-glance-problem">
                <h4>Emails That Did Not Send</h4>
                <?php foreach ( $failed_emails as $f ) : ?>
                <div class="sentry-glance-row">
                    <span>
                        <strong><?php echo esc_html( $f->recipient_email ); ?></strong>
                        &nbsp;<span class="sentry-glance-badge" style="background:#f0f0f0;color:#666;"><?php echo esc_html( str_replace( '_', ' ', $f->email_type ?: 'notice' ) ); ?></span>
                        <span class="why"><?php echo esc_html( $f->subject ); ?><?php echo $f->error_message ? ' — ' . esc_html( $f->error_message ) : ''; ?></span>
                    </span>
                    <span class="when"><?php echo esc_html( gmdate( 'M j, g:i A', strtotime( $f->sent_at ) ) ); ?></span>
                </div>
                <?php endforeach; ?>
                <?php foreach ( $graph_failed as $f ) : ?>
                <div class="sentry-glance-row">
                    <span>
                        <strong><?php echo esc_html( $f->to_email ); ?></strong>
                        &nbsp;<span class="sentry-glance-badge" style="background:#f0f0f0;color:#666;">mail server</span>
                        <span class="why"><?php echo esc_html( $f->subject ); ?><?php echo $f->error_message ? ' — ' . esc_html( $f->error_message ) : ''; ?></span>
                    </span>
                    <span class="when"><?php echo esc_html( gmdate( 'M j, g:i A', strtotime( $f->created_at ) ) ); ?></span>
                </div>
                <?php endforeach; ?>
                <p class="note">These families did not get their email. Contact them another way.</p>
            </div>
            <?php endif; ?>

            <!-- Today's Schedule -->
            <?php if ( ! empty( $todays_classes ) ) : ?>
            <div class="sentry-glance-section">
                <h4>Today's Schedule — <?php echo esc_html( $day_names[ $today_dow ] ); ?></h4>
                <?php foreach ( $todays_classes as $cls ) : ?>
                <div class="sentry-glance-row">
                    <span>
                        <strong><?php echo esc_html( $cls->title ); ?></strong>
                        <?php if ( $cls->category ) : ?>
                            <span class="sentry-glance-badge" style="background:#f0f0f0;color:#666;margin-left:6px;"><?php echo esc_html( $cls->category ); ?></span>
                        <?php endif; ?>
                    </span>
                    <span style="color:#666;white-space:nowrap;">
                        <?php echo esc_html( gmdate( 'g:i', strtotime( $cls->start_time ) ) ); ?> – <?php echo esc_html( gmdate( 'g:i A', strtotime( $cls->end_time ) ) ); ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php do_action( 'sentry_glance_sections' ); /* 2.4.1: other plugins' sections (Studio Sentry Pro: Coming Up) */ ?>

            <!-- Quick Links -->
            <div class="sentry-glance-links">
                <a class="is-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-scheduler' ) ); ?>">Studio Dashboard</a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-registrations' ) ); ?>">Registrations</a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-contact' ) ); ?>">Messages</a>
                <?php
                // 2.4.1: other plugins add their own links (Studio Sentry Pro: Events, Email Log)
                do_action( 'sentry_glance_links', $email_problems );
                Sentry_Pro_Prompts::widget_link();
                ?>
            </div>
        </div>
        <?php
    }
}
