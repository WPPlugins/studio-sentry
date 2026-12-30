<?php
/**
 * Admin view: Contact Form Submissions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts

global $wpdb;
$table = $wpdb->sentry_contact_submissions;

// ─── Handle actions ─────────────────────────────────────────────────
$action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : 'list';
$id     = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;

// Handle delete
if ( $action === 'delete' && $id && check_admin_referer( 'sentry_delete_contact_' . $id ) ) {
    $wpdb->delete( $table, [ 'id' => $id ], [ '%d' ] );
    echo '<div class="notice notice-success"><p>Message deleted.</p></div>';
    $action = 'list';
}

// Handle mark read/unread
if ( $action === 'mark_read' && $id && check_admin_referer( 'sentry_read_contact_' . $id ) ) {
    $wpdb->update( $table, [ 'is_read' => 1 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
    $action = 'list';
}
if ( $action === 'mark_unread' && $id && check_admin_referer( 'sentry_unread_contact_' . $id ) ) {
    $wpdb->update( $table, [ 'is_read' => 0 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
    $action = 'list';
}
?>

<div class="wrap" style="max-width:1600px;">

<?php if ( $action === 'view' && $id ) : ?>
    <?php
    $msg = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_contact_submissions, $id ) );
    if ( ! $msg ) {
        echo '<div class="notice notice-error"><p>Message not found.</p></div>';
    } else {
        // Auto-mark as read when viewing
        if ( ! $msg->is_read ) {
            $wpdb->update( $table, [ 'is_read' => 1 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
        }
    ?>
    <h1 style="margin-bottom:4px;">
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-contact' ) ); ?>" style="text-decoration:none;">&larr; Back to Messages</a>
    </h1>

    <div style="background:#fff;border:1px solid #ddd;border-radius:5px;padding:24px;margin-top:16px;max-width:800px;">
        <div style="display:grid;grid-template-columns:100px 1fr;gap:12px 16px;font-size:0.95rem;">
            <div style="font-weight:600;color:#666;">From</div>
            <div><?php echo esc_html( $msg->name ); ?></div>

            <div style="font-weight:600;color:#666;">Email</div>
            <div><a href="mailto:<?php echo esc_attr( $msg->email ); ?>"><?php echo esc_html( $msg->email ); ?></a></div>

            <?php if ( ! empty( $msg->phone ) ) : ?>
            <div style="font-weight:600;color:#666;">Phone</div>
            <div><a href="tel:<?php echo esc_attr( $msg->phone ); ?>"><?php echo esc_html( $msg->phone ); ?></a></div>
            <?php endif; ?>

            <?php if ( ! empty( $msg->subject ) ) : ?>
            <div style="font-weight:600;color:#666;">Subject</div>
            <div><?php echo esc_html( $msg->subject ); ?></div>
            <?php endif; ?>

            <div style="font-weight:600;color:#666;">Received</div>
            <div><?php echo esc_html( gmdate( 'F j, Y \a\t g:i A', strtotime( $msg->created_at ) ) ); ?></div>
        </div>

        <hr style="margin:20px 0;border:none;border-top:1px solid #e0e0e0;">

        <div style="font-size:0.95rem;line-height:1.7;white-space:pre-wrap;"><?php echo esc_html( $msg->message ); ?></div>

        <div style="margin-top:24px;display:flex;gap:12px;">
            <a href="mailto:<?php echo esc_attr( rawurlencode( sanitize_email( $msg->email ) ) ); ?>?subject=<?php echo esc_attr( rawurlencode( 'Re: ' . ( $msg->subject ?: 'Your message to ' . Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) ) ) ) ); ?>"
               class="button button-primary">Reply via Email</a>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sentry-contact&action=delete&id=' . $msg->id ), 'sentry_delete_contact_' . $msg->id ) ); ?>"
               class="button" style="color:#c0392b;"
               data-sentry-confirm="Delete this message permanently?">Delete</a>
        </div>
    </div>
    <?php } ?>

<?php else : ?>
    <?php
    // ─── List view ──────────────────────────────────────────────
    $filter = isset( $_GET['filter'] ) ? sanitize_text_field( wp_unslash( $_GET['filter'] ) ) : 'all';

    $read = $filter === 'unread' ? 0 : ( $filter === 'read' ? 1 : -1 );   // -1 = every message
    $submissions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %d = -1 OR is_read = %d ) ORDER BY created_at DESC LIMIT 200", $wpdb->sentry_contact_submissions, $read, $read ) );

    $total_count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_contact_submissions ) );
    $unread_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_read = 0", $wpdb->sentry_contact_submissions ) );
    ?>

    <h1>Contact Messages</h1>
    <p style="color:#666;margin-top:-8px;">Messages submitted through the contact form on your website.</p>

    <!-- Filter tabs -->
    <div style="margin:16px 0;display:flex;gap:8px;">
        <?php
        $tabs = [
            'all'    => "All ({$total_count})",
            'unread' => "Unread ({$unread_count})",
            'read'   => 'Read',
        ];
        foreach ( $tabs as $key => $label ) :
            $active = ( $filter === $key ) ? 'background:#7C3AED;color:#fff;' : 'background:#f0f0f0;color:#333;';
        ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-contact&filter=' . $key ) ); ?>"
               style="<?php echo esc_attr( $active ); ?> padding:6px 16px;border-radius:4px;text-decoration:none;font-size:0.85rem;font-weight:500;">
                <?php echo esc_html( $label ); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ( empty( $submissions ) ) : ?>
        <div style="background:#fff;border:1px solid #ddd;border-radius:5px;padding:40px;text-align:center;color:#888;margin-top:16px;">
            <?php if ( $filter === 'unread' ) : ?>
                No unread messages. You're all caught up!
            <?php else : ?>
                No contact form submissions yet.
            <?php endif; ?>
        </div>
    <?php else : ?>
        <table class="wp-list-table widefat striped" style="margin-top:8px;">
            <thead>
                <tr>
                    <th style="width:30px;"></th>
                    <th style="width:180px;">Name</th>
                    <th style="width:200px;">Email</th>
                    <th>Subject / Message</th>
                    <th style="width:150px;">Received</th>
                    <th style="width:80px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $submissions as $s ) :
                    $is_unread = ! $s->is_read;
                    $bold = $is_unread ? 'font-weight:700;' : '';
                    $preview = wp_trim_words( $s->message, 12, '…' );
                    $subject_display = ! empty( $s->subject ) ? $s->subject : $preview;
                ?>
                <tr<?php echo $is_unread ? ' style="background:#fef9e7;"' : ''; ?>>
                    <td style="text-align:center;">
                        <?php if ( $is_unread ) : ?>
                            <span title="Unread" style="color:#e67e22;font-size:1.2rem;">●</span>
                        <?php endif; ?>
                    </td>
                    <td style="<?php echo esc_attr( $bold ); ?>">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-contact&action=view&id=' . $s->id ) ); ?>" style="text-decoration:none;">
                            <?php echo esc_html( $s->name ); ?>
                        </a>
                    </td>
                    <td>
                        <a href="mailto:<?php echo esc_attr( $s->email ); ?>" style="font-size:0.9rem;"><?php echo esc_html( $s->email ); ?></a>
                        <?php if ( $s->phone ) : ?>
                            <br><span style="font-size:0.8rem;color:#888;"><?php echo esc_html( $s->phone ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td style="<?php echo esc_attr( $bold ); ?>">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-contact&action=view&id=' . $s->id ) ); ?>" style="text-decoration:none;color:#333;">
                            <?php echo esc_html( $subject_display ); ?>
                        </a>
                    </td>
                    <td style="font-size:0.85rem;color:#666;">
                        <?php
                        $diff = time() - strtotime( $s->created_at );
                        if ( $diff < 3600 ) {
                            echo (int) floor( $diff / 60 ) . ' min ago';
                        } elseif ( $diff < 86400 ) {
                            echo (int) floor( $diff / 3600 ) . ' hours ago';
                        } elseif ( $diff < 604800 ) {
                            echo (int) floor( $diff / 86400 ) . ' days ago';
                        } else {
                            echo esc_html( gmdate( 'M j, Y', strtotime( $s->created_at ) ) );
                        }
                        ?>
                    </td>
                    <td>
                        <?php if ( $is_unread ) : ?>
                            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sentry-contact&action=mark_read&id=' . $s->id ), 'sentry_read_contact_' . $s->id ) ); ?>"
                               title="Mark as read" style="text-decoration:none;">✓</a>
                        <?php else : ?>
                            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sentry-contact&action=mark_unread&id=' . $s->id ), 'sentry_unread_contact_' . $s->id ) ); ?>"
                               title="Mark as unread" style="text-decoration:none;">○</a>
                        <?php endif; ?>
                        &nbsp;
                        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sentry-contact&action=delete&id=' . $s->id ), 'sentry_delete_contact_' . $s->id ) ); ?>"
                           title="Delete" style="color:#c0392b;text-decoration:none;font-size:1.1rem;"
                           data-sentry-confirm="Delete this message?">✕</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- Shortcode reference -->
    <div style="background:#fff;border:1px solid #ddd;border-radius:5px;padding:16px 20px;margin-top:24px;max-width:700px;">
        <h3 style="margin:0 0 8px;font-size:0.95rem;">Contact Form Shortcode</h3>
        <p style="margin:0;font-size:0.9rem;color:#666;">
            Place <code>[sentry_contact]</code> on any page to display the contact form.
            Messages will appear here automatically.
        </p>
    </div>

<?php endif; ?>

</div>
