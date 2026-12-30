<?php
/**
 * Social media icons (1.10.13): one renderer for the footer, the homepage contact strip and the
 * [sentry_social] shortcode. The links come from Settings › Studio Information › Social media pages,
 * the look from Settings › Studio Information › How the icons look (keys "sicon_*").
 *
 * 1.10.16: two color sets, one for light backgrounds and one for dark backgrounds (keys with "d_"),
 * and a mouseover effect (colors change or not, and an optional lift or grow).
 *
 * Icons are inline SVG drawn in the current text color, so they can be any color, need no icon
 * font download and stay sharp at every size.
 *
 * Studio Sentry 1.13.0: the colors follow Pages › Brand until the studio picks its own (defaults()).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Social {

    /**
     * Fallback defaults. The colors actually used come from defaults(), which follows Pages › Brand: logos in
     * the Brand text color, mouseover in the Brand main color (the second color on dark backgrounds).
     */
    const DEFAULTS = [
        // Shared
        'size'    => '32',        // px: 24, 28, 32, 40, 48, 56
        'shape'   => 'circle',    // circle | rounded | square | none (1.10.15: just the logos)
        'colors'  => 'custom',    // custom | brand
        'hfx'     => 'colors',    // 1.10.16 mouseover: colors (they change) | none (they stay the same)
        'hmove'   => 'none',      // 1.10.16 mouseover movement: none | lift | grow
        'align'   => 'center',    // left | center | right (shortcode only; the footer lines them up itself)
        // On light backgrounds
        'color'   => '#1A1A2E',   // logo
        'fill'    => 'none',      // none | filled
        'bg'      => '#F9FAFB',   // background when filled
        'border'  => 'show',      // show | hide
        'bcolor'  => '#E5E7EB',   // outline
        'hover'   => '#7C3AED',   // logo on mouseover
        'hbg'     => '#7C3AED',   // background on mouseover (when filled)
        'hbd'     => '#7C3AED',   // outline on mouseover (when shown)
        // On dark backgrounds (1.10.16)
        'd_color'  => '#FFFFFF',
        'd_fill'   => 'none',
        'd_bg'     => '#33334A',
        'd_border' => 'show',
        'd_bcolor' => '#5A5A70',
        'd_hover'  => '#A78BFA',
        'd_hbg'    => '#A78BFA',
        'd_hbd'    => '#A78BFA',
    ];

    const COLOR_KEYS = [ 'color', 'bg', 'bcolor', 'hover', 'hbg', 'hbd', 'd_color', 'd_bg', 'd_bcolor', 'd_hover', 'd_hbg', 'd_hbd' ];

    const BRAND = [
        'facebook'  => '#1877F2',
        'instagram' => '#E4405F',
        'youtube'   => '#FF0000',
        'tiktok'    => '#000000',
        'x'         => '#000000',
    ];

    public static function init() {
        add_shortcode( 'sentry_social', [ __CLASS__, 'shortcode' ] );
    }

    /**
     * Defaults with the colors taken from Pages › Brand (1.13.0). A color saved equal to its default is
     * stored blank (Sentry_Settings::clean()), so the icons keep following Brand until the studio picks
     * a different color.
     */
    public static function defaults() {
        static $d = null;
        if ( $d !== null ) return $d;
        $d = self::DEFAULTS;
        $b = class_exists( 'Sentry_Brand' ) ? Sentry_Brand::get() : [];
        $hex = function ( $k ) use ( $b ) { return strtoupper( (string) sanitize_hex_color( $b[ $k ] ?? '' ) ); };
        if ( $hex( 'text' ) )    $d['color'] = $hex( 'text' );
        if ( $hex( 'surface' ) ) $d['bg'] = $hex( 'surface' );
        if ( $hex( 'primary' ) ) $d['hover'] = $d['hbg'] = $d['hbd'] = $hex( 'primary' );
        if ( $hex( 'accent' ) )  $d['d_hover'] = $d['d_hbg'] = $d['d_hbd'] = $hex( 'accent' );
        return $d;
    }

    /** Saved look, with defaults for anything not saved yet. */
    public static function settings() {
        $o = [];
        foreach ( self::DEFAULTS as $k => $d ) {
            $o[ $k ] = class_exists( 'Sentry_Settings' ) ? trim( (string) Sentry_Settings::get( 'sicon_' . $k, '' ) ) : '';
        }
        // Center Stage copies a single pre-1.10.16 mouseover color into hbg/hbd here. Studio Sentry never
        // stored one, and a blank hbg/hbd now means "follow Brand", so that step is left out.
        foreach ( self::defaults() as $k => $d ) if ( $o[ $k ] === '' ) $o[ $k ] = $d;
        return self::clean_all( $o );
    }

    /** Keep every value to what the renderer understands. */
    public static function clean_one( $k, $v ) {
        $v = strtolower( trim( (string) $v ) );
        $base = strpos( $k, 'd_' ) === 0 ? substr( $k, 2 ) : $k;
        if ( in_array( $k, self::COLOR_KEYS, true ) ) {
            $c = sanitize_hex_color( $v );
            return $c ? strtoupper( $c ) : self::defaults()[ $k ];
        }
        $allowed = [
            'size'   => [ '24', '28', '32', '40', '48', '56' ],
            'shape'  => [ 'circle', 'rounded', 'square', 'none' ],
            'colors' => [ 'custom', 'brand' ],
            'hfx'    => [ 'colors', 'none' ],
            'hmove'  => [ 'none', 'lift', 'grow' ],
            'align'  => [ 'left', 'center', 'right' ],
            'fill'   => [ 'none', 'filled' ],
            'border' => [ 'show', 'hide' ],
        ];
        if ( isset( $allowed[ $base ] ) ) return in_array( $v, $allowed[ $base ], true ) ? $v : self::defaults()[ $k ];
        return '';
    }

    private static function clean_all( $o ) {
        foreach ( self::DEFAULTS as $k => $d ) $o[ $k ] = self::clean_one( $k, $o[ $k ] ?? $d );
        return $o;
    }

    /** Is a color dark? (used to pick the set for a background color, e.g. the footer's) */
    public static function is_dark( $hex ) {
        $hex = sanitize_hex_color( (string) $hex );
        if ( ! $hex ) return false;
        $h = ltrim( $hex, '#' );
        if ( strlen( $h ) === 3 ) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        $lin = function ( $c ) { $c = $c / 255; return $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ); };
        $l = 0.2126 * $lin( hexdec( substr( $h, 0, 2 ) ) ) + 0.7152 * $lin( hexdec( substr( $h, 2, 2 ) ) ) + 0.0722 * $lin( hexdec( substr( $h, 4, 2 ) ) );
        return $l < 0.18;
    }

    public static function icon( $name ) {
        $icons = [
            'facebook'  => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M13.5 22v-8h2.7l.4-3.2h-3.1V8.8c0-.9.3-1.5 1.6-1.5h1.7V4.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4.1 1.5-4.1 4.2v2.3H7.6V14h2.7v8h3.2z"/></svg>',
            'youtube'   => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M23 7.2c-.3-1-1-1.8-2-2C19.2 4.7 12 4.7 12 4.7s-7.2 0-9 .5c-1 .3-1.8 1-2 2C.5 9 .5 12 .5 12s0 3 .5 4.8c.3 1 1 1.8 2 2 1.8.5 9 .5 9 .5s7.2 0 9-.5c1-.3 1.8-1 2-2 .5-1.8.5-4.8.5-4.8s0-3-.5-4.8zM9.7 15.1V8.9l6 3.1-6 3.1z"/></svg>',
            'instagram' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>',
            'tiktok'    => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M16.6 3c.4 2.2 1.8 3.7 4 4v3c-1.5 0-2.9-.4-4-1.2v6.4a5.8 5.8 0 1 1-5.8-5.8c.3 0 .7 0 1 .1v3.1a2.8 2.8 0 1 0 1.8 2.6V3h3z"/></svg>',
            'x'         => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.3-8.3L2 3h6.4l4.4 5.8L17.8 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5z"/></svg>',
        ];
        return $icons[ $name ] ?? '';
    }

    /** CSS variables for a look on a light or dark background (the stylesheet below does the rest). */
    public static function vars( $o, $on = 'light' ) {
        $p      = $on === 'dark' ? 'd_' : '';
        $bare   = $o['shape'] === 'none';
        $radius = [ 'circle' => '50%', 'rounded' => '22%', 'square' => '0', 'none' => '0' ][ $o['shape'] ];
        $filled = ! $bare && $o[ $p . 'fill' ] === 'filled';
        $border = ! $bare && $o[ $p . 'border' ] === 'show';
        $change = $o['hfx'] === 'colors';
        $c  = $o[ $p . 'color' ];
        $bg = $filled ? $o[ $p . 'bg' ] : 'transparent';
        $bd = $border ? $o[ $p . 'bcolor' ] : 'transparent';
        $v = [
            '--sentry-soc-s'   => (int) $o['size'] . 'px',
            '--sentry-soc-r'   => $radius,
            '--sentry-soc-i'   => $bare ? '.75' : '.5',
            '--sentry-soc-c'   => $c,
            '--sentry-soc-bg'  => $bg,
            '--sentry-soc-bd'  => $bd,
            '--sentry-soc-hc'  => $change ? $o[ $p . 'hover' ] : $c,
            '--sentry-soc-hbg' => $change && $filled ? $o[ $p . 'hbg' ] : $bg,
            '--sentry-soc-hbd' => $change && $border ? $o[ $p . 'hbd' ] : $bd,
            '--sentry-soc-t'   => [ 'none' => 'none', 'lift' => 'translateY(-3px)', 'grow' => 'scale(1.12)' ][ $o['hmove'] ],
            '--sentry-soc-j'   => [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ][ $o['align'] ],
        ];
        $css = '';
        foreach ( $v as $k => $x ) $css .= $k . ':' . $x . ';';
        return $css;
    }

    /** Per-icon colors when "each site's own colors" is chosen. TikTok and X are black, so they turn white on dark backgrounds. */
    public static function brand_style( $k, $o, $on = 'light' ) {
        $col = self::BRAND[ $k ] ?? '#000000';
        $ink = '#FFFFFF';
        if ( $on === 'dark' && $col === '#000000' ) { $col = '#FFFFFF'; $ink = '#000000'; }
        if ( $o['shape'] === 'none' ) return '--sentry-soc-c:' . $col . ';--sentry-soc-hc:' . $col . ';';
        return '--sentry-soc-c:' . $ink . ';--sentry-soc-bg:' . $col . ';--sentry-soc-bd:' . $col . ';--sentry-soc-hc:' . $ink . ';--sentry-soc-hbg:' . $col . ';--sentry-soc-hbd:' . $col . ';';
    }

    /**
     * The icons. $atts overrides the saved look (shortcode options); $class adds classes to the wrapper
     * (the footer passes "sentry-social" so its own layout rules still line them up); $on is "light" or "dark".
     */
    public static function html( $atts = [], $class = '', $only = '', $on = 'light' ) {
        $links = class_exists( 'Sentry_Settings' ) ? Sentry_Settings::social_links() : [];
        if ( $only ) {
            $keep  = array_filter( array_map( 'trim', explode( ',', strtolower( $only ) ) ) );
            $links = array_intersect_key( $links, array_flip( $keep ) );
        }
        if ( ! $links ) return '';
        $on = $on === 'dark' ? 'dark' : 'light';
        $p  = $on === 'dark' ? 'd_' : '';
        $o  = self::settings();
        // Shortcode options change the set in use (color="..." means the dark set's color when on="dark")
        foreach ( (array) $atts as $k => $v ) {
            if ( $v === '' || $v === null ) continue;
            $key = in_array( $k, [ 'color', 'bg', 'bcolor', 'hover', 'fill', 'border' ], true ) ? $p . $k : $k;
            if ( ! isset( self::DEFAULTS[ $key ] ) ) continue;
            if ( in_array( $k, [ 'bg', 'bcolor' ], true ) && strtolower( (string) $v ) === 'none' ) {
                $o[ $p . ( $k === 'bg' ? 'fill' : 'border' ) ] = $k === 'bg' ? 'none' : 'hide';
                continue;
            }
            $o[ $key ] = self::clean_one( $key, $v );
            if ( $k === 'bg' ) { $o[ $p . 'fill' ] = 'filled'; }
            if ( $k === 'bcolor' ) { $o[ $p . 'border' ] = 'show'; }
            if ( $k === 'hover' ) { $o[ $p . 'hbg' ] = $o[ $key ]; $o[ $p . 'hbd' ] = $o[ $key ]; }
        }
        $brand = $o['colors'] === 'brand';
        $h  = self::css();
        $h .= '<div class="sentry-soc sentry-soc--' . $on . ( $brand ? ' sentry-soc--brand' : '' ) . ( $brand && $o['hfx'] === 'colors' ? ' sentry-soc--dim' : '' ) . ( $class ? ' ' . esc_attr( $class ) : '' ) . '" style="' . esc_attr( self::vars( $o, $on ) ) . '">';
        foreach ( $links as $k => $l ) {
            $style = $brand ? ' style="' . esc_attr( self::brand_style( $k, $o, $on ) ) . '"' : '';
            $h .= '<a class="sentry-soc-a" href="' . esc_url( $l['url'] ) . '" target="_blank" rel="noopener"' . $style . '>'
                . self::icon( $k ) . '<span class="sentry-soc-sr">' . esc_html( $l['label'] ) . ' (opens in a new tab)</span></a>';
        }
        return $h . '</div>';
    }

    /** The stylesheet, queued the first time icons are shown (2.4.1: through the style queue; returns ''). */
    public static function css( $force = false ) {
        static $done = false;
        if ( $done && ! $force ) return '';
        $done = true;
        Sentry_Inline::style( 'sentry-social', ''
            . '.sentry-soc{display:flex;flex-wrap:wrap;gap:calc(var(--sentry-soc-s) * .28);justify-content:var(--sentry-soc-j,center);align-items:center}'
            . '.sentry-soc .sentry-soc-a{position:relative;box-sizing:border-box;width:var(--sentry-soc-s);height:var(--sentry-soc-s);display:inline-flex;align-items:center;justify-content:center;'
            . 'border-radius:var(--sentry-soc-r);background:var(--sentry-soc-bg);color:var(--sentry-soc-c);border:1.5px solid var(--sentry-soc-bd);text-decoration:none;'
            . 'transition:color .2s,background-color .2s,border-color .2s,transform .2s,filter .2s}'
            . '.sentry-soc .sentry-soc-a svg{width:calc(var(--sentry-soc-s) * var(--sentry-soc-i,.5));height:calc(var(--sentry-soc-s) * var(--sentry-soc-i,.5));display:block}'
            . '.sentry-soc .sentry-soc-a:hover,.sentry-soc .sentry-soc-a:focus-visible{color:var(--sentry-soc-hc);background:var(--sentry-soc-hbg);border-color:var(--sentry-soc-hbd);transform:var(--sentry-soc-t,none)}'
            . '.sentry-soc.sentry-soc--dim .sentry-soc-a:hover,.sentry-soc.sentry-soc--dim .sentry-soc-a:focus-visible{filter:brightness(.85)}'
            . '.sentry-soc .sentry-soc-a:focus-visible{outline:3px solid var(--wp--preset--color--accent,#A78BFA);outline-offset:2px}'
            . '.sentry-soc .sentry-soc-sr{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}'
            . '@media(prefers-reduced-motion:reduce){.sentry-soc .sentry-soc-a{transition:none}.sentry-soc .sentry-soc-a:hover,.sentry-soc .sentry-soc-a:focus-visible{transform:none}}' );
        return '';
    }

    /** [sentry_social on="dark" size="40" shape="rounded" colors="brand" color="#333333" bg="#F9FAFB" bcolor="none" hover="#7C3AED" effect="none" move="lift" align="left" only="facebook,instagram"] */
    public static function shortcode( $atts ) {
        $atts = shortcode_atts( [ 'on' => '', 'size' => '', 'shape' => '', 'colors' => '', 'color' => '', 'bg' => '', 'bcolor' => '', 'border' => '', 'fill' => '', 'hover' => '', 'effect' => '', 'move' => '', 'align' => '', 'only' => '' ], $atts, 'sentry_social' );
        $only = $atts['only'];
        $on   = strtolower( (string) $atts['on'] ) === 'dark' ? 'dark' : 'light';
        $atts['hfx']   = $atts['effect'];
        $atts['hmove'] = $atts['move'];
        unset( $atts['only'], $atts['on'], $atts['effect'], $atts['move'] );
        return self::html( $atts, '', $only, $on );
    }
}
