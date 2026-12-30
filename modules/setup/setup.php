<?php
/**
 * Studio Sentry › Setup: build a working studio site from the studio type (Studio Sentry 1.20.0).
 *
 * The studio picks its type (dance, yoga, martial arts or other) and answers a few questions: name,
 * contact details, season dates, colours and logo. Everything else is filled in from the type's preset
 * (modules/setup/presets/) and stays editable in the usual screens:
 *
 *   Settings      studio details, hours, season and an open registration window, class capacity,
 *                 classes per registration, waiver, instructors on
 *   Samples       classes with sessions and an instructor; recorded in the option sentry_setup_samples
 *                 so one click deletes them
 *   Pages         Home, Classes, Schedule, Register, About, Contact, Instructors, the Studio Documents
 *                 pages, and the menu
 *   Homepage      section wording, placed on the front page
 *   Other plugins add their own parts through the sentry_setup_* hooks.
 *   Brand         palette and fonts (the palettes from studiosentry.com's design demo); logo
 *   Header/footer the Studio Sentry header (announcements, Register button) and footer
 *
 * Nothing runs by itself: an existing site changes only when someone submits the wizard or runs
 * `wp studio-sentry setup`. A second run adds what is missing and leaves what the studio has changed,
 * unless "Replace" (--force) is chosen.
 *
 * WP-CLI: wp studio-sentry setup|demo|remove-samples|types (see Sentry_Setup_CLI).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Setup {
    const WELCOME_DISMISSED = 'sentry_setup_welcome_dismissed';   // user meta (2.3.2)

    const PAGE    = 'sentry-setup';
    const SAMPLES = 'sentry_setup_samples';   // [ 'classes' => [ids], 'events' => [ids], 'instructors' => [ids] ]
    const DONE    = 'sentry_setup_done';      // [ 'at', 'type', 'by', 'steps' ]

    /** The palettes from studiosentry.com's design demo: key => [name, primary, accent, surface, dark]. */
    const PALETTES = [
        'purple'   => [ 'Studio purple',   '#7C3AED', '#A78BFA', '#F5F3FF', '#1A1A2E' ],
        'lagoon'   => [ 'Lagoon',          '#0F766E', '#5EEAD4', '#F0FDFA', '#134E4A' ],
        'dojo'     => [ 'Dojo red',        '#DC2626', '#FFC93C', '#FFF7ED', '#1C1917' ],
        'rose'     => [ 'Ballet rose',     '#BE185D', '#F9A8D4', '#FFF1F5', '#3B0A24' ],
        'midnight' => [ 'Midnight & gold', '#1E3A8A', '#FBBF24', '#F8FAFC', '#0F172A' ],
    ];

    /** What each page the wizard can make is for (key => description). Register is always made. */
    const PAGE_HELP = [
        'home'        => 'Your homepage: slideshow, featured classes and a Register button.',
        'classes'     => 'Every class with age and style filters, places left and a Register button.',
        'schedule'    => 'The week at a glance, class by class.',
        'register'    => 'The registration form. Always made: this is where families sign up.',
        'instructors' => 'Your teachers, with photos and short bios.',
        'about'       => 'Your story, with starting wording for your type of studio.',
        'contact'     => 'A contact form so families can send you a message.',
    ];

    /** Parts the wizard can build: key => label. All on by default. */
    const STEPS = [
        'samples'  => 'Sample classes and an instructor',
        'pages'    => 'Pages and the website menu (choose them below)',
        'homepage' => 'Homepage wording',
        'brand'    => 'Colours, fonts and logo',
        'chrome'   => 'Studio Sentry header and footer',
        'docs'     => 'Studio Documents (tuition, dress code, policies, privacy, terms)',
    ];

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 11 );   // after the Studio Sentry menu (priority 10) exists, or WordPress links the menu to /wp-admin/sentry-setup
        add_action( 'admin_notices', [ __CLASS__, 'notices' ] );
        add_action( 'admin_post_sentry_setup_run', [ __CLASS__, 'handle_run' ] );
        add_action( 'admin_post_sentry_setup_remove_samples', [ __CLASS__, 'handle_remove_samples' ] );
        add_action( 'admin_post_sentry_setup_dismiss_welcome', [ __CLASS__, 'handle_dismiss_welcome' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
        add_action( 'admin_init', [ __CLASS__, 'activation_redirect' ] );
    }

    /* ─── State ─────────────────────────────────────────────────── */

    /** True on a new site that has not been set up: no setup run, no studio name and no classes. */
    public static function needs_setup() {
        if ( get_option( self::DONE ) ) return false;
        if ( (string) Sentry_Settings::get( 'setup_complete', '0' ) === '1' ) return false;
        if ( trim( (string) Sentry_Settings::get( 'studio_name', '' ) ) !== '' ) return false;
        global $wpdb;
        return ! (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_classes ) );
    }

    public static function url( $args = [] ) {
        return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
    }

    /** Sample records still on the site: [ 'classes' => [ids], 'events' => [ids], 'instructors' => [ids] ]. */
    public static function samples() {
        global $wpdb;
        $s   = get_option( self::SAMPLES, [] );
        $tables = self::sample_tables();
        $out    = array_fill_keys( array_keys( $tables ), [] );
        foreach ( $tables as $k => $t ) {
            $ids = array_values( array_filter( array_map( 'intval', (array) ( $s[ $k ] ?? [] ) ) ) );
            if ( ! $ids || ! self::table_exists( Sentry_DB::name( $t ) ) ) continue;
            $out[ $k ] = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( [ Sentry_DB::name( $t ) ], $ids ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built from array_fill().
        }
        return $out;
    }

    /**
     * Kinds of sample record => their table (without the prefix). 2.4.1: other plugins add their own.
     */
    public static function sample_tables() {
        $t = (array) apply_filters( 'sentry_setup_sample_tables', [] );
        return array_merge( [ 'classes' => 'classes' ], array_map( 'sanitize_key', $t ), [ 'instructors' => 'instructors' ] );
    }

    /** "3 sample classes and 1 sample instructor(s)" from [ kind => count ], with other plugins' kinds. */
    public static function sample_text( array $counts ) {
        $names = array_merge( [ 'classes' => 'sample classes' ], (array) apply_filters( 'sentry_setup_sample_names', [] ), [ 'instructors' => 'sample instructor(s)' ] );
        $parts = [];
        foreach ( $names as $k => $label ) {
            if ( ! isset( $counts[ $k ] ) ) continue;
            if ( $k !== 'classes' && $k !== 'instructors' && ! $counts[ $k ] ) continue;
            $parts[] = (int) $counts[ $k ] . ' ' . $label;
        }
        $last = array_pop( $parts );
        return $parts ? implode( ', ', $parts ) . ' and ' . $last : (string) $last;
    }

    /** True when any sample record is still on the site. */
    private static function has_samples( array $s ) {
        foreach ( $s as $ids ) if ( $ids ) return true;
        return false;
    }

    private static function table_exists( $table ) {
        global $wpdb;
        return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
    }

    /* ─── Season ────────────────────────────────────────────────── */

    /**
     * The season the studio is registering for today, from the type's preset: [ start, end ] as Y-m-d.
     * Matches Sentry_Settings::season_label_for(): from about six months before a season starts, the
     * coming season; otherwise the one under way. Year-round ("rolling") types start on the first of next month.
     */
    public static function default_season( $type ) {
        $p = Sentry_Studio_Type::preset( $type ) ?: Sentry_Studio_Type::preset( Sentry_Studio_Type::FALLBACK );
        $s = array_merge( [ 'start_month' => 9, 'start_day' => 1, 'months' => 9, 'end_day' => 15, 'rolling' => false ], (array) ( $p['season'] ?? [] ) );
        $today = current_time( 'Y-m-d' );
        if ( ! empty( $s['rolling'] ) ) {
            $start = gmdate( 'Y-m-01', strtotime( 'first day of next month', strtotime( $today . ' 12:00:00' ) ) );
            $end   = gmdate( 'Y-m-d', strtotime( $start . ' +1 year -1 day' ) );
            return [ $start, $end ];
        }
        $label = Sentry_Settings::season_label_for( $today, (int) $s['start_month'] );
        $first = (int) substr( $label, 0, 4 );
        $start = sprintf( '%04d-%02d-%02d', $first, $s['start_month'], min( (int) $s['start_day'], 28 ) );
        $em    = (int) $s['start_month'] + (int) $s['months'];
        $ey    = $first + intdiv( $em - 1, 12 );
        $em    = ( ( $em - 1 ) % 12 ) + 1;
        $last  = (int) gmdate( 't', mktime( 0, 0, 0, $em, 1, $ey ) );
        $end   = sprintf( '%04d-%02d-%02d', $ey, $em, min( (int) $s['end_day'], $last ) );
        return [ $start, $end ];
    }

    private static function valid_date( $s ) {
        $s = trim( (string) $s );
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) return '';
        return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $s : '';
    }

    /* ─── Build ─────────────────────────────────────────────────── */

    /**
     * Build the site. $in: type, studio_name, studio_email, studio_phone, studio_address1, studio_address2,
     * studio_city, studio_state, studio_zip, studio_hours, season_start, season_end, palette, heading_font,
     * body_font, logo_id, steps (list of self::STEPS keys; default all), force (bool), and three yes/no answers
     * (default yes): set_title, set_front, set_links (the site title, the homepage and /page-name/ addresses).
     * Returns [ 'ok' => bool, 'done' => [messages], 'skipped' => [messages], 'error' => '' ].
     */
    public static function run( array $in ) {
        $r    = [ 'ok' => false, 'done' => [], 'skipped' => [], 'error' => '' ];
        $type = Sentry_Studio_Type::clean( $in['type'] ?? '' );
        $p    = $type ? Sentry_Studio_Type::preset( $type ) : null;
        if ( ! $p ) { $r['error'] = 'Choose a studio type.'; return $r; }

        $name = trim( sanitize_text_field( $in['studio_name'] ?? '' ) );
        if ( $name === '' ) { $r['error'] = 'Enter the studio name.'; return $r; }

        list( $ds, $de ) = self::default_season( $type );
        $start = self::valid_date( $in['season_start'] ?? '' ) ?: $ds;
        $end   = self::valid_date( $in['season_end'] ?? '' ) ?: $de;
        if ( $end <= $start ) { $r['error'] = 'The season must end after it starts.'; return $r; }

        $force = ! empty( $in['force'] );
        $steps = isset( $in['steps'] ) ? array_values( array_intersect( array_keys( self::STEPS ), (array) $in['steps'] ) ) : array_keys( self::STEPS );
        $ctx   = [ 'type' => $type, 'p' => $p, 'name' => $name, 'start' => $start, 'end' => $end, 'force' => $force, 'in' => $in, 'steps' => $steps,
            'first' => ! get_option( self::DONE ) ];   // 2.5.0: a later run keeps dates and choices made since, unless Replace is ticked

        // The type goes in first: everything after it (email wording, documents) reads the type's words.
        Sentry_Settings::set( 'studio_type', $type );
        self::step_settings( $ctx, $r );
        if ( in_array( 'samples', $steps, true ) )  self::step_samples( $ctx, $r );
        if ( in_array( 'docs', $steps, true ) )     $ctx['docs'] = self::step_documents( $ctx, $r );
        if ( in_array( 'brand', $steps, true ) )    self::step_brand( $ctx, $r );
        if ( in_array( 'pages', $steps, true ) )    self::step_pages( $ctx, $r );
        if ( in_array( 'homepage', $steps, true ) ) self::step_homepage( $ctx, $r );
        if ( in_array( 'chrome', $steps, true ) )   self::step_chrome( $ctx, $r );

        $r = (array) apply_filters( 'sentry_setup_after_run', $r, $ctx );   // 2.3.0: add-ons finish their part (Pro: styles and signup questions)
        Sentry_Settings::set( 'setup_complete', '1' );
        update_option( self::DONE, [ 'at' => current_time( 'mysql' ), 'type' => $type, 'by' => get_current_user_id(), 'steps' => $steps ], false );
        if ( class_exists( 'Sentry_Pages' ) ) Sentry_Pages::settle_template();
        // Plain links (?page_id=12) on a new site: switch to /page-name/ so /registration/ and the menu links work
        if ( self::yes( $in, 'set_links' ) && (string) get_option( 'permalink_structure' ) === '' ) {
            global $wp_rewrite;
            $wp_rewrite->set_permalink_structure( '/%postname%/' );
            $r['done'][] = 'Web addresses set to /page-name/ (Settings › Permalinks).';
        }
        if ( ! function_exists( 'save_mod_rewrite_rules' ) ) { require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/misc.php'; }
        flush_rewrite_rules( true );   // also writes .htaccess where it can
        $r['ok'] = true;
        return $r;
    }

    /** A yes/no answer from the wizard; yes when it was not asked (WP-CLI). */
    private static function yes( array $in, $key ) {
        return ! array_key_exists( $key, $in ) || ! empty( $in[ $key ] );
    }

    /** Set a setting only while it is blank (or always with $force). */
    private static function put( $key, $value, $force ) {
        if ( ! $force && trim( (string) Sentry_Settings::get( $key, '' ) ) !== '' ) return false;
        Sentry_Settings::set( $key, $value );
        return true;
    }

    private static function step_settings( $c, &$r ) {
        $in = $c['in']; $p = $c['p'];
        // What the studio typed always wins; the type's starting values fill the rest.
        Sentry_Settings::set( 'studio_name', $c['name'] );
        foreach ( [ 'studio_phone', 'studio_address1', 'studio_address2', 'studio_city', 'studio_state', 'studio_zip' ] as $k ) {
            $v = sanitize_text_field( $in[ $k ] ?? '' );
            if ( $v !== '' || $c['force'] ) Sentry_Settings::set( $k, $v );
        }
        $email = sanitize_email( $in['studio_email'] ?? '' );
        if ( $email ) Sentry_Settings::set( 'studio_email', $email );
        Sentry_Settings::compose_address();
        self::put( 'studio_website', home_url(), false );
        $hours = sanitize_textarea_field( $in['studio_hours'] ?? '' );
        if ( $hours !== '' ) Sentry_Settings::set( 'studio_hours', $hours );
        else self::put( 'studio_hours', $p['settings']['studio_hours'] ?? '', $c['force'] );

        self::put( 'from_email_name', $c['name'], $c['force'] );
        if ( $email ) self::put( 'notification_email', $email, $c['force'] );

        // Season and registration: open from today to the end of the season
        $sm   = (int) substr( $c['start'], 5, 2 );
        $keep = ! $c['first'] && ! $c['force'] && trim( (string) Sentry_Settings::get( 'registration_close_date', '' ) ) !== '';
        if ( $keep ) {
            $r['skipped'][] = 'Season and registration dates: kept as they are now (Studio Sentry › Settings). Tick Replace to set them again.';
        } else {
            Sentry_Settings::set( 'season_start_month', (string) $sm );
            Sentry_Settings::set( 'season_override', 'auto' );
            $today = current_time( 'Y-m-d' );
            Sentry_Settings::set( 'registration_open_date', min( $today, $c['start'] ) );
            Sentry_Settings::set( 'registration_close_date', $c['end'] );
            // The label families see follows the season's start; name it only when today's date would give another
            $want = Sentry_Settings::season_label_for( $c['start'], $sm );
            Sentry_Settings::set( 'season_name', Sentry_Settings::season_label_for( min( $today, $c['start'] ), $sm ) === $want ? '' : $want );
        }

        foreach ( [ 'default_capacity', 'max_classes_per_reg' ] as $k ) {
            if ( isset( $p['settings'][ $k ] ) && ( $c['force'] || ! self::was_changed( $k ) ) ) Sentry_Settings::set( $k, (string) (int) $p['settings'][ $k ] );
        }
        if ( ! empty( $p['waiver'] ) ) self::put( 'waiver_text', $p['waiver'], $c['force'] );
        if ( ! empty( $p['waiver_title'] ) ) self::put( 'waiver_title', $p['waiver_title'], $c['force'] );

        // Instructors section on (a later run keeps the studio's own choice)
        if ( $c['first'] || $c['force'] ) Sentry_Settings::set( 'instructors_enabled', '1' );
        self::put( 'timezone', wp_timezone_string(), false );

        $title = self::yes( $in, 'set_title' );
        if ( $title ) update_option( 'blogname', $c['name'] );
        if ( $title && ! empty( $p['tagline'] ) && ( $c['force'] || in_array( get_option( 'blogdescription' ), [ '', 'Just another WordPress site' ], true ) ) ) {
            update_option( 'blogdescription', $p['tagline'] );
        }
        $r['done'][] = $keep ? 'Studio details and hours.' : 'Studio details, hours, season ' . Sentry_Settings::get_season_label() . ' (' . Sentry_Settings::format_date( $c['start'] ) . ' to ' . Sentry_Settings::format_date( $c['end'] ) . '), registration open until ' . Sentry_Settings::format_date( $c['end'] ) . '.';
    }

    /** True when a capacity-type setting is not the activator's value any more (the studio changed it). */
    private static function was_changed( $k ) {
        $first = [ 'default_capacity' => '12', 'max_classes_per_reg' => '5' ];
        $v = (string) Sentry_Settings::get( $k, '' );
        return $v !== '' && isset( $first[ $k ] ) && $v !== $first[ $k ];
    }

    private static function step_samples( $c, &$r ) {
        global $wpdb;
        $have = self::samples();
        $classes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_classes ) );
        if ( $classes && ! $c['force'] ) {
            $r['skipped'][] = 'Sample classes: the site already has classes, so none were added.';
        } elseif ( $have['classes'] && ! $c['force'] ) {
            $r['skipped'][] = 'Sample classes are already on the site.';
        } else {
            if ( $c['force'] && self::has_samples( $have ) ) self::remove_samples();
            $ids = array_fill_keys( array_keys( self::sample_tables() ), [] );

            // Instructor(s)
            $ins_id = 0;
            if ( self::table_exists( $wpdb->sentry_instructors ) ) {
                foreach ( (array) ( $c['p']['instructors'] ?? [] ) as $i => $ins ) {
                    $wpdb->insert( $wpdb->sentry_instructors, [
                        'name' => $ins['name'], 'role' => $ins['role'] ?? '', 'experience' => $ins['experience'] ?? '',
                        'email' => '', 'phone' => '', 'show_contact' => 0, 'is_active' => 1, 'sort_order' => $i,
                    ] );
                    if ( $wpdb->insert_id ) { $ids['instructors'][] = (int) $wpdb->insert_id; $ins_id = $ins_id ?: (int) $wpdb->insert_id; }
                }
            }

            // Classes and their weekly sessions, for the whole season
            $default  = (int) Sentry_Settings::get( 'default_capacity', 12 );
            $semester = Sentry_Settings::get_season_label();
            $location = $c['p']['location'] ?? '';
            foreach ( (array) ( $c['p']['classes'] ?? [] ) as $cl ) {
                $cap = isset( $cl['capacity'] ) ? (int) $cl['capacity'] : null;
                $wpdb->insert( $wpdb->sentry_classes, [
                    'title' => $cl['title'], 'description' => $cl['description'] ?? '', 'category' => $cl['category'] ?? '',
                    'age_min' => $cl['age_min'] ?? null, 'age_max' => $cl['age_max'] ?? null,
                    'audition_required' => 0, 'is_active' => 1,
                    'capacity' => ( $cap && $cap !== $default ) ? $cap : null,
                    'instructor_id' => $ins_id ?: null,
                ] );
                $cid = (int) $wpdb->insert_id;
                if ( ! $cid ) continue;
                $ids['classes'][] = $cid;
                foreach ( (array) ( $cl['sessions'] ?? [] ) as $i => $s ) {
                    $wpdb->insert( $wpdb->sentry_sessions, [
                        'class_id' => $cid, 'day_of_week' => (int) $s[0], 'start_time' => $s[1] . ':00', 'end_time' => $s[2] . ':00',
                        'semester' => $semester, 'start_date' => $c['start'], 'end_date' => $c['end'],
                        'max_capacity' => $cap ?: $default, 'current_enrolled' => 0, 'location' => $location, 'sort_order' => $i,
                    ] );
                }
                Sentry_Registration::sync_capacity( $cid );
            }

            // 2.4.1: other plugins add their own sample records, by kind
            $ids = (array) apply_filters( 'sentry_setup_add_samples', $ids, $c );
            update_option( self::SAMPLES, $ids, false );
            $r['done'][] = self::sample_text( array_map( 'count', $ids ) ) . '. Delete them all in one click when you have your own.';
        }
    }

    /* ─── Documents, brand, pages, homepage, header and footer ─── */

    private static function step_documents( $c, &$r ) {
        if ( ! class_exists( 'Sentry_Documents' ) ) return [];
        $want  = (array) ( $c['p']['documents']['enable'] ?? [] );
        $pages = Sentry_Documents::setup_enable( $want, $c['force'] );
        $r['done'][] = 'Studio Documents switched on with your type\'s starting wording: ' . implode( ', ', array_map( function ( $id ) { $d = Sentry_Documents::get( $id ); return $d ? $d['title'] : $id; }, array_keys( $pages ) ) ) . '. Read each one and make it your own.';
        return $pages;
    }

    /** The brand the wizard chose, as Sentry_Brand values. */
    public static function brand_values( $c ) {
        $in = $c['in']; $p = $c['p'];
        $pal = isset( self::PALETTES[ $in['palette'] ?? '' ] ) ? $in['palette'] : ( $p['palette'] ?? 'purple' );
        $P = self::PALETTES[ $pal ] ?? self::PALETTES['purple'];
        $fonts = class_exists( 'Sentry_Brand' ) ? Sentry_Brand::fonts() : [];
        $hf = isset( $fonts[ $in['heading_font'] ?? '' ] ) ? $in['heading_font'] : ( $p['fonts']['heading'] ?? 'lexend' );
        $bf = isset( $fonts[ $in['body_font'] ?? '' ] ) ? $in['body_font'] : ( $p['fonts']['body'] ?? 'inter' );
        return [ 'primary' => $P[1], 'accent' => $P[2], 'text' => '#1A1A2E', 'background' => '#FFFFFF', 'surface' => $P[3], 'dark' => $P[4],
                 'heading_font' => $hf, 'body_font' => $bf ];
    }

    private static function step_brand( $c, &$r ) {
        if ( ! class_exists( 'Sentry_Brand' ) ) return;
        if ( Sentry_Brand::saved() && ! $c['force'] ) {
            $r['skipped'][] = 'Brand: kept the colours and fonts already saved in Pages › Brand.';
        } else {
            update_option( Sentry_Brand::OPTION, self::brand_values( $c ) );
            $b = self::brand_values( $c );
            $r['done'][] = 'Brand colours and fonts (' . ( Sentry_Brand::fonts()[ $b['heading_font'] ][0] ?? '' ) . ' headings).';
        }
        $logo = absint( $c['in']['logo_id'] ?? 0 );
        if ( $logo && wp_attachment_is_image( $logo ) ) {
            set_theme_mod( 'custom_logo', $logo );
            $r['done'][] = 'Logo.';
        }
    }

    /** Find a published page holding a shortcode, or with a slug. Returns its ID or 0. */
    private static function find_page( $shortcode, $slug ) {
        global $wpdb;
        if ( $shortcode ) {
            $id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1",
                $wpdb->posts, '%' . $wpdb->esc_like( '[' . $shortcode ) . '%'
            ) );
            if ( $id ) return $id;
        }
        $p = $slug ? get_page_by_path( $slug ) : null;
        return ( $p && $p->post_status === 'publish' ) ? (int) $p->ID : 0;
    }

    private static function sc_block( $sc ) {
        return "<!-- wp:shortcode -->\n{$sc}\n<!-- /wp:shortcode -->";
    }

    /** The pages the wizard makes: key => [title, slug, shortcode to look for, content]. */
    public static function page_plan( $c ) {
        $p = $c['p'];
        $L = $p['labels'];
        $studio = esc_html( $c['name'] );
        $intro = function ( $t ) { return "<!-- wp:paragraph -->\n<p>" . $t . "</p>\n<!-- /wp:paragraph -->\n\n"; };
        $about = '';
        foreach ( preg_split( '/\n+/', str_replace( '{studio}', $studio, (string) ( $p['about'] ?? '' ) ) ) as $chunk ) {
            $chunk = trim( $chunk );
            if ( $chunk === '' ) continue;
            $about .= strpos( $chunk, '<h3>' ) === 0
                ? "<!-- wp:heading {\"level\":3} -->\n" . str_replace( '<h3>', '<h3 class="wp-block-heading">', $chunk ) . "\n<!-- /wp:heading -->\n\n"
                : "<!-- wp:paragraph -->\n{$chunk}\n<!-- /wp:paragraph -->\n\n";
        }
        $plan = [
            'home'        => [ 'Home', 'home', 'sentry_homepage', self::sc_block( '[sentry_homepage]' ) ],
            'classes'     => [ 'Classes', 'classes', 'sentry_classes', $intro( 'Find the right class by age and ' . strtolower( $L['style'] ) . '. Every class shows its day, time and how many places are left.' ) . self::sc_block( '[sentry_classes]' ) ],
            'schedule'    => [ 'Schedule', 'schedule', 'sentry_schedule', self::sc_block( '[sentry_schedule]' ) ],
            'register'    => [ 'Register', 'registration', 'sentry_register', self::sc_block( '[sentry_register]' ) ],
            'instructors' => [ 'Instructors', 'instructors', 'sentry_instructors', self::sc_block( '[sentry_instructors]' ) ],
            'about'       => [ 'About', 'about', '', $about ],
            'contact'     => [ 'Contact', 'contact', 'sentry_contact', $intro( 'Questions about classes, ' . $L['students'] . ' or registration? Send us a message and we will get back to you.' ) . self::sc_block( '[sentry_contact]' ) ],
        ];
        foreach ( self::extra_pages( $L ) as $k => $x ) {
            $plan = self::insert_after( $plan, $x['after'], [ $k => [ $x['title'], $x['slug'], $x['shortcode'], self::sc_block( '[' . $x['shortcode'] . ']' ) ] ] );
        }
        return $plan;
    }

    /**
     * 2.4.1: pages other plugins add to the wizard.
     * key => [ 'title', 'slug', 'shortcode' (its tag), 'help', 'after' (the page it follows) ].
     */
    private static function extra_pages( $labels ) {
        $out = [];
        foreach ( (array) apply_filters( 'sentry_setup_pages', [], (array) $labels ) as $k => $x ) {
            $k = sanitize_key( $k );
            if ( $k === '' || isset( self::PAGE_HELP[ $k ] ) || empty( $x['title'] ) || empty( $x['shortcode'] ) ) continue;
            $out[ $k ] = [
                'title' => (string) $x['title'], 'slug' => sanitize_title( $x['slug'] ?? $x['title'] ),
                'shortcode' => sanitize_key( $x['shortcode'] ), 'help' => (string) ( $x['help'] ?? '' ), 'after' => (string) ( $x['after'] ?? '' ),
            ];
        }
        return $out;
    }

    private static function insert_after( array $arr, $after, array $add ) {
        $pos = array_search( $after, array_keys( $arr ), true );
        if ( $pos === false ) return $arr + $add;
        return array_slice( $arr, 0, $pos + 1, true ) + $add + array_slice( $arr, $pos + 1, null, true );
    }

    private static function step_pages( $c, &$r ) {
        $ids = []; $made = [];
        $no_title = function_exists( 'get_block_template' ) && get_block_template( get_stylesheet() . '//page-no-title' );
        // The pages ticked in the wizard (all of them from the command line). Register is always made.
        $want = isset( $c['in']['pages'] ) ? array_merge( (array) $c['in']['pages'], [ 'register' ] ) : null;
        foreach ( self::page_plan( $c ) as $k => $pg ) {
            if ( $want !== null && ! in_array( $k, $want, true ) ) continue;
            list( $title, $slug, $sc, $content ) = $pg;
            $id = self::find_page( $sc, $slug );
            if ( ! $id ) {
                $arr = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => $content ];
                if ( $k === 'home' && $no_title ) $arr['page_template'] = 'page-no-title';
                $id = wp_insert_post( $arr, true );
                if ( is_wp_error( $id ) || ! $id ) continue;
                Sentry_Pages::use_site_template( $id );
                $made[] = $title;
            }
            $ids[ $k ] = (int) $id;
        }
        if ( ! empty( $ids['home'] ) && self::yes( $c['in'], 'set_front' ) && ( $c['force'] || get_option( 'show_on_front' ) !== 'page' || ! get_option( 'page_on_front' ) ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $ids['home'] );
        }
        update_option( 'sentry_setup_pages', $ids, false );
        $menu = self::build_menu( $c, $ids );
        $r['done'][] = ( $made ? 'Pages made: ' . implode( ', ', $made ) . '. ' : 'Pages were already there. ' ) . ( $menu ? 'Menu: ' . $menu . '.' : '' );
    }

    /** The Primary Menu: classes, schedule, the studio's big event, instructors, about, policies (with the documents under it), contact. */
    private static function build_menu( $c, $ids ) {
        $name = 'Primary Menu';
        $menu = wp_get_nav_menu_object( $name );
        if ( $menu && ! $c['force'] && wp_get_nav_menu_items( $menu->term_id ) ) return 'kept the existing Primary Menu';
        $menu_id = $menu ? (int) $menu->term_id : wp_create_nav_menu( $name );
        if ( is_wp_error( $menu_id ) || ! $menu_id ) return '';
        foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) wp_delete_post( $item->ID, true );

        $add = function ( $page_id, $parent = 0, $title = '' ) use ( $menu_id ) {
            if ( ! $page_id ) return 0;
            return (int) wp_update_nav_menu_item( $menu_id, 0, [
                'menu-item-title' => $title ?: get_the_title( $page_id ), 'menu-item-object' => 'page', 'menu-item-object-id' => $page_id,
                'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-parent-id' => $parent,
            ] );
        };
        $items = [];
        foreach ( [ 'classes', 'schedule', 'show', 'instructors', 'about' ] as $k ) { if ( ! empty( $ids[ $k ] ) ) { $add( $ids[ $k ] ); $items[] = html_entity_decode( get_the_title( $ids[ $k ] ), ENT_QUOTES ); } }
        // Policies: the documents' pages, under the studio policies page when there is one
        $docs = $c['docs'] ?? [];
        if ( $docs ) {
            $top_page = $docs['policies'] ?? reset( $docs );
            $top = $add( $top_page, 0, 'Policies' );
            foreach ( $docs as $id => $pid ) if ( $pid !== $top_page && in_array( $id, [ 'tuition', 'dress_code', 'conduct' ], true ) ) $add( $pid, $top );
            $items[] = 'Policies';
        }
        if ( ! empty( $ids['contact'] ) ) { $add( $ids['contact'] ); $items[] = 'Contact'; }

        $loc = get_theme_mod( 'nav_menu_locations', [] );
        $loc = is_array( $loc ) ? $loc : [];
        // 2.5.0: a menu place that already shows another menu keeps it, unless Replace is ticked
        foreach ( [ 'sentry-main-menu', 'primary' ] as $place ) {
            if ( $c['force'] || empty( $loc[ $place ] ) || ! wp_get_nav_menu_object( $loc[ $place ] ) ) $loc[ $place ] = $menu_id;
        }
        set_theme_mod( 'nav_menu_locations', $loc );
        return implode( ', ', $items );
    }

    private static function step_homepage( $c, &$r ) {
        if ( class_exists( 'Sentry_Homepage' ) ) {
            $saved = get_option( Sentry_Homepage::OPTION, null );
            if ( is_array( $saved ) && ! $c['force'] ) {
                $r['skipped'][] = 'Homepage: kept the sections already saved in Studio Sentry › Homepage.';
            } else {
                // Sections show as soon as they have content
                $o = array_merge( Sentry_Homepage::defaults(), (array) ( $c['p']['home'] ?? [] ) );
                update_option( Sentry_Homepage::OPTION, $o );
                $r['done'][] = 'Homepage sections written for your studio. Add your photos in Studio Sentry › Homepage.';
            }
            // The front page shows the sections
            $front = (int) get_option( 'page_on_front' );
            if ( $front && get_option( 'show_on_front' ) === 'page' ) {
                $post = get_post( $front );
                if ( $post && strpos( $post->post_content, '[' . Sentry_Homepage::SHORTCODE ) === false && ( $c['force'] || trim( $post->post_content ) === '' ) ) {
                    wp_save_post_revision( $front );
                    wp_update_post( [ 'ID' => $front, 'post_content' => self::sc_block( '[' . Sentry_Homepage::SHORTCODE . ']' ) ] );
                }
            }
        }
    }

    private static function step_chrome( $c, &$r ) {
        $brand = class_exists( 'Sentry_Brand' ) ? Sentry_Brand::get() : self::brand_values( $c );
        // Header: the type's announcements, Register button to the registration page, brand colours and font, logo
        if ( class_exists( 'Sentry_Header_Nav_Settings' ) ) {
            $key = Sentry_Header_Nav_Settings::OPTION_KEY;
            if ( is_array( get_option( $key, null ) ) && ! $c['force'] ) {
                $r['skipped'][] = 'Header: kept the header already set up in Pages › Header.';
            } else {
                $reg = Sentry_Settings::registration_url();
                $h = array_merge( Sentry_Header_Nav_Settings::defaults(), class_exists( 'Sentry_Brand' ) ? Sentry_Brand::header_values( $brand ) : [], [
                    'announcement_enabled'  => true,
                    'announcement_messages' => array_values( (array) ( $c['p']['announcements'] ?? [] ) ),
                    'cta_text'              => 'Register Now',
                    'cta_url'               => wp_make_link_relative( $reg ) ?: '/registration/',
                    'follow_site_colors'    => true,
                    'logo_alt'              => $c['name'],
                ] );
                $logo = (int) get_theme_mod( 'custom_logo' );
                if ( $logo && ( $u = wp_get_attachment_image_url( $logo, 'full' ) ) ) $h['logo_image'] = $u;
                update_option( $key, $h );
                $r['done'][] = 'Studio Sentry header with your announcements and a Register button.';
            }
        }
        // Footer: logo and the type's tagline, Quick Links (the menu), Policies, Contact
        if ( class_exists( 'Sentry_Footer' ) ) {
            if ( is_array( get_option( Sentry_Footer::OPTION, null ) ) && ! $c['force'] ) {
                $r['skipped'][] = 'Footer: kept the footer already set up in Pages › Footer.';
            } else {
                $f = Sentry_Footer::base_defaults();
                if ( isset( $f['cols'][0] ) ) $f['cols'][0]['text'] = (string) ( $c['p']['tagline'] ?? '' );
                update_option( Sentry_Footer::OPTION, Sentry_Footer::normalize( $f ), true );
                $r['done'][] = 'Studio Sentry footer.';
            }
        }
    }

    /* ─── Samples ───────────────────────────────────────────────── */

    /**
     * Delete the sample classes (with their sessions), sample instructors and other plugins' sample records.
     * A sample class someone has registered for (or that another plugin says is in use) is kept.
     * Returns [ kind => n, ..., 'kept' => [titles] ].
     */
    public static function remove_samples() {
        global $wpdb;
        $s = self::samples();
        $out = array_merge( array_fill_keys( array_keys( $s ), 0 ), [ 'kept' => [] ] );
        $keep = [];
        foreach ( $s['classes'] as $cid ) {
            $used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i r JOIN %i se ON r.session_id = se.id WHERE se.class_id = %d", $wpdb->sentry_registrations, $wpdb->sentry_sessions, $cid ) );
            // 2.4.1: another plugin may know the class is in use
            if ( ! $used ) $used = (int) (bool) apply_filters( 'sentry_setup_sample_class_used', false, $cid );
            if ( $used ) { $keep[] = $cid; $out['kept'][] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM %i WHERE id = %d", $wpdb->sentry_classes, $cid ) ); continue; }
            $wpdb->delete( $wpdb->sentry_sessions, [ 'class_id' => $cid ] );
            $out['classes'] += (int) $wpdb->delete( $wpdb->sentry_classes, [ 'id' => $cid ] );
        }
        // Other kinds (2.4.1: another plugin's) are rows in their own table
        foreach ( self::sample_tables() as $k => $t ) {
            if ( $k === 'classes' || $k === 'instructors' || empty( $s[ $k ] ) ) continue;
            foreach ( $s[ $k ] as $rid ) $out[ $k ] += (int) $wpdb->delete( Sentry_DB::name( $t ), [ 'id' => (int) $rid ] );
        }
        foreach ( $s['instructors'] as $iid ) {
            $wpdb->update( $wpdb->sentry_classes, [ 'instructor_id' => null ], [ 'instructor_id' => $iid ] );
            $out['instructors'] += (int) $wpdb->delete( $wpdb->sentry_instructors, [ 'id' => $iid ] );
        }
        if ( $keep ) update_option( self::SAMPLES, [ 'classes' => $keep ], false );
        else delete_option( self::SAMPLES );
        return $out;
    }

    /* ─── Admin ─────────────────────────────────────────────────── */

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Studio Setup', 'Setup', 'manage_options', self::PAGE, [ __CLASS__, 'render' ], 1 );
    }

    /** First visit to wp-admin after the plugin is activated on a new site: open the wizard once. */
    public static function activation_redirect() {
        if ( ! get_transient( 'sentry_setup_redirect' ) ) return;
        delete_transient( 'sentry_setup_redirect' );
        if ( wp_doing_ajax() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'manage_options' ) || ! self::needs_setup() ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        wp_safe_redirect( self::url() );
        exit;
    }

    /** "Not now" on the welcome notice (2.3.2): hide it for this user. Setup stays one click away under Studio Sentry › Setup. */
    public static function handle_dismiss_welcome() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'studio-sentry' ) );
        check_admin_referer( 'sentry_setup_dismiss_welcome' );
        update_user_meta( get_current_user_id(), self::WELCOME_DISMISSED, time() );
        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }

    public static function notices() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $id = $screen ? $screen->id : '';
        if ( strpos( $id, self::PAGE ) !== false ) return;
        // 2.3.2: the welcome notice can be dismissed ("Not now", remembered for this user); it also goes once setup is done.
        if ( self::needs_setup() && ! get_user_meta( get_current_user_id(), self::WELCOME_DISMISSED, true ) && ( in_array( $id, [ 'dashboard', 'plugins', 'themes' ], true ) || strpos( $id, 'sentry' ) !== false ) ) {
            echo '<div class="notice notice-info"><p><strong>Welcome to Studio Sentry!</strong> Tell us what kind of studio you run and we will build your classes, pages, menu and registration in a few minutes. '
               . '<a class="button button-primary" style="margin-left:8px" href="' . esc_url( self::url() ) . '">Set up my studio</a>'
               . ' <a style="margin-left:8px" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sentry_setup_dismiss_welcome' ), 'sentry_setup_dismiss_welcome' ) ) . '">' . esc_html__( 'Not now', 'studio-sentry' ) . '</a></p></div>';
            return;
        }
        if ( strpos( $id, 'sentry' ) === false ) return;
        $s = self::samples();
        if ( ! self::has_samples( $s ) ) return;
        echo '<div class="notice notice-warning"><p><strong>Sample content from setup:</strong> '
           . esc_html( self::sample_text( array_map( 'count', $s ) ) . ' are on your site.' )
           . ' Edit them into your own, or delete them all when you have added yours. ';
        self::remove_button();
        echo '</p></div>';
    }

    /** Prints the "Delete all sample content" form (2.3.2: prints instead of returning, so every part is escaped on output). */
    public static function remove_button( $label = 'Delete all sample content' ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" data-sentry-confirm="Delete every sample record (classes with their sessions, and instructors)? Classes someone has registered for are kept.">'
             . '<input type="hidden" name="action" value="sentry_setup_remove_samples">';
        wp_nonce_field( 'sentry_setup_remove_samples' );
        echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
    }

    public static function assets( $hook ) {
        if ( strpos( (string) $hook, self::PAGE ) === false ) return;
        wp_enqueue_media();
        wp_enqueue_style( 'sentry-lexend' );
        if ( class_exists( 'Sentry_Brand' ) ) Sentry_Brand::enqueue_bundled( array_keys( Sentry_Brand::BUNDLED ) );   // 2.4.5: bundled fonts preview without Google
        // 2.4.1: the other fonts' previews come from Google Fonts only when this admin has chosen to see them (Pages › Brand, or the link by the font choice).
        if ( class_exists( 'Sentry_Brand' ) && Sentry_Brand::previews_on() ) {
            $fam = [ 'family=Inter:wght@400;600' ];
            foreach ( Sentry_Brand::fonts() as $f ) {
                if ( $f[2] !== '' ) $fam[] = 'family=' . str_replace( ' ', '+', $f[2] ) . ':wght@400;600;700';
            }
            wp_enqueue_style( 'sentry-setup-fonts', 'https://fonts.googleapis.com/css2?' . implode( '&', $fam ) . '&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts CSS URL; a ?ver would change the font request.
        }
    }

    public static function handle_remove_samples() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed', 403 );
        check_admin_referer( 'sentry_setup_remove_samples' );
        $o = self::remove_samples();
        set_transient( 'sentry_setup_msg_' . get_current_user_id(), [ 'removed' => $o ], 300 );
        $back = wp_get_referer() ?: self::url();
        wp_safe_redirect( add_query_arg( 'sentry_samples_removed', 1, $back ) );
        exit;
    }

    public static function handle_run() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed', 403 );
        check_admin_referer( 'sentry_setup_run' );
        $in = Sentry_Guard::posted( [
            'type' => 'key', 'studio_name' => 'text', 'studio_email' => 'email', 'studio_phone' => 'text', 'studio_address1' => 'text', 'studio_address2' => 'text', 'studio_city' => 'text', 'studio_state' => 'text', 'studio_zip' => 'text', 'studio_hours' => 'textarea',
            'season_start' => 'date', 'season_end' => 'date', 'palette' => 'key', 'heading_font' => 'key', 'body_font' => 'key', 'logo_id' => 'id', 'steps' => [ 'list' => 'key' ], 'pages_chosen' => 'bool', 'pages' => [ 'list' => 'key' ],
            'force' => 'bool', 'set_title' => 'bool', 'set_front' => 'bool', 'set_links' => 'bool',
            // Studio Sentry Pro's, by studio type, for the versions that do not declare them
            'sp_styles_shown' => [ 'list' => 'key' ], 'sp_styles' => [ 'map' => [ 'list' => 'id' ], 'keys' => 'key' ], 'sp_pack' => [ 'map' => 'bool', 'keys' => 'key' ],
        ], 'setup' );
        $why = Sentry_Guard::refused( $in, [ 'type' ] );
        if ( $why !== '' ) {
            set_transient( 'sentry_setup_msg_' . get_current_user_id(), [ 'run' => [ 'ok' => false, 'error' => $why ] ], 600 );
            wp_safe_redirect( self::url( [ 'error' => 1 ] ) );
            exit;
        }
        $args = [];
        foreach ( [ 'type', 'studio_name', 'studio_email', 'studio_phone', 'studio_address1', 'studio_address2', 'studio_city', 'studio_state', 'studio_zip', 'season_start', 'season_end', 'palette', 'heading_font', 'body_font' ] as $k ) {
            $args[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
        }
        $args['studio_hours'] = sanitize_textarea_field( $in['studio_hours'] ?? '' );
        $args['logo_id']      = absint( $in['logo_id'] ?? 0 );
        $args['steps']        = array_map( 'sanitize_key', (array) ( $in['steps'] ?? [] ) );
        if ( isset( $in['pages_chosen'] ) ) $args['pages'] = array_map( 'sanitize_key', (array) ( $in['pages'] ?? [] ) );
        $args['force']        = ! empty( $in['force'] );
        foreach ( [ 'set_title', 'set_front', 'set_links' ] as $k ) $args[ $k ] = ! empty( $in[ $k ] );   // 2.5.0: asked in the wizard
        $args = (array) apply_filters( 'sentry_setup_args', $args, $in );   // 2.3.0: add-ons read their own wizard fields
        $r = self::run( $args );
        set_transient( 'sentry_setup_msg_' . get_current_user_id(), [ 'run' => $r ], 600 );
        wp_safe_redirect( self::url( $r['ok'] ? [ 'done' => 1 ] : [ 'error' => 1 ] ) );
        exit;
    }

    /** Titles of the pages that go under Policies in the menu, for a type's preset. */
    public static function policy_menu_titles( $p ) {
        $tpl = class_exists( 'Sentry_Documents' ) ? Sentry_Documents::types() : [];
        $on  = (array) ( $p['documents']['enable'] ?? [] );
        $out = [];
        foreach ( [ 'policies', 'tuition', 'dress_code', 'conduct' ] as $id ) {
            if ( ! in_array( $id, $on, true ) ) continue;
            $out[] = (string) ( $p['documents'][ $id ]['title'] ?? ( $tpl[ $id ]['title'] ?? $id ) );
        }
        return $out;
    }

    /** A small picture for a studio type, or '' (types added by a filter may have none).
     *  2.0.0: simple drawings made for the plugin (GPL), in place of the stock photos. */
    public static function type_photo( $type ) {
        $f = 'modules/setup/img/' . sanitize_file_name( $type ) . '.svg';
        $url = file_exists( SENTRY_PATH . $f ) ? SENTRY_URL . $f : '';
        // 2.4.1: a type added by an add-on (Studio Sentry Pro's Pilates) brings its own picture.
        return (string) apply_filters( 'sentry_setup_type_photo', $url, (string) $type );
    }

    /** Data the wizard's script uses to fill in each type's defaults. */
    private static function js_data() {
        $out = [];
        foreach ( Sentry_Studio_Type::choices() as $k => $label ) {
            $p = Sentry_Studio_Type::preset( $k );
            list( $s, $e ) = self::default_season( $k );
            $out[ $k ] = [
                'start' => $s, 'end' => $e, 'palette' => $p['palette'] ?? 'purple',
                'heading' => $p['fonts']['heading'] ?? 'lexend', 'body' => $p['fonts']['body'] ?? 'inter',
                'hours' => $p['settings']['studio_hours'] ?? '', 'demo' => $p['demo'] ?? [],
                'classes' => count( (array) ( $p['classes'] ?? [] ) ), 'show' => $p['labels']['show_page'],
                'photo' => self::type_photo( $k ),
                'policy_items' => self::policy_menu_titles( $p ),
            ];
        }
        return $out;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $msg  = get_transient( 'sentry_setup_msg_' . get_current_user_id() );
        if ( $msg ) delete_transient( 'sentry_setup_msg_' . get_current_user_id() );
        $done = get_option( self::DONE );
        $types = Sentry_Studio_Type::choices();

        echo '<div class="wrap sentry-setup"><h1>Set up your studio</h1>';
        self::styles();

        if ( isset( $_GET['done'] ) && ! empty( $msg['run']['ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
            self::render_done( $msg['run'] );
            echo '</div>';
            return;
        }
        if ( ! empty( $msg['run']['error'] ) ) echo '<div class="notice notice-error"><p>' . esc_html( $msg['run']['error'] ) . '</p></div>';
        if ( ! empty( $msg['removed'] ) ) {
            $o = $msg['removed'];
            echo '<div class="notice notice-success"><p>' . esc_html( 'Deleted ' . self::sample_text( array_diff_key( $o, [ 'kept' => 1 ] ) ) . '.' )
               . ( $o['kept'] ? ' ' . esc_html( 'Kept because families have signed up: ' . implode( ', ', $o['kept'] ) . '.' ) : '' ) . '</p></div>';
        }

        $cur_type = Sentry_Studio_Type::current() ?: 'dance';
        $addr = Sentry_Settings::address_parts();
        $v = function ( $k, $d = '' ) { return (string) Sentry_Settings::get_or( $k, $d ); };
        list( $ss, $se ) = self::default_season( $cur_type );
        $p = Sentry_Studio_Type::preset( $cur_type );
        $fonts = class_exists( 'Sentry_Brand' ) ? Sentry_Brand::fonts() : [];

        if ( $done ) {
            echo '<div class="notice notice-info inline"><p>Setup was run on ' . esc_html( mysql2date( 'F j, Y', $done['at'] ) ) . ' as <strong>' . esc_html( $types[ $done['type'] ] ?? $done['type'] ) . '</strong>. '
               . 'Running it again fills in only what is missing and keeps everything you have changed, unless you tick <em>Replace</em> at the bottom.</p></div>';
        } else {
            echo '<p class="ss-sub">Answer a few questions and Studio Sentry builds the rest: classes, schedule, registration, pages, menu, documents and the look of your site. Everything stays editable afterwards.</p>';
        }
        do_action( 'sentry_setup_before_form', $msg );   // 2.0.0: add-ons' cards above the form
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="ss-setup">
            <input type="hidden" name="action" value="sentry_setup_run">
            <?php wp_nonce_field( 'sentry_setup_run' ); ?>

            <div class="ss-card">
                <h2><span class="ss-n">1</span>What kind of studio?</h2>
                <div class="ss-types">
                    <?php foreach ( $types as $k => $label ) : $tp = Sentry_Studio_Type::preset( $k ); ?>
                        <label class="ss-type"><input type="radio" name="type" value="<?php echo esc_attr( $k ); ?>" <?php checked( $cur_type, $k ); ?>>
                            <span><?php $ph = self::type_photo( $k ); if ( $ph ) echo '<img class="ss-type-img" src="' . esc_url( $ph ) . '" alt="" loading="lazy">'; ?><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( $tp['description'] ?? '' ); ?></small></span></label>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php do_action( 'sentry_setup_after_type', $cur_type ); // 2.3.0: Studio Sentry Pro's "Your styles" card ?>

            <div class="ss-card">
                <h2><span class="ss-n">2</span>Your studio <a href="#" id="ss-demo" class="ss-demo">Fill in demo details</a></h2>
                <p class="ss-row"><label for="ss-name">Studio name</label><input type="text" id="ss-name" name="studio_name" required value="<?php echo esc_attr( $v( 'studio_name' ) ); ?>" class="regular-text"></p>
                <p class="ss-row"><label for="ss-email">Email</label><input type="email" id="ss-email" name="studio_email" value="<?php echo esc_attr( $v( 'studio_email' ) ); ?>" class="regular-text"><small>Shown on your website, in your documents and in emails to families. Families' messages and registration notices go here; while it is empty they go to this WordPress site's administrator.</small></p>
                <p class="ss-row"><label for="ss-phone">Phone</label><input type="text" id="ss-phone" name="studio_phone" value="<?php echo esc_attr( $v( 'studio_phone' ) ); ?>" class="regular-text"></p>
                <p class="ss-row"><label for="ss-a1">Address</label><input type="text" id="ss-a1" name="studio_address1" value="<?php echo esc_attr( $addr['line1'] ); ?>" class="regular-text" placeholder="Street address" autocomplete="address-line1"></p>
                <p class="ss-row"><label for="ss-a2">Address 2</label><input type="text" id="ss-a2" name="studio_address2" value="<?php echo esc_attr( $addr['line2'] ); ?>" class="regular-text" placeholder="Suite or floor (optional)" autocomplete="address-line2"></p>
                <p class="ss-row ss-csz"><label for="ss-city">City, state, zip</label><input type="text" id="ss-city" name="studio_city" value="<?php echo esc_attr( $addr['city'] ); ?>" placeholder="City" autocomplete="address-level2"><input type="text" name="studio_state" value="<?php echo esc_attr( $addr['state'] ); ?>" placeholder="State" maxlength="20" aria-label="State"><input type="text" name="studio_zip" value="<?php echo esc_attr( $addr['zip'] ); ?>" placeholder="Zip" maxlength="12" aria-label="Zip code"></p>
                <p class="ss-row"><label for="ss-hours">Opening hours</label><textarea id="ss-hours" name="studio_hours" rows="3" class="large-text"><?php echo esc_textarea( $v( 'studio_hours', $p['settings']['studio_hours'] ?? '' ) ); ?></textarea></p>
            </div>

            <div class="ss-card">
                <h2><span class="ss-n">3</span>Your season</h2>
                <p class="ss-sub">Classes run between these dates, and registration opens today and stays open until the season ends. You can change the registration dates any time in Settings.</p>
                <p class="ss-row ss-dates"><label>Season runs</label><input type="date" name="season_start" id="ss-start" value="<?php echo esc_attr( $ss ); ?>" required> to <input type="date" name="season_end" id="ss-end" value="<?php echo esc_attr( $se ); ?>" required></p>
            </div>

            <div class="ss-card">
                <h2><span class="ss-n">4</span>Your look</h2>
                <div class="ss-pals">
                    <?php foreach ( self::PALETTES as $k => $P ) : ?>
                        <label class="ss-pal"><input type="radio" name="palette" value="<?php echo esc_attr( $k ); ?>" <?php checked( $p['palette'] ?? 'purple', $k ); ?>>
                            <span class="ss-dots"><?php foreach ( array_slice( $P, 1 ) as $hex ) echo '<i style="background:' . esc_attr( $hex ) . '"></i>'; ?></span><span><?php echo esc_html( $P[0] ); ?></span></label>
                    <?php endforeach; ?>
                </div>
                <?php if ( class_exists( 'Sentry_Brand' ) ) Sentry_Brand::previews_note(); ?>
                <p class="ss-row ss-fonts"><label>Fonts</label><span class="ss-fontpick">
                    <label>Headings <select name="heading_font" id="ss-hf"><?php foreach ( $fonts as $k => $f ) echo '<option value="' . esc_attr( $k ) . '" style="font-family:' . esc_attr( $f[1] ) . '"' . selected( $p['fonts']['heading'] ?? 'lexend', $k, false ) . '>' . esc_html( Sentry_Brand::label( $k ) ) . '</option>'; ?></select></label>
                    <label>Text <select name="body_font" id="ss-bf"><?php foreach ( $fonts as $k => $f ) echo '<option value="' . esc_attr( $k ) . '" style="font-family:' . esc_attr( $f[1] ) . '"' . selected( $p['fonts']['body'] ?? 'inter', $k, false ) . '>' . esc_html( Sentry_Brand::label( $k ) ) . '</option>'; ?></select></label></span></p>
                <p class="ss-row"><label>Logo</label><span>
                    <input type="hidden" name="logo_id" id="ss-logo-id" value="<?php echo (int) get_theme_mod( 'custom_logo' ); ?>">
                    <span id="ss-logo-prev"><?php $lg = (int) get_theme_mod( 'custom_logo' ); if ( $lg ) echo wp_get_attachment_image( $lg, 'medium', false, [ 'style' => 'max-height:60px;width:auto' ] ); ?></span>
                    <button type="button" class="button" id="ss-logo-btn">Choose logo</button>
                    <small>Optional. PNG, JPG or WebP, up to 2 MB; best about 600 × 200 px (wide) or 400 × 400 px (square), at least 200 px tall. A PNG with a see-through background looks best. Without a logo the studio name is shown.</small></span></p>
                <div class="ss-row"><label>Preview</label>
                    <div class="ss-prev ss-look" id="ss-prev" aria-hidden="true">
                        <div class="ss-site-ann"><b>Registration is open</b> for the new season</div>
                        <div class="ss-site-bar"><span class="ss-site-logo"><img class="ss-look-logo" alt="" hidden><span class="ss-look-name">Your Studio</span></span><ul class="ss-site-nav"><li>Classes</li><li>Schedule</li><li>About</li><li>Contact</li></ul><span class="ss-site-btn">Register Now</span></div>
                        <div class="ss-prev-hero"><div class="ss-prev-txt">
                            <span class="ss-prev-tag">Now enrolling</span>
                            <div class="ss-prev-h">Find your class this season</div>
                            <p class="ss-prev-p">Classes for every age and level, taught by friendly instructors. See the schedule, pick a class and register online in a few minutes.</p>
                            <span class="ss-prev-btn">See classes</span>
                        </div><img class="ss-prev-photo" id="ss-prev-photo" alt=""></div>
                    </div>
                    <small>A sketch of your homepage with your colours, fonts and logo. The picture is only a placeholder: you add your own studio photos after setup. Change them any time under Studio Sentry &rsaquo; Pages &rsaquo; Brand.</small>
                </div>
            </div>

            <div class="ss-card">
                <h2><span class="ss-n">5</span>What to build</h2>
                <?php foreach ( self::STEPS as $k => $label ) : ?>
                    <label class="ss-check"><input type="checkbox" name="steps[]" value="<?php echo esc_attr( $k ); ?>" checked> <?php echo esc_html( $label ); ?><?php if ( $k === 'samples' ) echo ' <small id="ss-sample-note">(' . (int) count( (array) ( $p['classes'] ?? [] ) ) . ' classes; delete them in one click later)</small>'; ?></label>
                    <?php if ( $k === 'pages' ) : ?>
                    <div class="ss-pages" id="ss-pages">
                        <input type="hidden" name="pages_chosen" value="1">
                        <p class="ss-pages-h">Pages to make <small>(untick any you don't want; pages you already have are kept, not copied)</small></p>
                        <?php
                        $page_list = []; $page_titles = [ 'home' => 'Home', 'classes' => 'Classes', 'schedule' => 'Schedule', 'register' => 'Register', 'instructors' => 'Instructors', 'about' => 'About', 'contact' => 'Contact' ];
                        foreach ( self::PAGE_HELP as $pk => $help ) $page_list[ $pk ] = [ $page_titles[ $pk ], $help ];
                        foreach ( self::extra_pages( $p['labels'] ?? [] ) as $pk => $x ) $page_list = self::insert_after( $page_list, $x['after'], [ $pk => [ $x['title'], $x['help'] ] ] );
                        foreach ( $page_list as $pk => $pinfo ) :
                            list( $ptitle, $help ) = $pinfo; ?>
                            <label class="ss-page"><input type="checkbox" name="pages[]" value="<?php echo esc_attr( $pk ); ?>" checked<?php echo $pk === 'register' ? ' disabled' : ''; ?>>
                                <span><strong<?php echo $pk === 'show' ? ' id="ss-show-title"' : ''; ?>><?php echo esc_html( $ptitle ); ?></strong> <small><?php echo esc_html( $help ); ?></small></span></label>
                        <?php endforeach; ?>
                        <div class="ss-menu">
                            <p class="ss-pages-h">The menu at the top of your site</p>
                            <div class="ss-site ss-look" aria-hidden="true">
                                <div class="ss-site-ann"><b>Registration is open</b> for the new season</div>
                                <div class="ss-site-bar">
                                    <span class="ss-site-logo"><img class="ss-look-logo" alt="" hidden><span class="ss-look-name">Your Studio</span></span>
                                    <ul class="ss-site-nav" id="ss-menu-bar"></ul>
                                    <span class="ss-site-btn">Register Now</span>
                                </div>
                                <div class="ss-site-page"></div>
                            </div>
                            <small>How the menu looks on your site, with the Policies list opened as it is when a visitor points at it. Home is your logo, and Register is the Register Now button, so neither needs a menu link. You can rename, reorder or add links any time under Appearance &rsaquo; Menus.</small>
                            <?php if ( ! sentry_is_studio_sentry_theme() ) : ?>
                                <div class="notice notice-warning inline"><p><strong>This header comes with the Studio Sentry theme.</strong> Your site is using <?php echo esc_html( wp_get_theme()->get( 'Name' ) ); ?>, which shows its own menu. Install the free Studio Sentry theme: Appearance &rsaquo; Themes &rsaquo; Add New Theme, search for &ldquo;Studio Sentry&rdquo;, then Install and Activate. You can do this before or after building.</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
                <p class="ss-pages-h">WordPress settings</p>
                <label class="ss-check"><input type="checkbox" name="set_title" value="1" checked> Use the studio name as the site title</label>
                <label class="ss-check"><input type="checkbox" name="set_front" value="1" checked> Show the new Home page as the site's front page <small>(a front page you have already chosen is kept)</small></label>
                <?php if ( (string) get_option( 'permalink_structure' ) === '' ) : ?>
                <label class="ss-check"><input type="checkbox" name="set_links" value="1" checked> Use /page-name/ web addresses in place of ?page_id=12 <small>(the menu and email links need them)</small></label>
                <?php endif; ?>
                <?php if ( $done ) : ?>
                    <label class="ss-check ss-force"><input type="checkbox" name="force" value="1"> <strong>Replace</strong> what an earlier setup made or you changed (season and registration dates, homepage wording, brand, header, footer, menu, waiver, sample classes)</label>
                <?php endif; ?>
            </div>

            <p><button type="submit" class="button button-primary button-hero">Build my site</button></p>
        </form>
        <?php Sentry_Inline::start(); ?>
        (function () {
            var D = <?php echo wp_json_encode( self::js_data() ); ?>, f = document.getElementById('ss-setup');
            function cur() { var r = f.querySelector('input[name=type]:checked'); return r ? D[r.value] : null; }
            f.querySelectorAll('input[name=type]').forEach(function (r) {
                r.addEventListener('change', function () {
                    var d = cur(); if (!d) return;
                    f.season_start.value = d.start; f.season_end.value = d.end;
                    var pal = f.querySelector('input[name=palette][value="' + d.palette + '"]'); if (pal) pal.checked = true;
                    f.heading_font.value = d.heading; f.body_font.value = d.body;
                    f.studio_hours.value = d.hours;
                    var n = document.getElementById('ss-sample-note'); if (n) n.textContent = '(' + d.classes + ' classes; delete them in one click later)';
                });
            });
            var PAL = <?php echo wp_json_encode( self::PALETTES ); ?>, FONTS = <?php echo wp_json_encode( array_map( function ( $x ) { return $x[1]; }, $fonts ) ); ?>;
            function preview() {
                var pk = f.querySelector('input[name=palette]:checked'), P = PAL[pk ? pk.value : 'purple'] || PAL.purple;
                var hf = FONTS[f.heading_font.value] || '', bf = FONTS[f.body_font.value] || '';
                var name = (f.studio_name.value || '').trim() || 'Your Studio';
                var lg = document.querySelector('#ss-logo-prev img'), logo = lg && lg.src ? lg.src : '';
                document.querySelectorAll('.sentry-setup .ss-look').forEach(function (el) {
                    el.style.setProperty('--p', P[1]); el.style.setProperty('--a', P[2]); el.style.setProperty('--s', P[3]); el.style.setProperty('--d', P[4]);
                    el.style.setProperty('--hf', hf); el.style.setProperty('--bf', bf);
                    el.querySelectorAll('.ss-look-name').forEach(function (n) { n.textContent = name; n.hidden = !!logo; });
                    el.querySelectorAll('.ss-look-logo').forEach(function (im) { if (logo) { im.src = logo; im.hidden = false; } else { im.hidden = true; } });
                });
                var d = cur(), ph = document.getElementById('ss-prev-photo');
                if (ph) { if (d && d.photo) { if (ph.getAttribute('src') !== d.photo) ph.src = d.photo; ph.hidden = false; } else { ph.hidden = true; } }
            }
            function pagesMenu() {
                var box = document.getElementById('ss-pages'); if (!box) return;
                var on = f.querySelector('input[name="steps[]"][value=pages]').checked;
                box.hidden = !on;
                var d = cur() || {}, st = document.getElementById('ss-show-title'); if (st && d.show) st.textContent = d.show;
                var has = function (k) { var c = f.querySelector('input[name="pages[]"][value="' + k + '"]'); return c && c.checked; };
                var docs = f.querySelector('input[name="steps[]"][value=docs]').checked;
                var bar = document.getElementById('ss-menu-bar'), items = [];
                [['classes','Classes'],['schedule','Schedule'],['show',d.show || 'Show'],['instructors','Instructors'],['about','About']].forEach(function (x) { if (has(x[0])) items.push([x[1], []]); });
                if (docs && d.policy_items && d.policy_items.length) items.push(['Policies', d.policy_items.slice(1)]);
                if (has('contact')) items.push(['Contact', []]);
                bar.innerHTML = '';
                items.forEach(function (it) {
                    var li = document.createElement('li'); li.textContent = it[0];
                    if (it[1].length) { li.className = 'has-sub'; var ul = document.createElement('ul'); it[1].forEach(function (t) { var s = document.createElement('li'); s.textContent = t; ul.appendChild(s); }); li.appendChild(ul); }
                    bar.appendChild(li);
                });
                if (!items.length) bar.innerHTML = '<li class="none">No menu links (no menu will be made)</li>';
            }
            f.addEventListener('change', preview); f.addEventListener('input', preview);
            f.addEventListener('change', pagesMenu);
            preview(); pagesMenu();
            document.getElementById('ss-demo').addEventListener('click', function (e) {
                e.preventDefault(); var d = cur(); if (!d) return;
                Object.keys(d.demo).forEach(function (k) { if (f[k]) f[k].value = d.demo[k]; });
                preview();
            });
            var frame, btn = document.getElementById('ss-logo-btn');
            btn.addEventListener('click', function () {
                if (!window.wp || !wp.media) return;
                frame = frame || wp.media({ title: 'Choose your logo', library: { type: 'image' }, multiple: false, button: { text: 'Use this logo' } });
                frame.off('select').on('select', function () {
                    var a = frame.state().get('selection').first().toJSON();
                    document.getElementById('ss-logo-id').value = a.id;
                    var u = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url);
                    document.getElementById('ss-logo-prev').innerHTML = '<img src="' + u + '" alt="" style="max-height:60px;width:auto;vertical-align:middle;margin-right:8px">';
                    preview();
                });
                frame.open();
            });
        })();
        <?php Sentry_Inline::script( 'sentry-setup-js1', [] ); ?>
        <?php
        $s = self::samples();
        if ( self::has_samples( $s ) ) {
            echo '<div class="ss-card"><h2>Sample content</h2><p>';
            self::remove_button();
            echo '</p></div>';
        }
        echo '</div>';
    }

    private static function render_done( $r ) {
        echo '<div class="ss-card ss-done"><h2>Your studio site is ready</h2><ul class="ss-list">';
        foreach ( $r['done'] as $m ) echo '<li>&#10003; ' . esc_html( $m ) . '</li>';
        foreach ( $r['skipped'] as $m ) echo '<li class="ss-skip">&#8211; ' . esc_html( $m ) . '</li>';
        echo '</ul><p><a class="button button-primary button-hero" href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">View your site</a></p></div>';

        $todo = [
            'email' => [ '', 'Set up email delivery', 'So registration confirmations reach families\' inboxes and not their spam folders. Do this before you share the site.' ],
            'classes' => [ admin_url( 'admin.php?page=sentry-classes' ), 'Make the classes yours', 'Rename, retime or delete the sample classes, or add your own. The sample content can be deleted in one click.' ],
            'homepage' => [ admin_url( 'admin.php?page=sentry-homepage' ), 'Add photos to the homepage', 'The slideshow and photo tiles show once they have pictures.' ],
            'waiver' => [ admin_url( 'admin.php?page=sentry-settings' ), 'Read the registration waiver', 'Families agree to it when they register. It is starting wording, not legal advice: you are responsible for it.' ],
            'documents' => [ admin_url( 'admin.php?page=sentry-documents' ), 'Check your Studio Documents', 'Tuition, dress code, policies, privacy and terms each have a page and starter wording.' ],
            'instructors' => [ admin_url( 'admin.php?page=sentry-instructors' ), 'Add your instructors', 'Replace the sample instructor with your team.' ],
        ];
        // 2.4.1: other plugins fill in their own steps.
        // key => [ url, title, text ]; a step with no url is left out.
        $todo = (array) apply_filters( 'sentry_setup_next_steps', $todo );
        echo '<div class="ss-card"><h2>Next steps</h2><ol class="ss-todo">';
        foreach ( array_filter( $todo, function ( $x ) { return $x[0] !== ''; } ) as $t ) echo '<li><a href="' . esc_url( $t[0] ) . '"><strong>' . esc_html( $t[1] ) . '</strong></a><br><span>' . esc_html( $t[2] ) . '</span></li>';
        echo '</ol></div>';
    }

    private static function styles() {
        ?>
        
        <?php
    }
}

Sentry_Setup::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once __DIR__ . '/cli.php';
}
