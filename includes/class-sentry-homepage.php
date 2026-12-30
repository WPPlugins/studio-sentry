<?php
/**
 * Studio Sentry → Homepage — plain-language editor for the homepage, and [sentry_homepage]
 * which draws it. Stored in one option: sentry_home
 *
 * Carried over from Center Stage's theme (centerstage 1.3.0, inc/homepage-settings.php and
 * front-page.php) into the plugin, so it works with any theme: put [sentry_homepage] on the
 * front page (the editor offers to do that).
 *  - Slideshow: up to 6 photo slides, with an optional button.
 *  - Contact strip: studio name, address, phone and email from Studio Settings.
 *  - Two linked photo tiles, and classes with open spots.
 *  - Other plugins can add slide types and sections through the sentry_homepage_* hooks.
 *  - Every section can be shown or hidden; headings are two parts, each with a Bold box;
 *    every section can have a button whose link is picked from the site's pages.
 *  - Every text box has a character limit with a live count; "?" tooltips on every field.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Homepage {

    const OPTION     = 'sentry_home';
    const PAGE_SLUG  = 'sentry-homepage';
    const SHORTCODE  = 'sentry_homepage';
    const MAX_SLIDES = 6;
    const TILES      = 2;
    /** Character limits for the text boxes (shown under each box with a live count). */
    const LIMITS = [
        'eyebrow' => 40, 'heading' => 50, 'lead' => 180, 'caption' => 40, 'btn' => 30,
    ];
    const SECTIONS = [ 'slides' => 'Slideshow', 'mosaic' => 'Photo Tiles', 'spots' => 'Spots Available' ];

    /** The sections, with any an add-on adds (sentry_homepage_section_names): key => title. */
    public static function sections() {
        return array_merge( self::SECTIONS, (array) apply_filters( 'sentry_homepage_section_names', [] ) );
    }

    private static $assets_done = false;

    public static function init() {
        add_shortcode( self::SHORTCODE, [ __CLASS__, 'shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'maybe_enqueue_public' ] );
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 20 );
        add_action( 'admin_init', [ __CLASS__, 'register' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
        add_action( 'admin_post_sentry_homepage_place', [ __CLASS__, 'place_on_front_page' ] );
    }

    public static function defaults() {
        // An add-on can add its own fields to each slide (sentry_homepage_slide_defaults).
        $slide = array_merge( (array) apply_filters( 'sentry_homepage_slide_defaults', [] ), [ 'image' => 0 ] );
        $d = [
            'hero_seconds' => 25,
            'slides' => array_fill( 0, self::MAX_SLIDES, $slide ),
            'slides_btn_text' => '', 'slides_btn_url' => '',
            'show_contact' => 1,
            'contact_address' => 'one',   // 1.9.0: 'one' line or 'two' (street / City, ST Zip)

            'mosaic_eyebrow' => 'Studio Life',
            'mosaic_heading' => 'A Class for', 'mosaic_heading_bold' => 'Every Age',
            'mosaic_lead' => 'Beginners, returning students and advanced levels all have a home here.',
            'tiles' => [
                [ 'image' => 0, 'caption' => 'Our Classes',    'url' => '/classes/' ],
                [ 'image' => 0, 'caption' => 'Class Schedule', 'url' => '/schedule/' ],
            ],
            'mosaic_btn_text' => '', 'mosaic_btn_url' => '',

            'spots_eyebrow' => 'Class Openings',
            'spots_heading' => 'Classes With', 'spots_heading_bold' => 'Room for You',
            'spots_lead' => 'These classes still have places this season.',
            'spots_image' => 0, 'spots_limit' => 3,
            'spots_btn_text' => '', 'spots_btn_url' => '',
        ];
        // An add-on's own sections and their settings (sentry_homepage_defaults).
        $d = (array) apply_filters( 'sentry_homepage_defaults', $d );
        foreach ( array_keys( self::sections() ) as $sec ) {
            $d += [ "show_{$sec}" => 1 ];
            if ( $sec !== 'slides' ) { $d += [ "{$sec}_heading_b1" => 0, "{$sec}_heading_b2" => 1 ]; }
        }
        return $d;
    }

    public static function get() {
        $saved = get_option( self::OPTION, [] );
        $saved = is_array( $saved ) ? $saved : [];
        $d = self::defaults();
        $o = array_merge( $d, $saved );
        $o['slides'] = array_slice( array_values( (array) $o['slides'] ), 0, self::MAX_SLIDES );
        for ( $i = 0; $i < self::MAX_SLIDES; $i++ ) {
            $o['slides'][ $i ] = array_merge( $d['slides'][0], array_intersect_key( (array) ( $o['slides'][ $i ] ?? [] ), $d['slides'][0] ) );
        }
        $o['tiles'] = array_slice( array_values( (array) $o['tiles'] ), 0, self::TILES );
        for ( $i = 0; $i < self::TILES; $i++ ) $o['tiles'][ $i ] = array_merge( $d['tiles'][ $i ], (array) ( $o['tiles'][ $i ] ?? [] ) );
        return (array) apply_filters( 'sentry_homepage_options', $o );   // an add-on tidies its own saved fields
    }

    /* ═══════════════════════════════════════════════════
       ADMIN
       ═══════════════════════════════════════════════════ */

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Homepage', 'Homepage', 'edit_theme_options', self::PAGE_SLUG, [ __CLASS__, 'render' ], 6 );
    }

    public static function register() {
        register_setting( 'sentry_home_group', self::OPTION, [ 'sanitize_callback' => [ __CLASS__, 'sanitize' ] ] );
    }

    public static function admin_assets( $hook ) {
        if ( substr( (string) $hook, -strlen( '_page_' . self::PAGE_SLUG ) ) !== '_page_' . self::PAGE_SLUG ) return;
        wp_enqueue_media();
        wp_enqueue_style( 'sentry-homepage-admin', SENTRY_URL . 'admin/css/homepage.css', [], SENTRY_ASSET_VER );
        wp_enqueue_script( 'sentry-homepage-admin', SENTRY_URL . 'admin/js/homepage.js', [ 'jquery', 'media-editor' ], SENTRY_ASSET_VER, true );
        wp_localize_script( 'sentry-homepage-admin', 'SentryHomepage', apply_filters( 'sentry_homepage_admin_js', [ 'ajax' => admin_url( 'admin-ajax.php' ) ] ) );
        do_action( 'sentry_homepage_admin_enqueue' );   // add-ons: their own editor scripts and styles
    }

    /** 2.5.2: the fields of this form, for Sentry_Guard::clean(). Add-ons declare theirs with sentry_form_fields ('homepage'). */
    private static function form_fields() {
        $f = [
            'hero_seconds' => 'int', 'show_contact' => 'bool', 'contact_address' => 'key', 'spots_image' => 'id', 'spots_limit' => 'int',
            'slides' => [ 'map' => [ 'fields' => [ 'image' => 'id', 'type' => 'key', 'video' => 'id' ] ], 'keys' => 'int' ],
            'tiles'  => [ 'map' => [ 'fields' => [ 'image' => 'id', 'caption' => 'text', 'url' => 'url' ] ], 'keys' => 'int' ],
            // Studio Sentry Pro's events and videos, for the versions that do not declare them
            'events_image' => 'id', 'events_limit' => 'int',
            'videos' => [ 'map' => [ 'fields' => [
                'video' => 'id', 'poster' => 'id', 'cover_mode' => 'key', 'eyebrow' => 'text', 'title' => 'text', 'title_bold' => 'text', 'title_b1' => 'bool', 'title_b2' => 'bool', 'text' => 'text', 'caption' => 'text',
                'btn1_text' => 'text', 'btn1_url' => 'url', 'btn2_text' => 'text', 'btn2_url' => 'url',
            ] ], 'keys' => 'int' ],
        ];
        foreach ( array_keys( self::sections() ) as $sec ) {
            $f += [ "show_{$sec}" => 'bool', "{$sec}_btn_text" => 'text', "{$sec}_btn_url" => 'url', "{$sec}_eyebrow" => 'text', "{$sec}_heading" => 'text', "{$sec}_heading_bold" => 'text',
                    "{$sec}_lead" => 'text', "{$sec}_heading_b1" => 'bool', "{$sec}_heading_b2" => 'bool' ];
        }
        return Sentry_Guard::fields( $f, 'homepage' );
    }

    public static function sanitize( $in ) {
        $prev = self::get();
        $ok   = is_array( $in ) && $in;
        $in   = (array) Sentry_Guard::clean( (array) $in, [ 'fields' => self::form_fields() ] );   // 2.5.2: declared fields only, sanitized
        if ( ! $ok || Sentry_Guard::bad() ) {
            if ( function_exists( 'add_settings_error' ) ) add_settings_error( self::OPTION, 'sentry_damaged', 'Nothing was saved, because part of the form could not be read. Please try again.' );
            return get_option( self::OPTION, [] );
        }
        $d = self::defaults();
        $o = [];
        $lim = function ( $v, $limit ) { $v = sanitize_text_field( (string) $v ); return $limit ? mb_substr( $v, 0, $limit ) : $v; };
        $txt = function ( $k ) use ( $in, $d, $lim ) {
            $limit = 0;
            foreach ( [ 'eyebrow' => 'eyebrow', 'heading' => 'heading', 'lead' => 'lead', 'btn_text' => 'btn' ] as $suffix => $key ) {
                if ( substr( $k, -strlen( $suffix ) ) === $suffix ) $limit = self::LIMITS[ $key ];
            }
            if ( substr( $k, -strlen( 'heading_bold' ) ) === 'heading_bold' ) $limit = self::LIMITS['heading'];
            return $lim( $in[ $k ] ?? $d[ $k ], $limit );
        };
        $url = function ( $v ) { $v = trim( (string) $v ); return $v === '' || $v === '__custom' ? '' : esc_url_raw( $v ); };
        $chk = function ( $arr, $k ) { return empty( $arr[ $k ] ) ? 0 : 1; };

        $o['hero_seconds'] = max( 5, min( 90, absint( $in['hero_seconds'] ?? 25 ) ) );
        $o['show_contact'] = $chk( $in, 'show_contact' );
        $o['contact_address'] = ( $in['contact_address'] ?? '' ) === 'two' ? 'two' : 'one';
        $o['slides'] = [];
        $saved = get_option( self::OPTION, [] );   // as stored, with any fields an add-on keeps on a slide
        $saved_slides = array_values( (array) ( is_array( $saved ) ? ( $saved['slides'] ?? [] ) : [] ) );
        for ( $i = 0; $i < self::MAX_SLIDES; $i++ ) {
            $s = (array) ( $in['slides'][ $i ] ?? [] );
            // The photo here; any other fields on a slide (an add-on's) are kept as saved, and the add-on reads them.
            $o['slides'][ $i ] = array_merge( (array) ( $saved_slides[ $i ] ?? [] ), (array) ( $prev['slides'][ $i ] ?? [] ), [ 'image' => absint( $s['image'] ?? 0 ) ] );
        }
        foreach ( array_keys( self::sections() ) as $sec ) {
            $o[ "show_{$sec}" ] = $chk( $in, "show_{$sec}" );
            $o[ "{$sec}_btn_text" ] = $txt( "{$sec}_btn_text" );
            $o[ "{$sec}_btn_url" ]  = $url( $in[ "{$sec}_btn_url" ] ?? '' );
            if ( $sec === 'slides' ) continue;
            foreach ( [ 'eyebrow', 'heading', 'heading_bold', 'lead' ] as $f ) {
                if ( array_key_exists( "{$sec}_{$f}", $d ) ) $o[ "{$sec}_{$f}" ] = $txt( "{$sec}_{$f}" );
            }
            $o[ "{$sec}_heading_b1" ] = $chk( $in, "{$sec}_heading_b1" );
            $o[ "{$sec}_heading_b2" ] = $chk( $in, "{$sec}_heading_b2" );
        }
        $o['spots_image'] = absint( $in['spots_image'] ?? 0 );
        $o['spots_limit'] = max( 1, min( 6, absint( $in['spots_limit'] ?? 3 ) ) );
        $o['tiles'] = [];
        for ( $i = 0; $i < self::TILES; $i++ ) {
            $t = (array) ( $in['tiles'][ $i ] ?? [] );
            $o['tiles'][ $i ] = [ 'image' => absint( $t['image'] ?? 0 ), 'caption' => $lim( $t['caption'] ?? '', self::LIMITS['caption'] ), 'url' => $url( $t['url'] ?? '' ) ];
        }
        // Saved values this editor does not have fields for (an add-on's) are kept; the add-on reads its own from $in.
        $o += $prev;
        return apply_filters( 'sentry_homepage_sanitize', $o, $in, $prev );
    }

    /* ── Front page placement ── */

    /** The static front page, if the site has one. */
    private static function front_page() {
        if ( get_option( 'show_on_front' ) !== 'page' ) return null;
        $p = get_post( (int) get_option( 'page_on_front' ) );
        return ( $p && $p->post_type === 'page' ) ? $p : null;
    }

    /**
     * "Put this on the homepage": the front page's content becomes [sentry_homepage]. The old
     * content stays in the page's revisions. With no static front page, a Home page is made.
     */
    public static function place_on_front_page() {
        if ( ! current_user_can( 'edit_theme_options' ) || ! current_user_can( 'edit_pages' ) ) wp_die( 'Not allowed', 403 );
        check_admin_referer( 'sentry_homepage_place' );
        $content = '<!-- wp:shortcode -->' . "\n" . '[' . self::SHORTCODE . ']' . "\n" . '<!-- /wp:shortcode -->';
        $front = self::front_page();
        if ( $front ) {
            wp_save_post_revision( $front->ID );
            $ok = wp_update_post( [ 'ID' => $front->ID, 'post_content' => $content ], true );
            self::hide_page_title( $front->ID );
        } else {
            $ok = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Home', 'post_content' => $content ], true );
            if ( ! is_wp_error( $ok ) && $ok ) {
                update_option( 'show_on_front', 'page' );
                update_option( 'page_on_front', (int) $ok );
                Sentry_Pages::use_site_template( $ok );
                self::hide_page_title( $ok );
            }
        }
        $flag = ( is_wp_error( $ok ) || ! $ok ) ? 'place_failed' : 'placed';
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&' . $flag . '=1' ) );
        exit;
    }

    /** 2.5.1: as Setup does: the theme's "no title" template, when the page has no template of its own choosing. */
    private static function hide_page_title( $id ) {
        if ( ! function_exists( 'get_block_template' ) || ! get_block_template( get_stylesheet() . '//page-no-title' ) ) return;
        $has = (string) get_post_meta( $id, '_wp_page_template', true );
        if ( $has === '' || $has === 'default' ) update_post_meta( $id, '_wp_page_template', 'page-no-title' );
    }

    /* ── UI helpers ── */
    public static function tip( $text ) {
        return '<span class="shp-tip" tabindex="0" role="note" aria-label="' . esc_attr( $text ) . '" data-tip="' . esc_attr( $text ) . '">?</span>';
    }
    /**
     * Recommended photo sizes, shown under each picker: width, height and smallest sharp size in px,
     * file size in KB, the shape and a tip about cropping.
     */
    const IMAGE_SPECS = [
        'slide' => [ 'w' => 1920, 'h' => 1080, 'min_w' => 1600, 'min_h' => 900, 'kb' => 400, 'shape' => 'Landscape (wide, 16:9)', 'tip' => 'Phones show a taller crop from the middle, so keep the main subject near the centre.' ],
        'tile'  => [ 'w' => 1600, 'h' => 1200, 'min_w' => 1200, 'min_h' => 900, 'kb' => 300, 'shape' => 'Landscape (4:3)', 'tip' => 'The caption sits along the bottom of the photo, so keep faces in the top two-thirds.' ],
        'cover' => [ 'w' => 1280, 'h' => 720, 'min_w' => 960, 'min_h' => 540, 'kb' => 200, 'shape' => 'Landscape (wide, 16:9)', 'tip' => 'A play button sits in the middle of the cover.' ],
    ];

    /** "Your photo: 3024 × 4032 px, 4.1 MB" plus what to fix, for a chosen picture against a spec. */
    private static function size_check( $id, $spec ) {
        $m = $id ? wp_get_attachment_metadata( $id ) : [];
        if ( ! $m || empty( $m['width'] ) ) return '';
        $w = (int) $m['width']; $h = (int) $m['height'];
        $bytes = (int) ( $m['filesize'] ?? 0 );
        if ( ! $bytes ) { $f = get_attached_file( $id ); $bytes = $f && file_exists( $f ) ? (int) filesize( $f ) : 0; }
        $out = [];
        if ( $w < $spec['min_w'] || $h < $spec['min_h'] ) $out[] = 'It is smaller than recommended and may look blurry on large screens.';
        if ( $h > $w ) $out[] = 'It is a tall (portrait) photo, so the top and bottom will be cut off. A landscape photo works better here.';
        if ( $bytes > $spec['kb'] * 1024 * 2 ) $out[] = 'It is a large file, which slows the page down. Save it about ' . $spec['w'] . ' px wide as a JPG (80% quality) or WebP.';
        $line = 'Your photo: ' . $w . ' &times; ' . $h . ' px' . ( $bytes ? ', ' . esc_html( size_format( $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 ) ) : '' ) . '.';
        return '<div class="shp-size-check ' . ( $out ? 'is-warn' : 'is-ok' ) . '">' . ( $out ? '' : '&#10003; ' ) . $line . ( $out ? ' ' . esc_html( implode( ' ', $out ) ) : ' Good size.' ) . '</div>';
    }

    private static function size_box( $id, $spec_key ) {
        $s = self::IMAGE_SPECS[ $spec_key ] ?? null;
        if ( ! $s ) return '';
        return '<div class="shp-size" data-w="' . (int) $s['w'] . '" data-minw="' . (int) $s['min_w'] . '" data-minh="' . (int) $s['min_h'] . '" data-kb="' . (int) $s['kb'] . '">'
             . '<div class="shp-size-nums"><span><b>Width</b> ' . number_format( $s['w'] ) . ' px</span><span><b>Height</b> ' . number_format( $s['h'] ) . ' px</span><span><b>File size</b> under ' . (int) $s['kb'] . ' KB</span></div>'
             . '<small>' . esc_html( $s['shape'] ) . '. Smallest that still looks sharp: ' . number_format( $s['min_w'] ) . ' &times; ' . number_format( $s['min_h'] ) . ' px. JPG or WebP. ' . esc_html( $s['tip'] ) . '</small>'
             . self::size_check( $id, $s ) . '</div>';
    }

    public static function media_field( $name, $id, $type = 'image', $spec = '' ) {
        $url = '';
        if ( $id ) $url = $type === 'video' ? wp_get_attachment_url( $id ) : ( wp_get_attachment_image_src( $id, 'medium' )[0] ?? '' );
        echo '<div class="shp-media"><div class="preview">';
        if ( $url ) echo $type === 'video' ? '<video muted playsinline src="' . esc_url( $url ) . '"></video>' : '<img src="' . esc_url( $url ) . '" alt="">';
        else echo 'none';
        echo '</div><div><input type="hidden" name="' . esc_attr( $name ) . '" value="' . (int) $id . '">';
        echo '<button class="button shp-pick" data-type="' . esc_attr( $type ) . '">Choose ' . esc_html( $type ) . '</button> ';
        echo '<button class="button-link shp-clear">Remove</button>';
        if ( $type === 'image' && $spec ) echo wp_kses( self::size_box( $id, $spec ), Sentry_Kses::allowed() );
        echo '</div></div>';
    }
    /** Text box; $limit adds maxlength and a live "n / limit characters" count underneath. */
    public static function text( $name, $val, $ph = '', $limit = 0 ) {
        echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( $limit ? ' maxlength="' . (int) $limit . '"' : '' ) . '>';
        if ( $limit ) echo '<span class="shp-count">' . (int) mb_strlen( (string) $val ) . ' / ' . (int) $limit . ' characters</span>';
    }
    public static function checkbox( $name, $on, $label ) {
        echo '<label class="shp-bold"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, 1, false ) . '> ' . esc_html( $label ) . '</label>';
    }
    public static function row( $label, $cb, $tip = '' ) {
        echo '<tr><th>' . esc_html( $label ) . ( $tip ? wp_kses( self::tip( $tip ), Sentry_Kses::allowed() ) : '' ) . '</th><td>';
        $cb(); echo '</td></tr>';
    }

    /** The site's published pages as [relative link => title], for the button link lists. */
    private static function pages() {
        static $list = null;
        if ( $list !== null ) return $list;
        $list = [ '/' => 'Home' ];
        foreach ( get_pages( [ 'post_status' => 'publish', 'sort_column' => 'post_title' ] ) as $p ) {
            if ( (int) get_option( 'page_on_front' ) === (int) $p->ID ) continue;
            $list[ wp_make_link_relative( get_permalink( $p ) ) ] = $p->post_title;
        }
        return $list;
    }
    /** Turn a saved link into the form the page list uses (same-site full addresses become /path/). */
    private static function rel( $url ) {
        $url = trim( (string) $url );
        if ( $url === '' ) return '';
        $home = wp_parse_url( home_url() );
        $u = wp_parse_url( $url );
        if ( ! empty( $u['host'] ) && ! empty( $home['host'] ) && preg_replace( '/^www\./', '', $u['host'] ) === preg_replace( '/^www\./', '', $home['host'] ) ) {
            $url = ( $u['path'] ?? '/' ) . ( isset( $u['query'] ) ? '?' . $u['query'] : '' ) . ( isset( $u['fragment'] ) ? '#' . $u['fragment'] : '' );
        }
        if ( $url !== '/' && strpos( $url, '/' ) === 0 && strpos( $url, '?' ) === false && strpos( $url, '#' ) === false ) $url = trailingslashit( $url );
        return $url;
    }
    /** Link picker: a list of the site's pages, plus "Other web address…" for anything else. */
    private static function link_field( $name, $val ) {
        $val = self::rel( $val );
        $pages = self::pages();
        $custom = $val !== '' && ! isset( $pages[ $val ] );
        echo '<div class="shp-link"><select aria-label="Button link">';
        echo '<option value=""' . selected( $val, '', false ) . '>— Choose a page —</option>';
        foreach ( $pages as $link => $title ) {
            echo '<option value="' . esc_attr( $link ) . '"' . selected( $val, $link, false ) . '>' . esc_html( $title ) . '</option>';
        }
        echo '<option value="__custom"' . ( $custom ? ' selected' : '' ) . '>Other web address…</option></select>';
        echo '<input type="text" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" placeholder="https://"' . ( $custom ? '' : ' hidden' ) . '></div>';
    }
    /** "Button text" + "Button link" pair. */
    public static function button_fields( $prefix, $text, $link ) {
        echo '<div class="shp-btnrow">';
        echo '<label>Button text' . wp_kses( self::tip( 'The words on the button, e.g. "Register" or "View Classes". Leave empty and no button is shown.' ), Sentry_Kses::allowed() ) . '</label>';
        echo '<div>'; self::text( "{$prefix}_text]", $text, 'e.g. Register', self::LIMITS['btn'] ); echo '</div>';
        echo '<label>Button link' . wp_kses( self::tip( 'Where the button goes. Pick one of the website\'s pages from the list. Choose "Other web address…" only for another website, then type or paste its full address.' ), Sentry_Kses::allowed() ) . '</label>';
        echo '<div>'; self::link_field( "{$prefix}_url]", $link ); echo '</div>';
        echo '</div>';
    }
    /** Two-part heading, each part with its own Bold box. */
    public static function heading_rows( $n, $o, $sec ) {
        self::row( 'Heading, first part', function () use ( $n, $o, $sec ) {
            echo '<div class="shp-pair">'; self::text( "{$n}[{$sec}_heading]", $o[ "{$sec}_heading" ], '', self::LIMITS['heading'] ); self::checkbox( "{$n}[{$sec}_heading_b1]", $o[ "{$sec}_heading_b1" ], 'Bold' ); echo '</div>';
        }, 'The start of the big heading. Tick Bold to make these words heavy.' );
        self::row( 'Heading, second part', function () use ( $n, $o, $sec ) {
            echo '<div class="shp-pair">'; self::text( "{$n}[{$sec}_heading_bold]", $o[ "{$sec}_heading_bold" ], '', self::LIMITS['heading'] ); self::checkbox( "{$n}[{$sec}_heading_b2]", $o[ "{$sec}_heading_b2" ], 'Bold' ); echo '</div>';
        }, 'The rest of the heading, shown right after the first part on the same line. Usually bold. Leave empty if the heading is one part.' );
    }
    /** Card title for a section, with its Show/Hide switch. */
    public static function section_head( $n, $o, $key, $title, $desc ) {
        $on = ! empty( $o[ "show_{$key}" ] );
        echo '<div class="shp-sechead"><h2><button type="button" class="shp-collapse" aria-expanded="true" data-key="' . esc_attr( $key ) . '" title="Open or close this section">' . esc_html( $title ) . '</button></h2>';
        echo '<label class="shp-show" title="Ticked: the whole ' . esc_attr( $title ) . ' section appears on the homepage. Unticked: the whole section is left off the homepage; nothing you typed is lost."><input type="checkbox" name="' . esc_attr( "{$n}[show_{$key}]" ) . '" value="1"' . checked( $on, true, false ) . '> <span>Show/Hide This Section</span></label></div>';
        echo '<p class="desc">' . wp_kses_post( $desc ) . '</p>';
    }

    /** Notice at the top of the editor: is [sentry_homepage] on the front page yet? */
    private static function placement_notice() {
        if ( isset( $_GET['placed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
            echo '<div class="notice notice-success"><p>The homepage now shows these sections. Its old content is kept in the page\'s revisions. <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">View the homepage</a></p></div>';
            return;
        }
        if ( isset( $_GET['place_failed'] ) ) echo '<div class="notice notice-error"><p>Could not update the homepage. Add the shortcode <code>[' . esc_html( self::SHORTCODE ) . ']</code> to it by hand.</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        $front = self::front_page();
        if ( $front && has_shortcode( $front->post_content, self::SHORTCODE ) ) return;
        $what = $front
            ? 'Your homepage (the page "' . esc_html( $front->post_title ) . '") does not show these sections yet.'
            : 'Your site has no homepage page yet, so these sections are not shown anywhere.';
        $act = $front
            ? 'Its current content is replaced and kept in the page\'s revisions, so it can be restored.'
            : 'A page called Home is made and set as the homepage.';
        echo '<div class="notice notice-warning"><p><strong>' . wp_kses_post( $what ) . '</strong> ' . esc_html( $act ) . ' You can also place <code>[' . esc_html( self::SHORTCODE ) . ']</code> on any page yourself.</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 10px">';
        wp_nonce_field( 'sentry_homepage_place' );
        echo '<input type="hidden" name="action" value="sentry_homepage_place">';
        submit_button( 'Put these sections on the homepage', 'secondary', 'sentry_place', false );
        echo '</form></div>';
    }

    public static function render() {
        if ( ! current_user_can( 'edit_theme_options' ) ) return;
        $o = self::get(); $n = self::OPTION;
        $hid = function ( $sec ) use ( $o ) { return empty( $o[ "show_{$sec}" ] ) ? ' is-hidden-sec' : ''; };
        ?>
        <div class="wrap shp-admin">
          <h1>Homepage</h1>
          <?php self::placement_notice(); ?>
          <?php settings_errors(); ?>
          <p class="desc">Everything on the homepage below the menu and above the footer is here, top to bottom in the order visitors see it. Photos come from the Media Library. Class listings update automatically from Studio Sentry. Point at any <span class="shp-tip" style="margin:0">?</span> for help. Text boxes show how many characters are left.</p>
          <form method="post" action="options.php">
            <?php settings_fields( 'sentry_home_group' ); ?>

            <p class="shp-allbar"><button type="button" class="button-link shp-all" data-open="1">Open all sections</button> <span aria-hidden="true">&middot;</span> <button type="button" class="button-link shp-all" data-open="0">Close all sections</button></p>
            <div class="card<?php echo esc_attr( $hid( 'slides' ) ); ?>">
              <?php self::section_head( $n, $o, 'slides', self::SECTIONS['slides'], 'The large pictures across the top of the homepage. Up to six slides. Bright, landscape photos at least 1920×1080 work best; phones show a taller crop. Leave a slide empty to skip it.' ); ?>
              <table class="form-table">
                <?php self::row( 'Seconds per slide', function () use ( $n, $o ) { echo '<input type="number" min="5" max="90" name="' . esc_attr( $n ) . '[hero_seconds]" value="' . (int) $o['hero_seconds'] . '" class="small-text"> seconds'; }, 'How long each slide stays on screen before the next one fades in.' ); ?>
                <?php for ( $i = 0; $i < self::MAX_SLIDES; $i++ ) : $s = $o['slides'][ $i ]; $p = "{$n}[slides][$i]";
                  self::row( 'Slide ' . ( $i + 1 ), function () use ( $p, $s ) {
                      do_action( 'sentry_homepage_slide_type', $p, $s );   // add-ons: fields before the photo
                      self::media_field( "{$p}[image]", $s['image'], 'image', 'slide' );
                      do_action( 'sentry_homepage_slide_video', $p, $s );  // add-ons: fields after the photo
                  }, (string) apply_filters( 'sentry_homepage_slide_help', 'A landscape photo for this slide.' ) );
                endfor; ?>
                <?php self::row( 'Button on the slideshow', function () use ( $n, $o ) { self::button_fields( "{$n}[slides_btn", $o['slides_btn_text'], $o['slides_btn_url'] ); }, 'Optional. One button shown over the slideshow, for example "Register Now".' ); ?>
              </table>
            </div>

            <div class="card<?php echo esc_attr( $hid( 'contact' ) ); ?>">
              <?php self::section_head( $n, $o, 'contact', 'Contact Strip', 'A bar under the slideshow with the studio name, address, phone and email. The details come from <a href="' . esc_url( admin_url( 'admin.php?page=sentry-settings' ) ) . '">Studio Sentry → Settings</a>; anything left blank there is left out here.' ); ?>
              <table class="form-table">
                <?php self::row( 'Address', function () use ( $n, $o ) {
                    $two = $o['contact_address'] === 'two';
                    echo '<div class="shp-type">';
                    echo '<label><input type="radio" name="' . esc_attr( "{$n}[contact_address]" ) . '" value="one"' . checked( ! $two, true, false ) . '> On one line</label>';
                    echo '<label><input type="radio" name="' . esc_attr( "{$n}[contact_address]" ) . '" value="two"' . checked( $two, true, false ) . '> On two lines (street, then city, state and zip)</label></div>';
                }, 'One line keeps the bar short. Two lines reads like a postal address and suits a long address.' ); ?>
              </table>
            </div>

            <div class="card<?php echo esc_attr( $hid( 'mosaic' ) ); ?>">
              <?php self::section_head( $n, $o, 'mosaic', self::SECTIONS['mosaic'], 'Two large photos side by side (stacked on phones). Each photo is a link with its caption shown on it.' ); ?>
              <table class="form-table">
                <?php
                self::row( 'Small line above heading', function () use ( $n, $o ) { self::text( "{$n}[mosaic_eyebrow]", $o['mosaic_eyebrow'], '', self::LIMITS['eyebrow'] ); }, 'The small coloured capital letters above the heading.' );
                self::heading_rows( $n, $o, 'mosaic' );
                self::row( 'Sentence under heading', function () use ( $n, $o ) { self::text( "{$n}[mosaic_lead]", $o['mosaic_lead'], '', self::LIMITS['lead'] ); }, 'One short sentence under the heading.' );
                for ( $i = 0; $i < self::TILES; $i++ ) : $t = $o['tiles'][ $i ]; $p = "{$n}[tiles][$i]";
                  self::row( 'Photo ' . ( $i + 1 ), function () use ( $p, $t, $i ) {
                      self::media_field( "{$p}[image]", $t['image'], 'image', 'tile' );
                      echo '<div class="shp-btnrow" style="margin-top:10px"><label>Caption' . wp_kses( self::tip( 'The words shown on the photo, e.g. "Our Classes".' ), Sentry_Kses::allowed() ) . '</label><div>';
                      self::text( "{$p}[caption]", $t['caption'], $i ? 'Class Schedule' : 'Our Classes', self::LIMITS['caption'] );
                      echo '</div><label>Photo link' . wp_kses( self::tip( 'The page visitors go to when they click this photo.' ), Sentry_Kses::allowed() ) . '</label><div>';
                      self::link_field( "{$p}[url]", $t['url'] );
                      echo '</div></div>';
                  }, 'Landscape photos look best. Each photo links to a page. A tile without a photo is left out.' );
                endfor;
                self::row( 'Section button', function () use ( $n, $o ) { self::button_fields( "{$n}[mosaic_btn", $o['mosaic_btn_text'], $o['mosaic_btn_url'] ); }, 'Optional. A button under the two photos.' );
                ?>
              </table>
            </div>

            <?php do_action( 'sentry_homepage_editor_cards', $n, $o, $hid );   // add-ons: their own sections' cards ?>

            <div class="card<?php echo esc_attr( $hid( 'spots' ) ); ?>">
              <?php self::section_head( $n, $o, 'spots', self::SECTIONS['spots'], 'The class list comes from Studio Sentry → Classes.' ); ?>
              <table class="form-table">
                <?php
                self::row( 'Small line above heading', function () use ( $n, $o ) { self::text( "{$n}[spots_eyebrow]", $o['spots_eyebrow'], '', self::LIMITS['eyebrow'] ); }, 'The small coloured capital letters above the heading.' );
                self::heading_rows( $n, $o, 'spots' );
                self::row( 'Sentence under heading', function () use ( $n, $o ) { self::text( "{$n}[spots_lead]", $o['spots_lead'], '', self::LIMITS['lead'] ); }, 'One short sentence under the heading.' );
                self::row( 'How many classes', function () use ( $n, $o ) { echo '<input type="number" min="1" max="6" name="' . esc_attr( $n ) . '[spots_limit]" value="' . (int) $o['spots_limit'] . '" class="small-text">'; }, 'How many class cards to show (1 to 6).' );
                self::row( 'Photo', function () use ( $n, $o ) { self::media_field( "{$n}[spots_image]", $o['spots_image'] ); echo '<p class="description">Landscape (4:3).</p>'; }, 'The photo beside the class cards.' );
                self::row( 'Section button', function () use ( $n, $o ) { self::button_fields( "{$n}[spots_btn", $o['spots_btn_text'], $o['spots_btn_url'] ); }, 'The button under the class cards, e.g. "See All Open Classes".' );
                ?>
              </table>
            </div>

            <div class="shp-savebar">
              <span class="shp-dirty" aria-live="polite"></span>
              <a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">View homepage</a>
              <?php submit_button( 'Save Homepage', 'primary', 'submit', false ); ?>
            </div>
          </form>
        </div>
        <?php
    }

    /* ═══════════════════════════════════════════════════
       FRONT END — [sentry_homepage]
       ═══════════════════════════════════════════════════ */

    public static function maybe_enqueue_public() {
        if ( ! is_singular() ) return;
        $post = get_post();
        if ( $post && has_shortcode( $post->post_content, self::SHORTCODE ) ) self::enqueue_public();
    }

    public static function enqueue_public() {
        if ( self::$assets_done ) return;
        self::$assets_done = true;
        wp_enqueue_style( 'sentry-homepage', SENTRY_URL . 'public/css/homepage.css', [], SENTRY_ASSET_VER );
        wp_enqueue_script( 'sentry-homepage', SENTRY_URL . 'public/js/homepage.js', [], SENTRY_ASSET_VER, true );
        do_action( 'sentry_homepage_enqueue' );   // add-ons: scripts and styles for their own sections
    }

    /** Two-part heading: each part bold or light as ticked in the editor. */
    public static function heading( $first, $second, $b1, $b2 ) {
        $parts = [];
        foreach ( [ [ $first, $b1 ], [ $second, $b2 ] ] as $p ) {
            if ( trim( (string) $p[0] ) === '' ) continue;
            $parts[] = $p[1] ? '<strong>' . esc_html( $p[0] ) . '</strong>' : esc_html( $p[0] );
        }
        return implode( ' ', $parts );
    }

    /** A button (text + link), or nothing when either is empty. */
    public static function button( $text, $url, $class = 'shp-btn shp-btn-outline' ) {
        if ( trim( (string) $text ) === '' || trim( (string) $url ) === '' ) return '';
        return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
    }

    /** Tags an add-on's slide media may use (wp_kses). */
    private static function slide_media_tags() {
        $media = [ 'class' => true, 'src' => true, 'poster' => true, 'muted' => true, 'loop' => true, 'autoplay' => true, 'playsinline' => true, 'preload' => true, 'width' => true, 'height' => true, 'alt' => true, 'loading' => true ];
        return [ 'video' => $media, 'img' => $media, 'source' => [ 'src' => true, 'type' => true ], 'picture' => [ 'class' => true ], 'div' => [ 'class' => true ] ];
    }

    public static function img( $id, $size ) {
        $src = $id ? wp_get_attachment_image_src( $id, $size ) : false;
        return $src ? $src[0] : '';
    }

    private static function icon( $name ) {
        $paths = [
            'pin'   => '<path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/>',
            'phone' => '<path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/>',
            'mail'  => '<path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5z"/>',
        ];
        return '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
    }

    public static function shortcode() {
        self::enqueue_public();
        $o = self::get();

        /* Slideshow: one slide per photo (an empty slide is skipped). An add-on can put its own media over
           the photo (sentry_homepage_slide_media), and a slide with that media shows even without a photo. */
        $slides = [];
        foreach ( $o['slides'] as $s ) {
            $desktop = self::img( $s['image'], 'full' );
            $media   = (string) apply_filters( 'sentry_homepage_slide_media', '', $s, $desktop );
            if ( ! $s['image'] && $media === '' ) continue;
            $slides[] = [
                'media'   => $media,
                'desktop' => $desktop,
                'mobile'  => self::img( $s['image'], 'large' ),
            ];
        }

        /* Contact strip, from Studio Settings */
        $name    = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $address = trim( (string) Sentry_Settings::get( 'studio_address', '' ) );
        // Two lines: street (and second line) / City, ST Zip, from the address boxes in Settings (1.9.0)
        $addr_lines = [ $address ];
        if ( $address && $o['contact_address'] === 'two' && method_exists( 'Sentry_Settings', 'address_parts' ) ) {
            $ap   = Sentry_Settings::address_parts();
            $l1   = implode( ', ', array_filter( [ $ap['line1'], $ap['line2'] ], 'strlen' ) );
            $l2   = Sentry_Settings::address_city_line( $ap );
            $addr_lines = array_values( array_filter( [ $l1, $l2 ], 'strlen' ) );
        }
        $phone   = trim( (string) Sentry_Settings::get( 'studio_phone', '' ) );
        $email   = Sentry_Settings::public_email();
        $contact = [];
        // 2.3.2: each line is kept as parts and escaped where the template prints it (the e-mail address stays
        // encoded by antispambot(), which wp_kses() would undo in the link).
        if ( $address ) $contact[] = [ 'icon' => 'pin', 'url' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ), 'href' => '', 'blank' => true, 'lines' => $addr_lines ];
        if ( $phone )   $contact[] = [ 'icon' => 'phone', 'url' => '', 'href' => 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ), 'blank' => false, 'lines' => [ $phone ] ];
        if ( $email && is_email( $email ) ) $contact[] = [ 'icon' => 'mail', 'url' => '', 'href' => 'mailto:' . antispambot( $email ), 'blank' => false, 'lines' => [ antispambot( $email ) ] ];

        $h = function ( $sec ) use ( $o ) {
            return self::heading( $o[ "{$sec}_heading" ], $o[ "{$sec}_heading_bold" ], $o[ "{$sec}_heading_b1" ], $o[ "{$sec}_heading_b2" ] );
        };
        $btn = function ( $sec ) use ( $o ) {
            $b = self::button( $o[ "{$sec}_btn_text" ], $o[ "{$sec}_btn_url" ] );
            return $b ? '<p class="shp-sec-cta">' . $b . '</p>' : '';
        };
        $tiles = array_filter( $o['tiles'], function ( $t ) { return ! empty( $t['image'] ); } );

        ob_start();
        ?>
<div class="shp alignfull">
<?php if ( $o['show_slides'] && $slides ) : ?>
<section class="shp-hero" data-seconds="<?php echo (int) $o['hero_seconds']; ?>" aria-roledescription="carousel" aria-label="Photos">
  <?php foreach ( $slides as $k => $s ) : ?>
  <div class="shp-slide<?php echo $k === 0 ? ' is-active' : ''; ?>" style="--desktop:url('<?php echo esc_url( $s['desktop'] ); ?>');--mobile:url('<?php echo esc_url( $s['mobile'] ); ?>')">
    <div class="shp-slide-bg"></div>
    <?php if ( $s['media'] !== '' ) echo wp_kses( $s['media'], self::slide_media_tags() ); ?>
  </div>
  <?php endforeach; ?>
  <?php if ( count( $slides ) > 1 ) : ?>
  <button type="button" class="shp-arrow shp-prev" aria-label="Previous slide">&#8249;</button>
  <button type="button" class="shp-arrow shp-next" aria-label="Next slide">&#8250;</button>
  <div class="shp-dots" role="tablist"></div>
  <?php endif; ?>
  <?php if ( $b = self::button( $o['slides_btn_text'], $o['slides_btn_url'], 'shp-btn shp-btn-primary' ) ) : ?>
  <div class="shp-hero-cta"><?php echo wp_kses( $b, Sentry_Kses::allowed() ); ?></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ( $o['show_contact'] && ( $contact || $name ) ) : ?>
<div class="shp-contact-strip<?php echo ( $o['show_slides'] && $slides ) ? ' shp-contact-strip--over' : ''; ?>">
  <h3><strong><?php echo esc_html( $name ); ?></strong></h3>
  <?php foreach ( $contact as $c ) : ?><div class="shp-div"></div><p><span class="shp-ico"><?php echo wp_kses( self::icon( $c['icon'] ), Sentry_Kses::allowed() ); ?></span><a href="<?php echo $c['url'] !== '' ? esc_url( $c['url'] ) : esc_attr( $c['href'] ); ?>"<?php if ( $c['blank'] ) : ?> target="_blank" rel="noopener"<?php endif; ?>><?php foreach ( $c['lines'] as $li => $line ) { echo ( $li ? '<br>' : '' ) . esc_html( $line ); } ?></a></p><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ( $o['show_mosaic'] ) : ?>
<section class="shp-sec shp-sec-tint">
  <div class="shp-container">
    <?php if ( $o['mosaic_eyebrow'] ) : ?><div class="shp-eyebrow"><?php echo esc_html( $o['mosaic_eyebrow'] ); ?></div><?php endif; ?>
    <h2><?php echo wp_kses( $h( 'mosaic' ), Sentry_Kses::allowed() ); ?></h2>
    <?php if ( $o['mosaic_lead'] ) : ?><p class="shp-lead"><?php echo esc_html( $o['mosaic_lead'] ); ?></p><?php endif; ?>
    <?php if ( $tiles ) : ?>
    <div class="shp-duo">
      <?php foreach ( $tiles as $t ) : ?>
      <a class="shp-duo-tile" href="<?php echo esc_url( $t['url'] ?: home_url( '/' ) ); ?>">
        <img src="<?php echo esc_url( self::img( $t['image'], 'large' ) ); ?>" alt="<?php echo esc_attr( $t['caption'] ); ?>" loading="lazy">
        <?php if ( $t['caption'] ) : ?><span><?php echo esc_html( $t['caption'] ); ?> <i aria-hidden="true">&rarr;</i></span><?php endif; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php echo wp_kses( $btn( 'mosaic' ), Sentry_Kses::allowed() ); ?>
  </div>
</section>
<?php endif; ?>

<?php do_action( 'sentry_homepage_sections', $o, $h, $btn );   // add-ons: their own sections ?>

<?php if ( $o['show_spots'] ) : ?>
<section class="shp-sec shp-sec-white">
  <div class="shp-container<?php echo $o['spots_image'] ? ' shp-two shp-flip' : ' shp-wide'; ?>">   <?php // 2.4.0: no photo, no empty half: the class cards use the full width ?>
    <div>
      <?php if ( $o['spots_eyebrow'] ) : ?><div class="shp-eyebrow"><?php echo esc_html( $o['spots_eyebrow'] ); ?></div><?php endif; ?>
      <h2><?php echo wp_kses( $h( 'spots' ), Sentry_Kses::allowed() ); ?></h2>
      <?php if ( $o['spots_lead'] ) : ?><p class="shp-lead"><?php echo esc_html( $o['spots_lead'] ); ?></p><?php endif; ?>
      <div class="shp-spots-wrap"><?php echo do_shortcode( '[sentry_classes limit="' . (int) $o['spots_limit'] . '" filters="0" open_only="1" more_url="' . esc_attr( Sentry_Settings::classes_url() ) . '"]' ); ?></div>
      <?php echo wp_kses( $btn( 'spots' ), Sentry_Kses::allowed() ); ?>
    </div>
    <?php if ( $o['spots_image'] ) : ?>
    <div class="shp-media"><img src="<?php echo esc_url( self::img( $o['spots_image'], 'large' ) ); ?>" alt="" loading="lazy"></div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
</div>
        <?php
        return ob_get_clean();
    }
}
