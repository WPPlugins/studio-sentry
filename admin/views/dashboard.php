<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts
global $wpdb;

$season_mode  = Sentry_Settings::get_season_mode();
$season_label = Sentry_Settings::get_season_label();
$override     = Sentry_Settings::get( 'season_override', 'auto' );

// Mode label
// 2.4.1: other plugins name their own modes (Studio Sentry Pro: 'prereg')
$mode_labels = (array) apply_filters( 'sentry_season_mode_labels', [
    'registration' => 'Registration',
    'closed'       => 'Closed',
] );
$mode_label = $mode_labels[ $season_mode ] ?? ucfirst( $season_mode );

// Stats
$total_classes  = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_active = 1", $wpdb->sentry_classes ) );
$total_dancers  = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_students ) );
$total_regs     = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_registrations ) );

// New registrations in last 30 days
$new_regs_30d = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", $wpdb->sentry_registrations ) );

// Today's day of week (PHP: 0=Sun)
$today_dow = (int) current_time( 'w' ); // site timezone (1.15.0)
$days_list = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];
$today_name = $days_list[ $today_dow ];

$todays_classes = $wpdb->get_results( $wpdb->prepare(
    "SELECT s.*, c.title AS class_title, c.category, c.id AS class_id
     FROM %i s
     JOIN %i c ON s.class_id = c.id
     WHERE s.day_of_week = %d AND c.is_active = 1
     ORDER BY s.start_time",
    $wpdb->sentry_sessions, $wpdb->sentry_classes, $today_dow
) );

// Recent activity, newest first. 2.4.1: other plugins add their own records
// (Studio Sentry Pro: pre-registrations); each row is name, email, url, badge, badge_style, details, created_at.
$recent_all = [];
$reg_url    = admin_url( 'admin.php?page=sentry-registrations' );
foreach ( (array) $wpdb->get_results(
    $wpdb->prepare( "SELECT r.id, r.status, r.created_at, d.first_name, d.last_name, co.email, c.title AS class_title
     FROM %i r
     JOIN %i d ON r.student_id = d.id
     JOIN %i co ON r.contact_id = co.id
     JOIN %i s ON r.session_id = s.id
     JOIN %i c ON s.class_id = c.id
     ORDER BY r.created_at DESC LIMIT 10", $wpdb->sentry_registrations, $wpdb->sentry_students, $wpdb->sentry_contacts, $wpdb->sentry_sessions, $wpdb->sentry_classes )
) as $r ) {
    $recent_all[] = [
        'name' => $r->first_name . ' ' . $r->last_name, 'email' => $r->email, 'url' => $reg_url . '&edit=' . $r->id,
        'badge' => $r->status, 'badge_class' => strtolower( $r->status ), 'badge_style' => '',
        'details' => $r->class_title, 'created_at' => $r->created_at,
    ];
}
$recent_all = (array) apply_filters( 'sentry_dashboard_recent', $recent_all, 10 );
usort( $recent_all, function( $a, $b ) { return strtotime( $b['created_at'] ) - strtotime( $a['created_at'] ); } );
$recent_all = array_slice( $recent_all, 0, 10 );

// Classes where every session is full (no spots left)
$full_classes = 0;
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT s.class_id, s.max_capacity, s.current_enrolled, s.spots_left FROM %i s JOIN %i c ON c.id = s.class_id WHERE c.is_active = 1", $wpdb->sentry_sessions, $wpdb->sentry_classes ) ) as $row ) {
    $by_class[ $row->class_id ][] = Sentry_Registration::spots_left( $row );
}
foreach ( $by_class ?? [] as $left ) { if ( max( $left ) <= 0 ) $full_classes++; }

$class_url  = admin_url( 'admin.php?page=sentry-classes' );
?>

<div class="wrap sentry-admin-wrap">
    <h1>Studio Dashboard</h1>

    <?php Sentry_Health::render_card(); ?>

    <!-- Info Bar -->
    <div class="sentry-notice info" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
        <strong>Currently Accepting:</strong>
        <span style="font-weight:700; color:<?php echo $season_mode === 'closed' ? '#C62828' : '#2E7D32'; ?>;">
            <?php echo esc_html( $mode_label ); ?>
        </span>
        <?php if ( $override !== 'auto' ) : ?>
            <span style="color:#E65100; font-weight:600;">(Override Active)</span>
        <?php endif; ?>
        &nbsp;|&nbsp;
        <strong><?php echo esc_html( Sentry_Studio_Type::label( 'year' ) ); ?>:</strong> <?php echo esc_html( $season_label ); ?>
        &nbsp;|&nbsp;
        <strong>Plugin:</strong> Studio Sentry v<?php echo esc_html( SENTRY_VERSION ); ?> by <a href="https://www.dotcomtek.com" target="_blank" rel="noopener" style="color:#7C3AED; text-decoration:none; font-weight:600;">Dot Com Technologies</a>
    </div>

    <!-- Stat Cards: every card is a link to its section, and all cards are the same height (1.10.4) -->
    <?php
    $cards = [
        [ 'url' => $reg_url . '&tab=current', 'color' => '#7C3AED', 'num' => (int) $new_regs_30d, 'label' => 'New Registrations', 'sub' => 'Last 30 days', 'tip' => 'Open Registrations' ],
        [ 'url' => $reg_url . '&tab=current', 'color' => '#4CAF50', 'num' => (int) $total_regs, 'label' => 'Registrations',
          'sub' => $season_mode === 'registration' ? 'Accepting new' : 'On file', 'ok' => $season_mode === 'registration', 'tip' => 'Open Registrations' ],
        [ 'url' => $class_url, 'color' => '#FF9800', 'num' => (int) $total_classes, 'label' => 'Active Classes',
          'sub' => $full_classes ? $full_classes . ' full' : 'On the website', 'tip' => 'Open Classes' ],
        [ 'url' => $reg_url . '&tab=students', 'color' => '#0D47A1', 'num' => (int) $total_dancers, 'label' => 'Students', 'sub' => 'On file', 'tip' => 'Open View All students' ],
    ];
    // 2.4.1: other plugins add their own cards (Studio Sentry Pro: Pre-Registrations, Wait List)
    $cards = array_values( (array) apply_filters( 'sentry_dashboard_cards', $cards, $season_mode ) );
    ?>
    <div class="sentry-stats-grid sentry-dash-cards">
        <?php foreach ( $cards as $c ) : ?>
            <a class="sentry-stat-card sentry-dash-card" href="<?php echo esc_url( $c['url'] ); ?>" style="border-left-color:<?php echo esc_attr( $c['color'] ); ?>;" title="<?php echo esc_attr( $c['tip'] ); ?>">
                <span class="sentry-stat-number"><?php echo (int) $c['num']; ?><?php if ( ! empty( $c['ok'] ) ) : ?> <span class="sentry-dash-ok">&#10003;</span><?php endif; ?></span>
                <span class="sentry-stat-label"><?php echo esc_html( $c['label'] ); ?></span>
                <span class="sentry-dash-sub<?php echo ! empty( $c['ok'] ) ? ' ok' : ''; ?><?php echo ! empty( $c['warn'] ) ? ' warn' : ''; ?>"><?php echo esc_html( $c['sub'] ); ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php Sentry_Pro_Prompts::dashboard_card(); /* 2.0.1: try Pro free (admins, Pro not on) */ ?>

    <!-- Two-column panel layout -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:8px;">
        <?php if ( ( $active_tab ?? '' ) !== 'hidden' ) : /* always show */ ?>

        <!-- LEFT: Recent Activity -->
        <div class="sentry-table-wrap">
            <div class="sentry-table-header">
                <h2>Recent Activity</h2>
                <a href="<?php echo esc_url( $reg_url ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">View All →</a>
            </div>
            <?php if ( empty( $recent_all ) ) : ?>
                <div class="sentry-empty-state">
                    <span class="dashicons dashicons-clipboard"></span>
                    <p>No registrations yet.</p>
                </div>
            <?php else : ?>
                <table class="sentry-table">
                    <thead><tr><th>Name</th><th>Type</th><th>Details</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach ( $recent_all as $item ) : ?>
                        <tr style="cursor:pointer;" data-sentry-href="<?php echo esc_url( $item['url'] ); ?>">
                            <td>
                                <strong><?php echo esc_html( $item['name'] ); ?></strong>
                                <br><small style="color:#888;"><?php echo esc_html( $item['email'] ); ?></small>
                            </td>
                            <td><span class="sentry-badge <?php echo esc_attr( $item['badge_class'] ?? '' ); ?>" style="<?php echo esc_attr( $item['badge_style'] ?? '' ); ?>"><?php echo esc_html( $item['badge'] ); ?></span></td>
                            <td><?php echo esc_html( $item['details'] ); ?></td>
                            <td><small><?php echo esc_html( gmdate( 'M j, g:i A', strtotime( $item['created_at'] ) ) ); ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- RIGHT: Today's Classes -->
        <div class="sentry-table-wrap">
            <div class="sentry-table-header">
                <h2>Today's Classes — <?php echo esc_html( $today_name ); ?></h2>
                <a href="<?php echo esc_url( $class_url ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">All Classes →</a>
            </div>
            <?php if ( empty( $todays_classes ) ) : ?>
                <div class="sentry-empty-state">
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <p>No classes scheduled for <?php echo esc_html( $today_name ); ?>.</p>
                </div>
            <?php else : ?>
                <table class="sentry-table">
                    <thead><tr><th>Time</th><th>Class</th><th>Enrolled</th><th>Location</th></tr></thead>
                    <tbody>
                    <?php foreach ( $todays_classes as $tc ) : ?>
                        <tr style="cursor:pointer;" data-sentry-href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-classes&edit_class=' . $tc->class_id ) ); ?>">
                            <td><strong><?php echo esc_html( gmdate( 'g:i', strtotime( $tc->start_time ) ) ); ?>–<?php echo esc_html( gmdate( 'g:i A', strtotime( $tc->end_time ) ) ); ?></strong></td>
                            <td>
                                <?php echo esc_html( $tc->class_title ); ?>
                                <br><small style="color:#888;"><?php echo esc_html( $tc->category ); ?></small>
                            </td>
                            <td>
                                <?php
                                $spots = Sentry_Registration::spots_left( $tc );
                                echo esc_html( $tc->current_enrolled . '/' . $tc->max_capacity );
                                if ( $spots <= 0 ) echo ' <span class="sentry-badge cancelled">FULL</span>';
                                elseif ( $spots <= 3 ) echo ' <span class="sentry-badge waitlisted">' . (int) $spots . ' left</span>';
                                ?>
                            </td>
                            <td><?php echo $tc->location ? esc_html( $tc->location ) : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php endif; ?>
    </div>
    <?php include __DIR__ . '/shortcode-reference.php'; ?>
</div>


