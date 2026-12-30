<?php
/**
 * Studio Sentry › Pages › Footer: the editing screen for Sentry_Footer (1.9.0).
 * Page slug sentry-footer; saved through admin-post (action sentry_footer_save) into option sentry_footer.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Footer_Settings {

    const SLUG = 'sentry-footer';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
        add_action( 'admin_post_sentry_footer_save', [ __CLASS__, 'save' ] );
        add_action( 'admin_post_sentry_footer_reset', [ __CLASS__, 'reset' ] );
    }

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Footer', 'Footer', 'manage_options', self::SLUG, [ __CLASS__, 'render' ] );
    }

    public static function assets( $hook ) {
        if ( strpos( (string) $hook, self::SLUG ) === false ) return;
        wp_enqueue_media();
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_style( 'sentry-footer-admin', SENTRY_URL . 'modules/footer/assets/footer-admin.css', [], SENTRY_ASSET_VER );
        wp_enqueue_script( 'sentry-footer-admin', SENTRY_URL . 'modules/footer/assets/footer-admin.js', [ 'jquery', 'jquery-ui-sortable', 'wp-color-picker' ], SENTRY_ASSET_VER, true );
    }

    /* ─── Save ──────────────────────────────────────────────────── */

    private static function guard( $action ) {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to do this.' );
        check_admin_referer( $action );
    }

    private static function color( $v ) {
        $v = trim( (string) $v );
        return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $v ) ? $v : '';
    }

    private static function url( $u ) {
        $u = trim( (string) $u );
        if ( $u === '' ) return '';
        if ( $u[0] === '/' && ( strlen( $u ) === 1 || $u[1] !== '/' ) ) return preg_replace( '#[^A-Za-z0-9/\-_.~?=&%\#]#', '', $u );
        if ( preg_match( '#^(mailto|tel):#i', $u ) ) return esc_url_raw( $u, [ 'mailto', 'tel' ] );
        return esc_url_raw( $u );
    }

    /** 2.5.2: the fields of this form, for Sentry_Guard::posted(). clean() then checks each against its choices and limits. */
    private static function form_fields() {
        $col = [
            'type' => 'key', 'heading' => 'text', 'logo_mode' => 'key', 'logo' => 'url', 'logo_alt' => 'text', 'logo_h' => 'int', 'logo_w' => 'int', 'text' => 'html', 'show_social' => 'bool',
            'source' => 'key', 'menu' => 'id', 'show_address' => 'bool', 'show_phone' => 'bool', 'phone_label' => 'text', 'show_email' => 'bool', 'email_mode' => 'key', 'email_label' => 'text', 'email_url' => 'url',
            'show_hours' => 'bool', 'signup_url' => 'url', 'signup_label' => 'text',
            'links' => [ 'list' => [ 'fields' => [ 'label' => 'text', 'url' => 'url', 'new_tab' => 'bool' ] ] ],
        ];
        return [
            'enabled' => 'bool', 'columns' => 'int', 'first_wide' => 'bool', 'bottom' => 'html', 'show_credit' => 'bool', 'bg' => 'text', 'text_color' => 'text', 'link_color' => 'text', 'heading_color' => 'text',
            'cols' => [ 'map' => [ 'fields' => $col ], 'keys' => 'int' ],
        ];
    }

    public static function clean( $in ) {
        $in    = is_array( $in ) ? $in : [];
        $types = Sentry_Footer::types();
        $out   = [
            'enabled'       => empty( $in['enabled'] ) ? 0 : 1,
            'columns'       => max( 1, min( Sentry_Footer::MAX_COLS, (int) ( $in['columns'] ?? 4 ) ) ),
            'first_wide'    => empty( $in['first_wide'] ) ? 0 : 1,
            'bottom'        => wp_kses( (string) ( $in['bottom'] ?? '' ), Sentry_Footer::inline_tags() ),
            'show_credit'   => empty( $in['show_credit'] ) ? 0 : 1,
            'bg'            => self::color( $in['bg'] ?? '' ),
            'text_color'    => self::color( $in['text_color'] ?? '' ),
            'link_color'    => self::color( $in['link_color'] ?? '' ),
            'heading_color' => self::color( $in['heading_color'] ?? '' ),
            'cols'          => [],
        ];
        for ( $i = 0; $i < Sentry_Footer::MAX_COLS; $i++ ) {
            $c    = isset( $in['cols'][ $i ] ) && is_array( $in['cols'][ $i ] ) ? $in['cols'][ $i ] : [];
            $type = isset( $types[ $c['type'] ?? '' ] ) ? $c['type'] : 'text';
            $col  = Sentry_Footer::blank_col( $type );
            $col['heading']      = sanitize_text_field( $c['heading'] ?? '' );
            $col['logo_mode']    = in_array( $c['logo_mode'] ?? '', [ 'header', 'custom', 'none' ], true ) ? $c['logo_mode'] : 'header';
            $col['logo']         = esc_url_raw( (string) ( $c['logo'] ?? '' ) );
            $col['logo_alt']     = sanitize_text_field( $c['logo_alt'] ?? '' );
            $col['logo_h']       = min( 400, absint( $c['logo_h'] ?? 0 ) );
            $col['logo_w']       = min( 800, absint( $c['logo_w'] ?? 0 ) );
            $col['text']         = wp_kses( trim( (string) ( $c['text'] ?? '' ) ), Sentry_Footer::inline_tags() );
            $col['show_social']  = empty( $c['show_social'] ) ? 0 : 1;
            $col['source']       = ( $c['source'] ?? '' ) === 'menu' ? 'menu' : 'manual';
            $col['menu']         = absint( $c['menu'] ?? 0 );
            $col['show_address'] = empty( $c['show_address'] ) ? 0 : 1;
            $col['show_phone']   = empty( $c['show_phone'] ) ? 0 : 1;
            $col['phone_label']  = sanitize_text_field( $c['phone_label'] ?? '' );
            $col['show_email']   = empty( $c['show_email'] ) ? 0 : 1;
            $col['email_mode']   = ( $c['email_mode'] ?? '' ) === 'address' ? 'address' : 'page';
            $col['email_label']  = sanitize_text_field( $c['email_label'] ?? '' );
            $col['email_url']    = self::url( $c['email_url'] ?? '' );
            $col['show_hours']   = empty( $c['show_hours'] ) ? 0 : 1;
            $signup = trim( (string) ( $c['signup_url'] ?? '' ) );   // 2.5.2: a web address or a page of this site, never code
            $col['signup_url']   = preg_match( '#^[a-z][a-z0-9+.-]*:#i', $signup ) && ! preg_match( '#^https?://#i', $signup ) ? '' : self::url( $signup );
            $col['signup_label'] = sanitize_text_field( $c['signup_label'] ?? '' );
            $links = [];
            foreach ( (array) ( $c['links'] ?? [] ) as $l ) {
                $label = sanitize_text_field( $l['label'] ?? '' );
                $u     = self::url( $l['url'] ?? '' );
                if ( $label === '' && $u === '' ) continue;
                $links[] = [ 'label' => $label, 'url' => $u, 'new_tab' => empty( $l['new_tab'] ) ? 0 : 1 ];
                if ( count( $links ) >= Sentry_Footer::MAX_LINKS ) break;
            }
            $col['links'] = $links;
            $out['cols'][] = $col;
        }
        return $out;
    }

    public static function save() {
        self::guard( 'sentry_footer_save' );
        $in = Sentry_Guard::posted( [ 'sentry_footer' => [ 'fields' => self::form_fields() ] ] )['sentry_footer'] ?? []; // nonce checked by guard() above
        if ( Sentry_Guard::refused( $in, [ 'columns', 'cols' ] ) !== '' ) {
            wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'damaged' => 1 ], admin_url( 'admin.php' ) ) );
            exit;
        }
        update_option( Sentry_Footer::OPTION, self::clean( $in ), true );
        wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'saved' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function reset() {
        self::guard( 'sentry_footer_reset' );
        delete_option( Sentry_Footer::OPTION );
        wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'reset' => 1 ], admin_url( 'admin.php' ) ) );
        exit;
    }

    /* ─── Screen ────────────────────────────────────────────────── */

    private static function size_help() {
        return '<p class="sentry-ft-help"><strong>Fill in the height or the width.</strong> Leave the other empty and it follows the shape of the image, so it never looks stretched. Fill in both and the image is fitted inside that box. '
            . '<strong>For the best results:</strong> PNG with a see-through background, or WebP (JPG only on a plain white block); at least twice the size it shows at (shown 90&nbsp;px tall: at least 180&nbsp;px tall); best about 600&nbsp;&times;&nbsp;260&nbsp;px for a wide logo or 400&nbsp;&times;&nbsp;400&nbsp;px for a square one; largest 1200&nbsp;px on the longest side and under 300&nbsp;KB.</p>';
    }

    /**
     * Dependency warnings (1.10.2): footer parts that will show nothing because the information
     * they use is not filled in, with a link to where it is filled in.
     */
    public static function dependency_notices_html( $o ) {
        $set   = admin_url( 'admin.php?page=sentry-settings&tab=studio' );
        $hdr   = admin_url( 'admin.php?page=sentry-header-nav-settings&tab=header' );
        $warn  = [];
        $social = Sentry_Settings::social_links();
        for ( $i = 0; $i < (int) $o['columns']; $i++ ) {
            $c = $o['cols'][ $i ]; $n = 'Column ' . ( $i + 1 );
            if ( $c['type'] === 'contact' ) {
                if ( $c['show_hours'] && trim( (string) Sentry_Settings::get( 'studio_hours', '' ) ) === '' ) $warn[] = [ $n . ' shows Hours, but no hours are filled in, so nothing shows there.', $set, 'Add hours in Settings › Studio Information' ];
                if ( $c['show_address'] && ! Sentry_Settings::address_lines() ) $warn[] = [ $n . ' shows the Address, but it is not filled in.', $set, 'Settings › Studio Information' ];
                if ( $c['show_phone'] && trim( (string) Sentry_Settings::get( 'studio_phone', '' ) ) === '' ) $warn[] = [ $n . ' shows the Phone, but it is not filled in.', $set, 'Settings › Studio Information' ];
                if ( $c['show_email'] && $c['email_mode'] === 'address' && Sentry_Settings::public_email() === '' ) $warn[] = [ $n . ' shows the email address, but it is not filled in.', $set, 'Settings › Studio Information' ];
            }
            if ( $c['type'] === 'hours' && trim( (string) Sentry_Settings::get( 'studio_hours', '' ) ) === '' ) $warn[] = [ $n . ' is an Hours column, but no hours are filled in, so it is empty.', $set, 'Add hours in Settings › Studio Information' ];
            if ( ( $c['type'] === 'social' || ( $c['type'] === 'brand' && $c['show_social'] ) ) && ! $social ) $warn[] = [ $n . ' shows social media icons, but no social media pages are filled in.', $set, 'Settings › Studio Information' ];
            if ( $c['type'] === 'brand' && $c['logo_mode'] === 'header' && Sentry_Footer::header_logo() === '' ) $warn[] = [ $n . ' uses the header logo, but no header logo is set.', $hdr, 'Header › Header & Logo' ];
            if ( $c['type'] === 'brand' && $c['logo_mode'] === 'custom' && $c['logo'] === '' ) $warn[] = [ $n . ' is set to "A different image", but no image is chosen.', '', '' ];
            if ( $c['type'] === 'links' && $c['source'] === 'menu' && ! $c['menu'] ) $warn[] = [ $n . ' takes its links from a menu, but no menu is chosen.', admin_url( 'nav-menus.php' ), 'Menus' ];
            if ( $c['type'] === 'links' && $c['source'] === 'manual' && ! $c['links'] ) $warn[] = [ $n . ' has no links yet.', '', '' ];
            if ( $c['type'] === 'newsletter' ) {
                $saved = get_option( Sentry_Footer::OPTION );
                $old   = is_array( $saved ) && empty( $saved['cols'][ $i ]['signup_url'] ) && ! empty( $saved['cols'][ $i ]['embed'] );   // code pasted before 2.5.2
                if ( $c['signup_url'] === '' ) $warn[] = [ $n . ' is a Newsletter sign-up, but it has no sign-up page, so visitors cannot sign up.' . ( $old ? ' The form code pasted here before is no longer shown: add the web address of the sign-up form instead.' : '' ), '', '' ];
                elseif ( $old ) $warn[] = [ $n . ' now links to your sign-up form instead of showing it in the footer. Check the Sign-up page below, then save.', '', '' ];
            }
        }
        if ( ! $o['enabled'] ) $warn[] = [ '"Show the footer" is off, so no footer shows on any page.', '', '' ];
        $h = '';
        foreach ( $warn as $w ) {
            $h .= '<div class="sentry-notice warning">&#9888; ' . esc_html( $w[0] ) . ( $w[1] ? ' <a href="' . esc_url( $w[1] ) . '"><strong>' . esc_html( $w[2] ) . ' &rarr;</strong></a>' : '' ) . '</div>';
        }
        return $h;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $o      = Sentry_Footer::get();
        $types  = Sentry_Footer::types();
        $menus  = wp_get_nav_menus();
        $n      = 'sentry_footer';
        $set    = admin_url( 'admin.php?page=sentry-settings' );
        $addr   = implode( ' / ', Sentry_Settings::address_lines() );
        $phone  = (string) Sentry_Settings::get( 'studio_phone', '' );
        $email  = Sentry_Settings::public_email();
        $hours  = trim( (string) Sentry_Settings::get( 'studio_hours', '' ) );
        $social = Sentry_Settings::social_links();
        $hlogo  = Sentry_Footer::header_logo();
        ?>
        <div class="wrap sentry-admin-wrap sentry-ft-admin">
            <h1>Footer</h1>
            <?php if ( isset( $_GET['damaged'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display message only ?>
                <div class="notice notice-error"><p>Nothing was saved, because part of the form could not be read. Please try again.</p></div>
            <?php endif; ?>
            <?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
?>
                <div class="sentry-notice success">Saved. The footer is updated on every page. <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">View the site &#8599;</a></div>
                <?php echo wp_kses_post( self::dependency_notices_html( $o ) ); ?>
            <?php elseif ( isset( $_GET['reset'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
?>
                <div class="sentry-notice success">The footer is back to its starting layout.</div>
            <?php endif; ?>
            <div class="sentry-notice info">
                The footer is the band at the bottom of every page. Choose how many columns it has and what goes in each one.
                Fonts and colours come from the website unless you choose your own at the bottom of this screen.
                The address, phone, email, hours and social media links are kept in
                <a href="<?php echo esc_url( $set ); ?>">Settings › Studio Information</a>, so a change there updates the footer too.
                Nothing changes on the website until you press <strong>Save Footer</strong>.
            </div>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="sentry-ft-form">
                <input type="hidden" name="action" value="sentry_footer_save">
                <?php wp_nonce_field( 'sentry_footer_save' ); ?>

                <div class="sentry-ft-card">
                    <h2>Layout</h2>
                    <label class="sentry-ft-check"><input type="hidden" name="<?php echo esc_attr( $n ); ?>[enabled]" value="0"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $o['enabled'] ); ?>> Show the footer</label>
                    <div class="sentry-ft-row">
                        <label for="sentry-ft-columns">Number of columns</label>
                        <select name="<?php echo esc_attr( $n ); ?>[columns]" id="sentry-ft-columns">
                            <?php for ( $k = 1; $k <= Sentry_Footer::MAX_COLS; $k++ ) : ?>
                                <option value="<?php echo (int) $k; ?>" <?php selected( $o['columns'], $k ); ?>><?php echo (int) $k; ?></option>
                            <?php endfor; ?>
                        </select>
                        <label class="sentry-ft-check"><input type="hidden" name="<?php echo esc_attr( $n ); ?>[first_wide]" value="0"><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[first_wide]" value="1" <?php checked( $o['first_wide'] ); ?>> Make the first column a little wider</label>
                    </div>
                    <p class="sentry-ft-help">On phones the columns stack one under another. Drag a column by its title bar to change the order.</p>
                </div>

                <div class="sentry-ft-cols" id="sentry-ft-cols">
                <?php foreach ( $o['cols'] as $i => $c ) : $p = $n . '[cols][' . $i . ']'; ?>
                    <div class="sentry-ft-card sentry-ft-col" data-type="<?php echo esc_attr( $c['type'] ); ?>">
                        <div class="sentry-ft-col-head"><span class="dashicons dashicons-menu" aria-hidden="true"></span> <strong>Column <span class="sentry-ft-num"><?php echo (int) ( $i + 1 ); ?></span></strong></div>
                        <div class="sentry-ft-row">
                            <label>What goes here</label>
                            <select class="sentry-ft-type" data-k="type" name="<?php echo esc_attr( $p ); ?>[type]">
                                <?php foreach ( $types as $tk => $tl ) : ?>
                                    <option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $c['type'], $tk ); ?>><?php echo esc_html( $tl ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sentry-ft-row">
                            <label>Heading</label>
                            <input type="text" data-k="heading" name="<?php echo esc_attr( $p ); ?>[heading]" value="<?php echo esc_attr( $c['heading'] ); ?>" placeholder="Optional, e.g. Quick Links">
                        </div>

                        <!-- Logo and a few words -->
                        <div class="sentry-ft-f" data-for="brand">
                            <div class="sentry-ft-row">
                                <label>Image</label>
                                <span>
                                    <label class="sentry-ft-radio"><input type="radio" data-k="logo_mode" name="<?php echo esc_attr( $p ); ?>[logo_mode]" value="header" <?php checked( $c['logo_mode'], 'header' ); ?>> Same logo as the header</label>
                                    <label class="sentry-ft-radio"><input type="radio" data-k="logo_mode" name="<?php echo esc_attr( $p ); ?>[logo_mode]" value="custom" <?php checked( $c['logo_mode'], 'custom' ); ?>> A different image</label>
                                    <label class="sentry-ft-radio"><input type="radio" data-k="logo_mode" name="<?php echo esc_attr( $p ); ?>[logo_mode]" value="none" <?php checked( $c['logo_mode'], 'none' ); ?>> No image</label>
                                </span>
                            </div>
                            <div class="sentry-ft-row sentry-ft-logo-pick">
                                <label></label>
                                <span>
                                    <input type="hidden" class="sentry-ft-logo-url" data-k="logo" name="<?php echo esc_attr( $p ); ?>[logo]" value="<?php echo esc_attr( $c['logo'] ); ?>">
                                    <span class="sentry-ft-logo-prev" data-header="<?php echo esc_attr( $hlogo ); ?>"><?php
                                        $show = $c['logo_mode'] === 'custom' ? $c['logo'] : ( $c['logo_mode'] === 'header' ? $hlogo : '' );
                                        if ( $show ) echo '<img src="' . esc_url( $show ) . '" alt="">';
                                    ?></span>
                                    <button type="button" class="button sentry-ft-logo-choose">Choose image</button>
                                </span>
                            </div>
                            <div class="sentry-ft-row">
                                <label>Size</label>
                                <span>
                                    Height <input type="number" class="small-text" data-k="logo_h" name="<?php echo esc_attr( $p ); ?>[logo_h]" value="<?php echo $c['logo_h'] ? (int) $c['logo_h'] : ''; ?>" min="20" max="400" placeholder="auto"> px
                                    &nbsp; Width <input type="number" class="small-text" data-k="logo_w" name="<?php echo esc_attr( $p ); ?>[logo_w]" value="<?php echo $c['logo_w'] ? (int) $c['logo_w'] : ''; ?>" min="20" max="800" placeholder="auto"> px
                                </span>
                            </div>
                            <div class="sentry-ft-row"><label></label><?php echo wp_kses_post( self::size_help() ); ?></div>
                            <div class="sentry-ft-row">
                                <label>Image description</label>
                                <input type="text" data-k="logo_alt" name="<?php echo esc_attr( $p ); ?>[logo_alt]" value="<?php echo esc_attr( $c['logo_alt'] ); ?>" placeholder="Read aloud by screen readers, e.g. the studio name">
                            </div>
                        </div>

                        <!-- Text (brand, newsletter, text) -->
                        <div class="sentry-ft-f" data-for="brand newsletter text">
                            <div class="sentry-ft-row">
                                <label>Words</label>
                                <textarea rows="3" data-k="text" name="<?php echo esc_attr( $p ); ?>[text]"><?php echo esc_textarea( $c['text'] ); ?></textarea>
                            </div>
                        </div>
                        <div class="sentry-ft-f" data-for="brand">
                            <label class="sentry-ft-check"><input type="hidden" data-k="show_social" name="<?php echo esc_attr( $p ); ?>[show_social]" value="0"><input type="checkbox" data-k="show_social" name="<?php echo esc_attr( $p ); ?>[show_social]" value="1" <?php checked( $c['show_social'] ); ?>> Show the social media icons under the words</label>
                        </div>

                        <!-- Links -->
                        <div class="sentry-ft-f" data-for="links">
                            <div class="sentry-ft-row">
                                <label>Links come from</label>
                                <span>
                                    <label class="sentry-ft-radio"><input type="radio" class="sentry-ft-source" data-k="source" name="<?php echo esc_attr( $p ); ?>[source]" value="manual" <?php checked( $c['source'], 'manual' ); ?>> Typed in here</label>
                                    <label class="sentry-ft-radio"><input type="radio" class="sentry-ft-source" data-k="source" name="<?php echo esc_attr( $p ); ?>[source]" value="menu" <?php checked( $c['source'], 'menu' ); ?>> A menu</label>
                                </span>
                            </div>
                            <div class="sentry-ft-row sentry-ft-menu">
                                <label>Menu</label>
                                <span>
                                    <select data-k="menu" name="<?php echo esc_attr( $p ); ?>[menu]">
                                        <option value="0">Choose a menu</option>
                                        <?php foreach ( $menus as $m ) : ?>
                                            <option value="<?php echo (int) $m->term_id; ?>" <?php selected( (int) $c['menu'], (int) $m->term_id ); ?>><?php echo esc_html( $m->name ); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <a href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>">Edit menus</a>
                                </span>
                            </div>
                            <div class="sentry-ft-manual">
                                <table class="sentry-ft-links">
                                    <thead><tr><th></th><th>Words shown</th><th>Goes to (a page like <code>/dress-code/</code> or a full address)</th><th>New tab</th><th></th></tr></thead>
                                    <tbody>
                                    <?php foreach ( $c['links'] as $j => $l ) : ?>
                                        <tr>
                                            <td class="sentry-ft-grip"><span class="dashicons dashicons-menu"></span></td>
                                            <td><input type="text" data-l="label" value="<?php echo esc_attr( $l['label'] ); ?>"></td>
                                            <td><input type="text" data-l="url" value="<?php echo esc_attr( $l['url'] ); ?>"></td>
                                            <td><input type="checkbox" data-l="new_tab" value="1" <?php checked( $l['new_tab'] ); ?>></td>
                                            <td><button type="button" class="button-link sentry-ft-del" aria-label="Remove this link">&times;</button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <button type="button" class="button sentry-ft-add">+ Add a link</button>
                                <span class="sentry-ft-help-inline">Up to <?php echo (int) Sentry_Footer::MAX_LINKS; ?> links.</span>
                            </div>
                        </div>

                        <!-- Contact -->
                        <div class="sentry-ft-f" data-for="contact">
                            <p class="sentry-ft-from">From <a href="<?php echo esc_url( $set ); ?>">Settings › Studio Information</a>:</p>
                            <label class="sentry-ft-check"><input type="hidden" data-k="show_address" name="<?php echo esc_attr( $p ); ?>[show_address]" value="0"><input type="checkbox" data-k="show_address" name="<?php echo esc_attr( $p ); ?>[show_address]" value="1" <?php checked( $c['show_address'] ); ?>> Address <em><?php echo $addr !== '' ? esc_html( $addr ) : '(not filled in)'; ?></em> on two lines, linked to Google Maps</label>
                            <label class="sentry-ft-check"><input type="hidden" data-k="show_phone" name="<?php echo esc_attr( $p ); ?>[show_phone]" value="0"><input type="checkbox" data-k="show_phone" name="<?php echo esc_attr( $p ); ?>[show_phone]" value="1" <?php checked( $c['show_phone'] ); ?>> Phone <em><?php echo $phone !== '' ? esc_html( $phone ) : '(not filled in)'; ?></em>, tap to call on a phone</label>
                            <div class="sentry-ft-sub">Words in front of the number: <input type="text" data-k="phone_label" name="<?php echo esc_attr( $p ); ?>[phone_label]" value="<?php echo esc_attr( $c['phone_label'] ); ?>" placeholder="Ph:" style="width:80px"> <span class="sentry-ft-help-inline">e.g. Ph: or Call us: (leave empty for just the number)</span></div>
                            <label class="sentry-ft-check"><input type="hidden" data-k="show_email" name="<?php echo esc_attr( $p ); ?>[show_email]" value="0"><input type="checkbox" data-k="show_email" name="<?php echo esc_attr( $p ); ?>[show_email]" value="1" <?php checked( $c['show_email'] ); ?>> Email</label>
                            <div class="sentry-ft-sub">
                                <label class="sentry-ft-radio"><input type="radio" data-k="email_mode" name="<?php echo esc_attr( $p ); ?>[email_mode]" value="page" <?php checked( $c['email_mode'], 'page' ); ?>> A link to the contact page:</label>
                                <input type="text" data-k="email_label" name="<?php echo esc_attr( $p ); ?>[email_label]" value="<?php echo esc_attr( $c['email_label'] ); ?>" placeholder="Email Us" style="width:110px">
                                goes to <input type="text" data-k="email_url" name="<?php echo esc_attr( $p ); ?>[email_url]" value="<?php echo esc_attr( $c['email_url'] ); ?>" placeholder="/contact/" style="width:160px"><br>
                                <label class="sentry-ft-radio"><input type="radio" data-k="email_mode" name="<?php echo esc_attr( $p ); ?>[email_mode]" value="address" <?php checked( $c['email_mode'], 'address' ); ?>> The email address itself <em><?php echo $email !== '' ? esc_html( $email ) : '(not filled in)'; ?></em></label>
                            </div>
                            <label class="sentry-ft-check"><input type="hidden" data-k="show_hours" name="<?php echo esc_attr( $p ); ?>[show_hours]" value="0"><input type="checkbox" data-k="show_hours" name="<?php echo esc_attr( $p ); ?>[show_hours]" value="1" <?php checked( $c['show_hours'] ); ?>> Hours <em><?php echo $hours !== '' ? esc_html( str_replace( "\n", ' · ', $hours ) ) : '(not filled in, so nothing shows)'; ?></em></label>
                        </div>

                        <!-- Hours -->
                        <div class="sentry-ft-f" data-for="policies">
                            <p class="sentry-ft-from">Lists the documents ticked "List it in the footer" in <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-documents' ) ); ?>">Studio Sentry › Studio Documents</a> (Terms of Use, Privacy Policy and so on), plus "Cookie settings" when the cookie notice is on.</p>
                        </div>

                        <div class="sentry-ft-f" data-for="hours">
                            <p class="sentry-ft-from">Hours come from <a href="<?php echo esc_url( $set ); ?>">Settings › Studio Information</a>:
                                <em><?php echo $hours !== '' ? esc_html( str_replace( "\n", ' · ', $hours ) ) : 'not filled in yet, so this column stays empty.'; ?></em></p>
                        </div>

                        <!-- Social -->
                        <div class="sentry-ft-f" data-for="social brand">
                            <p class="sentry-ft-from">Social media icons come from <a href="<?php echo esc_url( $set ); ?>">Settings › Studio Information</a>:
                                <em><?php echo $social ? esc_html( implode( ', ', wp_list_pluck( $social, 'label' ) ) ) : 'none filled in yet'; ?></em>.</p>
                        </div>

                        <!-- Newsletter -->
                        <div class="sentry-ft-f" data-for="newsletter">
                            <div class="sentry-ft-row">
                                <label>Sign-up page</label>
                                <span>
                                    <input type="text" class="large-text" data-k="signup_url" name="<?php echo esc_attr( $p ); ?>[signup_url]" value="<?php echo esc_attr( $c['signup_url'] ); ?>" placeholder="https://">
                                    <span class="sentry-ft-help">The web address of your sign-up form. In Mailchimp, Constant Contact, MailerLite and most other email services, look for <em>Signup form URL</em>, <em>Hosted page</em> or <em>Share</em>. Visitors sign up there, straight to your list; Studio Sentry does not keep sign-ups. A page of this website works too, for example <code>/newsletter/</code>.</span>
                                </span>
                            </div>
                            <div class="sentry-ft-row">
                                <label>Words on the link</label>
                                <span><input type="text" class="regular-text" data-k="signup_label" name="<?php echo esc_attr( $p ); ?>[signup_label]" value="<?php echo esc_attr( $c['signup_label'] ); ?>" placeholder="Sign up for our newsletter"></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>

                <div class="sentry-ft-card">
                    <h2>Bottom line</h2>
                    <div class="sentry-ft-row">
                        <label>Words</label>
                        <span>
                            <input type="text" class="large-text" name="<?php echo esc_attr( $n ); ?>[bottom]" value="<?php echo esc_attr( $o['bottom'] ); ?>">
                            <span class="sentry-ft-help"><code>{year}</code> becomes this year and <code>{studio}</code> the studio name from Settings. Links can be added as <code>&lt;a href="https://…"&gt;words&lt;/a&gt;</code>. Leave empty for no bottom line.</span>
                        </span>
                    </div>
                    <div class="sentry-ft-row">
                        <label>Credit</label>
                        <span>
                            <label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[show_credit]" value="1" <?php checked( ! empty( $o['show_credit'] ) ); ?>> Show "Powered by Studio Sentry" under the bottom line</label>
                            <span class="sentry-ft-help">Off unless you tick it.</span>
                        </span>
                    </div>
                </div>

                <div class="sentry-ft-card">
                    <h2>Colours</h2>
                    <p class="sentry-ft-help">Leave these empty to use the website's own colours (recommended).</p>
                    <?php foreach ( [ 'bg' => 'Background', 'text_color' => 'Text', 'link_color' => 'Links', 'heading_color' => 'Headings' ] as $ck => $cl ) : ?>
                        <div class="sentry-ft-row"><label><?php echo esc_html( $cl ); ?></label><input type="text" class="sentry-ft-color" name="<?php echo esc_attr( $n ); ?>[<?php echo esc_attr( $ck ); ?>]" value="<?php echo esc_attr( $o[ $ck ] ); ?>"></div>
                    <?php endforeach; ?>
                </div>

                <p class="sentry-ft-actions">
                    <button type="submit" class="button button-primary button-large">Save Footer</button>
                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sentry_footer_reset' ), 'sentry_footer_reset' ) ); ?>" class="button sentry-ft-reset" data-sentry-confirm="Put the footer back to its starting layout? Your changes on this screen will be lost.">Back to starting layout</a>
                </p>
            </form>
        </div>
        <?php
    }
}

Sentry_Footer_Settings::init();
