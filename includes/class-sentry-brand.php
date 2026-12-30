<?php
/**
 * Studio Sentry › Pages › Brand (Studio Sentry 1.10.0; Studio Sentry only, not in Center Stage).
 *
 * One place for the studio's colours and fonts. They are written into the block theme's colour
 * and font presets (--wp--preset--color--primary and so on), so the Studio Sentry theme, the
 * Homepage sections, the Footer and anything else built on those presets follow them. The
 * Header keeps its own colour settings; saving here can update them to match.
 *
 * Option: sentry_brand. Until it is saved, the Studio Sentry theme's Customizer colours and
 * fonts (if any) are the starting values.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Brand {

    const OPTION    = 'sentry_brand';
    const PAGE_SLUG = 'sentry-brand';

    /** Colour fields: key => [label, help, theme preset slug, theme Customizer mod, default]. */
    public static function colors() {
        return [
            'primary'    => [ 'Main colour', 'Buttons, links, highlights and the small coloured lines above headings.', 'primary', 'studio_sentry_primary_color', '#7C3AED' ],
            'accent'     => [ 'Second colour', 'Softer touches: dots, borders, the second word of some headings.', 'accent', 'studio_sentry_accent_color', '#A78BFA' ],
            'text'       => [ 'Text', 'Headings and body text.', 'text', '', '#1A1A2E' ],
            'background' => [ 'Page background', 'The main background of the site.', 'background', '', '#FFFFFF' ],
            'surface'    => [ 'Light sections', 'Pale background used to set sections apart.', 'surface', 'studio_sentry_surface_color', '#F9FAFB' ],
            'dark'       => [ 'Dark sections', 'Dark bands such as the hero and the theme footer.', 'surface-dark', 'studio_sentry_dark_color', '#1A1A2E' ],
        ];
    }

    /** Font choices: key => [label, CSS stack, Google Fonts family or '' when no download is needed]. */
    public static function fonts() {
        $sans  = ', system-ui, -apple-system, sans-serif';
        $serif = ", Georgia, 'Times New Roman', serif";
        return [
            'lexend'           => [ 'Lexend (theme)', "Lexend{$sans}", '' ],
            'inter'            => [ 'Inter (theme)', "Inter{$sans}", '' ],
            'dm-sans'          => [ 'DM Sans', "'DM Sans'{$sans}", 'DM Sans' ],
            'libre-franklin'   => [ 'Libre Franklin', "'Libre Franklin'{$sans}", '' ],   // 2.0.0: bundled with the plugin
            'montserrat'       => [ 'Montserrat', "Montserrat{$sans}", 'Montserrat' ],
            'nunito'           => [ 'Nunito', "Nunito{$sans}", 'Nunito' ],
            'open-sans'        => [ 'Open Sans', "'Open Sans'{$sans}", 'Open Sans' ],
            'poppins'          => [ 'Poppins', "Poppins{$sans}", 'Poppins' ],
            'quicksand'        => [ 'Quicksand', "Quicksand{$sans}", 'Quicksand' ],
            'raleway'          => [ 'Raleway', "Raleway{$sans}", 'Raleway' ],
            'work-sans'        => [ 'Work Sans', "'Work Sans'{$sans}", 'Work Sans' ],
            'oswald'           => [ 'Oswald (tall, for headings)', "Oswald{$sans}", '' ],   // 2.4.5: bundled with the plugin
            'josefin-sans'     => [ 'Josefin Sans', "'Josefin Sans'{$sans}", 'Josefin Sans' ],
            'playfair-display' => [ 'Playfair Display (serif)', "'Playfair Display'{$serif}", '' ],   // 2.4.5: bundled
            'lora'             => [ 'Lora (serif)', "Lora{$serif}", '' ],   // 2.4.5: bundled
            'merriweather'     => [ 'Merriweather (serif)', "Merriweather{$serif}", 'Merriweather' ],
            'georgia'          => [ 'Georgia (serif, no download)', "Georgia, 'Times New Roman', Times, serif", '' ],
            'system'           => [ 'Device default (no download)', "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif", '' ],
        ];
    }

    /** 2.4.5: fonts the plugin ships (SIL OFL 1.1): key => style handle registered in studio-sentry.php. */
    const BUNDLED = [ 'libre-franklin' => 'sentry-libre-franklin', 'lora' => 'sentry-lora',
                      'playfair-display' => 'sentry-playfair-display', 'oswald' => 'sentry-oswald' ];

    /** 2.4.5: a font's name for a menu; fonts that would come from Google Fonts say so. */
    public static function label( $key ) {
        $f = self::fonts()[ $key ] ?? null;
        if ( ! $f ) return '';
        return $f[2] !== '' ? sprintf( '%s (Google Fonts)', $f[0] ) : $f[0];
    }

    /**
     * 2.4.5: has the studio allowed fonts from Google Fonts on its website (Pages › Brand)? Off until an
     * administrator ticks it: a Google font they choose then shows in the fallback font, and no visitor's
     * browser contacts Google.
     */
    public static function google_ok() {
        $o = get_option( self::OPTION, [] );
        return is_array( $o ) && ! empty( $o['google_fonts'] );
    }

    /** 2.4.5: the Google Fonts address for the website, or '' when the studio has not allowed Google Fonts. */
    public static function site_google_url( $keys ) {
        return self::google_ok() ? self::google_url( $keys ) : '';
    }

    /** 2.4.5: queue the bundled stylesheets of these fonts. */
    public static function enqueue_bundled( $keys ) {
        foreach ( array_unique( (array) $keys ) as $k ) {
            if ( isset( self::BUNDLED[ $k ] ) ) wp_enqueue_style( self::BUNDLED[ $k ] );
        }
    }

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 25 );
        add_filter( 'sentry_pages_tabs', [ __CLASS__, 'tab' ] );
        add_action( 'admin_post_sentry_brand_save', [ __CLASS__, 'save' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
        add_action( 'admin_post_sentry_font_previews', [ __CLASS__, 'handle_previews' ] );   // 2.4.1
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'print_css' ], 25 );   // 2.4.1: queued after the theme's styles
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_fonts' ] );
    }

    /* ─── Values ────────────────────────────────────────────────── */

    /** Starting values: the theme's Customizer choices when it has them, else the theme's own defaults. */
    public static function defaults() {
        $d = [];
        foreach ( self::colors() as $k => $c ) {
            $mod = $c[3] ? sanitize_hex_color( (string) get_theme_mod( $c[3], '' ) ) : '';
            $d[ $k ] = $mod ?: $c[4];
        }
        $fonts = self::fonts();
        $h = (string) get_theme_mod( 'studio_sentry_heading_font', 'lexend' );
        $b = (string) get_theme_mod( 'studio_sentry_body_font', 'inter' );
        $d['heading_font'] = isset( $fonts[ $h ] ) ? $h : 'lexend';
        $d['body_font']    = isset( $fonts[ $b ] ) ? $b : 'inter';
        return $d;
    }

    public static function saved() {
        return get_option( self::OPTION, null ) !== null;
    }

    public static function get() {
        $o = get_option( self::OPTION, [] );
        return array_merge( self::defaults(), is_array( $o ) ? array_intersect_key( $o, self::defaults() ) : [] );
    }

    /** #RRGGBB darker by $pct percent (for button hover). */
    public static function darken( $hex, $pct = 12 ) {
        $hex = ltrim( (string) $hex, '#' );
        if ( strlen( $hex ) === 3 ) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        if ( strlen( $hex ) !== 6 ) return '#' . $hex;
        $out = '#';
        foreach ( str_split( $hex, 2 ) as $c ) $out .= str_pad( dechex( (int) round( hexdec( $c ) * ( 1 - $pct / 100 ) ) ), 2, '0', STR_PAD_LEFT );
        return $out;
    }

    /** Black or white, whichever reads better on $hex. */
    public static function on_color( $hex ) {
        $hex = ltrim( (string) $hex, '#' );
        if ( strlen( $hex ) !== 6 ) return '#ffffff';
        list( $r, $g, $b ) = array_map( 'hexdec', str_split( $hex, 2 ) );
        return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 160 ? '#1A1A2E' : '#ffffff';
    }

    public static function google_url( $keys ) {
        $fam = [];
        foreach ( array_unique( (array) $keys ) as $k ) {
            $f = self::fonts()[ $k ][2] ?? '';
            if ( $f !== '' ) $fam[] = 'family=' . str_replace( ' ', '+', $f ) . ':wght@300;400;500;600;700';
        }
        return $fam ? 'https://fonts.googleapis.com/css2?' . implode( '&', $fam ) . '&display=swap' : '';
    }

    /* ─── Front end ─────────────────────────────────────────────── */

    public static function enqueue_fonts() {
        if ( ! self::saved() ) return;
        $o = self::get();
        self::enqueue_bundled( [ $o['heading_font'], $o['body_font'] ] );
        $url = self::site_google_url( [ $o['heading_font'], $o['body_font'] ] );   // 2.4.5: only once the studio has allowed Google Fonts
        if ( $url ) wp_enqueue_style( 'sentry-brand-fonts', $url, [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts CSS URL; a ?ver would change the font request.
    }

    /** The brand as CSS: the theme's presets, plus headings and body text. Nothing until it is saved. */
    public static function css() {
        $o = self::get();
        $vars = [];
        foreach ( self::colors() as $k => $c ) {
            if ( $o[ $k ] ) $vars[] = '--wp--preset--color--' . $c[2] . ':' . $o[ $k ];
        }
        $vars[] = '--wp--preset--color--primary-dark:' . self::darken( $o['primary'] );
        // 2.4.0: the Studio Sentry theme 2.0.3 names its text colour "contrast" (a palette colour named "text"
        // made WordPress override every block's own text colour); set both names.
        if ( $o['text'] ) $vars[] = '--wp--preset--color--contrast:' . $o['text'];
        $fonts = self::fonts();
        $hs = $fonts[ $o['heading_font'] ][1] ?? '';
        $bs = $fonts[ $o['body_font'] ][1] ?? '';
        // The Studio Sentry theme's headings use the "lexend" preset and its body text the "inter" one.
        if ( $hs ) $vars[] = '--wp--preset--font-family--lexend:' . $hs;
        if ( $bs ) $vars[] = '--wp--preset--font-family--inter:' . $bs;
        $css = ':root{' . implode( ';', $vars ) . '}';
        if ( $bs ) $css .= 'body{font-family:' . $bs . '}';
        if ( $hs ) $css .= 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title{font-family:' . $hs . '}';
        return $css;
    }

    public static function print_css() {
        if ( ! self::saved() ) return;
        // 2.4.1: through the style queue, after the theme's own styles (block themes: global styles)
        $deps = wp_style_is( 'global-styles', 'registered' ) ? [ 'global-styles' ] : [];
        wp_register_style( 'sentry-brand', false, $deps, SENTRY_ASSET_VER );
        Sentry_Inline::style( 'sentry-brand', wp_strip_all_tags( self::css() ) );
    }

    /* ─── Header ────────────────────────────────────────────────── */

    /** Header settings that follow the brand when "Update the header" is ticked. */
    public static function header_values( $o ) {
        $p = $o['primary']; $t = $o['text']; $bg = $o['background'];
        $f = self::fonts()[ $o['body_font'] ] ?? null;
        $v = [
            'announcement_bg' => $o['surface'], 'announcement_text_color' => $p, 'announcement_highlight_color' => $t,
            'header_bg' => $bg, 'nav_text_color' => $t, 'nav_hover_color' => $p,
            'dropdown_bg' => $bg, 'dropdown_text_color' => $t, 'dropdown_border_color' => $p,
            'cta_bg' => $p, 'cta_hover_bg' => self::darken( $p ), 'cta_text_color' => self::on_color( $p ),
            'mobile_bg' => $bg, 'mobile_text_color' => $t, 'mobile_accent_color' => $p,
            'hamburger_color' => $t, 'hamburger_active_color' => $t,
        ];
        if ( $f ) {
            $v['font_family'] = $f[2] !== '' ? $f[2] : trim( explode( ',', $f[1] )[0], "' " );
            // 2.4.5: a bundled font (Lexend, Libre Franklin, Lora, Playfair Display, Oswald) needs no address: the
            // header loads it from the plugin (sentry_bundled_font_css()). Google Fonts only once the studio allowed it.
            $v['font_url']    = self::site_google_url( [ $o['body_font'] ] );
            // The Studio Sentry theme's Inter is on Google Fonts too: for the header on other themes, if allowed.
            if ( $v['font_url'] === '' && $o['body_font'] === 'inter' && self::google_ok() ) {
                $v['font_url'] = 'https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap';
            }
        }
        return $v;
    }

    private static function update_header( $o ) {
        if ( ! class_exists( 'Sentry_Header_Nav_Settings' ) ) return false;
        $key = Sentry_Header_Nav_Settings::OPTION_KEY;
        $cur = get_option( $key, null );
        // Only a header that is already set up: saving it here would switch the site to it.
        if ( ! is_array( $cur ) ) return false;
        update_option( $key, array_merge( Sentry_Header_Nav_Settings::get(), $cur, self::header_values( $o ) ) );
        return true;
    }

    /* ─── Admin ─────────────────────────────────────────────────── */

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Brand', 'Brand', 'manage_options', self::PAGE_SLUG, [ __CLASS__, 'render' ] );
    }

    /** Brand is the first tab after All Pages. */
    public static function tab( $tabs ) {
        $out = [];
        foreach ( $tabs as $k => $t ) {
            $out[ $k ] = $t;
            if ( $k === 'pages' ) $out['brand'] = [ 'label' => 'Brand', 'slug' => self::PAGE_SLUG ];
        }
        return $out;
    }

    /* ─── 2.4.1: font previews from Google only when the admin asks for them ─── */

    const PREVIEW_META = 'sentry_google_font_previews';

    /** Has this admin chosen to see font previews from Google Fonts? Off until they do. */
    public static function previews_on() {
        return get_user_meta( get_current_user_id(), self::PREVIEW_META, true ) === '1';
    }

    public static function handle_previews() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'studio-sentry' ), 403 );
        check_admin_referer( 'sentry_font_previews' );
        update_user_meta( get_current_user_id(), self::PREVIEW_META, empty( $_GET['on'] ) ? '0' : '1' );
        wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
        exit;
    }

    /** The line above a font choice: show or stop the previews from Google Fonts. */
    public static function previews_note() {
        $on  = self::previews_on();
        $url = wp_nonce_url( add_query_arg( [ 'action' => 'sentry_font_previews', 'on' => $on ? 0 : 1 ], admin_url( 'admin-post.php' ) ), 'sentry_font_previews' );
        echo '<p class="description sentry-font-previews">';
        if ( $on ) {
            echo esc_html__( 'Font previews load from Google Fonts for you.', 'studio-sentry' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Stop loading them', 'studio-sentry' ) . '</a>';
        } else {
            echo esc_html__( 'Most fonts show in your computer\'s own font until you choose to see them.', 'studio-sentry' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Show font previews', 'studio-sentry' ) . '</a> '
                . esc_html__( '(loads them from Google Fonts, which receives your IP address).', 'studio-sentry' );
        }
        echo ' ' . esc_html__( 'On your site: Lexend, Libre Franklin, Lora, Playfair Display and Oswald come with Studio Sentry, Inter comes with the Studio Sentry theme, and Georgia and Device default need no download. Fonts marked Google Fonts load on your site only if you allow Google Fonts in Pages › Brand.', 'studio-sentry' );
        echo '</p>';
    }

    public static function admin_assets( $hook ) {
        if ( substr( (string) $hook, -strlen( '_page_' . self::PAGE_SLUG ) ) !== '_page_' . self::PAGE_SLUG ) return;
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
        wp_enqueue_style( 'sentry-lexend' );
        self::enqueue_bundled( array_keys( self::BUNDLED ) );   // 2.4.5: the bundled fonts preview without Google
        $url = self::previews_on() ? self::google_url( array_keys( self::fonts() ) ) : '';
        if ( $url ) wp_enqueue_style( 'sentry-brand-preview-fonts', $url, [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts CSS URL; a ?ver would change the font request.
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to do this.' );
        check_admin_referer( 'sentry_brand_save' );
        if ( Sentry_Guard::posted( [ 'reset' => 'bool' ] ) ) { // nonce checked above
            delete_option( self::OPTION );
            wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&msg=reset' ) );
            exit;
        }
        $in = Sentry_Guard::posted( [ 'brand' => [ 'fields' => array_fill_keys( array_keys( self::colors() ), 'text' ) + [ 'heading_font' => 'key', 'body_font' => 'key', 'google_fonts' => 'bool' ] ] ] )['brand'] ?? []; // nonce checked above
        $bad = Sentry_Guard::refused( $in, array_merge( array_keys( self::colors() ), [ 'heading_font', 'body_font' ] ) ) !== '';
        foreach ( self::colors() as $k => $c ) if ( ! $bad && trim( $in[ $k ] ) !== '' && ! sanitize_hex_color( trim( $in[ $k ] ) ) ) $bad = true;   // blank is the default colour
        foreach ( [ 'heading_font', 'body_font' ] as $k ) if ( ! $bad && ! isset( self::fonts()[ $in[ $k ] ] ) ) $bad = true;
        if ( $bad ) {
            wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&msg=damaged' ) );
            exit;
        }
        $d  = self::defaults();
        $o  = [];
        foreach ( self::colors() as $k => $c ) {
            $o[ $k ] = sanitize_hex_color( trim( (string) ( $in[ $k ] ?? '' ) ) ) ?: $d[ $k ];
        }
        foreach ( [ 'heading_font', 'body_font' ] as $k ) {
            $v = sanitize_key( $in[ $k ] ?? '' );
            $o[ $k ] = isset( self::fonts()[ $v ] ) ? $v : $d[ $k ];
        }
        $o['google_fonts'] = empty( $in['google_fonts'] ) ? 0 : 1;   // 2.4.5: the studio's own choice, off by default
        update_option( self::OPTION, $o );
        $hdr = Sentry_Guard::posted( [ 'update_header' => 'bool' ] ) && self::update_header( $o );
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&msg=' . ( $hdr ? 'saved_header' : 'saved' ) ) );
        exit;
    }

    /**
     * What Brand depends on (Mark's rule: a save warns, with a link to the control that fixes it).
     *
     * @return array [ [ 'warning'|'info', html ], ... ]
     */
    public static function dependency_notices() {
        $out  = [];
        $link = function ( $url, $text ) { return ' <a href="' . esc_url( $url ) . '"><strong>' . esc_html( $text ) . ' &rarr;</strong></a>'; };
        if ( ! current_theme_supports( 'sentry-site-chrome' ) ) {
            $out[] = [ 'warning', 'The active theme is not the Studio Sentry theme, so only Studio Sentry\'s own parts (homepage sections, header, footer) use these colours and fonts; the rest of the site keeps the theme\'s.' . $link( admin_url( 'themes.php' ), 'Appearance › Themes' ) ];
        }
        if ( class_exists( 'Sentry_Header_Nav_Settings' ) && is_array( get_option( Sentry_Header_Nav_Settings::OPTION_KEY, null ) ) ) {
            $h = Sentry_Header_Nav_Settings::get();
            if ( empty( $h['follow_site_colors'] ) ) {
                $out[] = [ 'warning', 'The header\'s <strong>Use the site\'s main colour</strong> is off, so its Register button and highlights keep their own colours unless you save Brand with "Update the header to match" ticked.' . $link( admin_url( 'admin.php?page=sentry-header-nav-settings&tab=cta' ), 'Header › CTA Button' ) ];
            }
        }
        return $out;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $o   = self::get();
        $msg = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        $stacks = wp_list_pluck( self::fonts(), 1 );
        ?>
        <div class="wrap sentry-admin-wrap sentry-brand">
            <h1 class="screen-reader-text">Brand</h1>
            <?php if ( $msg === 'damaged' ) : ?><div class="notice notice-error"><p>Nothing was saved, because part of the form could not be read. Please try again.</p></div><?php endif; ?>
            <?php if ( $msg === 'saved' ) : ?><div class="notice notice-success"><p>Brand saved. The website now uses these colours and fonts.</p></div><?php endif; ?>
            <?php if ( $msg === 'saved_header' ) : ?><div class="notice notice-success"><p>Brand saved, and the header now matches it.</p></div><?php endif; ?>
            <?php if ( $msg === 'reset' ) : ?><div class="notice notice-success"><p>Back to the theme's colours and fonts.</p></div><?php endif; ?>
            <?php foreach ( self::dependency_notices() as $n ) : ?>
                <div class="notice notice-<?php echo $n[0] === 'warning' ? 'warning' : 'info'; ?>"><p><?php echo wp_kses_post( $n[1] ); ?></p></div>
            <?php endforeach; ?>
            <?php if ( ! self::saved() ) : ?><div class="notice notice-info"><p>Not saved yet: the website uses the theme's colours and fonts, shown below. Change anything and press Save.</p></div><?php endif; ?>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sentry-brand-grid">
                <input type="hidden" name="action" value="sentry_brand_save">
                <?php wp_nonce_field( 'sentry_brand_save' ); ?>
                <div class="sentry-brand-card">
                    <h2>Colours</h2>
                    <table class="form-table" role="presentation">
                    <?php foreach ( self::colors() as $k => $c ) : ?>
                        <tr><th scope="row"><label for="sentry-brand-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $c[0] ); ?></label></th>
                            <td><input type="text" id="sentry-brand-<?php echo esc_attr( $k ); ?>" class="sentry-brand-color" data-k="<?php echo esc_attr( $k ); ?>" name="brand[<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $o[ $k ] ); ?>" data-default-color="<?php echo esc_attr( $c[4] ); ?>">
                                <p class="description"><?php echo esc_html( $c[1] ); ?></p></td></tr>
                    <?php endforeach; ?>
                    </table>
                    <h2>Fonts</h2>
                    <?php self::previews_note(); ?>
                    <table class="form-table" role="presentation">
                    <?php foreach ( [ 'heading_font' => [ 'Headings', 'Page titles and section headings.' ], 'body_font' => [ 'Body text', 'Paragraphs, menus, buttons and forms. The header menu uses it too when the header is updated.' ] ] as $k => $lab ) : ?>
                        <tr><th scope="row"><label for="sentry-brand-<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $lab[0] ); ?></label></th>
                            <td><select id="sentry-brand-<?php echo esc_attr( $k ); ?>" class="sentry-brand-font" data-k="<?php echo esc_attr( $k ); ?>" name="brand[<?php echo esc_attr( $k ); ?>]">
                                <?php foreach ( self::fonts() as $fk => $f ) : ?><option value="<?php echo esc_attr( $fk ); ?>" data-stack="<?php echo esc_attr( $f[1] ); ?>"<?php selected( $o[ $k ], $fk ); ?>><?php echo esc_html( self::label( $fk ) ); ?></option><?php endforeach; ?>
                            </select><p class="description"><?php echo esc_html( $lab[1] ); ?></p></td></tr>
                    <?php endforeach; ?>
                    </table>
                    <?php // 2.4.5: Google Fonts on the website only with the studio's informed consent, off by default
                    $google_chosen = array_filter( [ $o['heading_font'], $o['body_font'] ], function ( $k ) { return ( self::fonts()[ $k ][2] ?? '' ) !== ''; } ); ?>
                    <p><label><input type="checkbox" name="brand[google_fonts]" value="1" <?php checked( self::google_ok() ); ?>> <?php esc_html_e( 'Load fonts marked Google Fonts from Google on my website', 'studio-sentry' ); ?></label></p>
                    <p class="description"><?php esc_html_e( 'Off unless you tick it. When it is on and you choose a font marked Google Fonts, each visitor’s browser downloads it from Google, which receives the visitor’s IP address; mention Google Fonts in your privacy policy. When it is off, those fonts show in a similar font the visitor already has. The other fonts come with Studio Sentry or need no download.', 'studio-sentry' ); ?></p>
                    <?php if ( $google_chosen && ! self::google_ok() ) : ?>
                    <div class="notice notice-info inline"><p><?php echo esc_html( sprintf( /* translators: %s: font names */ __( '%s will not load on your website until you allow Google Fonts above, or choose a font that comes with Studio Sentry.', 'studio-sentry' ), implode( ', ', array_map( function ( $k ) { return self::fonts()[ $k ][0]; }, array_unique( $google_chosen ) ) ) ) ); ?></p></div>
                    <?php endif; ?>
                    <?php if ( is_array( get_option( class_exists( 'Sentry_Header_Nav_Settings' ) ? Sentry_Header_Nav_Settings::OPTION_KEY : '', null ) ) ) : ?>
                    <p><label><input type="checkbox" name="update_header" value="1" checked> Update the header to match (its colours and menu font, in Pages › Header)</label></p>
                    <?php else : ?>
                    <p class="description">The header is not set up yet. Once it is (Pages › Header), come back and save here to give it these colours and fonts.</p>
                    <?php endif; ?>
                    <p class="submit">
                        <button type="submit" class="button button-primary">Save Brand</button>
                        <?php if ( self::saved() ) : ?><button type="submit" name="reset" value="1" class="button-link sentry-brand-reset" data-sentry-confirm="Go back to the theme&#039;s colours and fonts?">Back to the theme's colours and fonts</button><?php endif; ?>
                    </p>
                </div>

                <div class="sentry-brand-card sentry-brand-preview" id="sentry-brand-preview" aria-label="Preview">
                    <h2>Preview</h2>
                    <div class="sbp" style="--p:<?php echo esc_attr( $o['primary'] ); ?>;--a:<?php echo esc_attr( $o['accent'] ); ?>;--t:<?php echo esc_attr( $o['text'] ); ?>;--bg:<?php echo esc_attr( $o['background'] ); ?>;--s:<?php echo esc_attr( $o['surface'] ); ?>;--d:<?php echo esc_attr( $o['dark'] ); ?>;--hf:<?php echo esc_attr( $stacks[ $o['heading_font'] ] ?? '' ); ?>;--bf:<?php echo esc_attr( $stacks[ $o['body_font'] ] ?? '' ); ?>">
                        <div class="sbp-hero"><div class="sbp-eye">Now enrolling</div><div class="sbp-h1">Find your <span>rhythm</span></div><p>Classes for every age and level.</p><span class="sbp-btn">Register</span> <span class="sbp-btn sbp-ghost">View classes</span></div>
                        <div class="sbp-sec"><div class="sbp-eye">Upcoming events</div><div class="sbp-h2">What's <strong>happening</strong></div><p>Body text looks like this, with <a>a link</a> in it.</p></div>
                        <div class="sbp-light"><div class="sbp-h2">A light section</div><p>Pale background to set sections apart.</p></div>
                    </div>
                </div>
            </form>
        </div>
        
        <?php Sentry_Inline::start(); ?>
        jQuery(function ($) {
            var box = document.querySelector('#sentry-brand-preview .sbp');
            var map = { primary: '--p', accent: '--a', text: '--t', background: '--bg', surface: '--s', dark: '--d', heading_font: '--hf', body_font: '--bf' };
            $('.sentry-brand-color').wpColorPicker({
                change: function (e, ui) { box.style.setProperty(map[$(e.target).data('k')], ui.color.toString()); },
                clear: function () {}
            });
            $('.sentry-brand-font').on('change', function () {
                box.style.setProperty(map[$(this).data('k')], $(this).find(':selected').data('stack'));
            });
        });
        <?php Sentry_Inline::script( 'sentry-brand-js2', [ 'jquery' ] ); ?>
        <?php
    }
}
