<?php
/**
 * Shortcode reference (Studio Sentry 1.13.0, from Center Stage 1.10.8 / 1.10.9): every Studio Sentry shortcode and every option it takes, in one place.
 * Shown on the Dashboard (all of them) and on Classes and Events (their own). Keep it in step with the code: each option listed here is read
 * by the shortcode it belongs to.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$sentry_sc = [
    'Classes and schedule' => [
        [
            'tag'   => 'sentry_classes',
            'what'  => 'Every active class with style buttons and a Student\'s Age box. Spots and the Register button follow the registration dates in Settings.',
            'where' => 'Classes page; the Homepage section "Spots Available" uses it too',
            'opts'  => [
                [ 'layout', 'cards | list', 'cards', '<b>cards</b>: a grid of class cards with a Class Details button. <b>list</b>: one class under another with the full description.' ],
                [ 'sort', 'name | availability | age | type', 'name for list, type for cards', 'The order the classes start in: <b>name</b> A to Z, <b>availability</b> classes with openings first (most spots first), then full classes (a wait list add-on can bring the ones taking names forward), <b>age</b> youngest first, <b>type</b> grouped by type of class (<b>style</b> also works). Visitors can change it with the Sort by menu.' ],
                [ 'show_sort', '0 | 1', '1 for list, 0 for cards', 'Shows or hides the Sort by menu (Name, Availability, Age group, Type). Availability is offered only while registration is open.' ],
                [ 'category', 'a style, e.g. Ballet', 'all styles', 'Starts on one style. Visitors can still click All or another style.' ],
                [ 'age', 'a number, e.g. 7', 'blank', 'Starts with that age in the Student\'s Age box. Visitors can change it.' ],
                [ 'limit', 'a number, e.g. 6', '0 (all)', 'Shows only the first classes, with a View All Classes button for the rest.' ],
                [ 'open_only', '1', '0', 'During registration, leaves out classes where every session is full.' ],
                [ 'show_count', '0', '1', 'Leaves out the numbers: no "(12)" on the style buttons and no "Showing 35 classes" line.' ],
                [ 'filters', '0', '1', 'Leaves out the style buttons, Student\'s Age box and Sort by menu. For a short preview, such as the Homepage section, where the buttons would count classes that are not shown.' ],
                [ 'columns', 'a number, e.g. 2', '3', 'Cards per row on a computer (cards layout only). Phones show one or two.' ],
                [ 'more_url', 'a web address, e.g. /classes/', '(none)', 'With a limit: View All Classes opens this page instead of showing the rest in place. The Homepage section uses your classes page.' ],
            ],
            'eg'    => [ '[sentry_classes layout="list"]', '[sentry_classes layout="list" show_count="0"]', '[sentry_classes limit="3" open_only="1" filters="0"]', '[sentry_classes category="Ballet" sort="age"]', '[sentry_classes layout="list" sort="availability"]' ],
        ],
        [
            'tag'   => 'sentry_schedule',
            'what'  => 'The weekly class schedule with day tabs, or a month calendar, with a style filter. Visitors can switch between Week and Month.',
            'where' => 'Schedule page',
            'opts'  => [
                [ 'view', 'week | month', 'week', 'Which view the schedule opens on.' ],
                [ 'category', 'a style, e.g. Tap', 'all styles', 'Starts on one style. Visitors can still pick All.' ],
            ],
            'eg'    => [ '[sentry_schedule]', '[sentry_schedule view="month"]', '[sentry_schedule category="Hip Hop"]' ],
        ],
        [
            'tag'   => 'sentry_todays_classes',
            'what'  => 'The classes that meet today, with a link to the full schedule.',
            'where' => 'Homepage or sidebar',
            'opts'  => [
                [ 'schedule_url', 'a page address', '/schedule/', 'Where the "full schedule" link goes.' ],
            ],
            'eg'    => [ '[sentry_todays_classes]' ],
        ],
    ],
    'Registration' => [
        [
            'tag'   => 'sentry_register',
            'what'  => 'The registration form. It shows Registration or "Registration closed" on its own, following the dates in Settings.',
            'where' => 'Registration page',
            'opts'  => [],
            'eg'    => [ '[sentry_register]' ],
        ],
    ],
    'Other parts of the site' => [
        [
            'tag'   => 'sentry_social',
            'what'  => 'The social media icons. Links come from Settings › Studio Information › Social media pages (only the ones filled in show); the look comes from "How the icons look" on the same screen. Options here change one spot only.',
            'where' => 'Any page, sidebar or footer',
            'opts'  => [
                [ 'on', 'light | dark', 'light', 'Which color set to use: <b>dark</b> for icons on a dark section or photo (Settings › "On dark backgrounds").' ],
                [ 'size', '24 | 28 | 32 | 40 | 48 | 56', 'the saved size (32)', 'Width and height of each icon in pixels.' ],
                [ 'shape', 'circle | rounded | square | none', 'the saved shape', 'Shape of the background and outline. <b>none</b> shows just the logos, a little bigger.' ],
                [ 'colors', 'custom | brand', 'the saved choice', '<b>brand</b> uses each site\'s own color (Facebook blue, YouTube red...) with white logos.' ],
                [ 'color', 'a color, e.g. #333333', 'the saved logo color', 'Color of the logos (in the light or dark set, following <b>on</b>).' ],
                [ 'bg', 'a color, or none', 'the saved background', 'Fills each icon\'s background with this color. <b>none</b> leaves it see-through.' ],
                [ 'bcolor', 'a color, or none', 'the saved outline', 'Outline color. <b>none</b> takes the outline away.' ],
                [ 'hover', 'a color', 'the saved mouseover color', 'Logo, background and outline color when the mouse is over an icon.' ],
                [ 'effect', 'colors | none', 'the saved effect', '<b>none</b> keeps the colors the same on mouseover.' ],
                [ 'move', 'none | lift | grow', 'the saved movement', 'Whether an icon lifts up or grows a little on mouseover.' ],
                [ 'align', 'left | center | right', 'center', 'Where the row of icons sits.' ],
                [ 'only', 'e.g. facebook,instagram', 'all filled in', 'Shows only these (facebook, instagram, youtube, tiktok, x).' ],
            ],
            'eg'    => [ '[sentry_social]', '[sentry_social size="48" align="left"]', '[sentry_social colors="brand" shape="rounded"]', '[sentry_social only="facebook,instagram"]', '[sentry_social shape="none" color="#7C3AED"]', '[sentry_social on="dark" move="lift"]' ],
        ],
        [
            'tag'   => 'sentry_homepage',
            'what'  => 'The whole homepage: slideshow, sections and buttons, as set in Studio Sentry › Pages › Homepage. That screen can put it on the homepage for you.',
            'where' => 'Homepage (one page only)',
            'opts'  => [],
            'eg'    => [ '[sentry_homepage]' ],
        ],
        [
            'tag'   => 'sentry_contact',
            'what'  => 'The contact form. Messages arrive in Studio Sentry › Contact Messages and by email.',
            'where' => 'Contact page',
            'opts'  => [
                [ 'success_message', 'your words', '"Thank you! Your message has been sent..."', 'What visitors see after sending.' ],
            ],
            'eg'    => [ '[sentry_contact]', '[sentry_contact success_message="Thanks! We will call you back within a day."]' ],
        ],
        [
            'tag'   => 'sentry_document',
            'what'  => 'One of your Studio Documents: Tuition and Fees (as a price table), Dress Code, Studio Policies, Code of Conduct, a release form (with Print and the online form if you switched them on), Terms of Use, Privacy Policy or Cookie Policy. Each document gets its own page when you switch it on; use this to show one somewhere else too. Edited in Studio Sentry › Studio Documents.',
            'where' => 'Any page',
            'opts'  => [
                [ 'id', 'the document\'s id, e.g. tuition, dress_code, policies, conduct, photo_release, terms, privacy, cookie', '(required)', 'Which document. Each document\'s screen shows its id.' ],
                [ 'title', '1', '0', 'Also shows the document\'s title as a heading (its own page already has the title).' ],
            ],
            'eg'    => [ '[sentry_document id="tuition"]', '[sentry_document id="dress_code" title="1"]' ],
        ],
        [
            'tag'   => 'sentry_instructors',
            'what'  => 'Your instructors as cards: photo, name, role, experience and the classes they teach. Edited in Studio Sentry › Instructors, where Make an Our Instructors page can place it for you. Shows nothing to families while the Instructors section is switched off.',
            'where' => 'Our Instructors page, or any page',
            'opts'  => [
                [ 'columns', '1 to 4', '3', 'How many cards in a row on a computer.' ],
                [ 'class', 'a class name', '(all)', 'Only the instructor who teaches that class.' ],
                [ 'contact', '0 or 1', '1', '0 hides email and phone even for instructors set to show them.' ],
            ],
            'eg'    => [ '[sentry_instructors]', '[sentry_instructors columns="2" contact="0"]' ],
        ],
        [
            'tag'   => 'sentry_header',
            'what'  => 'The site header: announcement bar, logo, menu and buttons. Edited in Studio Sentry › Pages › Header. The Studio Sentry theme shows it on every page once the header is set up.',
            'where' => 'Placed by the theme',
            'opts'  => [],
            'eg'    => [ '[sentry_header]' ],
        ],
        [
            'tag'   => 'sentry_footer',
            'what'  => 'The site footer. Edited in Studio Sentry › Pages › Footer. The Studio Sentry theme shows it on every page once the footer is set up.',
            'where' => 'Placed by the theme',
            'opts'  => [],
            'eg'    => [ '[sentry_footer]' ],
        ],
    ],
];
// 2.4.1: other plugins describe their own shortcodes here (Studio Sentry Pro: wait list, events, recital);
// group name => list of [ tag, what, where, opts, eg ]. Only shortcodes that exist on this site are shown.
$sentry_sc = (array) apply_filters( 'sentry_shortcode_reference', $sentry_sc );
foreach ( $sentry_sc as $g => $items ) {
    $sentry_sc[ $g ] = array_values( array_filter( $items, function ( $sc ) { return shortcode_exists( $sc['tag'] ); } ) );
    if ( ! $sentry_sc[ $g ] ) unset( $sentry_sc[ $g ] );
}
// 1.10.9: a screen can show only its own groups by setting $sentry_sc_groups (list of group names) before the include.
// The Dashboard leaves it unset and shows everything.
if ( ! empty( $sentry_sc_groups ) ) {
    $sentry_sc = array_intersect_key( $sentry_sc, array_flip( (array) $sentry_sc_groups ) );
}
$sentry_sc_all = empty( $sentry_sc_groups );
?>
<div class="sentry-scref">
    <h3><?php echo $sentry_sc_all ? 'Shortcodes and their options' : 'Shortcodes for this section'; ?></h3>
    <p class="sentry-scref-lead">Put a shortcode on a page with a <strong>Shortcode</strong> block in the page editor (not a Custom HTML block). Options go inside the brackets, each as <code>name="value"</code>, separated by spaces, in any order. Leave an option out to get its default. Click an example to copy it.<?php if ( ! $sentry_sc_all ) : ?> Every shortcode, for all sections, is listed on the <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-scheduler' ) ); ?>">Dashboard</a>.<?php endif; ?></p>
    <?php foreach ( $sentry_sc as $group => $items ) : ?>
        <h4><?php echo esc_html( $group ); ?></h4>
        <?php foreach ( $items as $sc ) : ?>
            <div class="sentry-scref-item">
                <div class="sentry-scref-head">
                    <code class="sentry-scref-tag">[<?php echo esc_html( $sc['tag'] ); ?>]</code>
                    <span class="sentry-scref-where"><?php echo esc_html( $sc['where'] ); ?></span>
                </div>
                <p class="sentry-scref-what"><?php echo esc_html( $sc['what'] ); ?></p>
                <?php if ( $sc['opts'] ) : ?>
                    <table class="sentry-scref-opts">
                        <thead><tr><th>Option</th><th>Values</th><th>Default</th><th>What it does</th></tr></thead>
                        <tbody>
                        <?php foreach ( $sc['opts'] as $o ) : ?>
                            <tr><td><code><?php echo esc_html( $o[0] ); ?></code></td><td><?php echo esc_html( $o[1] ); ?></td><td><?php echo esc_html( $o[2] ); ?></td><td><?php echo wp_kses( $o[3], [ 'b' => [] ] ); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="sentry-scref-none">No options.</p>
                <?php endif; ?>
                <div class="sentry-scref-eg">Examples:
                    <?php foreach ( $sc['eg'] as $eg ) : ?>
                        <button type="button" class="sentry-scref-copy" data-copy="<?php echo esc_attr( $eg ); ?>" title="Copy"><?php echo esc_html( $eg ); ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>

<?php Sentry_Inline::start(); ?>
(function () {
    document.querySelectorAll('.sentry-scref-copy').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = b.getAttribute('data-copy');
            var done = function () { b.classList.add('copied'); var o = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = o; b.classList.remove('copied'); }, 1200); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t).then(done, function () {}); }
            else { var ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (e) {} ta.remove(); }
        });
    });
})();
<?php Sentry_Inline::script( 'sentry-shortcode-reference-js2', [] ); ?>
