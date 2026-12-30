<?php
/**
 * Settings › Payments (1.21.0).
 */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts

$mode = Sentry_Payments::mode();

// Back from Stripe's onboarding (?sspay=...), or opening the tab while payments are on: ask the service for the
// account status if the saved one is old. With payments Off nothing is asked (2.5.0); Check again does it by hand.
$st = Sentry_Payments::status();
if ( $mode === 'connect' && Sentry_Pay_Client::is_enrolled() && ( isset( $_GET['sspay'] ) || ( Sentry_Payments::collect() !== 'off' && time() - (int) ( $st['checked_at'] ?? 0 ) > 300 ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Stripe's return address cannot carry a nonce; it only makes this screen read the account status again
    $fresh = Sentry_Payments::refresh_status();
    if ( ! is_wp_error( $fresh ) ) $st = $fresh;
}
$charges = (string) ( $st['charges_status'] ?? 'none' );
$collect = Sentry_Payments::collect();
$test    = $mode === 'own'
    ? Sentry_Payments::own()::ready() && ! Sentry_Payments::own()::is_live()
    : Sentry_Pay_Client::is_enrolled() && empty( Sentry_Pay_Client::site()['livemode'] );

$badge = [
    'none'             => [ '#9E9E9E', 'Not set up yet' ],
    'pending'          => [ '#F9A825', 'Stripe setup not finished' ],
    'restricted'       => [ '#C62828', 'Payments paused: Stripe needs information' ],
    'active_more_info' => [ '#2E7D32', 'Taking payments (Stripe has asked for more information)' ],
    'active'           => [ '#2E7D32', 'Ready to take payments' ],
][ $charges ] ?? [ '#9E9E9E', ucfirst( $charges ) ];
?>
<div class="sentry-notice info" style="font-size:14px; line-height:1.8;">
    <strong>💳 Payments</strong><?php if ( $test ) : ?> <span style="background:#FFF3E0;color:#E65100;border-radius:4px;padding:2px 8px;font-size:12px;font-weight:700;margin-left:6px;">TEST MODE</span><?php endif; ?><br>
    Families pay class fees online when they register. The money goes to your own Stripe account and Stripe pays it out to your bank.
</div>

<?php $sentry_flash = Sentry_Payments::flash_html(); /* 2.4.10: error text is kept on the server, not in the address */ ?>
<?php if ( $sentry_flash !== '' ) : ?>
    <?php echo wp_kses_post( $sentry_flash ); ?>
<?php elseif ( sanitize_key( wp_unslash( $_GET['sspay_msg'] ?? '' ) ) === 'saved' ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
?>
    <div class="sentry-notice success">Saved.</div>
<?php elseif ( sanitize_key( wp_unslash( $_GET['sspay_msg'] ?? '' ) ) === 'refreshed' ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
?>
    <div class="sentry-notice success">Status checked with Stripe and prices sent.</div>
<?php endif; ?>

<?php if ( $mode === 'none' ) : ?>
    <div class="sentry-card" style="background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:20px 24px;max-width:760px;">
        <h3 style="margin-top:0;">Online payments are switched off on this site</h3>
        <p>Families register and pay the studio directly.</p>
    </div>

<?php elseif ( $mode === 'own' ) : do_action( 'sentry_payments_own_card' );   // Bring your own Stripe, Studio Sentry Pro (2.0.0) ?>

<?php else : ?>
    <div class="sentry-card" style="background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:20px 24px;max-width:760px;margin-bottom:18px;">
        <p style="margin-top:0;font-size:13px;color:#666;">Your plan: <strong>Payments through Studio Sentry</strong>. Stripe charges 2.9% + 30¢ per card payment (0.8%, at most $5, by bank); Studio Sentry adds <?php echo esc_html( Sentry_Pay_Client::fee_text() ); ?>.</p>

        <h3 style="margin:6px 0 8px;display:flex;align-items:center;gap:10px;">
            <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( $badge[0] ); ?>;"></span>
            Stripe account: <?php echo esc_html( $badge[1] ); ?>
        </h3>

        <?php if ( ! empty( $st['requirements'] ) && $charges !== 'active' ) : ?>
            <p style="margin:6px 0;">Stripe still needs:</p>
            <ul style="margin:0 0 10px 18px;list-style:disc;">
                <?php $seen = []; foreach ( (array) $st['requirements'] as $r ) { $l = Sentry_Payments::requirement_label( $r['description'] ?? '' ); if ( isset( $seen[ $l ] ) ) continue; $seen[ $l ] = 1; echo '<li>' . esc_html( $l ) . ( ( $r['deadline'] ?? '' ) === 'past_due' ? ' <strong style="color:#C62828;">(needed now)</strong>' : '' ) . '</li>'; } ?>
            </ul>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
            <input type="hidden" name="action" value="sentry_pay_connect">
            <?php wp_nonce_field( 'sentry_pay_connect' ); ?>
            <?php if ( $charges === 'none' ) : ?>
                <?php if ( ! Sentry_Pay_Client::terms_covered() ) : ?>
                    <p style="margin:0 0 12px;"><label><input type="checkbox" name="sentry_pay_accept_terms" value="1" required> I agree to the <a href="<?php echo esc_url( Sentry_Pay_Client::TERMS_URL ); ?>" target="_blank" rel="noopener">Studio Sentry Pay terms</a>, including Studio Sentry's fee of 1% on each online payment, card or bank.</label></p>
                <?php endif; ?>
                <p style="margin:0 0 12px;color:#666;font-size:13px;">This sends the site's address, the studio name and the WordPress admin email (<?php echo esc_html( get_option( 'admin_email' ) ); ?>) to Studio Sentry Pay, which registers this site and gives the email to Stripe as the contact for your Stripe account.</p>
                <button class="button button-primary button-hero">Set up payments with Stripe</button>
                <p style="color:#666;font-size:13px;">Takes about 10 minutes on Stripe's own pages. Have your EIN (or SSN if you are a sole proprietor) and your bank details ready.</p>
            <?php elseif ( $charges !== 'active' ) : ?>
                <button class="button button-primary">Finish with Stripe</button>
            <?php else : ?>
                <button class="button">Update my details with Stripe</button>
            <?php endif; ?>
        </form>
        <?php if ( $charges !== 'none' ) : ?>
            <a class="button" href="https://dashboard.stripe.com/" target="_blank" rel="noopener">Open my Stripe Dashboard ↗</a>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
                <input type="hidden" name="action" value="sentry_pay_refresh">
                <?php wp_nonce_field( 'sentry_pay_refresh' ); ?>
                <button class="button-link" style="margin-left:8px;">Check again</button>
            </form>
        <?php endif; ?>
        <?php if ( Sentry_Pay_Client::is_enrolled() ) : ?>
            <details style="margin-top:14px;"><summary style="cursor:pointer;color:#666;font-size:13px;">Disconnect this site from Studio Sentry Pay</summary>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
                    <input type="hidden" name="action" value="sentry_pay_disconnect">
                    <?php wp_nonce_field( 'sentry_pay_disconnect' ); ?>
                    <p style="font-size:13px;color:#666;margin:0 0 8px;">Online payments stop and this site sends nothing more to the service. Your Stripe account and your payment records stay. Payments still under way, refunds and monthly tuition are no longer updated here, so finish those first. You can set up payments again later.</p>
                    <button class="button">Disconnect</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ( $mode !== 'none' ) :
    $account_ready = $mode === 'own' ? Sentry_Payments::own()::ready() : Sentry_Payments::can_charge();
?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sentry-card" style="background:#fff;border:1px solid #e5e5e5;border-radius:10px;padding:20px 24px;max-width:760px;">
        <input type="hidden" name="action" value="sentry_pay_save">
        <?php wp_nonce_field( 'sentry_pay_save' ); ?>
        <h3 style="margin-top:0;">Payment at registration</h3>
        <p><label><input type="radio" name="pay_collect" value="off" <?php checked( $collect, 'off' ); ?>> <strong>Off</strong>: families register as before and pay the studio directly.</label></p>
        <p><label><input type="radio" name="pay_collect" value="optional" <?php checked( $collect, 'optional' ); ?>> <strong>Optional</strong>: after registering, families can pay online or pay at the studio.</label></p>
        <p><label><input type="radio" name="pay_collect" value="required" <?php checked( $collect, 'required' ); ?>> <strong>Required</strong>: families go straight to payment. If they don't pay within 30 minutes, their place is released.</label></p>
        <p style="color:#666;font-size:13px;">Set each class's price and registration fee under <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-classes' ) ); ?>">Classes</a>. Classes without a price stay free to register.<?php if ( ! $account_ready ) : ?> Payment starts once <?php echo $mode === 'own' ? 'your Stripe key is saved' : 'your Stripe account is ready'; ?>.<?php endif; ?></p>
        <button class="button button-primary">Save</button>
        <a style="margin-left:12px;" href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-payments' ) ); ?>">See payments →</a>
    </form>
<?php endif; ?>
