<?php
/**
 * Studio Sentry › Payments (1.21.0): online payments, with refunds.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts
global $wpdb;
$filter = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
$rows = $filter
    ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT 200", $wpdb->sentry_payments, $filter ) )
    : $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status <> 'open' OR created_at > DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY id DESC LIMIT 200", $wpdb->sentry_payments ) );
$labels = [
    'open' => [ '#757575', 'Waiting for payment' ], 'processing' => [ '#F9A825', 'Bank payment clearing' ],
    'paid' => [ '#2E7D32', 'Paid' ], 'failed' => [ '#C62828', 'Failed' ], 'expired' => [ '#9E9E9E', 'Not completed' ],
    'refunded' => [ '#6A1B9A', 'Refunded' ], 'partially_refunded' => [ '#6A1B9A', 'Partly refunded' ],
];
$money = [ 'Sentry_Payments', 'money' ];
?>
<div class="wrap sentry-admin-wrap">
    <h1>Payments</h1>
    <?php echo wp_kses_post( Sentry_Payments::flash_html() ); /* 2.4.10: messages are kept on the server, not in the address */ ?>

    <p>
        <a href="?page=sentry-payments" <?php echo $filter === '' ? 'style="font-weight:700"' : ''; ?>>All</a> ·
        <?php foreach ( [ 'paid', 'processing', 'refunded', 'partially_refunded', 'failed', 'expired' ] as $f ) : ?>
            <a href="?page=sentry-payments&status=<?php echo esc_attr( $f ); ?>" <?php echo $filter === $f ? 'style="font-weight:700"' : ''; ?>><?php echo esc_html( $labels[ $f ][1] ); ?></a> ·
        <?php endforeach; ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-settings&tab=payments' ) ); ?>">Payment settings</a>
    </p>

    <table class="widefat striped">
        <thead><tr><th>Date</th><th>Student</th><th>Family email</th><th>Amount</th><th>Method</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if ( ! $rows ) : ?>
            <tr><td colspan="7">No online payments yet.</td></tr>
        <?php endif; ?>
        <?php foreach ( (array) $rows as $r ) :
            $lab = $labels[ $r->status ] ?? [ '#757575', $r->status ];
            $left = (int) $r->amount_cents - (int) $r->refunded_cents; ?>
            <tr>
                <td><?php echo esc_html( mysql2date( 'M j, Y g:i a', $r->created_at ) ); ?></td>
                <td><?php echo esc_html( $r->student_name ); ?></td>
                <td><?php echo esc_html( $r->email ); ?></td>
                <td><?php echo esc_html( $money( $r->amount_cents ) ); ?><?php if ( (int) $r->refunded_cents ) echo '<br><small>refunded ' . esc_html( $money( $r->refunded_cents ) ) . '</small>'; ?></td>
                <td><?php echo esc_html( $r->method ? str_replace( [ 'us_bank_account', '_' ], [ 'bank', ' ' ], $r->method ) : '' ); ?></td>
                <td><span style="color:<?php echo esc_attr( $lab[0] ); ?>;font-weight:600;"><?php echo esc_html( $lab[1] ); ?></span><?php if ( (int) $r->disputed ) echo ' <strong style="color:#C62828;">· disputed</strong>'; ?></td>
                <td>
                    <?php if ( $r->receipt_url ) : ?><a href="<?php echo esc_url( $r->receipt_url ); ?>" target="_blank" rel="noopener">Receipt</a><?php endif; ?>
                    <?php if ( in_array( $r->status, [ 'open', 'expired', 'failed' ], true ) ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-left:8px;">
                            <input type="hidden" name="action" value="sentry_pay_relink">
                            <input type="hidden" name="payment_id" value="<?php echo (int) $r->id; ?>">
                            <?php wp_nonce_field( 'sentry_pay_relink' ); ?>
                            <button class="button button-small">Send a new payment link</button>
                        </form>
                    <?php endif; ?>
                    <?php if ( in_array( $r->status, [ 'paid', 'partially_refunded' ], true ) && $left > 0 ) : ?>
                        <details style="display:inline-block;margin-left:8px;"><summary style="cursor:pointer;color:#2271b1;">Refund</summary>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:6px;" data-sentry-confirm="Refund this amount to the family? This cannot be undone.">
                                <input type="hidden" name="action" value="sentry_pay_refund">
                                <input type="hidden" name="payment_id" value="<?php echo (int) $r->id; ?>">
                                <?php wp_nonce_field( 'sentry_pay_refund' ); ?>
                                $<input type="text" inputmode="decimal" name="amount" value="<?php echo esc_attr( number_format( $left / 100, 2, '.', '' ) ); ?>" style="width:80px;">
                                <button class="button button-small">Refund</button>
                                <br><small style="color:#666;"><?php echo $r->mode === 'own' ? "Stripe's fee is not returned on a refund." : "Stripe's fee and Studio Sentry's " . esc_html( Sentry_Pay_Client::fee_label() ) . " are not returned on a refund."; ?></small>
                            </form>
                        </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p style="color:#666;font-size:13px;margin-top:12px;">Disputes, payouts and Stripe's own reports are in your <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener">Stripe Dashboard ↗</a>.</p>
</div>
