<?php
/**
 * Online payments (1.21.0): families pay class fees on Stripe Checkout when they register.
 *
 * Two options, set by the studio's plan:
 *   connect - "Payments through Studio Sentry": the studio's own Stripe account, connected through
 *             DCT's Stripe platform (Studio Sentry Pay). DCT's fee is 0.5%, at most $2 on a bank payment (free plan: 1%, no cap).
 *   own     - "Bring your own Stripe": the studio's own restricted key, no fee (Sentry_Pay_Own in Studio Sentry Pro, through sentry_payments_own_provider; part of
 *             Studio Sentry Pro since 2.0.0; Pro switches the mode to 'own' through sentry_payments_mode).
 *
 * The money always goes to the studio's Stripe account. The central service decides the amount
 * from the price list this site syncs to it, never from the family's browser.
 *
 * Tables: {prefix}payments (one row per Checkout), {prefix}payment_events (event ids, for dedupe).
 * Registrations carry payment_status (none|due|processing|paid|failed|refunded|partially_refunded)
 * and payment_id.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Payments {

    const STATUS_OPTION = 'sentry_pay_status';   // last account status from the service
    const PRICES_HASH   = 'sentry_pay_prices_hash';

    public static function init() {
        add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
        add_action( 'admin_post_sentry_pay_connect', [ __CLASS__, 'handle_connect' ] );
        add_action( 'admin_post_sentry_pay_refresh', [ __CLASS__, 'handle_refresh' ] );
        add_action( 'admin_post_sentry_pay_disconnect', [ __CLASS__, 'handle_disconnect' ] );
        add_action( 'admin_post_sentry_pay_save', [ __CLASS__, 'handle_save' ] );
        add_action( 'admin_post_sentry_pay_refund', [ __CLASS__, 'handle_refund' ] );
        add_action( 'admin_post_sentry_pay_relink', [ __CLASS__, 'handle_relink' ] );
    }

    /* ─── Tables ────────────────────────────────────────────────────── */

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reference VARCHAR(64) NOT NULL,
            mode VARCHAR(10) NOT NULL DEFAULT 'connect',
            registration_ids VARCHAR(255) NOT NULL DEFAULT '',
            student_name VARCHAR(255) NOT NULL DEFAULT '',
            email VARCHAR(255) NOT NULL DEFAULT '',
            items TEXT,
            amount_cents INT(10) UNSIGNED NOT NULL DEFAULT 0,
            fee_cents INT(10) UNSIGNED NOT NULL DEFAULT 0,
            refunded_cents INT(10) UNSIGNED NOT NULL DEFAULT 0,
            currency CHAR(3) NOT NULL DEFAULT 'usd',
            status VARCHAR(24) NOT NULL DEFAULT 'open',
            method VARCHAR(32) DEFAULT NULL,
            disputed TINYINT(1) NOT NULL DEFAULT 0,
            checkout_session VARCHAR(255) DEFAULT NULL,
            checkout_url TEXT,
            payment_intent VARCHAR(64) DEFAULT NULL,
            receipt_url TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            paid_at DATETIME DEFAULT NULL,
            UNIQUE KEY uq_reference (reference),
            KEY idx_status (status),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_payments ) . $charset . ';' );
        dbDelta( $wpdb->prepare( "CREATE TABLE %i (
            event_id VARCHAR(80) NOT NULL,
            type VARCHAR(64) NOT NULL DEFAULT '',
            received_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (event_id)
        ) ", $wpdb->sentry_payment_events ) . $charset . ';' );
    }

    /* ─── Mode and settings ─────────────────────────────────────────── */

    /**
     * connect | own | none. Every site can take payments through Studio Sentry (2.0.0, D2). Studio
     * Sentry Pro switches a Bring your own Stripe plan to 'own'. Filter: sentry_payments_mode.
     */
    public static function mode() {
        $f = apply_filters( 'sentry_payments_mode', 'connect' );
        if ( $f === 'own' && ! self::own() ) $f = 'connect';
        return in_array( $f, [ 'connect', 'own', 'none' ], true ) ? $f : 'none';
    }

    /**
     * The Bring your own Stripe side (Studio Sentry Pro's Sentry_Pay_Own), as a class name, or '' when
     * Pro is not there. Filter: sentry_payments_own_provider.
     */
    public static function own() {
        $c = (string) apply_filters( 'sentry_payments_own_provider', '' );
        return ( $c !== '' && class_exists( $c ) ) ? $c : '';
    }

    /** off | optional | required: whether registration asks the family to pay. */
    public static function collect() {
        $v = (string) Sentry_Settings::get( 'pay_collect', 'off' );
        return in_array( $v, [ 'off', 'optional', 'required' ], true ) ? $v : 'off';
    }

    /**
     * 2.5.3: the Stripe account's status, as the service sends it: field => type (see Sentry_Guard::clean()).
     */
    const ACCOUNT_FIELDS = [
        'charges_status' => 'text', 'requirements_due' => 'int', 'card_payments' => 'text', 'summary' => 'text',
        'requirements'   => [ 'list' => [ 'fields' => [ 'description' => 'text', 'deadline' => 'text', 'from' => 'text', 'errors' => [ 'list' => 'text' ] ] ] ],
    ];

    /**
     * 2.5.3: a payment event: field => type. Only these are read from an event (with ACCOUNT_FIELDS); nothing else in it
     * reaches an add-on or the database. An add-on whose events hold more declares it with sentry_form_fields
     * ('payment_event'). The tuition and card fields are for Studio Sentry Pro.
     */
    const EVENT_FIELDS = [
        'event_id' => 'text', 'type' => 'text', 'reference' => 'text', 'status' => 'text', 'kind' => 'text', 'plan' => 'text',
        'amount_cents' => 'int', 'refunded_cents' => 'int', 'currency' => 'text', 'method' => 'text', 'disputed' => 'bool', 'livemode' => 'bool',
        'payment_intent' => 'text', 'checkout_session' => 'text', 'receipt_url' => 'url', 'paid_at' => 'int', 'registration_ids' => [ 'list' => 'id' ],
        'subscription_id' => 'text', 'invoice_id' => 'text', 'hosted_invoice_url' => 'url', 'invoice_pdf' => 'url', 'attempt_count' => 'int', 'seq' => 'int',
        'payments' => 'int', 'monthly_cents' => 'int', 'paid_count' => 'int', 'paid_cents' => 'int', 'first_charge_at' => 'int',
        'cancel_at' => 'int', 'stripe_cancel_at' => 'int', 'canceled_at' => 'int', 'cancel_at_period_end' => 'bool', 'cancellation_reason' => 'text',
        'card_kind' => 'text', 'card_label' => 'text', 'deposit_cents' => 'int', 'deposit_status' => 'text',
    ];

    /** Event fields that are only shown or linked: one that cannot be read is left out, and the payment is still recorded. */
    const EVENT_EXTRAS = [ 'receipt_url', 'hosted_invoice_url', 'invoice_pdf', 'card_label', 'summary', 'requirements', 'requirements_due', 'card_payments', 'registration_ids' ];

    public static function status() {
        $s = get_option( self::STATUS_OPTION, [] );
        return is_array( $s ) ? $s : [];
    }

    public static function can_charge() {
        $st = (string) ( self::status()['charges_status'] ?? '' );
        return in_array( $st, [ 'active', 'active_more_info' ], true );
    }

    /** True when registration should offer payment right now. */
    public static function enabled() {
        if ( self::collect() === 'off' ) return false;
        $mode = self::mode();
        if ( $mode === 'connect' ) return self::can_charge();
        if ( $mode === 'own' ) return self::own()::ready();
        return false;
    }

    /**
     * A Checkout page from whichever side this plan uses. Same reply either way:
     * [ session_id, url, amount_cents, fee_cents ] or WP_Error.
     */
    private static function create_page( $reference, array $items, array $reg_ids, $email, $hold, $back, $idempotency ) {
        list( $success, $cancel ) = self::return_links( $reference, $back );
        if ( self::mode() === 'own' ) {
            return self::page_reply( self::own()::checkout( $reference, $items, $email, $hold, $success, $cancel, $idempotency ) );
        }
        $ok = self::sync_prices();
        if ( is_wp_error( $ok ) ) return $ok;
        return self::page_reply( Sentry_Pay_Client::call( '/v1/checkout', [
            'reference'        => $reference,
            'items'            => $items,
            'registration_ids' => $reg_ids,
            'customer_email'   => $email,
            'hold_place'       => (bool) $hold,
            'success_url'      => $success,
            'cancel_url'       => $cancel,
        ] ) );
    }

    /** 2.5.3: the reply about a Checkout page, its fields checked. Without a page to go to it is an error. */
    private static function page_reply( $r ) {
        if ( is_wp_error( $r ) ) return $r;
        $r = (array) Sentry_Guard::clean( $r, [ 'fields' => [ 'session_id' => 'text', 'url' => 'url', 'amount_cents' => 'int', 'fee_cents' => 'int' ] ] );
        if ( Sentry_Guard::bad() || empty( $r['url'] ) ) return new WP_Error( 'sspay_bad_reply', 'The payments service sent an unexpected reply.' );
        return $r;
    }

    /** Refreshes the account status from the service. @return array|WP_Error */
    public static function refresh_status() {
        $r = Sentry_Pay_Client::call( '/v1/connect/status' );
        if ( is_wp_error( $r ) ) return $r;
        $r = (array) Sentry_Guard::clean( $r, [ 'fields' => self::ACCOUNT_FIELDS + [ 'fee_bps' => 'int', 'ach_cap_cents' => 'int', 'livemode' => 'bool' ] ] );   // 2.5.3
        if ( empty( $r['charges_status'] ) ) return new WP_Error( 'sspay_bad_reply', 'The payments service sent an unexpected reply.' );   // the saved status stays
        $r['checked_at'] = time();
        update_option( self::STATUS_OPTION, $r, false );
        return $r;
    }

    /* ─── Prices ────────────────────────────────────────────────────── */

    /** The studio's price list as sent to the service: class price and class registration fee. */
    public static function price_list() {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, price_cents, price_label, registration_fee_cents FROM %i WHERE is_active = 1", $wpdb->sentry_classes ) );
        $out = [];
        foreach ( (array) $rows as $c ) {
            if ( (int) $c->price_cents > 0 ) {
                $label = $c->title . ( $c->price_label !== null && $c->price_label !== '' ? ' (' . $c->price_label . ')' : '' );
                $out[] = [ 'ref' => 'class:' . (int) $c->id, 'label' => $label, 'amount_cents' => (int) $c->price_cents ];
            }
            if ( (int) $c->registration_fee_cents > 0 ) {
                $out[] = [ 'ref' => 'class:' . (int) $c->id . ':registration', 'label' => 'Registration fee: ' . $c->title, 'amount_cents' => (int) $c->registration_fee_cents ];
            }
        }
        return $out;
    }

    /** Sends the price list to the service when it changed (or always with $force). @return true|WP_Error */
    public static function sync_prices( $force = false ) {
        if ( self::mode() !== 'connect' ) return true;
        $list = self::price_list();
        $hash = md5( wp_json_encode( $list ) );
        if ( ! $force && get_option( self::PRICES_HASH ) === $hash ) return true;
        $r = Sentry_Pay_Client::call( '/v1/prices/sync', [ 'currency' => 'usd', 'prices' => $list ] );
        if ( is_wp_error( $r ) ) return $r;
        update_option( self::PRICES_HASH, $hash, false );
        return true;
    }

    public static function money( $cents ) {
        return '$' . number_format( ( (int) $cents ) / 100, 2 );
    }

    /* ─── Checkout at registration ──────────────────────────────────── */

    /**
     * After Sentry_Registration::submit(): works out what the family owes for the classes just
     * booked, records a payment and asks the service for a Checkout page.
     * Returns null when there is nothing to pay or payments are off; otherwise
     * [ 'url', 'amount', 'required', 'reference' ] or [ 'error' => message ].
     */
    public static function start_for_registration( array $reg_ids, array $data ) {
        if ( ! $reg_ids || ! self::enabled() ) return null;
        global $wpdb;
        $reg_ids = array_map( 'intval', $reg_ids );
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id AS reg_id, c.id AS class_id, c.title, c.price_cents, c.registration_fee_cents
            FROM %i r JOIN %i s ON s.id = r.session_id JOIN %i c ON c.id = s.class_id
            WHERE r.id IN (" . implode( ',', array_fill( 0, count( $reg_ids ), '%d' ) ) . ")",
                array_merge( [ $wpdb->sentry_registrations, $wpdb->sentry_sessions, $wpdb->sentry_classes ], $reg_ids ) ) );
        $items = [];
        $total = 0;
        $payable_regs = [];
        foreach ( (array) $rows as $r ) {
            if ( (int) $r->price_cents > 0 ) { $items[] = [ 'ref' => 'class:' . (int) $r->class_id, 'qty' => 1 ]; $total += (int) $r->price_cents; }
            if ( (int) $r->registration_fee_cents > 0 ) { $items[] = [ 'ref' => 'class:' . (int) $r->class_id . ':registration', 'qty' => 1 ]; $total += (int) $r->registration_fee_cents; }
            if ( (int) $r->price_cents > 0 || (int) $r->registration_fee_cents > 0 ) $payable_regs[] = (int) $r->reg_id;
        }
        if ( $total < 50 || ! $items ) return null;

        $reference = 'sp' . bin2hex( random_bytes( 8 ) );
        $wpdb->insert( $wpdb->sentry_payments, [
            'reference'        => $reference,
            'mode'             => self::mode(),
            'registration_ids' => implode( ',', $payable_regs ),
            'student_name'     => sanitize_text_field( trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ) ),
            'email'            => sanitize_email( $data['email'] ?? '' ),
            'items'            => wp_json_encode( $items ),
            'amount_cents'     => $total,
            'status'           => 'open',
        ] );
        $payment_id = (int) $wpdb->insert_id;
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET payment_status = 'due', payment_id = %d WHERE id IN (" . implode( ',', array_fill( 0, count( $payable_regs ), '%d' ) ) . ')', array_merge( [ $wpdb->sentry_registrations, $payment_id ], $payable_regs ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built from array_fill().

        $back = self::return_url( (string) ( $data['return_url'] ?? '' ) );
        $r = self::create_page( $reference, $items, $payable_regs, sanitize_email( $data['email'] ?? '' ), self::collect() === 'required', $back, 'sentry-co-' . $reference );
        if ( is_wp_error( $r ) ) {
            $wpdb->update( $wpdb->sentry_payments, [ 'status' => 'failed' ], [ 'id' => $payment_id ] );
            return [ 'error' => 'Online payment is not available right now. ' . ( self::collect() === 'required' ? 'Please contact the studio.' : 'You can pay the studio directly.' ) ];
        }
        $wpdb->update( $wpdb->sentry_payments, [
            'checkout_session' => sanitize_text_field( $r['session_id'] ?? '' ),
            'checkout_url'     => esc_url_raw( $r['url'] ?? '' ),
            'amount_cents'     => (int) ( $r['amount_cents'] ?? $total ),
            'fee_cents'        => (int) ( $r['fee_cents'] ?? 0 ),
        ], [ 'id' => $payment_id ] );

        return [
            'url'       => (string) ( $r['url'] ?? '' ),
            'amount'    => self::money( (int) ( $r['amount_cents'] ?? $total ) ),
            'required'  => self::collect() === 'required',
            'reference' => $reference,
        ];
    }

    /** Only send families back to a page on this site. */
    private static function return_url( $url ) {
        $home = wp_parse_url( home_url( '/' ) );
        $u = wp_parse_url( $url );
        if ( $url && ! empty( $u['host'] ) && strtolower( $u['host'] ) === strtolower( $home['host'] ?? '' ) ) {
            return remove_query_arg( [ 'sentry_payment', 'ref', self::RETURN_NONCE ], $url );
        }
        return home_url( '/registration/' );
    }

    /** 2.5.0: query argument of the key on a return link that staff made for a family. */
    const RETURN_KEY = 'sentry_rk';

    private static function return_key( $reference ) {
        return substr( wp_hash( 'sentry_return|' . $reference, 'nonce' ), 0, 32 );
    }

    /** 2.4.9: query argument and action of the nonce on the links Stripe sends a family back to. */
    const RETURN_NONCE = 'sentry_rn';

    /**
     * 2.4.9: the [ success, cancel ] addresses for a Checkout page, each with a nonce. The return page reads
     * nothing from the address bar unless the nonce checks out (WordPress.org review). Pro uses this too.
     */
    public static function return_links( $reference, $back ) {
        $args = [ 'ref' => $reference, self::RETURN_NONCE => wp_create_nonce( self::RETURN_NONCE ) ];
        // 2.5.0: a nonce belongs to the person who made it. When staff send a family a new payment link, the family
        // comes back signed out, so the link also carries a key for this one payment, made with the site's own salt.
        if ( is_user_logged_in() ) $args[ self::RETURN_KEY ] = self::return_key( $reference );
        return [
            add_query_arg( [ 'sentry_payment' => 'done' ] + $args, $back ),
            add_query_arg( [ 'sentry_payment' => 'cancelled' ] + $args, $back ),
        ];
    }

    /**
     * 2.4.9: what Stripe's return link says, once its nonce is checked: [ 'state', 'ref', 'session_id' ] with
     * empty strings on a normal visit or when the nonce is missing, wrong or expired (then the page shows the
     * form as usual; the payment itself is still recorded from Stripe's event).
     */
    public static function return_args() {
        $none  = [ 'state' => '', 'ref' => '', 'session_id' => '' ];
        $nonce = isset( $_GET[ self::RETURN_NONCE ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::RETURN_NONCE ] ) ) : '';
        if ( $nonce === '' ) return $none;
        if ( ! wp_verify_nonce( $nonce, self::RETURN_NONCE ) ) {
            $key = isset( $_GET[ self::RETURN_KEY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::RETURN_KEY ] ) ) : '';
            $ref = isset( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : '';
            if ( $key === '' || $ref === '' || ! hash_equals( self::return_key( $ref ), $key ) ) return $none;
        }
        return [
            'state'      => isset( $_GET['sentry_payment'] ) ? sanitize_key( wp_unslash( $_GET['sentry_payment'] ) ) : '',
            'ref'        => isset( $_GET['ref'] ) ? sanitize_text_field( wp_unslash( $_GET['ref'] ) ) : '',
            'session_id' => isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '',
        ];
    }

    /**
     * The payment row a family came back from Stripe for, only when the Checkout session id Stripe added to
     * the address matches: a bare reference in a shared link shows nothing personal. Null otherwise.
     */
    private static function returned_payment() {
        static $seen = [];
        $args = self::return_args();
        $ref  = $args['ref'];
        $sid  = $args['session_id'];
        if ( $ref === '' || $sid === '' ) return null;
        if ( array_key_exists( $ref . '|' . $sid, $seen ) ) return $seen[ $ref . '|' . $sid ];
        $seen[ $ref . '|' . $sid ] = null;
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE reference = %s", $wpdb->sentry_payments, $ref ) );
        if ( ! $row || ! $row->checkout_session || ! hash_equals( (string) $row->checkout_session, $sid ) ) return null;
        if ( $row->mode === 'own' && self::own() ) {
            self::own()::reconcile_return( $row, $sid );
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_payments, (int) $row->id ) );
        }
        $seen[ $ref . '|' . $sid ] = $row;
        return $row;
    }

    /**
     * 2.4.10: what the return page may say, decided by the stored payment record, never by the address alone:
     * 'paid', 'partially_refunded', 'refunded', 'processing', 'failed', 'cancelled' or 'pending' (Stripe sent
     * the family back as done, but the record does not confirm it yet, or no record matched the Checkout session).
     */
    public static function return_result( $state, $pay ) {
        $status = $pay ? (string) $pay->status : '';
        if ( $status === 'partially_refunded' || $status === 'refunded' ) return $status;
        if ( $status === 'paid' ) return 'paid';
        if ( $status === 'processing' ) return 'processing';
        if ( $status === 'failed' ) return 'failed';
        if ( $state === 'cancelled' || $status === 'expired' ) return 'cancelled';
        return 'pending';
    }

    /** Message shown when a family comes back from Stripe. */
    public static function return_notice_html( $on_page = false ) {
        $args  = self::return_args();
        $state = $args['state'];
        if ( $state === '' ) return '';
        // An add-on can word its own message for its own kinds of payment.
        $custom = (string) apply_filters( 'sentry_payment_return_notice', '', $state, $args['ref'] );
        if ( $custom !== '' ) return wp_kses_post( $custom );
        $pay    = self::returned_payment();
        $result = self::return_result( $state, $pay );
        // Name the payment, so the family knows which one this was.
        $what = '';
        if ( $pay ) {
            $first = trim( strtok( (string) $pay->student_name, ' ' ) );
            $what  = ' of ' . self::money( (int) $pay->amount_cents ) . ( $first !== '' ? ' for ' . $first : '' );
        }
        $box = 'padding:14px 18px;border-radius:8px;margin-bottom:18px;';
        if ( $result === 'paid' ) {
            return '<div class="sentry-notice success" style="' . $box . 'background:#E8F5E9;color:#1B5E20;"><strong>' . esc_html( 'Thank you, your payment' . $what . ' was received.' ) . '</strong>' . ( $on_page ? '' : ' ' . esc_html( 'Stripe will email your receipt.' ) ) . '</div>';
        }
        if ( $result === 'processing' ) {
            return '<div class="sentry-notice" style="' . $box . 'background:#E3F2FD;color:#0D3C61;"><strong>' . esc_html( 'Thank you, your payment' . $what . ' is being processed.' ) . '</strong> ' . esc_html( 'A bank payment can take a few business days to clear. We will email you when it has.' ) . '</div>';
        }
        if ( $result === 'partially_refunded' ) {
            $back = $pay ? self::money( (int) $pay->refunded_cents ) : '';
            return '<div class="sentry-notice" style="' . $box . 'background:#E8F5E9;color:#1B5E20;"><strong>' . esc_html( 'Your payment' . $what . ' was received, and ' . $back . ' of it has been refunded.' ) . '</strong>' . ( $on_page ? '' : ' ' . esc_html( 'The refund goes back to the card or bank account you paid with.' ) ) . '</div>';
        }
        if ( $result === 'refunded' ) {
            return '<div class="sentry-notice" style="' . $box . 'background:#F3E5F5;color:#4A148C;"><strong>' . esc_html( 'Your payment' . $what . ' has been refunded in full.' ) . '</strong>' . ( $on_page ? '' : ' ' . esc_html( 'The refund goes back to the card or bank account you paid with.' ) ) . '</div>';
        }
        if ( $result === 'failed' ) {
            return '<div class="sentry-notice error" style="' . $box . 'background:#FDECEA;color:#7F1D1D;"><strong>' . esc_html( 'Your payment' . $what . ' did not go through.' ) . '</strong> ' . esc_html( 'Use the payment link in your registration email to try again, or contact the studio. If a charge for it appears on your statement, contact the studio.' ) . '</div>';
        }
        if ( $result === 'pending' ) {
            return '<div class="sentry-notice" style="' . $box . 'background:#FFF8E1;color:#6D4C00;"><strong>' . esc_html( 'Thank you. We are confirming your payment' . $what . ' with Stripe.' ) . '</strong> ' . esc_html( 'You will get an email when it is confirmed. If you do not, contact the studio before paying again.' ) . '</div>';
        }
        if ( $result === 'cancelled' ) {
            $msg = $on_page ? 'Your payment was not finished.' : ( self::collect() === 'required'
                ? 'Your payment was not finished, so your place is held for a short time only. Use the payment link in your email, or contact the studio.'
                : 'Your payment was not finished. Your registration is saved; you can pay the studio directly or use the link in your email.' );
            return '<div class="sentry-notice" style="padding:14px 18px;border-radius:8px;background:#FFF8E1;color:#6D4C00;margin-bottom:18px;">' . esc_html( $msg ) . '</div>';
        }
        return '';
    }

    /**
     * 2.4.0: the page a family lands on when they come back from Stripe, shown by [sentry_register] in place of
     * the form: the message, what was paid for, what happens next, and a link to register another student.
     * '' on a normal visit (the form shows).
     */
    public static function return_page_html() {
        $args  = self::return_args();
        $state = $args['state'];
        if ( ! in_array( $state, [ 'done', 'cancelled' ], true ) ) return '';
        global $wpdb;
        $notice = self::return_notice_html( true );   // the next steps below say the rest
        $pay    = self::returned_payment();
        $box    = 'background:#FAFAFA;border:1px solid #eee;border-radius:10px;padding:16px 20px;margin:0 0 18px;';
        $out    = '<div class="sentry-return-page" style="max-width:640px;margin:0 auto;">' . $notice;

        // What was paid for: only for the family's own return (the Checkout session matched).
        if ( $pay ) {
            $ids = array_filter( array_map( 'intval', explode( ',', (string) $pay->registration_ids ) ) );
            $classes = [];
            $all_confirmed = (bool) $ids;
            if ( $ids ) {
                $rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.status, c.title, s.day_of_week, s.start_time, s.start_date
                    FROM %i r JOIN %i s ON s.id = r.session_id JOIN %i c ON c.id = s.class_id
                    WHERE r.id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") ORDER BY s.day_of_week, s.start_time",
                array_merge( [ $wpdb->sentry_registrations, $wpdb->sentry_sessions, $wpdb->sentry_classes ], $ids ) ) );
                $days = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];
                foreach ( (array) $rows as $r ) {
                    if ( $r->status !== 'CONFIRMED' ) $all_confirmed = false;
                    $when = ( $days[ (int) $r->day_of_week ] ?? '' ) . ( $r->start_time ? ' ' . wp_date( get_option( 'time_format', 'g:i a' ), strtotime( '2000-01-01 ' . $r->start_time ), new DateTimeZone( 'UTC' ) ) : '' );
                    $starts = $r->start_date && $r->start_date > current_time( 'Y-m-d' ) ? 'starts ' . wp_date( 'M j', strtotime( $r->start_date . ' 12:00:00' ) ) : '';
                    $c = [ (string) $r->title, trim( $when . ( $starts ? ', ' . $starts : '' ) ) ];
                    if ( ! in_array( $c, $classes, true ) ) $classes[] = $c;
                }
            }
            $line = function ( $k, $v ) {
                return '<div style="display:flex;justify-content:space-between;gap:16px;padding:6px 0;border-bottom:1px solid #f0f0f0;font-size:14px;"><span style="color:#666;">' . esc_html( $k ) . '</span><strong style="text-align:right;">' . esc_html( $v ) . '</strong></div>';
            };
            $result = self::return_result( $state, $pay );
            $taken  = in_array( $result, self::PAID_STATUSES, true );
            $out .= '<div style="' . esc_attr( $box ) . '"><div style="font-size:13px;font-weight:700;color:#555;margin-bottom:6px;">' . ( $state === 'done' || $taken ? 'Your payment' : 'Your registration' ) . '</div>';
            if ( $pay->student_name ) $out .= $line( 'Student', (string) $pay->student_name );
            foreach ( $classes as $c ) $out .= $line( $c[0], $c[1] );
            if ( $taken ) {
                // 2.4.10: the date the payment was taken (not today's date), and any refund.
                $out .= $line( 'Amount paid', self::money( (int) $pay->amount_cents ) );
                $paid_on = self::paid_date( $pay );
                if ( $paid_on !== '' ) $out .= $line( 'Paid on', $paid_on );
                if ( $result === 'refunded' ) {
                    $out .= $line( 'Refunded', self::money( (int) $pay->amount_cents ) . ' (in full)' );
                } elseif ( $result === 'partially_refunded' ) {
                    $out .= $line( 'Refunded', self::money( (int) $pay->refunded_cents ) );
                    $out .= $line( 'Paid after refund', self::money( max( 0, (int) $pay->amount_cents - (int) $pay->refunded_cents ) ) );
                }
            } elseif ( $result === 'processing' || $result === 'pending' ) {
                $out .= $line( 'Amount', self::money( (int) $pay->amount_cents ) );
            } else {
                $out .= $line( 'Amount due', self::money( (int) $pay->amount_cents ) );
            }
            $out .= $line( 'Reference', (string) $pay->reference );
            if ( $taken && $pay->receipt_url ) {
                $out .= '<div style="padding-top:10px;font-size:14px;"><a href="' . esc_url( $pay->receipt_url ) . '" target="_blank" rel="noopener">View your Stripe receipt</a></div>';
            }
            $out .= '</div>';
        }

        // What happens next.
        $steps = [];
        $email = $pay && $pay->email ? (string) $pay->email : '';
        $result = self::return_result( $state, $pay );
        if ( $result === 'paid' || $result === 'processing' ) {
            $steps[] = $email ? 'Stripe emails your receipt to ' . $email . '. Keep it for your records.' : 'Stripe emails your receipt. Keep it for your records.';
            if ( $result === 'processing' ) {
                $steps[] = 'You paid from a bank account, which takes a few business days to clear. We will email you when it has.';
            }
            $steps[] = ( $pay && ! empty( $all_confirmed ) )
                ? 'Your place is confirmed. Your confirmation email has the class details.'
                : 'The studio reviews your registration and emails you to confirm your place, with the class details.';
        } elseif ( $result === 'pending' ) {
            $steps[] = 'We are waiting for Stripe to confirm the payment. You will get an email when it is confirmed, with your receipt.';
            $steps[] = 'Please do not pay again unless the studio asks you to.';
        } elseif ( $result === 'partially_refunded' ) {
            $steps[] = 'The studio refunded ' . self::money( (int) $pay->refunded_cents ) . ' of this payment to the card or bank account you paid with. A refund can take several business days to appear.';
            $steps[] = $email ? 'Stripe emailed your receipt to ' . $email . '; it shows the payment and the refund.' : 'Your Stripe receipt shows the payment and the refund.';
            $steps[] = 'The studio will contact you if the refund changes your registration.';
        } elseif ( $result === 'refunded' ) {
            $steps[] = 'The studio refunded this payment in full to the card or bank account you paid with. A refund can take several business days to appear.';
            $steps[] = 'Contact the studio if you have questions about your registration.';
        } elseif ( $result === 'failed' ) {
            $steps[] = 'The payment did not go through. To keep your place, pay with the link in your registration email, or contact the studio.';
            $steps[] = 'If a charge for this payment appears on your statement, contact the studio.';
        } else {
            $steps[] = self::collect() === 'required'
                ? 'Your place is held for a short time only. To keep it, pay with the link in your registration email.'
                : 'Your registration is saved. You can pay with the link in your registration email, or pay the studio directly.';
        }
        // An add-on can reword these for its own kinds of payment.
        $steps = (array) apply_filters( 'sentry_payment_return_steps', $steps, $state, $args['ref'] );
        $studio = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $contact = array_filter( [ Sentry_Settings::public_email(), Sentry_Settings::get( 'studio_phone' ) ] );
        $steps[] = 'Questions? Contact ' . $studio . ( $contact ? ' at ' . implode( ' or ', $contact ) : '' ) . '.';
        $out .= '<div style="' . esc_attr( $box ) . 'background:#fff;"><div style="font-size:13px;font-weight:700;color:#555;margin-bottom:6px;">What happens next</div><ol style="margin:0;padding-left:20px;font-size:14px;line-height:1.6;">';
        foreach ( $steps as $st ) $out .= '<li style="margin:4px 0;">' . esc_html( $st ) . '</li>';
        $out .= '</ol></div>';

        $again = remove_query_arg( [ 'sentry_payment', 'ref', 'session_id', self::RETURN_NONCE ] );
        $out .= '<p style="text-align:center;margin:22px 0 0;"><a class="sentry-register-another" href="' . esc_url( $again ) . '" style="display:inline-block;padding:11px 24px;border-radius:8px;border:2px solid var(--wp--preset--color--primary, #7C3AED);color:var(--wp--preset--color--primary, #7C3AED);font-weight:700;text-decoration:none;">Register another student</a></p>';
        return $out . '</div>';
    }

    /* ─── Events from the service ───────────────────────────────────── */

    public static function routes() {
        register_rest_route( 'sentry/v1', '/payment-event', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'receive_event' ],
            'permission_callback' => '__return_true',   // checked by signature in the callback
        ] );
        register_rest_route( 'sentry/v1', '/pay-verify', [
            'methods'             => 'GET',
            'callback'            => [ 'Sentry_Pay_Client', 'verify_route' ],
            'permission_callback' => '__return_true',   // answers yes/no about a hash only; see Sentry_Pay_Client::verify_route
            'args'                => [ 'check' => [ 'type' => 'string', 'required' => true ] ],
        ] );
        // /stripe-webhook (Bring your own Stripe) is registered by Studio Sentry Pro.
    }

    public static function receive_event( WP_REST_Request $req ) {
        $ok = Sentry_Pay_Client::verify( $req );
        if ( is_wp_error( $ok ) ) return $ok;
        return rest_ensure_response( self::apply_event( (array) json_decode( $req->get_body(), true ) ) );   // apply_event() reads and sanitizes the declared fields only
    }

    /**
     * 2.5.3: an event's declared fields, sanitized by type, at every level. A WP_Error when it has no id or type, or when
     * a field that says what happened (a status, an amount, a date) cannot be read: then nothing is recorded.
     */
    private static function read_event( array $e ) {
        $e   = (array) Sentry_Guard::clean( $e, [ 'fields' => Sentry_Guard::fields( self::EVENT_FIELDS + self::ACCOUNT_FIELDS, 'payment_event' ) ] );
        $bad = array_filter( Sentry_Guard::bad(), function ( $path ) { return ! in_array( explode( '.', $path )[0], self::EVENT_EXTRAS, true ); } );
        return $bad || empty( $e['event_id'] ) || empty( $e['type'] ) ? new WP_Error( 'bad_event', 'Bad event.', [ 'status' => 400 ] ) : $e;
    }

    /**
     * Applies a payment event (forwarded by the service, or made from a Stripe event by Sentry_Pay_Own):
     * { event_id, type, reference, status, refunded_cents, disputed, method?, payment_intent?, receipt_url?, checkout_session? }
     */
    public static function apply_event( array $e ) {
        global $wpdb;
        $e = self::read_event( $e );   // 2.5.3: before anything is saved or an add-on is asked
        if ( is_wp_error( $e ) ) return $e;
        $inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (event_id, type) VALUES (%s, %s)", $wpdb->sentry_payment_events, $e['event_id'], $e['type'] ) );
        // 2.5.0: a database error is not a duplicate: answer with an error, so the event is sent again
        if ( $inserted === false ) return new WP_Error( 'sentry_db', 'The event could not be saved.', [ 'status' => 500 ] );
        if ( ! $inserted ) return [ 'ok' => true, 'duplicate' => true ];

        // An add-on that keeps its own records for an event type answers here; null means Studio Sentry handles it.
        $handled = apply_filters( 'sentry_payment_event', null, $e );
        if ( $handled !== null ) return (array) $handled;

        if ( $e['type'] === 'account.updated' ) {
            $st = array_intersect_key( $e, self::ACCOUNT_FIELDS );
            $st['checked_at'] = time();
            update_option( self::STATUS_OPTION, $st, false );
            return [ 'ok' => true ];
        }

        $pay = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE reference = %s", $wpdb->sentry_payments, (string) ( $e['reference'] ?? '' ) ) );
        if ( ! $pay ) return [ 'ok' => true, 'ignored' => 'unknown_payment' ];

        // Events can arrive out of order (a retried "processing" after "paid"): never move backwards.
        $status = sanitize_key( $e['status'] ?? $pay->status );
        $stale  = ! self::status_allowed( (string) $pay->status, $status );
        if ( $stale ) {
            $status = (string) $pay->status;
        }
        // A retried event carries the payment as it was when Stripe sent it, so a late one may be behind:
        // refunds only add up, and only a dispute event changes the dispute flag.
        $is_dispute = in_array( $e['type'], [ 'payment.disputed', 'payment.dispute_closed' ], true );
        $set = [
            'status'         => $status,
            'refunded_cents' => max( (int) $pay->refunded_cents, (int) ( $e['refunded_cents'] ?? 0 ) ),
            'disputed'       => $is_dispute ? ( ! empty( $e['disputed'] ) ? 1 : 0 ) : (int) $pay->disputed,
        ];
        if ( ! empty( $e['method'] ) )         $set['method'] = sanitize_key( $e['method'] );
        if ( ! empty( $e['payment_intent'] ) ) $set['payment_intent'] = sanitize_text_field( $e['payment_intent'] );
        if ( ! empty( $e['receipt_url'] ) )    $set['receipt_url'] = esc_url_raw( $e['receipt_url'] );
        if ( ! empty( $e['checkout_session'] ) ) $set['checkout_session'] = sanitize_text_field( $e['checkout_session'] ); // an earlier page was the one paid
        $changed = $set['status'] !== (string) $pay->status || $set['refunded_cents'] !== (int) $pay->refunded_cents || $set['disputed'] !== (int) $pay->disputed;
        $wpdb->update( $wpdb->sentry_payments, $set, [ 'id' => (int) $pay->id ] );
        if ( in_array( $set['status'], self::PAID_STATUSES, true ) ) {
            self::stamp_paid_at( (int) $pay->id, isset( $e['paid_at'] ) ? (int) $e['paid_at'] : 0 );
        }

        $reg_status = [
            'paid' => 'paid', 'processing' => 'processing', 'failed' => 'failed', 'expired' => 'due',
            'refunded' => 'refunded', 'partially_refunded' => 'partially_refunded',
        ][ $set['status'] ] ?? null;
        $ids = array_filter( array_map( 'intval', explode( ',', (string) $pay->registration_ids ) ) );
        if ( $reg_status && $ids ) {
            $wpdb->query( $wpdb->prepare( "UPDATE %i SET payment_status = %s WHERE payment_id = %d", $wpdb->sentry_registrations, $reg_status, (int) $pay->id ) );
        }

        // Payment required and the Checkout page expired unpaid: give the places back.
        $released = 0;
        if ( $e['type'] === 'payment.expired' && self::collect() === 'required' && $ids ) {
            $released = self::release_unpaid( (int) $pay->id );
        }

        // No email for an update that was held back ("still clearing" after "paid") or that changed
        // nothing (the return page already recorded it, then the webhook came).
        if ( ! $stale && $changed ) {
            self::notify( $e['type'], $pay, $set + [ 'released' => $released, 'kind' => (string) ( $e['kind'] ?? 'class' ) ] );
        }
        return [ 'ok' => true ];
    }

    /** 2.4.10: statuses of a payment that was taken (whether or not part or all of it was refunded since). */
    const PAID_STATUSES = [ 'paid', 'partially_refunded', 'refunded' ];

    /**
     * 2.4.10: records when a payment was taken, the first time it is seen as paid: $when (a Unix time the
     * event carries, when it does) or now. Payments recorded before 2.4.10 keep an empty date. A separate
     * query, so a site whose table has no paid_at column yet still records the payment itself.
     */
    public static function stamp_paid_at( $payment_id, $when = 0 ) {
        global $wpdb;
        $when = (int) $when > 0 ? gmdate( 'Y-m-d H:i:s', (int) $when ) : current_time( 'mysql', true );
        $quiet = $wpdb->suppress_errors( true );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET paid_at = %s WHERE id = %d AND paid_at IS NULL", $wpdb->sentry_payments, $when, (int) $payment_id ) );
        $wpdb->suppress_errors( $quiet );
    }

    /** 2.4.10: the date a payment was taken, in the site's date format, or '' when it was not recorded. */
    public static function paid_date( $pay ) {
        $at = $pay && ! empty( $pay->paid_at ) ? strtotime( $pay->paid_at . ' UTC' ) : false;
        return $at ? wp_date( get_option( 'date_format', 'F j, Y' ), $at ) : '';
    }

    /** Same order as the service (CheckoutEvents::allowed): a late "processing" must not undo "paid". */
    public static function status_allowed( $from, $to ) {
        if ( $from === $to ) return true;
        if ( $from === 'expired' && $to !== 'open' ) return true; // a bank payment can complete on a page that later expired
        $rank = [ 'open' => 0, 'expired' => 1, 'processing' => 2, 'failed' => 3, 'paid' => 4, 'partially_refunded' => 5, 'refunded' => 6 ];
        return ( $rank[ $to ] ?? -1 ) > ( $rank[ $from ] ?? -1 );
    }

    /** Cancels the unpaid, unconfirmed registrations of a payment and frees their places. Returns how many. */
    private static function release_unpaid( $payment_id ) {
        global $wpdb;
        $regs = $wpdb->get_results( $wpdb->prepare( "SELECT id, session_id FROM %i WHERE payment_id = %d AND payment_status = 'due' AND status = 'PENDING'", $wpdb->sentry_registrations, $payment_id ) );
        foreach ( (array) $regs as $r ) {
            $wpdb->update( $wpdb->sentry_registrations, [ 'status' => 'CANCELLED', 'notes' => 'Released: online payment not completed in time.' ], [ 'id' => (int) $r->id ] );
            Sentry_Registration::release_seat( (int) $r->session_id );
        }
        return count( (array) $regs );
    }

    /** Short emails to the family and the studio. */
    private static function notify( $type, $pay, array $set ) {
        $studio = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $amount = self::money( (int) $pay->amount_cents );
        $who    = esc_html( $pay->student_name );
        $family = $staff = null;
        switch ( $type ) {
            case 'payment.paid':
                $family = [ 'Payment received: ' . $studio, '<p>Thank you. We received your payment of <strong>' . $amount . '</strong> for ' . $who . '.</p>' . ( ! empty( $set['receipt_url'] ) ? '<p><a href="' . esc_url( $set['receipt_url'] ) . '">View your receipt</a></p>' : '' ) ];
                $staff  = [ 'Payment received: ' . $pay->student_name . ' (' . $amount . ')', '<p>' . $who . ' paid <strong>' . $amount . '</strong> online (' . esc_html( $set['method'] ?? 'card' ) . ').</p>' ];
                break;
            case 'payment.processing':
                $family = [ 'Bank payment started: ' . $studio, '<p>Your bank payment of <strong>' . $amount . '</strong> for ' . $who . ' is on its way. Bank payments take up to 4 business days; we will email you when it has cleared.</p>' ];
                break;
            case 'payment.failed':
                $family = [ 'Payment did not go through: ' . $studio, '<p>Your payment of <strong>' . $amount . '</strong> for ' . $who . ' did not go through. Please contact the studio to arrange payment.</p>' ];
                $staff  = [ 'Payment failed: ' . $pay->student_name, '<p>The online payment of ' . $amount . ' for ' . $who . ' failed.</p>' ];
                break;
            case 'payment.expired':
                // Only when payment was required and the places were given back; an optional payment
                // left unpaid changes nothing for the family.
                if ( empty( $set['released'] ) ) break;
                $family = [ 'Registration not completed: ' . $studio, '<p>The payment of <strong>' . $amount . '</strong> for ' . $who . ' was not made in time, so the registration was cancelled and the place has been released.</p><p>If you would still like the place, please register again or contact the studio.</p>' ];
                $staff  = [ 'Place released: ' . $pay->student_name, '<p>The registration for ' . $who . ' was cancelled because the online payment of ' . $amount . ' was not made in time. The place is open again.</p>' ];
                break;
            case 'payment.refunded':
                // 2.4.10: says whether the refund is the whole payment or part of it.
                $back = (int) $set['refunded_cents'];
                if ( ( $set['status'] ?? '' ) === 'refunded' || $back >= (int) $pay->amount_cents ) {
                    $family = [ 'Refund issued: ' . $studio, '<p>We refunded your payment of <strong>' . $amount . '</strong> for ' . $who . ' in full. It goes back to the card or bank account you paid with and usually shows up in 5 to 10 business days.</p>' ];
                } else {
                    $family = [ 'Partial refund issued: ' . $studio, '<p>We refunded <strong>' . self::money( $back ) . '</strong> of your payment of ' . $amount . ' for ' . $who . '; ' . self::money( max( 0, (int) $pay->amount_cents - $back ) ) . ' of it stays paid. The refund goes back to the card or bank account you paid with and usually shows up in 5 to 10 business days.</p>' ];
                }
                break;
            case 'payment.disputed':
                $staff  = [ 'Payment disputed: ' . $pay->student_name, '<p>The family disputed the payment of ' . $amount . ' for ' . $who . ' with their bank. Respond in your Stripe Dashboard (dashboard.stripe.com) under Disputes.</p>' ];
                break;
        }
        // An add-on can leave out the family email for its own kinds of payment (when Stripe already emails a receipt).
        $family = apply_filters( 'sentry_payment_family_email', $family, $type, $pay, $set );
        if ( $family && $pay->email ) {
            Sentry_Email::send_raw( Sentry_Email::family_to_registrations( $pay->email, $pay->registration_ids ), $family[0], $family[1], 'payment_' . substr( $type, 8 ), (int) $pay->id, 'payment' );
        }
        $to = Sentry_Email::get_notification_recipient();
        if ( $staff && $to ) {
            Sentry_Email::send_raw( $to, $staff[0], $staff[1], 'payment_studio_notice', (int) $pay->id, 'payment' );
        }
    }

    /* ─── Admin actions ─────────────────────────────────────────────── */

    public static function admin_guard( $action ) {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( $action );
    }

    /**
     * 2.4.10: a message for the next screen this user sees, kept for a minute in a transient rather than
     * written into the address (so a link cannot make the screen say something else). Returns the query
     * argument that asks the screen to show it.
     */
    public static function flash( $type, $message ) {
        set_transient( 'sentry_pay_flash_' . get_current_user_id(), [ 'type' => $type === 'error' ? 'error' : 'success', 'text' => (string) $message ], MINUTE_IN_SECONDS );
        return [ 'sspay_notice' => 1 ];
    }

    /** The message saved by flash(), once, as a notice box (empty when there is none). */
    public static function flash_html() {
        $key = 'sentry_pay_flash_' . get_current_user_id();
        $f   = get_transient( $key );
        if ( ! is_array( $f ) || empty( $f['text'] ) ) {
            // An add-on that still puts its error in the address (Studio Sentry Pro 2.9.0 and older): say that
            // something went wrong, without showing text from the address.
            if ( isset( $_GET['sspay_error'] ) ) return '<div class="sentry-notice error">' . esc_html( 'That did not work. Please try again; if it keeps happening, update Studio Sentry Pro to see why.' ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only whether it is there is read
            return '';
        }
        delete_transient( $key );
        return '<div class="sentry-notice ' . ( $f['type'] === 'error' ? 'error' : 'success' ) . '">' . esc_html( $f['text'] ) . '</div>';
    }

    public static function tab_url( $args = [] ) {
        return add_query_arg( $args, admin_url( 'admin.php?page=sentry-settings&tab=payments' ) );
    }

    /** "Set up payments with Stripe": get a one-time onboarding link and go there. */
    public static function handle_connect() {
        self::admin_guard( 'sentry_pay_connect' );
        if ( ! Sentry_Pay_Client::terms_covered() ) {
            if ( empty( Sentry_Guard::posted( [ 'sentry_pay_accept_terms' => 'bool' ] )['sentry_pay_accept_terms'] ) ) { // nonce checked in admin_guard()
                wp_safe_redirect( self::tab_url( self::flash( 'error', 'Tick the box to accept the Studio Sentry Pay terms first.' ) ) );
                exit;
            }
            Sentry_Pay_Client::accept_terms();
        }
        $r = Sentry_Pay_Client::call( '/v1/connect/start', [ 'admin_return_url' => self::tab_url() ] );
        if ( ! is_wp_error( $r ) ) $r = (array) Sentry_Guard::clean( $r, [ 'fields' => [ 'url' => 'url' ] ] );   // 2.5.3
        if ( is_wp_error( $r ) || empty( $r['url'] ) ) {
            wp_safe_redirect( self::tab_url( self::flash( 'error', is_wp_error( $r ) ? $r->get_error_message() : 'No link returned.' ) ) );
            exit;
        }
        // Stripe's own onboarding page: allow that one Stripe host for this redirect only.
        $host = (string) wp_parse_url( (string) $r['url'], PHP_URL_HOST );
        if ( $host === 'stripe.com' || substr( $host, -11 ) === '.stripe.com' ) {
            add_filter( 'allowed_redirect_hosts', function ( $hosts ) use ( $host ) { $hosts[] = $host; return $hosts; } );
        }
        wp_safe_redirect( esc_url_raw( $r['url'] ) );
        exit;
    }

    public static function handle_refresh() {
        self::admin_guard( 'sentry_pay_refresh' );
        $r = self::refresh_status();
        if ( ! is_wp_error( $r ) ) self::sync_prices( true );
        wp_safe_redirect( self::tab_url( is_wp_error( $r ) ? self::flash( 'error', $r->get_error_message() ) : [ 'sspay_msg' => 'refreshed' ] ) );
        exit;
    }

    /**
     * 2.5.0: "Disconnect": payments are switched off and this site forgets its connection, the account status and the
     * accepted terms, so nothing more is sent to the service. The payment records stay on this site.
     */
    public static function handle_disconnect() {
        self::admin_guard( 'sentry_pay_disconnect' );
        if ( self::mode() !== 'own' ) Sentry_Settings::set( 'pay_collect', 'off' );   // the studio's own Stripe keys do not use the service
        Sentry_Pay_Client::forget();
        delete_option( Sentry_Pay_Client::TERMS_OPTION );
        delete_option( self::STATUS_OPTION );
        delete_option( self::PRICES_HASH );
        wp_safe_redirect( self::tab_url( self::flash( 'success', 'Disconnected. This site no longer contacts Studio Sentry Pay. Your Stripe account is still yours: use the Stripe Dashboard for refunds of earlier payments.' ) ) );
        exit;
    }

    public static function handle_save() {
        self::admin_guard( 'sentry_pay_save' );
        $v = Sentry_Guard::posted( [ 'pay_collect' => 'key' ] )['pay_collect'] ?? ''; // nonce checked in admin_guard()
        if ( ! in_array( $v, [ 'off', 'optional', 'required' ], true ) ) {   // not one of the choices: payments stay as they are
            wp_safe_redirect( self::tab_url( self::flash( 'error', 'Nothing was saved. Choose how families pay, then save again.' ) ) );
            exit;
        }
        Sentry_Settings::set( 'pay_collect', $v );
        wp_safe_redirect( self::tab_url( [ 'sspay_msg' => 'saved' ] ) );
        exit;
    }

    public static function handle_refund() {
        self::admin_guard( 'sentry_pay_refund' );
        global $wpdb;
        $in   = Sentry_Guard::posted( [ 'payment_id' => 'id', 'amount' => 'text' ] ); // nonce checked in admin_guard()
        $bad  = Sentry_Guard::bad() || ( ( $in['amount'] ?? '' ) !== '' && ! preg_match( '/^\d{1,7}(\.\d{1,2})?$/D', $in['amount'] ) );   // a blank box refunds the rest, so an amount that cannot be read must not
        $pay  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_payments, (int) ( $in['payment_id'] ?? 0 ) ) );
        $back = admin_url( 'admin.php?page=sentry-payments' );
        if ( ! $pay ) { wp_safe_redirect( add_query_arg( self::flash( 'error', 'Payment not found.' ), $back ) ); exit; }
        $left = (int) $pay->amount_cents - (int) $pay->refunded_cents;
        if ( $bad ) { wp_safe_redirect( add_query_arg( self::flash( 'error', 'Nothing was refunded. Enter the amount as a number, such as 25.00.' ), $back ) ); exit; }
        $amount_in = $in['amount'] ?? '';
        $amount = $amount_in !== '' ? (int) round( (float) $amount_in * 100 ) : $left;
        if ( $amount < 1 || $amount > $left ) {
            wp_safe_redirect( add_query_arg( self::flash( 'error', 'Enter an amount up to ' . self::money( $left ) . '.' ), $back ) ); exit;
        }
        $request_id = 'wp' . (int) $pay->id . '-' . time();
        if ( $pay->mode === 'own' && ! self::own() ) {
            $r = new WP_Error( 'own_stripe_refund', 'This payment was taken with your own Stripe account. Refund it in your Stripe Dashboard.' );
        } elseif ( $pay->mode === 'own' ) {
            $r = $pay->payment_intent ? self::own()::refund( $pay->payment_intent, $amount, $request_id ) : new WP_Error( 'not_refundable', 'This payment has no Stripe payment to refund yet.' );
        } else {
            $r = Sentry_Pay_Client::call( '/v1/refund', [ 'reference' => $pay->reference, 'amount_cents' => $amount, 'request_id' => $request_id ] );
        }
        wp_safe_redirect( add_query_arg( is_wp_error( $r ) ? self::flash( 'error', $r->get_error_message() ) : self::flash( 'success', 'Refund of ' . self::money( $amount ) . ' sent to Stripe. The list updates when Stripe confirms it.' ), $back ) );
        exit;
    }

    /**
     * A new Checkout page for a payment that was not completed (the page expired or failed),
     * for the same classes and amount. @return string|WP_Error the new link
     */
    public static function new_link( $payment_id ) {
        global $wpdb;
        $pay = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_payments, (int) $payment_id ) );
        if ( ! $pay ) return new WP_Error( 'not_found', 'Payment not found.' );
        if ( ! in_array( $pay->status, [ 'open', 'expired', 'failed' ], true ) ) return new WP_Error( 'not_due', 'This payment is not waiting to be paid.' );
        if ( $pay->mode !== self::mode() ) return new WP_Error( 'mode_changed', 'This payment was made under a different payment option. Ask the family to pay the studio directly.' );
        // Own keys: the earlier page is checked here (the service does this for Studio Sentry payments).
        $old_open = false;
        $old_session = (string) $pay->checkout_session;
        if ( $pay->mode === 'own' ) {
            $old_open = self::own()::old_page_open( $old_session );
            if ( is_wp_error( $old_open ) ) return $old_open;
        }
        $r = self::create_page( $pay->reference, json_decode( (string) $pay->items, true ) ?: [],
            array_map( 'intval', array_filter( explode( ',', (string) $pay->registration_ids ) ) ),
            $pay->email, false /* a resent link: the place is not held any more */, self::return_url( '' ),
            'sentry-co-' . $pay->reference . '-' . bin2hex( random_bytes( 4 ) ) );
        if ( is_wp_error( $r ) ) return $r;
        $wpdb->update( $wpdb->sentry_payments, [
            'status'           => 'open',
            'checkout_session' => sanitize_text_field( $r['session_id'] ?? '' ),
            'checkout_url'     => esc_url_raw( $r['url'] ?? '' ),
            'amount_cents'     => (int) ( $r['amount_cents'] ?? $pay->amount_cents ),
            'fee_cents'        => (int) ( $r['fee_cents'] ?? $pay->fee_cents ),
        ], [ 'id' => (int) $pay->id ] );
        // Close the earlier page now that the new one is stored, so its "expired" event matches nothing current.
        if ( $old_open ) self::own()::expire( $old_session );
        return (string) ( $r['url'] ?? '' );
    }

    /** Payments list: make a new link and email it to the family. */
    public static function handle_relink() {
        self::admin_guard( 'sentry_pay_relink' );
        global $wpdb;
        $id  = (int) ( Sentry_Guard::posted( [ 'payment_id' => 'id' ] )['payment_id'] ?? 0 ); // nonce checked in admin_guard()
        $url = self::new_link( $id );
        $back = admin_url( 'admin.php?page=sentry-payments' );
        if ( is_wp_error( $url ) ) { wp_safe_redirect( add_query_arg( self::flash( 'error', $url->get_error_message() ), $back ) ); exit; }
        $pay = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_payments, $id ) );
        $studio = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $sent = $pay->email && Sentry_Email::send_raw( Sentry_Email::family_to_registrations( $pay->email, $pay->registration_ids ), 'Your payment link: ' . $studio,
            '<p>Here is a new link to pay <strong>' . esc_html( self::money( (int) $pay->amount_cents ) ) . '</strong> for ' . esc_html( $pay->student_name ) . '.</p>'
            . '<p><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#7C3AED;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:700;">Pay now</a></p>'
            . '<p style="color:#666;font-size:13px;">The link works for about a day. If it has expired, contact the studio for a new one.</p>',
            'payment_link', (int) $pay->id, 'payment' );
        $msg = $sent ? 'A new payment link was emailed to ' . $pay->email . '.' : 'New payment link made (the email could not be sent): ' . $url;
        wp_safe_redirect( add_query_arg( self::flash( $sent ? 'success' : 'error', $msg ), $back ) );   // 2.5.0: shown once, not kept in the address
        exit;
    }

    /** Plain words for what Stripe still needs (its field names are technical). */
    public static function requirement_label( $field ) {
        $map = [
            'identity.individual.address'         => 'Your home address',
            'identity.individual.id_numbers'      => 'Your Social Security number',
            'identity.individual.dob'             => 'Your date of birth',
            'identity.individual.verification'    => 'A photo ID',
            'identity.individual.phone'           => 'Your phone number',
            'identity.individual.email'           => 'Your email address',
            'identity.business_details'           => 'Your business details',
            'identity.attestations'               => 'Accepting Stripe\'s terms',
            'configuration.merchant.bank_accounts'=> 'A bank account for payouts',
            'defaults.profile'                    => 'Your website or a description of what you sell',
        ];
        foreach ( $map as $prefix => $label ) {
            if ( strpos( (string) $field, $prefix ) === 0 ) return $label;
        }
        return ucfirst( str_replace( [ '.', '_' ], ' ', (string) $field ) );
    }
}
