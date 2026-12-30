<?php
/**
 * Studio Documents (Studio Sentry 1.14.0): Studio Sentry › Studio Documents.
 *
 * One place for what families read and agree to: Tuition and Fees (a price table), Dress Code, Studio Policies,
 * Code of Conduct, release forms, Terms of Use, Privacy Policy and Cookie Policy (with the cookie notice), plus
 * any other document. Each one has an on/off switch, its own page ([sentry_document id="..."]), a "last
 * updated" date and "show in the footer".
 *
 * Release forms are delivered the way the studio chooses, in any combination: a form to print and sign (with an
 * optional PDF), an online form families fill in and sign, and/or a link with a tick box at the end of
 * registration and pre-registration. Every agreement is saved with the exact wording agreed to
 * ({prefix}document_agreements), and so is the registration waiver.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Documents {

    const OPTION     = 'sentry_documents';
    const PAGE       = 'sentry-documents';
    const DB_VERSION = '1';
    const PERS       = [ 'month' => 'a month', 'class' => 'a class', 'week' => 'a week', 'term' => 'a term', 'year' => 'a year', 'season' => 'a season', 'one time' => 'one time', '' => '' ];

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 25 );
        add_action( 'admin_init', [ __CLASS__, 'maybe_install' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
        // 2.0.0: the signed-forms download (sentry_doc_export) is Studio Sentry Pro's.
        foreach ( [ 'save', 'add', 'delete' ] as $a ) add_action( 'admin_post_sentry_doc_' . $a, [ __CLASS__, 'handle_' . $a ] );
        add_shortcode( 'sentry_document', [ __CLASS__, 'shortcode' ] );
        add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
        add_action( 'wp_footer', [ __CLASS__, 'cookie_notice' ], 15 );   // 2.4.1: before the footer scripts (20), which carry its script
    }

    public static function table() {
        global $wpdb;
        return $wpdb->sentry_document_agreements;
    }

    public static function maybe_install() {
        if ( get_option( 'sentry_documents_db' ) === self::DB_VERSION ) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            doc_id VARCHAR(40) NOT NULL,
            doc_title VARCHAR(255) NOT NULL,
            doc_text LONGTEXT NOT NULL,
            doc_version VARCHAR(40) NOT NULL,
            source VARCHAR(20) NOT NULL,
            related_id BIGINT(20) UNSIGNED DEFAULT NULL,
            student_name VARCHAR(255) DEFAULT NULL,
            parent_name VARCHAR(255) DEFAULT NULL,
            email VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            signature_name VARCHAR(255) NOT NULL,
            ip VARCHAR(45) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_doc (doc_id),
            KEY idx_related (source, related_id),
            KEY idx_email (email),
            PRIMARY KEY  (id)
        ) ", self::table() ) . $wpdb->get_charset_collate() . ';' );
        // 2.4.5: only once the table is really there, so a failed dbDelta() is tried again
        if ( ! Sentry_Activator::missing_tables( [ 'document_agreements' ] ) ) {
            update_option( 'sentry_documents_db', self::DB_VERSION );
        }
    }

    /* ─── Data ─────────────────────────────────────────────────── */

    public static function types() {
        static $t = null;
        if ( $t === null ) $t = require __DIR__ . '/templates.php';
        return $t;
    }

    private static function blank( $type, $id = '', $choice = '' ) {
        $t = self::types()[ $type ] ?? self::types()['custom'];
        // 1.20.0: the studio type's own starter wording (modules/setup/presets/), where it has one
        $ov = class_exists( 'Sentry_Studio_Type' ) ? (array) ( ( Sentry_Studio_Type::preset()['documents'] ?? [] )[ $type ] ?? [] ) : [];
        if ( $ov ) $t = array_merge( $t, array_intersect_key( $ov, array_flip( [ 'title', 'body', 'rows', 'fees' ] ) ) );
        $title = $t['title']; $body = $t['body'];
        if ( $type === 'release' && $choice && isset( $t['choices'][ $choice ] ) ) list( $title, $body ) = $t['choices'][ $choice ];
        if ( $type === 'release' && $choice === 'liability' && class_exists( 'Sentry_Studio_Type' ) ) {
            $lw = ( Sentry_Studio_Type::preset()['documents'] ?? [] )['liability'] ?? '';
            if ( $lw !== '' ) $body = $lw;
        }
        return [
            'id' => $id ?: $type, 'type' => $type, 'title' => $title, 'body' => $body, 'enabled' => 0, 'footer' => in_array( $type, [ 'terms', 'privacy', 'cookie', 'policies', 'conduct', 'tuition', 'dress_code' ], true ) ? 1 : 0,
            'page_id' => 0, 'updated' => '',
            'rows' => $t['rows'] ?? [], 'fees' => $t['fees'] ?? [],
            'print' => 1, 'pdf' => 0, 'online' => 0, 'registration' => 0, 'required' => 1,
            'banner' => 1, 'message' => 'We use cookies to see how our website is used. Choose Allow to help us improve it, or No thanks.',
            'ga4' => '', 'pixel' => '',
        ];
    }

    /** Every document, in order. A new site starts with the standard ones, all switched off. */
    public static function all() {
        $docs = get_option( self::OPTION, null );
        if ( ! is_array( $docs ) ) {
            $docs = [];
            foreach ( [ 'tuition', 'dress_code', 'policies', 'conduct', 'release', 'terms', 'privacy', 'cookie' ] as $type ) {
                $id = $type === 'release' ? 'photo_release' : $type;
                $docs[ $id ] = self::blank( $type, $id, 'photo' );
            }
        }
        foreach ( $docs as $id => $d ) $docs[ $id ] = array_merge( self::blank( $d['type'] ?? 'custom', $id ), $d );
        return $docs;
    }

    public static function get( $id ) {
        return self::all()[ $id ] ?? null;
    }

    /**
     * Setup wizard (1.20.0): switch documents on and give each its page. A document nobody has saved yet
     * takes the studio type's starter wording first; one the studio has edited keeps its wording (unless $force).
     * Returns [ document id => page ID ] for every document in $ids that has a page.
     */
    public static function setup_enable( array $ids, $force = false ) {
        $docs = self::all();
        $out  = [];
        foreach ( $ids as $id ) {
            if ( ! isset( $docs[ $id ] ) ) continue;
            $d = $docs[ $id ];
            if ( $d['updated'] === '' || $force ) {
                $fresh = self::blank( $d['type'], $id, $d['type'] === 'release' ? 'photo' : '' );
                foreach ( [ 'title', 'body', 'rows', 'fees' ] as $k ) $d[ $k ] = $fresh[ $k ];
            }
            $d['enabled'] = 1;
            $d['updated'] = current_time( 'Y-m-d' );
            self::ensure_page( $d );
            $docs[ $id ] = $d;
            if ( $d['page_id'] ) $out[ $id ] = (int) $d['page_id'];
        }
        self::put( $docs );
        return $out;
    }

    private static function put( $docs ) {
        update_option( self::OPTION, $docs, false );
    }

    /** Placeholders in a document's text. */
    public static function fill( $text ) {
        $g = function ( $k, $d = '' ) { return class_exists( 'Sentry_Settings' ) ? (string) Sentry_Settings::get_or( $k, $d ) : $d; };
        $addr = class_exists( 'Sentry_Settings' ) && method_exists( 'Sentry_Settings', 'address_lines' ) ? implode( ', ', Sentry_Settings::address_lines() ) : '';
        // 2.5.2: only the address the studio entered. "by writing to {email}" becomes "by writing to the studio" while there is none.
        $email = class_exists( 'Sentry_Settings' ) ? Sentry_Settings::public_email() : '';
        return strtr( (string) $text, [
            '{studio}'  => esc_html( $g( 'studio_name', get_bloginfo( 'name' ) ) ),
            '{email}'   => esc_html( $email !== '' ? $email : __( 'the studio', 'studio-sentry' ) ),
            '{phone}'   => esc_html( $g( 'studio_phone', '' ) ),
            '{address}' => esc_html( $addr ),
            '{website}' => esc_html( preg_replace( '#^https?://|/$#', '', $g( 'studio_website', home_url() ) ) ),
        ] );
    }

    public static function url( $d ) {
        return ! empty( $d['page_id'] ) && get_post_status( $d['page_id'] ) === 'publish' ? get_permalink( $d['page_id'] ) : '';
    }

    /** The text a family agreed to, as plain text (saved with each agreement). */
    private static function plain( $d ) {
        return trim( html_entity_decode( wp_strip_all_tags( str_replace( [ '</p>', '</li>', '<br>', '</h3>' ], "\n", self::fill( $d['body'] ) ) ), ENT_QUOTES ) );
    }

    /** Documents families tick at the end of registration: [ {id, title, url, required} ]. */
    public static function for_registration() {
        $out = [];
        foreach ( self::all() as $d ) {
            if ( $d['enabled'] && $d['type'] === 'release' && $d['registration'] ) {
                $out[] = [ 'id' => $d['id'], 'title' => $d['title'], 'url' => self::url( $d ), 'required' => (bool) $d['required'], 'text' => self::plain( $d ) ];
            }
        }
        return $out;
    }

    /** Links for the footer's Policies column. */
    public static function footer_links() {
        $out = [];
        foreach ( self::all() as $d ) {
            if ( $d['enabled'] && $d['footer'] && ( $u = self::url( $d ) ) ) $out[] = [ 'label' => $d['title'], 'url' => $u ];
        }
        $c = self::get( 'cookie' );
        if ( $c && $c['enabled'] && $c['banner'] ) $out[] = [ 'label' => 'Cookie settings', 'url' => '#cookie-settings' ];
        return $out;
    }

    /* ─── Agreements (registration, pre-registration, online forms) ── */

    /** WP_Error when a required document was not ticked. */
    public static function check_agreements( $data ) {
        $agreed = array_map( 'strval', (array) ( $data['agreed_docs'] ?? [] ) );
        foreach ( self::for_registration() as $d ) {
            if ( $d['required'] && ! in_array( $d['id'], $agreed, true ) ) {
                return new WP_Error( 'agreement_missing', 'Please read and tick "' . $d['title'] . '" before you submit.', [ 'status' => 400 ] );
            }
        }
        return true;
    }

    /** Save what was agreed to with a registration or pre-registration, including the waiver text. */
    public static function record_agreements( $source, $related_id, $data ) {
        self::maybe_install();
        $student = trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ) ?: ( $data['dancer_name'] ?? '' );
        $base = [ 'source' => $source, 'related_id' => (int) $related_id ?: null, 'student_name' => sanitize_text_field( $student ),
                  'parent_name' => sanitize_text_field( $data['parent1_name'] ?? '' ), 'email' => sanitize_email( $data['email'] ?? '' ),
                  'phone' => sanitize_text_field( $data['parent1_cell'] ?? '' ), 'signature_name' => sanitize_text_field( $data['signature_name'] ?? '' ),
                  'ip' => self::ip() ];
        if ( class_exists( 'Sentry_Settings' ) && method_exists( 'Sentry_Settings', 'waiver_text' ) ) {
            $w = Sentry_Settings::waiver_text();
            self::insert( $base + [ 'doc_id' => 'waiver', 'doc_title' => Sentry_Settings::waiver_title(), 'doc_text' => $w, 'doc_version' => md5( $w ) ] );
        }
        $agreed = array_map( 'strval', (array) ( $data['agreed_docs'] ?? [] ) );
        foreach ( self::for_registration() as $d ) {
            if ( ! in_array( $d['id'], $agreed, true ) ) continue;
            self::insert( $base + [ 'doc_id' => $d['id'], 'doc_title' => $d['title'], 'doc_text' => $d['text'], 'doc_version' => md5( $d['text'] ) ] );
        }
    }

    private static function insert( $row ) {
        global $wpdb;
        $wpdb->insert( self::table(), $row );
    }

    private static function ip() {
        return Sentry_Guard::client_ip();
    }

    public static function routes() {
        // Open on purpose: families sign a form without an account (limited per address, hidden trap field, Turnstile when set up)
        register_rest_route( 'sentry/v1', '/documents/sign', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'rest_sign' ], 'permission_callback' => '__return_true' ] );
    }

    /** An online release form, filled in and signed on the website. */
    public static function rest_sign( $req ) {
        $p = Sentry_Guard::clean( (array) $req->get_json_params(), [ 'fields' => [
            'doc' => 'key', 'student_name' => 'text', 'parent_name' => 'text', 'email' => 'email', 'phone' => 'text', 'signature_name' => 'text', 'agree' => 'bool', 'website' => 'text', 'turnstile_token' => 'text',
        ] ] );
        $bad = Sentry_Guard::request_error();   // for example an "agree" that is not a yes: nothing is signed
        $p = array_map( function ( $v ) { return substr( (string) $v, 0, 2100 ); }, $p );   // a Turnstile token is up to 2048 characters
        foreach ( [ 'student_name', 'parent_name', 'email', 'signature_name', 'phone' ] as $f ) $p[ $f ] = mb_substr( $p[ $f ] ?? '', 0, $f === 'phone' ? 50 : 200 );
        if ( ! empty( $p['website'] ) ) return rest_ensure_response( [ 'ok' => true, 'message' => 'Thank you. Your form has been received.' ] ); // honeypot
        if ( $bad ) return $bad;
        $d = self::get( sanitize_key( $p['doc'] ?? '' ) );
        if ( ! $d || ! $d['enabled'] || $d['type'] !== 'release' || ! $d['online'] ) return new WP_Error( 'no_form', 'This form is not available online.', [ 'status' => 404 ] );
        $key = 'sentry_doc_rl_' . md5( self::ip() );
        $n = (int) get_transient( $key );
        if ( $n >= 8 ) return new WP_Error( 'slow_down', 'Too many forms from this connection. Please try again later or contact the studio.', [ 'status' => 429 ] );
        foreach ( [ 'student_name', 'parent_name', 'email', 'signature_name' ] as $f ) {
            if ( trim( (string) ( $p[ $f ] ?? '' ) ) === '' ) return new WP_Error( 'missing', 'Please fill in every required box.', [ 'status' => 400 ] );
        }
        if ( ! is_email( $p['email'] ) ) return new WP_Error( 'bad_email', 'Please check the email address.', [ 'status' => 400 ] );
        if ( empty( $p['agree'] ) ) return new WP_Error( 'not_agreed', 'Please tick the box to agree.', [ 'status' => 400 ] );
        $ok = Sentry_Turnstile::check( $p['turnstile_token'] ?? '' );   // 1.16.0
        if ( is_wp_error( $ok ) ) return $ok;
        set_transient( $key, $n + 1, HOUR_IN_SECONDS );
        self::maybe_install();
        $text = self::plain( $d );
        self::insert( [
            'doc_id' => $d['id'], 'doc_title' => $d['title'], 'doc_text' => $text, 'doc_version' => md5( $text ), 'source' => 'online',
            'student_name' => sanitize_text_field( $p['student_name'] ), 'parent_name' => sanitize_text_field( $p['parent_name'] ),
            'email' => sanitize_email( $p['email'] ), 'phone' => sanitize_text_field( $p['phone'] ?? '' ),
            'signature_name' => sanitize_text_field( $p['signature_name'] ), 'ip' => self::ip(),
        ] );
        if ( class_exists( 'Sentry_Email' ) && ( $to = Sentry_Email::get_notification_recipient() ) ) {
            Sentry_Email::send_raw( $to, 'Form signed: ' . $d['title'] . ' (' . sanitize_text_field( $p['student_name'] ) . ')',
                '<p><strong>' . esc_html( $p['parent_name'] ) . '</strong> signed <strong>' . esc_html( $d['title'] ) . '</strong> for ' . esc_html( $p['student_name'] ) . ' (' . esc_html( $p['email'] ) . ').</p>'
                . '<p>See every signed form in Studio Sentry › Studio Documents.</p>', 'document_signed' );
        }
        return rest_ensure_response( [ 'ok' => true, 'message' => 'Thank you, ' . sanitize_text_field( $p['parent_name'] ) . '. Your signed form has been received.' ] );
    }

    /* ─── Website ──────────────────────────────────────────────── */

    private static function money( $v ) {
        $v = trim( (string) $v );
        if ( $v === '' ) return '';
        return is_numeric( $v ) ? '$' . ( floor( (float) $v ) == (float) $v ? number_format( (float) $v ) : number_format( (float) $v, 2 ) ) : $v;
    }

    private static function price_table( $rows, $head ) {
        $rows = array_filter( (array) $rows, function ( $r ) { return trim( $r['label'] ?? '' ) !== ''; } );
        if ( ! $rows ) return '';
        $h = '<table class="sentry-doc-prices"><thead><tr><th scope="col">' . esc_html( $head ) . '</th><th scope="col">Price</th></tr></thead><tbody>';
        foreach ( $rows as $r ) {
            $per = self::PERS[ $r['per'] ?? '' ] ?? '';
            $h .= '<tr><th scope="row">' . esc_html( $r['label'] ) . ( ( $r['note'] ?? '' ) !== '' ? '<span>' . esc_html( $r['note'] ) . '</span>' : '' ) . '</th>'
                . '<td><strong>' . esc_html( self::money( $r['price'] ?? '' ) ) . '</strong>' . ( $per !== '' ? ' <span>' . esc_html( $per ) . '</span>' : '' ) . '</td></tr>';
        }
        return $h . '</tbody></table>';
    }

    public static function shortcode( $atts ) {
        $a = shortcode_atts( [ 'id' => '', 'title' => '0' ], $atts );
        $d = self::get( sanitize_key( $a['id'] ) );
        if ( ! $d || ( ! $d['enabled'] && ! current_user_can( 'manage_options' ) ) ) return '';
        wp_enqueue_style( 'sentry-documents', SENTRY_URL . 'modules/documents/assets/documents.css', [], SENTRY_ASSET_VER );
        $h = '<div class="sentry-doc sentry-doc--' . esc_attr( $d['type'] ) . '">';
        if ( ! $d['enabled'] ) $h .= '<p class="sentry-doc-off">This document is switched off, so only you can see it. Switch it on in Studio Sentry › Studio Documents.</p>';
        if ( $a['title'] === '1' ) $h .= '<h2>' . esc_html( $d['title'] ) . '</h2>';
        if ( $d['type'] === 'tuition' ) {
            $h .= self::price_table( $d['rows'], 'Tuition' ) . self::price_table( $d['fees'], 'Fees' );
        }
        $h .= '<div class="sentry-doc-body">' . wpautop( wp_kses_post( self::fill( $d['body'] ) ) ) . '</div>';
        if ( $d['type'] === 'release' ) $h .= self::release_html( $d );
        if ( $d['updated'] ) $h .= '<p class="sentry-doc-updated">Last updated ' . esc_html( date_i18n( 'F j, Y', strtotime( $d['updated'] ) ) ) . '</p>';
        return $h . '</div>';
    }

    private static function release_html( $d ) {
        $h = '';
        if ( $d['print'] ) {
            wp_enqueue_script( 'sentry-doc-print', SENTRY_URL . 'modules/documents/assets/print.js', [], SENTRY_ASSET_VER, true );   // 2.4.10
            $pdf = $d['pdf'] ? wp_get_attachment_url( $d['pdf'] ) : '';
            $h .= '<div class="sentry-doc-print"><div class="sentry-doc-sign-lines" aria-hidden="true"><span>Student name</span><span>Parent or guardian</span><span>Signature</span><span>Date</span></div>'
                . '<p class="sentry-doc-actions">' . ( $pdf ? '<a class="sentry-doc-btn" href="' . esc_url( $pdf ) . '" download>Download the form (PDF)</a> ' : '' )
                . '<button type="button" class="sentry-doc-btn sentry-doc-btn--ghost" data-sentry-print>Print this form</button></p></div>';
        }
        if ( $d['online'] ) {
            Sentry_Turnstile::enqueue();   // 1.16.0: before documents.js, which uses it
            wp_enqueue_script( 'sentry-documents', SENTRY_URL . 'modules/documents/assets/documents.js', [], SENTRY_ASSET_VER, true );
            $f = 'sentry-doc-' . esc_attr( $d['id'] );
            $h .= '<form class="sentry-doc-form" data-doc="' . esc_attr( $d['id'] ) . '" data-api="' . esc_url( rest_url( 'sentry/v1/documents/sign' ) ) . '" novalidate>'
                . '<h3>Sign this form online</h3><div class="sentry-doc-grid">'
                . '<p><label for="' . $f . '-s">Student\'s name *</label><input id="' . $f . '-s" name="student_name" required autocomplete="off"></p>'
                . '<p><label for="' . $f . '-p">Parent or guardian *</label><input id="' . $f . '-p" name="parent_name" required autocomplete="name"></p>'
                . '<p><label for="' . $f . '-e">Email *</label><input id="' . $f . '-e" type="email" name="email" required autocomplete="email"></p>'
                . '<p><label for="' . $f . '-t">Phone</label><input id="' . $f . '-t" type="tel" name="phone" autocomplete="tel"></p></div>'
                . '<p class="sentry-doc-agree"><label><input type="checkbox" name="agree" value="1" required> I have read this form and agree to it.</label></p>'
                . '<p><label for="' . $f . '-g">Type your full name as your signature *</label><input id="' . $f . '-g" name="signature_name" class="sentry-doc-sig" required></p>'
                . '<input type="text" name="website" class="sentry-doc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">'
                . '<div class="sentry-doc-captcha"></div>'
                . '<p><button type="submit" class="sentry-doc-btn">Sign and send</button></p><p class="sentry-doc-msg" role="status" aria-live="polite"></p></form>';
        }
        if ( $d['registration'] ) {
            $h .= '<p class="sentry-doc-note">Families also ' . ( $d['required'] ? 'accept' : 'can accept' ) . ' this form with a tick box at the end of registration.</p>';
        }
        return $h;
    }

    /** The cookie notice, when the Cookie Policy is on and its notice is switched on. */
    public static function cookie_notice() {
        if ( is_admin() ) return;
        $c = self::get( 'cookie' );
        if ( ! $c || ! $c['enabled'] || ! $c['banner'] ) return;
        // 2.4.0: the IDs are kept in Settings › Analytics (empty for staff the studio does not count).
        $ids = class_exists( 'Sentry_Analytics' ) ? Sentry_Analytics::ids_for_visitor() : [ 'ga4' => '', 'pixel' => '' ];
        $ga  = $ids['ga4'];
        $px  = $ids['pixel'];
        $url = self::url( $c );
        $services = array_filter( [ $ga !== '' ? 'Google Analytics' : '', $px !== '' ? 'the Meta Pixel' : '' ] );   // 2.5.0: the notice says what Allow turns on
        ?>
<div class="sentry-cookie" id="sentry-cookie" role="dialog" aria-label="Cookies" hidden>
  <p><?php echo esc_html( $c['message'] ); ?><?php if ( $services ) echo ' ' . esc_html( 'Allow loads ' . implode( ' and ', $services ) . '.' ); ?><?php if ( $url ) : ?> <a href="<?php echo esc_url( $url ); ?>">Cookie Policy</a><?php endif; ?></p>
  <button type="button" class="sentry-cookie-no">No thanks</button><button type="button" class="sentry-cookie-yes">Allow</button>
</div>
<button type="button" class="sentry-cookie-open" id="sentry-cookie-open" hidden>Cookie settings</button>
<?php Sentry_Inline::start(); ?>.sentry-cookie-open{position:fixed;left:12px;bottom:12px;z-index:99989;background:#fff;color:#1F1A2E;border:1px solid #cfc9da;border-radius:999px;padding:5px 12px;font-size:12px;cursor:pointer}.sentry-cookie-open[hidden]{display:none}.sentry-cookie{position:fixed;left:16px;right:16px;bottom:16px;z-index:99990;max-width:560px;margin:0 auto;background:#fff;color:#1F1A2E;border:1px solid #e5e1ee;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.15);padding:14px 16px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;font-size:14px;line-height:1.5}.sentry-cookie[hidden]{display:none}.sentry-cookie p{flex:1 1 260px;margin:0}.sentry-cookie button{border:2px solid var(--wp--preset--color--primary,#7C3AED);border-radius:999px;padding:7px 16px;font:inherit;font-weight:600;cursor:pointer;background:#fff;color:var(--wp--preset--color--primary,#7C3AED)}.sentry-cookie .sentry-cookie-yes{background:var(--wp--preset--color--primary,#7C3AED);color:#fff}<?php Sentry_Inline::style( 'sentry-documents-css1' ); ?>
<?php Sentry_Inline::start(); ?>
(function(){var K='sentry_consent',el=document.getElementById('sentry-cookie'),ga=<?php echo wp_json_encode( $ga ); ?>,px=<?php echo wp_json_encode( $px ); ?>,ids=[ga,px].filter(Boolean).join('.');
function get(){var m=document.cookie.match(/(?:^|; )sentry_consent=([^;]+)/);return m?m[1]:'';}
function set(v){document.cookie=K+'='+v+'; path=/; max-age='+(365*86400)+'; SameSite=Lax'+(location.protocol==='https:'?'; Secure':'');}
// The answer names the services it was given for, so a service added later asks again.
function allowed(){return ids!==''&&get()==='yes.'+ids;}
var loaded=false;function load(){if(loaded||!allowed())return;loaded=true;
 if(ga){<?php echo Sentry_Analytics::ga_boot_js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script text ?>var s=document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtm.js?id='+encodeURIComponent(ga);document.head.appendChild(s);}
 if(px){<?php echo $px !== '' ? Sentry_Analytics::pixel_js( $px ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script text; the ID is digits only and JSON-encoded ?>}}
// No thanks after Allow: stop both services now, delete their cookies, and reload so none of their code is left on the page.
function stop(){
 if(ga)window['ga-disable-'+ga]=true;
 if(window.fbq)window.fbq('consent','revoke');
 var h=location.hostname.split('.');
 document.cookie.split('; ').forEach(function(c){var n=c.split('=')[0];if(!/^(_ga|_gid|_gat|_gcl|_fbp|_fbc)/.test(n))return;
  document.cookie=n+'=; path=/; max-age=0';
  for(var i=0;i<h.length-1;i++)document.cookie=n+'=; path=/; max-age=0; domain=.'+h.slice(i).join('.');});
}
function ask(){el.hidden=false;el.querySelector('.sentry-cookie-yes').focus();}
var v=get();if(allowed())load();else if(v!=='no'&&(ids!==''||!v))el.hidden=false;
el.querySelector('.sentry-cookie-yes').addEventListener('click',function(){set('yes'+(ids?'.'+ids:''));el.hidden=true;load();reopen();});
el.querySelector('.sentry-cookie-no').addEventListener('click',function(){var was=loaded||get().indexOf('yes')===0;set('no');el.hidden=true;if(was){stop();location.reload();}else reopen();});
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href="#cookie-settings"]');if(a){e.preventDefault();ask();}});
// The way back to this notice: the footer's Cookie settings link, or this button where the page has none.
function reopen(){var b=document.getElementById('sentry-cookie-open');b.hidden=!!document.querySelector('a[href="#cookie-settings"]');}
document.getElementById('sentry-cookie-open').addEventListener('click',ask);
if(el.hidden)reopen();
})();
<?php Sentry_Inline::script( 'sentry-documents-js2', [] ); ?>
        <?php
    }

    /* ─── Admin ────────────────────────────────────────────────── */

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Studio Documents', 'Studio Documents', 'manage_options', self::PAGE, [ __CLASS__, 'render' ] );
    }

    public static function admin_assets( $hook ) {
        if ( substr( (string) $hook, -strlen( '_page_' . self::PAGE ) ) !== '_page_' . self::PAGE ) return;
        wp_enqueue_media();
        wp_enqueue_style( 'sentry-documents-admin', SENTRY_URL . 'modules/documents/assets/documents-admin.css', [], SENTRY_ASSET_VER );
        wp_enqueue_script( 'sentry-documents-admin', SENTRY_URL . 'modules/documents/assets/documents-admin.js', [ 'jquery' ], SENTRY_ASSET_VER, true );
    }

    private static function back( $args = [] ) {
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) ) );
        exit;
    }

    private static function guard( $nonce ) {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to do this.' );
        check_admin_referer( $nonce );
    }

    /** Create or update the document's page, and keep its title in step. */
    /** Page body: on the full-width template the title and document sit in a 1140px group, like the other site pages. */
    private static function page_content( $id, $title, $wide ) {
        $sc = "<!-- wp:shortcode -->\n[sentry_document id=\"" . $id . "\"]\n<!-- /wp:shortcode -->";
        if ( ! $wide ) return $sc;
        return "<!-- wp:group {\"style\":{\"spacing\":{\"padding\":{\"top\":\"var:preset|spacing|50\",\"bottom\":\"var:preset|spacing|60\"}}},\"layout\":{\"type\":\"constrained\",\"contentSize\":\"1140px\"}} -->\n"
            . "<div class=\"wp-block-group\" style=\"padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60)\">"
            . "<!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">" . esc_html( $title ) . "</h1>\n<!-- /wp:heading -->\n\n"
            . $sc . "</div>\n<!-- /wp:group -->";
    }

    private static function has_wide_template() {
        return function_exists( 'get_block_template' ) && get_block_template( get_stylesheet() . '//page-full-width' );
    }

    private static function ensure_page( &$d ) {
        $wide = self::has_wide_template();
        $tpl  = $wide ? 'page-full-width' : '';
        if ( $d['page_id'] && ( $p = get_post( $d['page_id'] ) ) ) {
            // Rewrite the body only while it is still one Studio Sentry wrote (never a page the owner edited).
            $ours = [ self::page_content( $d['id'], $p->post_title, false ), self::page_content( $d['id'], $p->post_title, true ) ];
            $up = [];
            if ( in_array( trim( $p->post_content ), $ours, true ) ) {
                $new = self::page_content( $d['id'], $d['title'], $wide );
                if ( $new !== trim( $p->post_content ) ) $up['post_content'] = $new;
                if ( get_page_template_slug( $p ) !== $tpl ) $up['page_template'] = $tpl;
            }
            if ( $p->post_title !== $d['title'] ) $up['post_title'] = $d['title'];
            if ( $p->post_status !== 'publish' ) $up['post_status'] = 'publish';
            if ( $up ) wp_update_post( [ 'ID' => $p->ID ] + $up );
            return;
        }
        $id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $d['title'], 'post_name' => sanitize_title( $d['title'] ),
                                'post_content' => self::page_content( $d['id'], $d['title'], $wide ), 'page_template' => $tpl ] );
        if ( $id && ! is_wp_error( $id ) ) {
            $d['page_id'] = (int) $id;
            Sentry_Pages::use_site_template( $id );
        }
    }

    /** A line of the tuition or fees table, as posted. */
    const PRICE_ROW = [ 'fields' => [ 'label' => 'text', 'price' => 'text', 'per' => 'text', 'note' => 'text' ] ];

    public static function handle_save() {
        self::guard( 'sentry_doc_save' );
        $docs = self::all();
        $id = Sentry_Guard::posted( [ 'id' => 'key' ] )['id'] ?? ''; // nonce checked by guard() above
        if ( ! isset( $docs[ $id ] ) ) self::back( [ 'msg' => 'missing' ] );
        $in = Sentry_Guard::posted( [ // nonce checked by guard() above
            'title' => 'text', 'body' => 'html', 'enabled' => 'bool', 'footer' => 'bool', 'pdf' => 'id', 'banner' => 'bool', 'message' => 'text', 'print' => 'bool', 'online' => 'bool', 'registration' => 'bool', 'required' => 'bool',
            'rows' => [ 'list' => self::PRICE_ROW ], 'fees' => [ 'list' => self::PRICE_ROW ],
        ] );
        if ( Sentry_Guard::refused( $in, [ 'title', 'body' ] ) !== '' ) self::back( [ 'doc' => $id, 'msg' => 'damaged' ] );
        $d = $docs[ $id ];
        $was = $d['enabled'];
        $d['title']   = mb_substr( sanitize_text_field( $in['title'] ?? $d['title'] ), 0, 120 ) ?: $d['title'];
        $d['body']    = wp_kses_post( $in['body'] ?? '' );
        $d['enabled'] = empty( $in['enabled'] ) ? 0 : 1;
        $d['footer']  = empty( $in['footer'] ) ? 0 : 1;
        if ( $d['type'] === 'tuition' ) {
            foreach ( [ 'rows', 'fees' ] as $k ) {
                $list = [];
                foreach ( (array) ( $in[ $k ] ?? [] ) as $r ) {
                    $label = sanitize_text_field( $r['label'] ?? '' );
                    if ( $label === '' ) continue;
                    $per = isset( self::PERS[ $r['per'] ?? '' ] ) ? $r['per'] : '';
                    $list[] = [ 'label' => mb_substr( $label, 0, 120 ), 'price' => mb_substr( sanitize_text_field( $r['price'] ?? '' ), 0, 30 ), 'per' => $per, 'note' => mb_substr( sanitize_text_field( $r['note'] ?? '' ), 0, 160 ) ];
                }
                $d[ $k ] = array_slice( $list, 0, 40 );
            }
        }
        if ( $d['type'] === 'release' ) {
            foreach ( [ 'print', 'online', 'registration', 'required' ] as $k ) $d[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
            $pdf = absint( $in['pdf'] ?? 0 );
            $d['pdf'] = $pdf && get_post_mime_type( $pdf ) === 'application/pdf' ? $pdf : 0;
        }
        if ( $d['type'] === 'cookie' ) {
            $d['banner']  = empty( $in['banner'] ) ? 0 : 1;
            $d['message'] = mb_substr( sanitize_text_field( $in['message'] ?? '' ), 0, 300 );
            // 2.4.0: the analytics IDs are saved in Settings › Analytics.
        }
        $d['updated'] = current_time( 'Y-m-d' );
        if ( $d['enabled'] ) self::ensure_page( $d );
        elseif ( $was && $d['page_id'] && get_post( $d['page_id'] ) ) wp_update_post( [ 'ID' => $d['page_id'], 'post_status' => 'draft' ] );
        $docs[ $id ] = $d;
        self::put( $docs );
        self::back( [ 'doc' => $id, 'msg' => 'saved' ] );
    }

    public static function handle_add() {
        self::guard( 'sentry_doc_add' );
        $type = sanitize_key( wp_unslash( $_POST['type'] ?? 'custom' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by this handler's guard() / admin_guard() call
        if ( ! isset( self::types()[ $type ] ) || in_array( $type, [ 'cookie' ], true ) ) $type = 'custom';
        $docs = self::all();
        $base = $type === 'release' ? 'release' : $type; $i = 2; $id = $base;
        while ( isset( $docs[ $id ] ) ) $id = $base . '_' . $i++;
        $docs[ $id ] = self::blank( $type, $id, sanitize_key( wp_unslash( $_POST['choice'] ?? 'blank' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by this handler's guard() / admin_guard() call
        self::put( $docs );
        self::back( [ 'doc' => $id, 'msg' => 'added' ] );
    }

    public static function handle_delete() {
        self::guard( 'sentry_doc_delete' );
        $docs = self::all();
        $id = Sentry_Guard::posted( [ 'id' => 'key' ] )['id'] ?? ''; // nonce checked by guard() above
        if ( isset( $docs[ $id ] ) && ! in_array( $docs[ $id ]['type'], [ 'tuition', 'dress_code', 'policies', 'conduct', 'terms', 'privacy', 'cookie' ], true ) ) {
            if ( $docs[ $id ]['page_id'] && get_post( $docs[ $id ]['page_id'] ) ) wp_trash_post( $docs[ $id ]['page_id'] );
            unset( $docs[ $id ] );
            self::put( $docs );
        }
        self::back( [ 'msg' => 'deleted' ] );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        include __DIR__ . '/documents-admin.php';
    }
}

Sentry_Documents::init();
