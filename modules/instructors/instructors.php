<?php
/**
 * Instructors (Studio Sentry 1.18.0): Studio Sentry › Instructors.
 *
 * An optional section the studio switches on or off (all subscription levels). Each instructor has a name, a role,
 * their experience, a photo and contact details (shown on the website only when the studio ticks "Show contact
 * details"). Each class can have one instructor, chosen here or on Edit Class. When the section is on, the class
 * lists and the schedule show "Taught by ..." and [sentry_instructors] shows the instructor cards on any page.
 * When it is off, nothing about instructors shows anywhere and the saved instructors are kept.
 *
 * Data: {prefix}instructors (created by Sentry_Activator::create_tables) and classes.instructor_id.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Instructors {

    const PAGE = 'sentry-instructors';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 24 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'admin_assets' ] );
        foreach ( [ 'toggle', 'save', 'delete', 'page' ] as $a ) add_action( 'admin_post_sentry_instr_' . $a, [ __CLASS__, 'handle_' . $a ] );
        add_shortcode( 'sentry_instructors', [ __CLASS__, 'shortcode' ] );
    }

    /* ─── Data ─────────────────────────────────────────────────── */

    public static function table() {
        global $wpdb;
        return $wpdb->sentry_instructors;
    }

    /** The section is on (Studio Sentry › Instructors) . */
    public static function enabled() {
        return (int) Sentry_Settings::get( 'instructors_enabled', 0 ) === 1;
    }

    /** @return object[] Instructors, in display order. $active_only leaves out the ones switched off. */
    public static function all( $active_only = false ) {
        global $wpdb;
        $t = self::table();
        $rows = $active_only
            ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE is_active = 1 ORDER BY sort_order, name', $t ) )
            : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order, name', $t ) );
        return is_array( $rows ) ? $rows : [];
    }

    public static function get( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id ) );
    }

    /** Active classes taught by each instructor: [ instructor_id => [ title, ... ] ]. */
    public static function classes_by_instructor() {
        global $wpdb;
        $out = [];
        foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title, instructor_id FROM %i WHERE instructor_id IS NOT NULL AND is_active = 1 ORDER BY title", $wpdb->sentry_classes ) ) as $c ) {
            $out[ (int) $c->instructor_id ][] = $c->title;
        }
        return $out;
    }

    /** Photo URL for an instructor (medium size), or '' when there is none. */
    /**
     * The name families see (2.3.0). Filter sentry_instructor_display_name: Studio Sentry Pro adds a title
     * such as "Sensei".
     */
    public static function display_name( $ins ) {
        return (string) apply_filters( 'sentry_instructor_display_name', (string) $ins->name, $ins );
    }

    public static function photo_url( $ins, $size = 'medium' ) {
        $id = (int) ( $ins->photo_id ?? 0 );
        if ( ! $id ) return '';
        $u = wp_get_attachment_image_url( $id, $size );
        return $u ? $u : '';
    }

    private static function initials( $name ) {
        $parts = preg_split( '/\s+/', trim( (string) $name ) );
        $i = '';
        foreach ( array_slice( array_filter( $parts ), 0, 2 ) as $w ) $i .= function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 1 ) : substr( $w, 0, 1 );
        return strtoupper( $i );
    }

    /**
     * Add the instructor to public session rows (the schedule API): instructor_name, and instructor_id.
     * Nothing is added while the section is off, or for an instructor who is switched off.
     */
    public static function decorate_sessions( $rows ) {
        if ( ! self::enabled() || ! $rows ) return $rows;
        global $wpdb;
        $names = [];
        foreach ( self::all( true ) as $i ) $names[ (int) $i->id ] = self::display_name( $i );
        $by_class = [];
        foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, instructor_id FROM %i WHERE instructor_id IS NOT NULL", $wpdb->sentry_classes ) ) as $c ) $by_class[ (int) $c->id ] = (int) $c->instructor_id;
        foreach ( $rows as $r ) {
            $iid = $by_class[ (int) ( $r->class_id ?? 0 ) ] ?? 0;
            if ( $iid && isset( $names[ $iid ] ) ) { $r->instructor_id = $iid; $r->instructor_name = $names[ $iid ]; }
        }
        return $rows;
    }

    /* ─── Website: [sentry_instructors] ────────────────────────── */

    /**
     * [sentry_instructors columns="3" class="Ballet Basics" contact="1"]
     * columns: cards per row on a computer (1 to 4). class: only the instructor of that class. contact="0" hides
     * contact details even for instructors whose "Show contact details" is ticked.
     */
    public static function shortcode( $atts ) {
        $a = shortcode_atts( [ 'columns' => 3, 'class' => '', 'contact' => 1 ], $atts, 'sentry_instructors' );
        if ( ! self::enabled() ) {
            return current_user_can( 'manage_options' ) ? '<p class="sentry-instr-off">The Instructors section is switched off, so this page shows nothing to families. Switch it on in Studio Sentry › Instructors.</p>' : '';
        }
        $list   = self::all( true );
        $taught = self::classes_by_instructor();
        if ( trim( $a['class'] ) !== '' ) {
            $want = strtolower( trim( $a['class'] ) );
            $list = array_values( array_filter( $list, function ( $i ) use ( $taught, $want ) {
                foreach ( $taught[ (int) $i->id ] ?? [] as $t ) if ( strtolower( $t ) === $want ) return true;
                return false;
            } ) );
        }
        if ( ! $list ) return '';
        wp_enqueue_style( 'sentry-instructors', SENTRY_URL . 'modules/instructors/assets/instructors.css', [], SENTRY_ASSET_VER );
        $cols = max( 1, min( 4, (int) $a['columns'] ) );
        $h = '<div class="sentry-instr-grid" style="--sentry-instr-cols:' . $cols . '">';
        foreach ( $list as $i ) {
            $photo = self::photo_url( $i );
            $h .= '<article class="sentry-instr-card">';
            $h .= $photo
                ? '<img class="sentry-instr-photo" src="' . esc_url( $photo ) . '" alt="' . esc_attr( $i->name ) . '" loading="lazy">'
                : '<div class="sentry-instr-photo is-initials" aria-hidden="true">' . esc_html( self::initials( $i->name ) ) . '</div>';
            $h .= '<div class="sentry-instr-body"><h3 class="sentry-instr-name">' . esc_html( self::display_name( $i ) ) . '</h3>';
            if ( $i->role !== '' && $i->role !== null ) $h .= '<div class="sentry-instr-role">' . esc_html( $i->role ) . '</div>';
            $h .= wp_kses_post( (string) apply_filters( 'sentry_instructor_card_extra', '', $i ) );   // 2.3.0: add-ons add credentials and styles taught
            if ( ! empty( $taught[ (int) $i->id ] ) ) $h .= '<div class="sentry-instr-classes"><span>Teaches</span> ' . esc_html( implode( ', ', $taught[ (int) $i->id ] ) ) . '</div>';
            if ( trim( (string) $i->experience ) !== '' ) $h .= '<div class="sentry-instr-exp">' . wpautop( esc_html( $i->experience ) ) . '</div>';
            if ( (int) $a['contact'] && (int) $i->show_contact && ( $i->email || $i->phone ) ) {
                $h .= '<div class="sentry-instr-contact">';
                if ( $i->email ) $h .= '<a href="mailto:' . esc_attr( antispambot( $i->email ) ) . '">' . esc_html( antispambot( $i->email ) ) . '</a>';
                if ( $i->phone ) $h .= '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $i->phone ) ) . '">' . esc_html( $i->phone ) . '</a>';
                $h .= '</div>';
            }
            $h .= '</div></article>';
        }
        return $h . '</div>';
    }

    /* ─── Admin ────────────────────────────────────────────────── */

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Instructors', 'Instructors', 'manage_options', self::PAGE, [ __CLASS__, 'render' ] );
    }

    public static function admin_assets( $hook ) {
        if ( strpos( (string) $hook, self::PAGE ) === false ) return;
        wp_enqueue_media();
        wp_enqueue_script( 'sentry-instructors-admin', SENTRY_URL . 'modules/instructors/assets/instructors-admin.js', [ 'jquery' ], SENTRY_ASSET_VER, true );
    }

    private static function url( $args = [] ) {
        return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
    }

    private static function back( $args = [] ) {
        wp_safe_redirect( self::url( $args ) );
        exit;
    }

    private static function guard( $nonce ) {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
        check_admin_referer( $nonce );
    }

    public static function handle_toggle() {
        self::guard( 'sentry_instr_toggle' );
        $in = Sentry_Guard::posted( [ 'on' => [ 'one_of' => [ '0', '1' ] ] ] ); // nonce checked by guard() above
        if ( Sentry_Guard::refused( $in, [ 'on' ] ) !== '' ) self::back( [ 'msg' => 'damaged' ] );
        $on = (int) $in['on'];
        Sentry_Settings::set( 'instructors_enabled', $on );
        self::back( [ 'msg' => $on ? 'on' : 'off' ] );
    }

    public static function handle_save() {
        self::guard( 'sentry_instr_save' );
        global $wpdb;
        $p = Sentry_Guard::posted( [ // nonce checked by guard() above
            'id' => 'id', 'name' => 'text', 'email' => 'email', 'role' => 'text', 'experience' => 'textarea', 'photo_id' => 'id', 'phone' => 'text', 'show_contact' => 'bool', 'is_active' => 'bool', 'sort_order' => 'int', 'classes' => [ 'list' => 'id' ],
            'sp_title' => 'text', 'sp_credentials' => 'text', 'sp_cpr' => 'bool', 'sp_cpr_until' => 'date', 'sp_styles' => [ 'list' => 'id' ],   // Studio Sentry Pro's, for the versions that do not declare them
        ], 'instructor' );
        $id = (int) ( $p['id'] ?? 0 );
        if ( Sentry_Guard::refused( $p, [ 'id', 'name', 'email', 'role', 'experience', 'phone' ] ) !== ''
            || ( $id && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', self::table(), $id ) ) ) ) self::back( [ 'msg' => 'damaged' ] );
        $name = sanitize_text_field( $p['name'] ?? '' );
        if ( $name === '' ) self::back( [ 'edit' => $id ?: 'new', 'msg' => 'noname' ] );
        $email = sanitize_email( $p['email'] ?? '' );
        if ( trim( $p['email'] ?? '' ) !== '' && ! is_email( $p['email'] ) ) self::back( [ 'edit' => $id ?: 'new', 'msg' => 'bademail' ] );   // 2.5.2: does not replace a saved one
        $row = [
            'name'         => $name,
            'role'         => sanitize_text_field( $p['role'] ?? '' ),
            'experience'   => sanitize_textarea_field( $p['experience'] ?? '' ),
            'photo_id'     => max( 0, (int) ( $p['photo_id'] ?? 0 ) ) ?: null,
            'email'        => is_email( $email ) ? $email : '',
            'phone'        => sanitize_text_field( $p['phone'] ?? '' ),
            'show_contact' => ! empty( $p['show_contact'] ) ? 1 : 0,
            'is_active'    => ! empty( $p['is_active'] ) ? 1 : 0,
            'sort_order'   => (int) ( $p['sort_order'] ?? 0 ),
        ];
        if ( $id ) $wpdb->update( self::table(), $row, [ 'id' => $id ] );
        else { $wpdb->insert( self::table(), $row ); $id = (int) $wpdb->insert_id; }
        if ( ! $id ) self::back( [ 'msg' => 'error' ] );
        do_action( 'sentry_instructor_saved', $id, $p );   // 2.3.0: add-ons save their own fields (instructors.extra)

        // Classes this instructor teaches: ticked classes move to them, unticked ones they had are left without
        $want = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $p['classes'] ?? [] ) ) ) ) );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET instructor_id = NULL WHERE instructor_id = %d", $wpdb->sentry_classes, $id ) );
        if ( $want ) $wpdb->query( $wpdb->prepare( "UPDATE %i SET instructor_id = %d WHERE id IN (" . implode( ',', array_fill( 0, count( $want ), '%d' ) ) . ')', array_merge( [ $wpdb->sentry_classes, $id ], $want ) ) );
        self::back( [ 'msg' => 'saved' ] );
    }

    public static function handle_delete() {
        $id = (int) ( Sentry_Guard::posted( [ 'id' => 'id' ] )['id'] ?? 0 ); // the number is part of the nonce checked on the next line
        self::guard( 'sentry_instr_delete_' . $id );
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET instructor_id = NULL WHERE instructor_id = %d", $wpdb->sentry_classes, $id ) );
        $wpdb->delete( self::table(), [ 'id' => $id ] );
        self::back( [ 'msg' => 'deleted' ] );
    }

    /** Make an "Our Instructors" page with the shortcode (published, like the other Studio Sentry pages). */
    public static function handle_page() {
        self::guard( 'sentry_instr_page' );
        $pid = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Our Instructors',
            'post_content' => "<!-- wp:shortcode -->\n[sentry_instructors]\n<!-- /wp:shortcode -->" ] );
        Sentry_Pages::use_site_template( $pid );
        self::back( [ 'msg' => is_wp_error( $pid ) || ! $pid ? 'error' : 'page' ] );
    }

    /** A published page that shows [sentry_instructors], or null. */
    public static function page() {
        global $wpdb;
        $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1", $wpdb->posts, '%' . $wpdb->esc_like( '[sentry_instructors' ) . '%' ) );
        return $id ? get_post( $id ) : null;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb;
        $on   = self::enabled();
        $msg  = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        $edit = sanitize_key( wp_unslash( $_GET['edit'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        $notes = [
            'on' => [ 'success', 'Instructors is on. Add your instructors below; the class lists show who teaches each class.' ],
            'off' => [ 'success', 'Instructors is off. Nothing about instructors shows on the website; your instructors are kept.' ],
            'saved' => [ 'success', 'Instructor saved.' ], 'deleted' => [ 'success', 'Instructor deleted. Their classes now have no instructor.' ],
            'noname' => [ 'error', 'Type the instructor\'s name.' ], 'bademail' => [ 'error', 'Nothing was saved, because the email address is not a valid one.' ],
            'page' => [ 'success', 'The Our Instructors page was made. Add it to your menu in Studio Sentry › Pages, or Appearance › Menus.' ],
            'error' => [ 'error', 'That did not save. Please try again.' ],
            'damaged' => [ 'error', 'Nothing was saved, because part of the form could not be read. Please open the instructor again and retry.' ],
        ];
        echo '<div class="wrap sentry-admin-wrap"><h1>Instructors</h1>';
        if ( isset( $notes[ $msg ] ) ) echo '<div class="sentry-notice ' . esc_attr( $notes[ $msg ][0] ) . '">' . esc_html( $notes[ $msg ][1] ) . '</div>';

        // Switch
        echo '<div class="sentry-settings-form"><h2>Instructors section</h2>';
        echo '<p style="font-size:13px;color:#555;line-height:1.6;margin:-6px 0 12px;">Optional. Add the people who teach your classes, with their experience, a photo and contact details, and choose who teaches each class. '
            . 'While it is on, the class lists and schedule on your website show <strong>Taught by</strong> and the instructor\'s name, and <code>[sentry_instructors]</code> shows your instructors on any page. Switch it off and nothing about instructors shows; what you entered is kept.</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'sentry_instr_toggle' );
        echo '<input type="hidden" name="action" value="sentry_instr_toggle"><input type="hidden" name="on" value="' . ( $on ? 0 : 1 ) . '">'
            . '<p><strong>Status:</strong> ' . ( $on ? '<span class="sentry-badge confirmed">ON</span>' : '<span class="sentry-badge cancelled">OFF</span>' )
            . ' &nbsp; <button type="submit" class="sentry-btn ' . ( $on ? 'sentry-btn-outline' : 'sentry-btn-primary' ) . ' sentry-btn-sm">' . ( $on ? 'Switch off' : 'Switch on' ) . '</button></p></form></div>';
        if ( ! $on ) { echo '</div>'; return; }

        $classes = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, is_active, instructor_id FROM %i ORDER BY is_active DESC, title", $wpdb->sentry_classes ) );
        $people  = self::all();
        $names   = [];
        foreach ( $people as $i ) $names[ (int) $i->id ] = $i->name;

        if ( $edit !== '' ) {
            $ins = $edit === 'new' ? null : self::get( (int) $edit );
            self::form( $ins, $classes, $names );
            echo '</div>';
            return;
        }

        $taught = [];
        foreach ( $classes as $c ) if ( $c->instructor_id && $c->is_active ) $taught[ (int) $c->instructor_id ][] = $c->title;
        echo '<div class="sentry-table-wrap"><div class="sentry-table-header"><h2>Instructors (' . count( $people ) . ')</h2><a href="' . esc_url( self::url( [ 'edit' => 'new' ] ) ) . '" class="sentry-btn sentry-btn-primary sentry-btn-sm">+ Add Instructor</a></div>';
        if ( ! $people ) {
            echo '<div class="sentry-empty-state"><p>No instructors yet. Click <strong>+ Add Instructor</strong>.</p></div>';
        } else {
            echo '<table class="sentry-table"><thead><tr><th style="width:56px;"></th><th>Name</th><th>Role</th><th>Teaches</th><th>Contact on website</th><th>Status</th><th></th></tr></thead><tbody>';
            foreach ( $people as $i ) {
                $ph = self::photo_url( $i, 'thumbnail' );
                echo '<tr><td>' . ( $ph ? '<img src="' . esc_url( $ph ) . '" alt="" style="width:40px;height:40px;border-radius:50%;object-fit:cover;">' : '<span style="display:inline-flex;width:40px;height:40px;border-radius:50%;background:#EEE;align-items:center;justify-content:center;font-weight:700;color:#666;">' . esc_html( self::initials( $i->name ) ) . '</span>' ) . '</td>'
                    . '<td><strong>' . esc_html( $i->name ) . '</strong></td><td>' . esc_html( $i->role ?: '—' ) . '</td>'
                    . '<td>' . esc_html( ! empty( $taught[ (int) $i->id ] ) ? implode( ', ', $taught[ (int) $i->id ] ) : '—' ) . '</td>'
                    . '<td>' . ( (int) $i->show_contact && ( $i->email || $i->phone ) ? 'Shown' : 'Hidden' ) . '</td>'
                    . '<td>' . ( (int) $i->is_active ? '<span class="sentry-badge confirmed">ACTIVE</span>' : '<span class="sentry-badge cancelled">HIDDEN</span>' ) . '</td>'
                    . '<td style="white-space:nowrap;"><a class="sentry-btn sentry-btn-outline sentry-btn-sm" href="' . esc_url( self::url( [ 'edit' => (int) $i->id ] ) ) . '">Edit</a> '
                    . '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline;" data-sentry-confirm="' . esc_attr( 'Delete ' . $i->name . '? Their classes will have no instructor.' ) . '">';
                wp_nonce_field( 'sentry_instr_delete_' . (int) $i->id );
                echo '<input type="hidden" name="action" value="sentry_instr_delete"><input type="hidden" name="id" value="' . (int) $i->id . '">'
                    . '<button type="submit" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="color:#C62828;border-color:#C62828;">Delete</button></form></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';

        // The page
        $pg = self::page();
        echo '<div class="sentry-settings-form" style="margin-top:20px;"><h2>On your website</h2>';
        if ( $pg ) {
            echo '<p>Your instructors show on <a href="' . esc_url( get_permalink( $pg ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $pg ) ) . '</a>. The class lists and schedule show who teaches each class.</p>';
        } else {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'sentry_instr_page' );
            echo '<input type="hidden" name="action" value="sentry_instr_page"><p>No page shows your instructors yet. '
                . '<button type="submit" class="sentry-btn sentry-btn-primary sentry-btn-sm">Make an Our Instructors page</button></p></form>';
        }
        echo '<p style="font-size:13px;color:#555;">Or put <code>[sentry_instructors]</code> in a Shortcode block on any page. Options: <code>columns="2"</code> (1 to 4 cards per row), <code>class="Ballet Basics"</code> (only that class\'s instructor), <code>contact="0"</code> (no contact details).</p></div>';
        echo '</div>';
    }

    private static function form( $ins, $classes, $names ) {
        $v = function ( $k, $d = '' ) use ( $ins ) { return $ins && isset( $ins->$k ) && $ins->$k !== null ? $ins->$k : $d; };
        $photo = $ins ? self::photo_url( $ins, 'thumbnail' ) : '';
        echo '<p><a href="' . esc_url( self::url() ) . '" class="sentry-btn sentry-btn-outline sentry-btn-sm">← Back to Instructors</a></p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'sentry_instr_save' );
        echo '<input type="hidden" name="action" value="sentry_instr_save"><input type="hidden" name="id" value="' . (int) $v( 'id', 0 ) . '">';
        echo '<div class="sentry-settings-form"><h2>' . ( $ins ? 'Edit Instructor: ' . esc_html( $ins->name ) : 'New Instructor' ) . '</h2>';
        echo '<div class="sentry-form-row"><label>Name</label><input type="text" name="name" value="' . esc_attr( $v( 'name' ) ) . '" required style="width:360px;"></div>';
        echo '<div class="sentry-form-row"><label>Role</label><span><input type="text" name="role" value="' . esc_attr( $v( 'role' ) ) . '" placeholder="Ballet Director" style="width:360px;"> <small style="color:#888;">optional, shown under the name</small></span></div>';
        echo '<div class="sentry-form-row"><label>Experience</label><span><textarea name="experience" rows="6" style="width:520px;max-width:100%;" placeholder="Training, years teaching, performances, certifications...">' . esc_textarea( $v( 'experience' ) ) . '</textarea><br><small style="color:#888;">A blank line starts a new paragraph.</small></span></div>';
        echo '<div class="sentry-form-row"><label>Photo</label><span><input type="hidden" name="photo_id" id="sentry-instr-photo-id" value="' . (int) $v( 'photo_id', 0 ) . '">'
            . '<img id="sentry-instr-photo" src="' . esc_url( $photo ) . '" alt="" style="width:96px;height:96px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:12px;' . ( $photo ? '' : 'display:none;' ) . '">'
            . '<button type="button" class="sentry-btn sentry-btn-outline sentry-btn-sm" id="sentry-instr-photo-pick">' . ( $photo ? 'Change photo' : 'Choose photo' ) . '</button> '
            . '<button type="button" class="sentry-btn sentry-btn-outline sentry-btn-sm" id="sentry-instr-photo-clear"' . ( $photo ? '' : ' style="display:none;"' ) . '>Remove</button>'
            . '<br><small style="color:#888;">A square photo works best, at least 600 × 600 pixels. It is shown in a circle. Without a photo the website shows the instructor\'s initials.</small></span></div>';
        echo '<div class="sentry-form-row"><label>Email</label><input type="email" name="email" value="' . esc_attr( $v( 'email' ) ) . '" style="width:360px;"></div>';
        echo '<div class="sentry-form-row"><label>Phone</label><input type="text" name="phone" value="' . esc_attr( $v( 'phone' ) ) . '" style="width:200px;"></div>';
        echo '<div class="sentry-form-row"><label>Contact details</label><label><input type="checkbox" name="show_contact" value="1" ' . checked( (int) $v( 'show_contact', 0 ), 1, false ) . '> Show the email and phone on the website <small style="color:#888;">(off: only you see them here)</small></label></div>';
        echo '<div class="sentry-form-row"><label>Active</label><label><input type="checkbox" name="is_active" value="1" ' . checked( (int) $v( 'is_active', 1 ), 1, false ) . '> Yes — shown on the website</label></div>';
        do_action( 'sentry_instructor_form_rows', $ins );   // 2.3.0: add-ons add fields here
        echo '<div class="sentry-form-row"><label>Order</label><span><input type="number" name="sort_order" value="' . (int) $v( 'sort_order', 0 ) . '" style="width:80px;"> <small style="color:#888;">lower numbers are listed first; equal numbers go by name</small></span></div>';
        echo '<div class="sentry-form-row"><label>Teaches</label><div style="columns:2 240px;max-width:640px;">';
        $mine = (int) $v( 'id', 0 );
        foreach ( $classes as $c ) {
            $other = $c->instructor_id && (int) $c->instructor_id !== $mine ? ( $names[ (int) $c->instructor_id ] ?? '' ) : '';
            echo '<label style="display:block;margin:0 0 6px;break-inside:avoid;"><input type="checkbox" name="classes[]" value="' . (int) $c->id . '" ' . checked( $mine && (int) $c->instructor_id === $mine, true, false ) . '> '
                . esc_html( $c->title ) . ( $c->is_active ? '' : ' <small style="color:#999;">(inactive)</small>' ) . ( $other ? ' <small style="color:#A15C00;">now ' . esc_html( $other ) . '</small>' : '' ) . '</label>';
        }
        echo '</div></div><p style="font-size:12px;color:#666;margin:4px 0 0;">A class has one instructor. Ticking a class taught by someone else moves it to this instructor.</p></div>';
        echo '<p><button type="submit" class="sentry-btn sentry-btn-primary" style="padding:10px 32px;font-size:14px;">Save Instructor</button> <a href="' . esc_url( self::url() ) . '" class="sentry-btn sentry-btn-outline" style="padding:10px 24px;font-size:14px;">Cancel</a></p></form>';
    }
}
Sentry_Instructors::init();
