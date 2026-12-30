<?php
/**
 * Studio Sentry › Pages (1.9.0)
 *
 * One menu item for everything that shapes the website's pages, shown as tabs:
 * All Pages | Homepage | Header | Footer, plus any tabs other plugins add (sentry_pages_tabs).
 * Each tab is still its own admin screen (own slug, form and save handler); this class
 * hides their separate menu items, keeps "Pages" highlighted and draws the tab bar above
 * them. Tabs whose screen is not registered (for example Homepage when the theme does not
 * provide it) are left out.
 *
 * Site template: once the header and footer are in place, Studio Sentry sets the site
 * template on its own. A theme that already draws the Studio Sentry header and footer
 * declares add_theme_support( 'sentry-site-chrome' ) and its normal page layout is the site
 * template. Otherwise Studio Sentry offers its own page template (header, title, content,
 * footer) and gives it to every new page.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Pages {

    const SLUG     = 'sentry-pages';
    const TEMPLATE = 'sentry-site-template';        // value stored in _wp_page_template
    const OPTION   = 'sentry_site_template';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'menu' ], 30 );
        add_filter( 'submenu_file', [ __CLASS__, 'submenu_file' ], 10, 2 );
        add_action( 'in_admin_header', [ __CLASS__, 'tab_bar' ], 20 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
        add_action( 'admin_post_sentry_pages_new', [ __CLASS__, 'handle_new' ] );
        add_action( 'admin_post_sentry_pages_use_template', [ __CLASS__, 'handle_use_template' ] );
        add_action( 'admin_post_sentry_pages_set_template', [ __CLASS__, 'handle_set_template' ] );
        add_action( 'admin_init', [ __CLASS__, 'settle_template' ] );
        add_filter( 'theme_page_templates', [ __CLASS__, 'register_template' ] );
        add_filter( 'template_include', [ __CLASS__, 'template_include' ], 100 );
    }

    /* ─── Tabs ──────────────────────────────────────────────────── */

    public static function tabs() {
        $tabs = [
            'pages'    => [ 'label' => 'All Pages',   'slug' => self::SLUG ],
            'homepage' => [ 'label' => 'Homepage',    'slug' => 'sentry-homepage' ],
            'header'   => [ 'label' => 'Header',      'slug' => 'sentry-header-nav-settings' ],
            'footer'   => [ 'label' => 'Footer',      'slug' => 'sentry-footer' ],
        ];
        return apply_filters( 'sentry_pages_tabs', $tabs );
    }

    /** Tabs whose screen exists on this site. */
    public static function live_tabs() {
        global $_registered_pages;
        $out = [];
        foreach ( self::tabs() as $k => $t ) {
            $hook = get_plugin_page_hookname( $t['slug'], 'sentry-scheduler' );
            if ( $t['slug'] === self::SLUG || ! empty( $_registered_pages[ $hook ] ) ) $out[ $k ] = $t;
        }
        return $out;
    }

    public static function url( $slug, $args = [] ) {
        return add_query_arg( array_merge( [ 'page' => $slug ], $args ), admin_url( 'admin.php' ) );
    }

    private static function current_slug() {
        global $plugin_page;
        return isset( $plugin_page ) ? (string) $plugin_page : '';
    }

    private static function on_tab() {
        $cur = self::current_slug();
        foreach ( self::live_tabs() as $k => $t ) {
            if ( $t['slug'] === $cur ) return $k;
        }
        return '';
    }

    public static function menu() {
        add_submenu_page( 'sentry-scheduler', 'Pages', 'Pages', 'manage_options', self::SLUG, [ __CLASS__, 'render' ], 5 );
    }

    /**
     * Runs while the admin menu is drawn (after every screen has been registered and the
     * current one found): take the tab screens out of the menu and highlight "Pages".
     */
    public static function submenu_file( $submenu_file, $parent_file ) {
        global $submenu;
        $slugs = wp_list_pluck( self::live_tabs(), 'slug' );
        if ( ! empty( $submenu['sentry-scheduler'] ) ) {
            foreach ( $submenu['sentry-scheduler'] as $i => $item ) {
                if ( $item[2] !== self::SLUG && in_array( $item[2], $slugs, true ) ) unset( $submenu['sentry-scheduler'][ $i ] );
            }
        }
        return self::on_tab() ? self::SLUG : $submenu_file;
    }

    public static function assets() {
        if ( ! self::on_tab() ) return;
        wp_enqueue_style( 'sentry-pages-admin', SENTRY_URL . 'admin/css/pages.css', [], SENTRY_ASSET_VER );
    }

    public static function tab_bar() {
        $on = self::on_tab();
        if ( ! $on ) return;
        echo '<div class="sentry-pages-bar"><h1 class="sentry-pages-title">Pages</h1><nav class="nav-tab-wrapper sentry-pages-tabs" aria-label="Pages">';
        foreach ( self::live_tabs() as $k => $t ) {
            printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( self::url( $t['slug'] ) ), $k === $on ? ' nav-tab-active' : '',
                $k === $on ? ' aria-current="page"' : '', esc_html( $t['label'] ) );
        }
        echo '</nav></div>';
    }

    /* ─── Site template ─────────────────────────────────────────── */

    public static function theme_has_chrome() {
        return current_theme_supports( 'sentry-site-chrome' );
    }

    public static function header_in_place() {
        return class_exists( 'Sentry_Header_Nav_Settings' ) && get_option( 'sentry_header_nav_settings', null ) !== null;
    }

    public static function footer_in_place() {
        return class_exists( 'Sentry_Footer' ) && Sentry_Footer::in_place() && ! empty( Sentry_Footer::get()['enabled'] );
    }

    /** '' while the header or footer is missing; 'default' (theme layout) or the Studio Sentry template. */
    public static function site_template() {
        if ( ! self::header_in_place() || ! self::footer_in_place() ) return '';
        return self::theme_has_chrome() ? 'default' : self::TEMPLATE;
    }

    /** Record when the site template came into place (shown on All Pages). */
    public static function settle_template() {
        $t   = self::site_template();
        $rec = get_option( self::OPTION, [] );
        if ( ( $rec['template'] ?? '' ) !== $t ) {
            update_option( self::OPTION, [ 'template' => $t, 'since' => $t ? current_time( 'mysql' ) : '' ], false );
        }
    }

    /**
     * Give a page Studio Sentry has just made the site template. 2.5.0: only its own pages; before, every new page on
     * the site got it. Any other page can choose it in the editor, or with the link on All Pages.
     */
    public static function use_site_template( $post_id ) {
        if ( is_wp_error( $post_id ) || ! $post_id || self::site_template() !== self::TEMPLATE ) return;
        $has = (string) get_post_meta( $post_id, '_wp_page_template', true );
        if ( $has === '' || $has === 'default' ) update_post_meta( $post_id, '_wp_page_template', self::TEMPLATE );
    }

    public static function register_template( $templates ) {
        if ( self::site_template() === self::TEMPLATE || ! self::theme_has_chrome() ) {
            $templates[ self::TEMPLATE ] = 'Studio Sentry site template';
        }
        return $templates;
    }

    public static function template_include( $template ) {
        if ( is_page() && get_page_template_slug( get_queried_object_id() ) === self::TEMPLATE ) {
            return SENTRY_PATH . 'templates/site-template.php';
        }
        return $template;
    }

    /* ─── Handlers ──────────────────────────────────────────────── */

    private static function guard( $action ) {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) wp_die( 'You do not have permission to do this.' );
        check_admin_referer( $action );
    }

    public static function handle_new() {
        self::guard( 'sentry_pages_new' );
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by this handler's guard() / admin_guard() call
        if ( $title === '' ) {
            wp_safe_redirect( self::url( self::SLUG, [ 'msg' => 'notitle' ] ) );
            exit;
        }
        $id = wp_insert_post( [ 'post_type' => 'page', 'post_title' => $title, 'post_status' => 'draft', 'post_content' => '' ], true );
        if ( is_wp_error( $id ) ) wp_die( esc_html( $id->get_error_message() ) );
        self::use_site_template( $id );
        wp_safe_redirect( admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) );
        exit;
    }

    public static function handle_use_template() {
        $id = absint( $_GET['id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the page's number is part of the nonce checked on the next line
        self::guard( 'sentry_pages_use_template_' . $id );
        if ( ! current_user_can( 'edit_post', $id ) ) wp_die( 'You do not have permission to do this.' );
        $t  = self::site_template();
        if ( $id && get_post_type( $id ) === 'page' && $t ) {
            update_post_meta( $id, '_wp_page_template', $t );
        }
        wp_safe_redirect( self::url( self::SLUG, [ 'msg' => 'template' ] ) );
        exit;
    }

    /** Layouts a page can use: '' (the theme's default) plus the theme's and Studio Sentry's page templates. */
    public static function layouts( $p ) {
        $out = [ '' => self::theme_has_chrome() ? 'Default (site template)' : 'Theme default' ];
        foreach ( wp_get_theme()->get_page_templates( $p, 'page' ) as $slug => $name ) $out[ $slug ] = $name;
        return $out;
    }

    /** Studio Sentry 1.9.0: choose any page's layout straight from All Pages. */
    public static function handle_set_template() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to do this.' );
        $id = (int) ( Sentry_Guard::posted( [ 'id' => 'id' ] )['id'] ?? 0 ); // the number is part of the nonce checked on the next line
        check_admin_referer( 'sentry_pages_set_template_' . $id );
        $p    = $id ? get_post( $id ) : null;
        $tpl  = sanitize_text_field( wp_unslash( $_POST['template'] ?? '' ) );
        if ( ! $p || $p->post_type !== 'page' || ! current_user_can( 'edit_post', $id ) || ! array_key_exists( $tpl, self::layouts( $p ) ) ) {
            wp_safe_redirect( self::url( self::SLUG, [ 'msg' => 'layout_failed' ] ) );
            exit;
        }
        if ( $tpl === '' ) delete_post_meta( $id, '_wp_page_template' );
        else update_post_meta( $id, '_wp_page_template', $tpl );
        wp_safe_redirect( self::url( self::SLUG, [ 'msg' => 'layout' ] ) );
        exit;
    }

    /* ─── All Pages screen ──────────────────────────────────────── */

    /** Which Studio Sentry screen looks after a page, if any: [label, url]. */
    private static function managed_by( $p ) {
        if ( (int) get_option( 'page_on_front' ) === (int) $p->ID && get_option( 'show_on_front' ) === 'page' ) {
            return [ 'Homepage', self::url( 'sentry-homepage' ) ];
        }
        // Another plugin can name the screen that looks after one of its pages: [label, url].
        $other = apply_filters( 'sentry_pages_managed_by', null, $p );
        if ( is_array( $other ) && count( $other ) === 2 ) return array_values( $other );
        foreach ( [ 'sentry_schedule' => 'Classes', 'sentry_register' => 'Registration form', 'sentry_contact' => 'Contact Messages' ] as $sc => $label ) {
            if ( has_shortcode( $p->post_content, $sc ) ) return [ $label . ' (fills itself in)', '' ];
        }
        if ( get_post_meta( $p->ID, '_elementor_edit_mode', true ) === 'builder' ) return [ 'Elementor (old pages)', '' ];
        return [ '', '' ];
    }

    private static function template_label( $p, $site ) {
        $slug = get_page_template_slug( $p->ID );
        if ( $slug === '' || $slug === 'default' ) {
            return $site === 'default' ? 'Site template' : 'Theme default';
        }
        if ( $slug === self::TEMPLATE ) return 'Site template';
        $names = wp_get_theme()->get_page_templates( $p );
        return $names[ $slug ] ?? $slug;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $site  = self::site_template();
        $rec   = get_option( self::OPTION, [] );
        $hdr   = self::header_in_place();
        $ftr   = self::footer_in_place();
        $pages = get_pages( [ 'post_status' => 'publish,draft,private,pending,future', 'sort_column' => 'post_title' ] );
        $front = (int) get_option( 'page_on_front' );
        $msg   = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        $tick  = function ( $ok ) { return $ok ? '<span class="sentry-pg-ok">&#10003;</span>' : '<span class="sentry-pg-no">&#9675;</span>'; };
        ?>
        <div class="wrap sentry-admin-wrap sentry-pg">
            <h1 class="screen-reader-text">All Pages</h1>
            <?php if ( $msg === 'notitle' ) : ?><div class="sentry-notice error">Please give the new page a title.</div><?php endif; ?>
            <?php if ( $msg === 'template' ) : ?><div class="sentry-notice success">That page now uses the site template.</div><?php endif; ?>
            <?php if ( $msg === 'layout' ) : ?><div class="sentry-notice success">Layout changed.</div><?php endif; ?>
            <?php if ( $msg === 'layout_failed' ) : ?><div class="sentry-notice error">That layout could not be set for that page.</div><?php endif; ?>

            <div class="sentry-pg-top">
                <div class="sentry-pg-card sentry-pg-site">
                    <h2>Site template</h2>
                    <ul>
                        <li><?php echo wp_kses( $tick( $hdr ), Sentry_Kses::allowed() ); ?> Header <?php echo $hdr ? 'is set up' : 'is not set up yet'; ?> &middot; <a href="<?php echo esc_url( self::url( 'sentry-header-nav-settings' ) ); ?>">Header tab</a></li>
                        <li><?php echo wp_kses( $tick( $ftr ), Sentry_Kses::allowed() ); ?> Footer <?php echo $ftr ? 'is set up' : 'is not set up yet'; ?> &middot; <a href="<?php echo esc_url( self::url( 'sentry-footer' ) ); ?>">Footer tab</a></li>
                        <li><?php echo wp_kses( $tick( (bool) $site ), Sentry_Kses::allowed() ); ?>
                            <?php if ( $site === 'default' ) : ?>
                                <strong>In place.</strong> Every page is shown with the header, a title band, the page's own content and the footer.
                            <?php elseif ( $site ) : ?>
                                <strong>In place.</strong> Pages you make in Studio Sentry get its site template (header, title band, content, footer). For any other page, use the link in the list below.
                            <?php else : ?>
                                The site template is set up automatically once the header and footer are both in place.
                            <?php endif; ?>
                            <?php if ( $site && ! empty( $rec['since'] ) ) : ?><span class="sentry-pg-since">Since <?php echo esc_html( mysql2date( 'F j, Y', $rec['since'] ) ); ?>.</span><?php endif; ?>
                        </li>
                    </ul>
                </div>

                <div class="sentry-pg-card sentry-pg-add">
                    <h2>Add a new page</h2>
                    <div class="sentry-pg-choices">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sentry-pg-choice">
                            <input type="hidden" name="action" value="sentry_pages_new">
                            <?php wp_nonce_field( 'sentry_pages_new' ); ?>
                            <span class="dashicons dashicons-media-default" aria-hidden="true"></span>
                            <strong>Blank page</strong>
                            <small>Opens in the page editor as a draft<?php echo $site ? ', already on the site template' : ''; ?>.</small>
                            <input type="text" name="title" placeholder="Page title" required>
                            <button type="submit" class="button button-primary">Create page</button>
                        </form>
                        <?php do_action( 'sentry_pages_new_choices' );   // other plugins' ways to start a page ?>
                    </div>
                </div>
            </div>

            <div class="sentry-pg-card">
                <h2>All pages <span class="sentry-pg-count"><?php echo count( $pages ); ?></span></h2>
                <p class="sentry-pg-filter"><input type="search" id="sentry-pg-search" placeholder="Find a page" aria-label="Find a page"></p>
                <table class="widefat striped sentry-pg-table">
                    <thead><tr><th>Page</th><th>Status</th><th>Edited in</th><th>Layout</th><th>Last changed</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ( $pages as $p ) :
                        list( $by, $by_url ) = self::managed_by( $p );
                        $tpl   = self::template_label( $p, $site );
                        $state = get_post_status_object( $p->post_status );
                        ?>
                        <tr data-title="<?php echo esc_attr( strtolower( $p->post_title ) ); ?>">
                            <td><strong><a href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( $p->post_title !== '' ? $p->post_title : '(no title)' ); ?></a></strong>
                                <?php if ( $p->ID === $front ) echo ' <span class="sentry-pg-tag">Homepage</span>'; ?>
                                <br><code><?php echo esc_html( wp_make_link_relative( get_permalink( $p ) ) ); ?></code></td>
                            <td><?php echo esc_html( $state ? $state->label : $p->post_status ); ?></td>
                            <td><?php echo $by_url ? '<a href="' . esc_url( $by_url ) . '">Studio Sentry › ' . esc_html( $by ) . '</a>' : esc_html( $by !== '' ? $by : 'Page editor' ); ?></td>
                            <?php $lays = self::layouts( $p ); $pick = count( $lays ) > 1 && current_user_can( 'edit_post', $p->ID ); ?>
                            <td><?php if ( ! $pick ) echo esc_html( $tpl ); ?>
                                <?php if ( $site === self::TEMPLATE && $tpl !== 'Site template' && $p->ID !== $front ) : ?>
                                    <br><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sentry_pages_use_template&id=' . $p->ID ), 'sentry_pages_use_template_' . $p->ID ) ); ?>">Use the site template</a>
                                <?php endif; ?>
                                <?php if ( $pick ) : $cur_tpl = (string) get_page_template_slug( $p->ID ); ?>
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sentry-pg-layout">
                                    <input type="hidden" name="action" value="sentry_pages_set_template">
                                    <input type="hidden" name="id" value="<?php echo (int) $p->ID; ?>">
                                    <?php wp_nonce_field( 'sentry_pages_set_template_' . $p->ID ); ?>
                                    <select name="template" aria-label="Layout for <?php echo esc_attr( $p->post_title ); ?>" data-sentry-autosubmit>
                                        <?php foreach ( $lays as $slug => $name ) : ?><option value="<?php echo esc_attr( $slug ); ?>"<?php selected( $cur_tpl === 'default' ? '' : $cur_tpl, $slug ); ?>><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
                                    </select>
                                    <noscript><button type="submit" class="button button-small">Change</button></noscript>
                                </form>
                                <?php endif; ?></td>
                            <td><?php echo esc_html( mysql2date( 'M j, Y', $p->post_modified ) ); ?></td>
                            <td class="sentry-pg-act"><a href="<?php echo esc_url( (string) get_edit_post_link( $p->ID ) ); ?>">Edit</a> &middot; <a href="<?php echo esc_url( get_permalink( $p ) ); ?>" target="_blank" rel="noopener">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php Sentry_Inline::start(); ?>
        (function () {
            var s = document.getElementById('sentry-pg-search');
            if (!s) return;
            s.addEventListener('input', function () {
                var q = s.value.trim().toLowerCase();
                document.querySelectorAll('.sentry-pg-table tbody tr').forEach(function (tr) {
                    tr.style.display = !q || tr.getAttribute('data-title').indexOf(q) !== -1 ? '' : 'none';
                });
            });
        })();
        <?php Sentry_Inline::script( 'sentry-pages-js1', [] ); ?>
        <?php
    }
}
