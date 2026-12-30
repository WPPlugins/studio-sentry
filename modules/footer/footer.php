<?php
/**
 * Studio Sentry module: Footer (1.9.0)
 *
 * The site footer, edited in Studio Sentry › Pages › Footer and shown by [sentry_footer].
 * Up to five columns; each column is one kind of content: logo and a few words, a list of
 * links (from a WordPress menu or typed in), contact details, hours, social icons, a
 * newsletter sign-up (a link to the provider's page), or plain text. Address, phone, email, hours
 * and social links come from Studio Sentry › Settings › Studio Information, so they are kept
 * in one place. Colours and fonts follow the theme unless set here.
 *
 * Option: sentry_footer. Until it is saved, defaults() is used; a theme can supply its own starting
 * layout through the filter sentry_footer_defaults .
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Footer {

    const OPTION   = 'sentry_footer';
    const MAX_COLS = 5;
    const MAX_LINKS = 12;

    /** Column kinds, in the order they are offered. */
    public static function types() {
        return [
            'brand'      => 'Logo and a few words',
            'links'      => 'Links',
            'contact'    => 'Contact details',
            'policies'   => 'Policies and forms (Studio Documents)',
            'hours'      => 'Hours',
            'social'     => 'Social media icons',
            'newsletter' => 'Newsletter sign-up',
            'text'       => 'Text',
        ];
    }

    /** One empty column with every field, so saved data always has the same shape. */
    public static function blank_col( $type = 'text' ) {
        return [
            'type'          => $type,
            'heading'       => '',
            // brand
            'logo_mode'     => 'header',   // header | custom | none
            'logo'          => '',
            'logo_alt'      => '',
            'logo_h'        => 90,
            'logo_w'        => 0,
            'text'          => '',
            'show_social'   => 1,
            // links
            'source'        => 'manual',   // manual | menu
            'menu'          => 0,
            'links'         => [],
            // contact
            'show_address'  => 1,
            'show_phone'    => 1,
            'phone_label'   => 'Ph:',
            'show_email'    => 1,
            'email_mode'    => 'page',     // page | address
            'email_label'   => 'Email Us',
            'email_url'     => '/contact/',
            'show_hours'    => 0,
            // newsletter
            'signup_url'    => '',         // 2.5.2: a link to the sign-up page (was: pasted code)
            'signup_label'  => '',
        ];
    }

    /** Starting layout for a new site: three columns, nothing studio-specific. */
    public static function base_defaults() {
        $brand = array_merge( self::blank_col( 'brand' ), [ 'text' => '' ] );
        $links = array_merge( self::blank_col( 'links' ), [ 'heading' => 'Quick Links' ] );
        // Studio Sentry: start from the menu the Studio Sentry theme's setup made, when there is one
        $menu = function_exists( 'wp_get_nav_menu_object' ) ? wp_get_nav_menu_object( 'Primary Menu' ) : false;
        if ( $menu ) $links = array_merge( $links, [ 'source' => 'menu', 'menu' => (int) $menu->term_id ] );
        $cont  = array_merge( self::blank_col( 'contact' ), [ 'heading' => 'Contact', 'show_hours' => 1, 'email_mode' => 'address' ] );
        $pol   = array_merge( self::blank_col( 'policies' ), [ 'heading' => 'Studio Info' ] );
        return [
            'enabled'    => 1,
            'columns'    => 4,   // 1.14.0: logo | Quick Links | Policies | Contact
            'first_wide' => 1,
            'cols'       => [ $brand, $links, $pol, $cont, self::blank_col( 'text' ) ],
            'bottom'     => '&copy; {year} {studio}. All rights reserved.',
            'show_credit' => 0,   // 2.0.0: the "Powered by" credit is off unless the studio ticks it
            'bg'         => '',
            'text_color' => '',
            'link_color' => '',
            'heading_color' => '',
        ];
    }

    public static function defaults() {
        $d = apply_filters( 'sentry_footer_defaults', self::base_defaults() );
        return self::normalize( is_array( $d ) ? $d : self::base_defaults() );
    }

    /** True once the footer has been saved here or a theme supplied its own layout. */
    public static function in_place() {
        return get_option( self::OPTION, null ) !== null || has_filter( 'sentry_footer_defaults' );
    }

    public static function get() {
        $saved = get_option( self::OPTION, null );
        return is_array( $saved ) ? self::normalize( $saved ) : self::defaults();
    }

    /** Fill in missing keys so templates never need isset(). */
    public static function normalize( $o ) {
        $b = self::base_defaults();
        $o = array_merge( $b, array_intersect_key( (array) $o, $b ) );
        $cols = [];
        for ( $i = 0; $i < self::MAX_COLS; $i++ ) {
            $c = isset( $o['cols'][ $i ] ) && is_array( $o['cols'][ $i ] ) ? $o['cols'][ $i ] : [];
            // 2.5.2: code pasted into a newsletter column before this version is replaced by a link to the same sign-up page
            if ( ( $c['type'] ?? '' ) === 'newsletter' && ! isset( $c['signup_url'] ) && ! empty( $c['embed'] ) && is_string( $c['embed'] ) ) $c['signup_url'] = self::link_from_embed( $c['embed'] );
            $c = array_merge( self::blank_col( $c['type'] ?? 'text' ), array_intersect_key( $c, self::blank_col() ) );
            if ( ! isset( self::types()[ $c['type'] ] ) ) $c['type'] = 'text';
            $c['links'] = array_values( array_filter( array_map( function ( $l ) {
                if ( ! is_array( $l ) ) return null;
                $l = array_merge( [ 'label' => '', 'url' => '', 'new_tab' => 0 ], $l );
                return ( $l['label'] === '' && $l['url'] === '' ) ? null : $l;
            }, (array) $c['links'] ) ) );
            $cols[] = $c;
        }
        $o['cols']    = $cols;
        $o['columns'] = max( 1, min( self::MAX_COLS, (int) $o['columns'] ) );
        return $o;
    }

    public static function init() {
        add_shortcode( 'sentry_footer', [ __CLASS__, 'shortcode' ] );
        add_action( 'wp_enqueue_scripts', function () {
            wp_enqueue_style( 'sentry-footer', SENTRY_URL . 'modules/footer/assets/footer.css', [], SENTRY_ASSET_VER );
        }, 5 );   // early, so a theme's own footer rules (loaded later) win
        add_filter( 'sentry_live_edit_label', function ( $label, $tag ) {
            return $tag === 'sentry_footer' ? 'Footer: edit in Studio Sentry › Pages › Footer' : $label;
        }, 10, 2 );
        if ( is_admin() ) require_once __DIR__ . '/footer-settings.php';
    }

    /* ─── Helpers ───────────────────────────────────────────────── */

    /** Site-relative paths ("/dress-code/") become full links; full addresses stay as they are. */
    public static function link( $u ) {
        $u = trim( (string) $u );
        if ( $u === '' ) return '';
        if ( $u[0] === '/' && ( strlen( $u ) === 1 || $u[1] !== '/' ) ) return home_url( $u );
        return $u;
    }

    public static function maps_url( $address ) {
        return 'https://maps.google.com/?q=' . str_replace( '%2C', ',', urlencode( $address ) );
    }

    /** "{studio_phone}" → "+12033296676" (10-digit numbers are taken as US/Canada). */
    public static function tel( $phone ) {
        $d = preg_replace( '/\D+/', '', (string) $phone );
        if ( strlen( $d ) === 10 ) return '+1' . $d;
        if ( strlen( $d ) === 11 && $d[0] === '1' ) return '+' . $d;
        return $d;
    }

    public static function header_logo() {
        if ( class_exists( 'Sentry_Header_Nav_Settings' ) ) {
            $hn = Sentry_Header_Nav_Settings::get();
            if ( ! empty( $hn['logo_image'] ) ) return $hn['logo_image'];
        }
        if ( has_custom_logo() ) {
            $u = wp_get_attachment_image_url( get_theme_mod( 'custom_logo' ), 'full' );
            if ( $u ) return $u;
        }
        return (string) apply_filters( 'sentry_default_logo', '' );
    }

    public static function studio_name() {
        $n = class_exists( 'Sentry_Settings' ) ? trim( (string) Sentry_Settings::get( 'studio_name', '' ) ) : '';
        $n = preg_replace( '/,?\s*(LLC|L\.L\.C\.|Inc)\.?$/i', '', $n );
        return $n !== '' ? $n : get_bloginfo( 'name' );
    }

    public static function icon( $name ) {
        $icons = [
            'facebook'  => '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M13.5 22v-8h2.7l.4-3.2h-3.1V8.8c0-.9.3-1.5 1.6-1.5h1.7V4.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4.1 1.5-4.1 4.2v2.3H7.6V14h2.7v8h3.2z"/></svg>',
            'youtube'   => '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M23 7.2c-.3-1-1-1.8-2-2C19.2 4.7 12 4.7 12 4.7s-7.2 0-9 .5c-1 .3-1.8 1-2 2C.5 9 .5 12 .5 12s0 3 .5 4.8c.3 1 1 1.8 2 2 1.8.5 9 .5 9 .5s7.2 0 9-.5c1-.3 1.8-1 2-2 .5-1.8.5-4.8.5-4.8s0-3-.5-4.8zM9.7 15.1V8.9l6 3.1-6 3.1z"/></svg>',
            'instagram' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
            'tiktok'    => '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M16.6 3c.4 2.2 1.8 3.7 4 4v3c-1.5 0-2.9-.4-4-1.2v6.4a5.8 5.8 0 1 1-5.8-5.8c.3 0 .7 0 1 .1v3.1a2.8 2.8 0 1 0 1.8 2.6V3h3z"/></svg>',
            'x'         => '<svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor"><path d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.3-8.3L2 3h6.4l4.4 5.8L17.8 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5z"/></svg>',
        ];
        return $icons[ $name ] ?? '';
    }

    private static function social_html() {
        $links = class_exists( 'Sentry_Settings' ) && method_exists( 'Sentry_Settings', 'social_links' ) ? Sentry_Settings::social_links() : [];
        if ( ! $links ) return '';
        // 1.13.0 (from Center Stage 1.10.13 / 1.10.16): same icons and look as [sentry_social]; the dark color set
        // when the footer's own background is dark (blank background = the theme's light colour, so light)
        if ( class_exists( 'Sentry_Social' ) ) { $fo = self::get(); return Sentry_Social::html( [], 'sentry-social', '', ! empty( $fo['bg'] ) && Sentry_Social::is_dark( $fo['bg'] ) ? 'dark' : 'light' ); }
        $h = '<div class="sentry-social">';
        foreach ( $links as $k => $l ) {
            $h .= '<a href="' . esc_url( $l['url'] ) . '" aria-label="' . esc_attr( $l['label'] ) . '" target="_blank" rel="noopener">' . self::icon( $k ) . '</a>';
        }
        return $h . '</div>';
    }

    /** Hours as a two-column table: "Mon: 9 am to 5 pm" becomes Mon | 9 am to 5 pm (1.14.0). */
    private static function hours_table() {
        $rows = '';
        foreach ( self::hours_lines() as $line ) {
            $parts = preg_split( '/:\s*/', $line, 2 );   // at the first colon: "Mon: 9:00 to 5:00"
            $rows .= count( $parts ) === 2 && strlen( $parts[0] ) <= 24 && preg_match( '/[a-z]/i', $parts[0] )
                ? '<tr><th scope="row">' . esc_html( $parts[0] ) . '</th><td>' . esc_html( $parts[1] ) . '</td></tr>'
                : '<tr><td colspan="2">' . esc_html( $line ) . '</td></tr>';
        }
        return $rows === '' ? '' : '<table class="sentry-fc-hours"><caption>Hours</caption>' . $rows . '</table>';
    }

    /** Small line icons for the Contact column, drawn in the current text colour. */
    private static function ficon( $name ) {
        $p = [
            'pin'   => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
            'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
            'mail'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>',
        ][ $name ];
        return '<svg class="sentry-fc-ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
    }

    private static function hours_lines() {
        $raw = class_exists( 'Sentry_Settings' ) ? (string) Sentry_Settings::get( 'studio_hours', '' ) : '';
        return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $raw ) ), 'strlen' ) );
    }

    /** Size of a logo: height and width are both optional (same rule as the header). */
    public static function img_style( $h, $w ) {
        $h = (int) $h; $w = (int) $w;
        if ( $h && $w ) return "height:{$h}px;width:{$w}px;object-fit:contain";
        if ( $w ) return "width:{$w}px;height:auto";
        if ( $h ) return "height:{$h}px;width:auto";
        return '';
    }

    /* ─── Output ────────────────────────────────────────────────── */

    private static function heading( $c ) {
        return $c['heading'] !== '' ? '<p class="sentry-footer-h" role="heading" aria-level="2">' . esc_html( $c['heading'] ) . '</p>' : '';   // 1.13.0: heading level 2 (was an h4 that skipped levels)
    }

    private static function col_html( $c ) {
        switch ( $c['type'] ) {
            case 'brand':
                $logo = $c['logo_mode'] === 'custom' ? $c['logo'] : ( $c['logo_mode'] === 'header' ? self::header_logo() : '' );
                $h = '';
                if ( $logo ) {
                    $style = self::img_style( $c['logo_h'], $c['logo_w'] );
                    // 90 px tall is the theme's own footer size; only write a style when it differs.
                    if ( (int) $c['logo_h'] === 90 && ! (int) $c['logo_w'] ) $style = '';
                    $alt = $c['logo_alt'] !== '' ? $c['logo_alt'] : self::studio_name();
                    $h .= '<a href="' . esc_url( home_url( '/' ) ) . '"><img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $alt ) . '"'
                        . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '></a>';
                }
                $h = self::heading( $c ) . $h;
                if ( $c['text'] !== '' ) $h .= '<p>' . wp_kses( $c['text'], self::inline_tags() ) . '</p>';
                if ( $c['show_social'] ) $h .= self::social_html();
                return [ 'sentry-footer-brand', $h ];

            case 'links':
                $h = self::heading( $c );
                if ( $c['source'] === 'menu' && $c['menu'] ) {
                    $h .= (string) wp_nav_menu( [ 'menu' => (int) $c['menu'], 'container' => false, 'depth' => 1, 'fallback_cb' => false, 'echo' => false ] );
                } else {
                    $h .= '<ul>';
                    foreach ( $c['links'] as $l ) {
                        $h .= '<li><a href="' . esc_url( self::link( $l['url'] ) ) . '"' . ( $l['new_tab'] ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $l['label'] ) . '</a></li>';
                    }
                    $h .= '</ul>';
                }
                return [ 'sentry-footer-links', $h ];

            case 'contact':
                $addr  = class_exists( 'Sentry_Settings' ) ? trim( (string) Sentry_Settings::get( 'studio_address', '' ) ) : '';
                $lines = class_exists( 'Sentry_Settings' ) && method_exists( 'Sentry_Settings', 'address_lines' ) ? Sentry_Settings::address_lines() : ( $addr !== '' ? [ $addr ] : [] );
                if ( $lines ) $addr = implode( ', ', $lines );
                $phone = class_exists( 'Sentry_Settings' ) ? trim( (string) Sentry_Settings::get( 'studio_phone', '' ) ) : '';
                $email = class_exists( 'Sentry_Settings' ) ? Sentry_Settings::public_email() : '';
                // 1.14.0: one tidy list, an icon on each line; hours as a table of days and times
                $li = '';
                if ( $c['show_address'] && $addr !== '' ) {
                    $li .= '<li class="sentry-fc-item">' . self::ficon( 'pin' ) . '<a href="' . esc_url( self::maps_url( $addr ) ) . '" target="_blank" rel="noopener">'
                        . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</a></li>';
                }
                if ( $c['show_phone'] && $phone !== '' ) {
                    $li .= '<li class="sentry-fc-item">' . self::ficon( 'phone' ) . '<a href="tel:' . esc_attr( self::tel( $phone ) ) . '">' . esc_html( $phone ) . '</a></li>';
                }
                if ( $c['show_email'] ) {
                    if ( $c['email_mode'] === 'address' && $email !== '' ) {
                        $li .= '<li class="sentry-fc-item">' . self::ficon( 'mail' ) . '<a href="mailto:' . esc_attr( antispambot( $email ) ) . '">' . esc_html( antispambot( $email ) ) . '</a></li>';
                    } elseif ( $c['email_mode'] === 'page' && $c['email_url'] !== '' ) {
                        $li .= '<li class="sentry-fc-item">' . self::ficon( 'mail' ) . '<a href="' . esc_url( self::link( $c['email_url'] ) ) . '">' . esc_html( $c['email_label'] !== '' ? $c['email_label'] : 'Email Us' ) . '</a></li>';
                    }
                }
                $h = self::heading( $c ) . ( $li !== '' ? '<ul class="sentry-fc-list">' . $li . '</ul>' : '' );
                if ( $c['show_hours'] ) $h .= self::hours_table();
                return [ 'sentry-footer-contact', $h ];

            case 'policies':
                $links = class_exists( 'Sentry_Documents' ) ? Sentry_Documents::footer_links() : [];
                $h = self::heading( $c ) . '<ul>';
                foreach ( $links as $l ) $h .= '<li><a href="' . esc_url( $l['url'] ) . '">' . esc_html( $l['label'] ) . '</a></li>';
                return [ 'sentry-footer-links sentry-footer-policies', $h . '</ul>' ];

            case 'hours':
                if ( ! self::hours_lines() ) return [ 'sentry-footer-hours-col', '' ];
                return [ 'sentry-footer-hours-col', self::heading( $c ) . self::hours_table() ];

            case 'social':
                return [ 'sentry-footer-social', self::heading( $c ) . self::social_html() ];

            case 'newsletter':
                $h = self::heading( $c );
                if ( $c['text'] !== '' ) $h .= '<p>' . wp_kses( $c['text'], self::inline_tags() ) . '</p>';
                if ( $c['signup_url'] !== '' ) {
                    $out = strpos( $c['signup_url'], '/' ) === 0 ? '' : ' target="_blank" rel="noopener"';   // the email service's page opens in a new tab
                    $h .= '<p class="sentry-footer-signup"><a href="' . esc_url( self::link( $c['signup_url'] ), [ 'http', 'https' ] ) . '"' . $out . '>' . esc_html( $c['signup_label'] !== '' ? $c['signup_label'] : __( 'Sign up for our newsletter', 'studio-sentry' ) ) . '</a></p>';
                }
                return [ 'sentry-footer-newsletter', $h ];

            default:
                $h = self::heading( $c );
                if ( $c['text'] !== '' ) $h .= wpautop( wp_kses( $c['text'], self::inline_tags() ) );
                return [ 'sentry-footer-text', $h ];
        }
    }

    /**
     * 2.5.2: the sign-up page behind code pasted in version 2.5.1 or older, or ''. That code (a form or an iframe) is
     * never printed any more; the footer links to the page instead. Only two cases are certain: Mailchimp's form,
     * whose hosted page has the same address with /subscribe for /subscribe/post, and an https iframe, which is a page.
     */
    public static function link_from_embed( $code ) {
        $code = (string) $code;
        $url  = '';
        if ( preg_match( '#<form\b[^>]*\baction\s*=\s*["\'](https://[a-z0-9.-]+\.list-manage\.com/subscribe)/post(?:-json)?(\?[^"\']+)["\']#i', $code, $m ) ) {
            $url = $m[1] . $m[2];
        } elseif ( preg_match( '#<iframe\b[^>]*\bsrc\s*=\s*["\'](https://[^"\'\s<>]+)["\']#i', $code, $m ) ) {
            $url = $m[1];
        }
        return $url === '' ? '' : esc_url_raw( html_entity_decode( $url, ENT_QUOTES ), [ 'https' ] );
    }

    /** What the footer prints: what a post may contain, plus its own column headings and icons. No forms, iframes or scripts. */
    public static function output_tags() {
        $tags = array_diff_key( wp_kses_allowed_html( 'post' ), array_flip( [ 'form', 'input', 'select', 'textarea', 'button', 'iframe', 'object', 'embed', 'script', 'style' ] ) );
        $tags['p']['role']       = true;
        $tags['p']['aria-level'] = true;
        $paint = [ 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ];
        $tags['svg']      = $paint + [ 'class' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true, 'xmlns' => true ];
        $tags['path']     = $paint + [ 'd' => true ];
        $tags['rect']     = $paint + [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ];
        $tags['circle']   = $paint + [ 'cx' => true, 'cy' => true, 'r' => true ];
        $tags['line']     = $paint + [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ];
        $tags['polyline'] = $paint + [ 'points' => true ];
        $tags['g']        = $paint;
        return $tags;
    }

    public static function inline_tags() {
        return [ 'a' => [ 'href' => [], 'target' => [], 'rel' => [] ], 'strong' => [], 'em' => [], 'br' => [], 'span' => [ 'class' => [] ] ];
    }

    public static function grid_cols( $o ) {
        $n = (int) $o['columns'];
        if ( $n === 1 ) return '1fr';
        return trim( ( $o['first_wide'] ? '1.4fr ' : '1fr ' ) . str_repeat( '1fr ', $n - 1 ) );
    }

    public static function shortcode() {
        $o = self::get();
        if ( empty( $o['enabled'] ) ) return '';
        $style = '--sentry-fcols:' . self::grid_cols( $o ) . ';';
        $fst   = [];
        if ( $o['bg'] )            $fst[] = 'background:' . $o['bg'];
        if ( $o['text_color'] )    $fst[] = 'color:' . $o['text_color'];
        if ( $o['link_color'] )    $fst[] = '--sentry-f-link:' . $o['link_color'];
        if ( $o['heading_color'] ) $fst[] = '--sentry-f-head:' . $o['heading_color'];
        $cls = 'sentry-footer' . ( $o['text_color'] ? ' sentry-f-has-text' : '' ) . ( $o['link_color'] ? ' sentry-f-has-link' : '' ) . ( $o['heading_color'] ? ' sentry-f-has-head' : '' );

        $h  = '<footer class="' . $cls . '"' . ( $fst ? ' style="' . esc_attr( implode( ';', $fst ) ) . '"' : '' ) . '>';
        $h .= '<div class="sentry-container"><div class="sentry-footer-grid sentry-fcols" style="' . esc_attr( $style ) . '">';
        for ( $i = 0; $i < $o['columns']; $i++ ) {
            list( $class, $inner ) = self::col_html( $o['cols'][ $i ] );
            $h .= '<div class="' . esc_attr( $class ) . '">' . $inner . '</div>';
        }
        $h .= '</div>';
        $bottom = trim( (string) $o['bottom'] );
        if ( $bottom !== '' ) {
            $bottom = strtr( $bottom, [ '{year}' => date_i18n( 'Y' ), '{studio}' => esc_html( self::studio_name() ) ] );
            $h .= '<div class="sentry-footer-bottom">' . wp_kses( $bottom, self::inline_tags() ) . '</div>';
        }
        if ( ! empty( $o['show_credit'] ) ) {
            $h .= '<div class="sentry-footer-credit" style="text-align:center;font-size:12px;opacity:.75;padding:8px 0 4px;">'
                . 'Powered by <a href="https://studiosentry.com/" target="_blank" rel="noopener">Studio Sentry</a></div>';
        }
        return wp_kses( $h . '</div></footer>', self::output_tags(), [ 'http', 'https', 'mailto', 'tel' ] );
    }
}

Sentry_Footer::init();
