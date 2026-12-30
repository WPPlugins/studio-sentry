<?php
/**
 * Studio Sentry › Studio Documents (1.14.0): the list, one document's editor, and signed forms.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
global $wpdb;
Sentry_Documents::maybe_install();
$docs  = Sentry_Documents::all();
$types = Sentry_Documents::types();
$edit  = sanitize_key( wp_unslash( $_GET['doc'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
$msg   = sanitize_key( wp_unslash( $_GET['msg'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
$post  = admin_url( 'admin-post.php' );
$base  = admin_url( 'admin.php?page=' . Sentry_Documents::PAGE );
$notes = [ 'saved' => 'Saved.', 'damaged' => 'Nothing was saved, because part of the form could not be read. Please try again.', 'added' => 'Added. Write it below, switch it on and save.', 'deleted' => 'Deleted.', 'missing' => 'That document was not found.' ];
$counts = [];
foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT doc_id, COUNT(*) n FROM %i GROUP BY doc_id', Sentry_Documents::table() ) ) as $r ) $counts[ $r->doc_id ] = (int) $r->n;
$pers = Sentry_Documents::PERS;
?>
<div class="wrap sentry-admin-wrap sentry-docs">
<?php if ( isset( $notes[ $msg ] ) ) : ?><div class="sentry-notice <?php echo in_array( $msg, [ 'missing', 'damaged' ], true ) ? 'error' : 'success'; ?>"><?php echo esc_html( $notes[ $msg ] ); ?></div><?php endif; ?>

<?php if ( $edit && isset( $docs[ $edit ] ) ) : $d = $docs[ $edit ]; $t = $types[ $d['type'] ] ?? $types['custom']; $url = Sentry_Documents::url( $d ); ?>
    <p><a href="<?php echo esc_url( $base ); ?>">&larr; All documents</a></p>
    <h1><?php echo esc_html( $d['title'] ); ?> <span class="sentry-docs-type"><?php echo esc_html( $t['label'] ); ?></span></h1>
    <p class="sentry-docs-lead"><?php echo esc_html( $t['help'] ); ?></p>
    <?php
    // Mark's rule: what this document depends on, with a link to the control that fixes it
    $warn = [];
    if ( ! $d['enabled'] && $d['type'] === 'release' && ( $d['online'] || $d['registration'] ) ) $warn[] = 'This form is <strong>off</strong>, so families don\'t see it' . ( $d['registration'] ? ' and registration doesn\'t ask for it' : '' ) . '. Tick <strong>On</strong> below and save.';
    if ( $d['enabled'] && $d['type'] === 'release' && ! $d['print'] && ! $d['online'] && ! $d['registration'] ) $warn[] = 'Families can read this form, but none of the ways to sign it is ticked. Choose at least one under <strong>How families get this form</strong>.';
    if ( $d['enabled'] && $d['footer'] && class_exists( 'Sentry_Footer' ) ) {
        $fo = Sentry_Footer::get(); $has = false;
        for ( $i = 0; $i < $fo['columns']; $i++ ) if ( ( $fo['cols'][ $i ]['type'] ?? '' ) === 'policies' ) $has = true;
        if ( ! $has ) $warn[] = 'It is ticked for the footer, but the footer has no Policies column yet. <a href="' . esc_url( admin_url( 'admin.php?page=sentry-footer' ) ) . '"><strong>Add one in Pages › Footer &rarr;</strong></a>';
    }
    $sentry_an = class_exists( 'Sentry_Analytics' ) ? Sentry_Analytics::get() : [ 'ga4' => '', 'pixel' => '' ];
    if ( $d['type'] === 'cookie' && $d['enabled'] && $d['banner'] && $sentry_an['ga4'] === '' && $sentry_an['pixel'] === '' ) $warn[] = 'The cookie notice is on, but no analytics ID is filled in, so Allow doesn\'t load anything. That is fine if you only want the notice. <a href="' . esc_url( admin_url( 'admin.php?page=sentry-settings&tab=analytics' ) ) . '"><strong>Add your IDs in Settings › Analytics &rarr;</strong></a>';
    foreach ( $warn as $w ) echo '<div class="sentry-notice warning">&#9888; ' . wp_kses_post( $w ) . '</div>';
    ?>

    <form method="post" action="<?php echo esc_url( $post ); ?>" class="sentry-docs-form">
        <?php wp_nonce_field( 'sentry_doc_save' ); ?>
        <input type="hidden" name="action" value="sentry_doc_save">
        <input type="hidden" name="id" value="<?php echo esc_attr( $d['id'] ); ?>">

        <div class="sentry-settings-form">
            <div class="sentry-docs-switches">
                <label class="sentry-docs-switch"><input type="checkbox" name="enabled" value="1" <?php checked( $d['enabled'] ); ?>> <span><strong>On</strong>: show it on the website</span></label>
                <label class="sentry-docs-switch"><input type="checkbox" name="footer" value="1" <?php checked( $d['footer'] ); ?>> <span>List it in the footer's Policies column</span></label>
            </div>
            <p class="description"><?php if ( $url ) : ?>Its page: <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a>. <?php else : ?>Its page is made when you switch it on and save. <?php endif; ?>
                You can also put it on any page with <code>[sentry_document id="<?php echo esc_html( $d['id'] ); ?>"]</code>.<?php echo $d['updated'] ? ' Last updated ' . esc_html( date_i18n( 'F j, Y', strtotime( $d['updated'] ) ) ) . '.' : ''; ?></p>
            <div class="sentry-form-row"><label for="sd-title">Title</label><input type="text" id="sd-title" name="title" value="<?php echo esc_attr( $d['title'] ); ?>" maxlength="120"></div>
        </div>

        <?php if ( $d['type'] === 'tuition' ) : ?>
        <div class="sentry-settings-form">
            <h2>Prices</h2>
            <p class="description">One row for each price, in the order families should read them: by hours a week, by class, or a flat rate. Leave a row's name empty to remove it.</p>
            <?php foreach ( [ 'rows' => 'Tuition', 'fees' => 'Other fees (registration, uniforms, materials, events)' ] as $k => $head ) : ?>
                <h3><?php echo esc_html( $head ); ?></h3>
                <table class="sentry-table sentry-docs-rows" data-name="<?php echo esc_attr( $k ); ?>">
                    <thead><tr><th>What it's for</th><th>Price</th><th>Per</th><th>Note (optional)</th><th></th></tr></thead>
                    <tbody>
                    <?php $list = $d[ $k ] ?: [ [ 'label' => '', 'price' => '', 'per' => 'month', 'note' => '' ] ];
                    foreach ( $list as $i => $r ) : ?>
                        <tr>
                            <td><input type="text" name="<?php echo esc_attr( $k ); ?>[<?php echo esc_attr( $i ); ?>][label]" value="<?php echo esc_attr( $r['label'] ); ?>" placeholder="1 hour a week"></td>
                            <td><input type="text" name="<?php echo esc_attr( $k ); ?>[<?php echo esc_attr( $i ); ?>][price]" value="<?php echo esc_attr( $r['price'] ); ?>" placeholder="75" class="sentry-docs-price"></td>
                            <td><select name="<?php echo esc_attr( $k ); ?>[<?php echo esc_attr( $i ); ?>][per]"><?php foreach ( $pers as $pv => $pl ) : ?><option value="<?php echo esc_attr( $pv ); ?>" <?php selected( $r['per'], $pv ); ?>><?php echo esc_html( $pl === '' ? '(nothing)' : $pl ); ?></option><?php endforeach; ?></select></td>
                            <td><input type="text" name="<?php echo esc_attr( $k ); ?>[<?php echo esc_attr( $i ); ?>][note]" value="<?php echo esc_attr( $r['note'] ); ?>"></td>
                            <td><button type="button" class="button-link sentry-docs-row-del" aria-label="Remove this row">&times;</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button sentry-docs-row-add" data-for="<?php echo esc_attr( $k ); ?>">+ Add a row</button></p>
            <?php endforeach; ?>
            <p class="description">A number in Price shows as dollars ($75). You can also write text, such as "Free" or "Call us".</p>
        </div>
        <?php endif; ?>

        <?php if ( $d['type'] === 'release' ) : ?>
        <div class="sentry-settings-form">
            <h2>How families get this form</h2>
            <p class="description">Tick any or all of these.</p>
            <label class="sentry-docs-opt"><input type="checkbox" name="print" value="1" <?php checked( $d['print'] ); ?>>
                <span><strong>Print and sign</strong><br>The page shows the form with lines to sign and a Print button. Add your own PDF below if you have one.</span></label>
            <div class="sentry-docs-pdf">
                <input type="hidden" name="pdf" id="sd-pdf" value="<?php echo (int) $d['pdf']; ?>">
                <button type="button" class="button sentry-docs-pdf-pick">Choose a PDF</button>
                <span id="sd-pdf-name"><?php echo $d['pdf'] ? esc_html( basename( (string) get_attached_file( $d['pdf'] ) ) ) : 'No PDF: families print the page itself.'; ?></span>
                <button type="button" class="button-link sentry-docs-pdf-clear" <?php echo $d['pdf'] ? '' : 'hidden'; ?>>Remove</button>
            </div>
            <label class="sentry-docs-opt"><input type="checkbox" name="online" value="1" <?php checked( $d['online'] ); ?>>
                <span><strong>Online form</strong><br>Families fill in their names and sign by typing their name. You get an email, and every signed form is listed below with the exact wording they agreed to.</span></label>
            <label class="sentry-docs-opt"><input type="checkbox" name="registration" value="1" <?php checked( $d['registration'] ); ?>>
                <span><strong>Tick box at the end of registration</strong><br>Registration shows a link to this form and a tick box. The agreement is saved with the registration.</span></label>
            <label class="sentry-docs-opt sentry-docs-sub"><input type="checkbox" name="required" value="1" <?php checked( $d['required'] ); ?>>
                <span>Families must tick it to register (untick to make it optional)</span></label>
        </div>
        <?php endif; ?>

        <?php if ( $d['type'] === 'cookie' ) : ?>
        <div class="sentry-settings-form">
            <h2>Cookie notice</h2>
            <label class="sentry-docs-opt"><input type="checkbox" name="banner" value="1" <?php checked( $d['banner'] ); ?>>
                <span><strong>Show the cookie notice</strong><br>A small notice with Allow and No thanks. Analytics below load only after a visitor chooses Allow. A "Cookie settings" link in the footer lets visitors change their answer.</span></label>
            <div class="sentry-form-row"><label for="sd-msg">Notice text</label><input type="text" id="sd-msg" name="message" value="<?php echo esc_attr( $d['message'] ); ?>" maxlength="300"></div>
            <p class="description">Analytics this notice controls: Google Analytics <?php echo $sentry_an['ga4'] !== '' ? '<strong>' . esc_html( $sentry_an['ga4'] ) . '</strong>' : '(none)'; ?>, Meta Pixel <?php echo $sentry_an['pixel'] !== '' ? '<strong>' . esc_html( $sentry_an['pixel'] ) . '</strong>' : '(none)'; ?>.
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-settings&tab=analytics' ) ); ?>">Change them in Settings › Analytics &rarr;</a></p>
        </div>
        <?php endif; ?>

        <div class="sentry-settings-form">
            <h2><?php echo $d['type'] === 'tuition' ? 'Notes under the prices' : 'Wording'; ?></h2>
            <p class="description">The starting wording is a starting point to change, not legal advice: have your policies and forms checked for your studio and state.
                These are filled in for you: <code>{studio}</code> <code>{email}</code> <code>{phone}</code> <code>{address}</code> <code>{website}</code>.</p>
            <?php if ( strpos( $d['body'], '{email}' ) !== false && Sentry_Settings::public_email() === '' ) : // 2.5.2 ?>
            <div class="sentry-notice warning">This document mentions your email address, but none is filled in, so it says &#8220;the studio&#8221; there. <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-settings' ) ); ?>"><strong>Add it in Settings &rarr;</strong></a></div>
            <?php endif; ?>
            <?php wp_editor( $d['body'], 'sd_body', [ 'textarea_name' => 'body', 'textarea_rows' => 16, 'media_buttons' => false, 'teeny' => false ] ); ?>
        </div>

        <p class="sentry-docs-actions"><button class="sentry-btn sentry-btn-primary">Save</button>
            <?php if ( $url ) : ?><a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">View the page</a><?php endif; ?></p>
    </form>

    <?php if ( in_array( $d['type'], [ 'release', 'custom' ], true ) ) : ?>
    <form method="post" action="<?php echo esc_url( $post ); ?>" data-sentry-confirm="Delete this document? Its page goes to the Trash. Signed forms stay in the list.">
        <?php wp_nonce_field( 'sentry_doc_delete' ); ?><input type="hidden" name="action" value="sentry_doc_delete"><input type="hidden" name="id" value="<?php echo esc_attr( $d['id'] ); ?>">
        <button class="button-link button-link-delete">Delete this document</button>
    </form>
    <?php endif; ?>

<?php else : ?>
    <h1>Studio Documents</h1>
    <p class="sentry-docs-lead">Everything families read before and after they register, in one place. Each document gets its own page when you switch it on, and you choose which appear in the footer.</p>

    <div class="sentry-table-wrap">
        <table class="sentry-table">
            <thead><tr><th>Document</th><th>Status</th><th>Page</th><th>Footer</th><th>Families get it</th><th></th></tr></thead>
            <tbody>
            <?php foreach ( $docs as $d ) : $url = Sentry_Documents::url( $d ); ?>
                <tr>
                    <td><a href="<?php echo esc_url( add_query_arg( 'doc', $d['id'], $base ) ); ?>"><strong><?php echo esc_html( $d['title'] ); ?></strong></a><br><small style="color:#646970;"><?php echo esc_html( $types[ $d['type'] ]['label'] ?? '' ); ?></small></td>
                    <td><span class="sentry-badge <?php echo $d['enabled'] ? 'confirmed' : 'inactive'; ?>"><?php echo $d['enabled'] ? 'On' : 'Off'; ?></span></td>
                    <td><?php echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">View</a>' : '&mdash;'; ?></td>
                    <td><?php echo $d['footer'] ? 'Yes' : '&mdash;'; ?></td>
                    <td><small><?php
                        if ( $d['type'] === 'release' ) {
                            $how = array_filter( [ $d['print'] ? 'print' : '', $d['online'] ? 'online form' : '', $d['registration'] ? ( $d['required'] ? 'must tick at registration' : 'can tick at registration' ) : '' ] );
                            echo esc_html( $how ? ucfirst( implode( ', ', $how ) ) : 'Read only' );
                            if ( ! empty( $counts[ $d['id'] ] ) ) echo '<br>' . (int) $counts[ $d['id'] ] . ' signed';
                        } elseif ( $d['type'] === 'cookie' ) {
                            echo $d['banner'] ? 'Cookie notice on' : 'Cookie notice off';
                        } else {
                            echo 'To read';
                        } ?></small></td>
                    <td><a class="button" href="<?php echo esc_url( add_query_arg( 'doc', $d['id'], $base ) ); ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="sentry-settings-form">
        <h2>Add a document</h2>
        <form method="post" action="<?php echo esc_url( $post ); ?>" class="sentry-docs-add">
            <?php wp_nonce_field( 'sentry_doc_add' ); ?><input type="hidden" name="action" value="sentry_doc_add">
            <select name="choice" id="sd-choice">
                <option value="photo" data-type="release">Release form: photo and video</option>
                <option value="medical" data-type="release">Release form: medical authorization</option>
                <option value="liability" data-type="release">Release form: liability waiver</option>
                <option value="blank" data-type="release">Release form: start blank</option>
                <option value="" data-type="custom">Other document (handbook, event guide, anything)</option>
            </select>
            <input type="hidden" name="type" id="sd-type" value="release">
            <button class="sentry-btn sentry-btn-primary">Add</button>
        </form>
    </div>

    <?php
    $filter = sanitize_key( wp_unslash( $_GET['signed'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
    $signed = $filter
        ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE doc_id = %s ORDER BY created_at DESC LIMIT 100', Sentry_Documents::table(), $filter ) )
        : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT 100', Sentry_Documents::table() ) );
    // 2.4.1: other plugins name the forms they save agreements from (Studio Sentry Pro: pre-registration)
    $how = (array) apply_filters( 'sentry_agreement_sources', [ 'online' => 'Online form', 'registration' => 'Registration' ] );
    ?>
    <div class="sentry-table-wrap" id="signed">
        <div class="sentry-table-header" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;justify-content:space-between;">
            <h2>Signed forms and agreements</h2>
            <div style="display:flex;gap:8px;align-items:center;">
                <form method="get"><input type="hidden" name="page" value="<?php echo esc_attr( Sentry_Documents::PAGE ); ?>">
                    <select name="signed" data-sentry-autosubmit><option value="">Every form</option><option value="waiver" <?php selected( $filter, 'waiver' ); ?>>Registration waiver</option>
                    <?php foreach ( $docs as $d ) : if ( $d['type'] !== 'release' ) continue; ?><option value="<?php echo esc_attr( $d['id'] ); ?>" <?php selected( $filter, $d['id'] ); ?>><?php echo esc_html( $d['title'] ); ?></option><?php endforeach; ?></select></form>
                <?php do_action( 'sentry_documents_signed_actions', $filter ); /* 2.4.1: other plugins' buttons (Studio Sentry Pro: spreadsheet download) */ ?>
            </div>
        </div>
        <?php if ( ! $signed ) : ?>
            <div class="sentry-empty-state"><p>Nothing signed yet. Agreements from registration (including the waiver) and online forms are listed here, with the exact wording agreed to.</p></div>
        <?php else : ?>
        <table class="sentry-table">
            <thead><tr><th>Date</th><th>Form</th><th>Student</th><th>Signed by</th><th>How</th><th>Wording</th></tr></thead>
            <tbody>
            <?php foreach ( $signed as $s ) : ?>
                <tr>
                    <td><small><?php echo esc_html( mysql2date( 'M j, Y g:i A', $s->created_at ) ); ?></small></td>
                    <td><?php echo esc_html( $s->doc_title ); ?></td>
                    <td><?php echo esc_html( $s->student_name ); ?></td>
                    <td><?php echo esc_html( $s->signature_name ); ?><br><small><?php echo esc_html( $s->parent_name . ( $s->email ? ' · ' . $s->email : '' ) ); ?></small></td>
                    <td><small><?php echo esc_html( $how[ $s->source ] ?? $s->source ); ?></small></td>
                    <td><details><summary class="button-link">Show</summary><div class="sentry-docs-text"><?php echo nl2br( esc_html( $s->doc_text ) ); ?></div></details></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
<?php endif; ?>
</div>
