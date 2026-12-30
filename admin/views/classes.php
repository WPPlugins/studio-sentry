<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts
// 2.0.0: Studio Sentry Pro adds the wait list parts of this screen through the sentry_class_* hooks.
global $wpdb;

$edit_class   = isset( $_GET['edit_class'] ) ? (int) $_GET['edit_class'] : 0;
$edit_session = isset( $_GET['edit_session'] ) ? sanitize_key( wp_unslash( $_GET['edit_session'] ) ) : '';
$edit_session = $edit_session === 'new' ? 'new' : absint( $edit_session );   // 2.5.0: 'new' opens the empty form
$base_url     = admin_url( 'admin.php?page=sentry-classes' );
$days = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
$notice = '';

// ─── Weekly Schedule: move a class up/down among classes that start at the same time (Oct 2026) ───
if ( isset( $_POST['sentry_move_session'] ) && check_admin_referer( 'sentry_move_session', 'sentry_move_nonce' ) && current_user_can( 'manage_options' ) ) {
    $in = Sentry_Guard::posted( [ 'sentry_move_session' => 'id', 'sentry_move_dir' => 'key' ] ); // nonce checked above
    $sid = (int) ( $in[ 'sentry_move_session' ] ?? 0 );
    $dir = ( $in[ 'sentry_move_dir' ] ?? '' ) === 'up' ? -1 : 1;
    $me  = Sentry_Guard::refused( $in, [ 'sentry_move_session', 'sentry_move_dir' ] ) !== '' ? null : $wpdb->get_row( $wpdb->prepare( "SELECT day_of_week, start_time FROM %i WHERE id = %d", $wpdb->sentry_sessions, $sid ) );
    if ( $me ) {
        // Everything at that day and start time, in the order the website shows it.
        $group = $wpdb->get_col( $wpdb->prepare(
            "SELECT s.id FROM %i s JOIN %i c ON s.class_id = c.id
             WHERE s.day_of_week = %d AND s.start_time = %s ORDER BY s.sort_order, c.title",
            $wpdb->sentry_sessions, $wpdb->sentry_classes, $me->day_of_week, $me->start_time
        ) );
        $group = array_map( 'intval', $group );
        $i = array_search( $sid, $group, true );
        $j = $i === false ? false : $i + $dir;
        if ( $j !== false && $j >= 0 && $j < count( $group ) ) {
            list( $group[ $i ], $group[ $j ] ) = array( $group[ $j ], $group[ $i ] );
            foreach ( $group as $n => $gid ) $wpdb->update( $wpdb->sentry_sessions, [ 'sort_order' => $n + 1 ], [ 'id' => $gid ] );
            $notice = '<div class="sentry-notice success">Order updated. The class schedule on the website now shows the new order.</div>';
        }
    }
}

// ─── Bulk edit (1.10.1): change ages, audition, wait list, status and spots for many classes at once ───
$bulk_fields_label = [];
if ( isset( $_POST['sentry_bulk_apply'] ) && check_admin_referer( 'sentry_bulk_classes', 'sentry_bulk_nonce' ) && current_user_can( 'manage_options' ) ) {
    $b = Sentry_Guard::posted( [ // nonce checked above
        'bulk_ids' => [ 'list' => 'id' ], 'bulk_age_min' => 'int', 'bulk_age_max' => 'int', 'bulk_audition' => 'key', 'bulk_status' => 'key', 'bulk_cap_mode' => 'key', 'bulk_cap' => 'int',
        'bulk_waitlist' => 'key', 'bulk_wl_size_mode' => 'key', 'bulk_wl_size' => 'int',   // Studio Sentry Pro's, for the versions that do not declare them
    ], 'class_bulk' );
    $ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $b['bulk_ids'] ?? [] ) ) ) ) );
    $set = [];   // class columns
    $msgs = [];
    $amin = trim( (string) ( $b['bulk_age_min'] ?? '' ) );
    $amax = trim( (string) ( $b['bulk_age_max'] ?? '' ) );
    if ( $amin !== '' ) { $set['age_min'] = max( 0, min( 99, (int) $amin ) ); $msgs[] = 'youngest age ' . $set['age_min']; }
    if ( $amax !== '' ) { $set['age_max'] = max( 0, min( 99, (int) $amax ) ); $msgs[] = 'oldest age ' . $set['age_max']; }
    if ( in_array( $b['bulk_audition'] ?? '', [ 'yes', 'no' ], true ) ) { $set['audition_required'] = $b['bulk_audition'] === 'yes' ? 1 : 0; $msgs[] = 'audition ' . $b['bulk_audition']; }
    list( $set, $msgs ) = apply_filters( 'sentry_class_bulk_set', [ $set, $msgs ], $b );
    if ( in_array( $b['bulk_status'] ?? '', [ 'active', 'inactive' ], true ) ) { $set['is_active'] = $b['bulk_status'] === 'active' ? 1 : 0; $msgs[] = 'status ' . $b['bulk_status']; }
    // Class Capacity (1.17.0): studio default, or a number for each ticked class
    if ( ( $b['bulk_cap_mode'] ?? '' ) === 'default' ) { $set['capacity'] = null; $msgs[] = 'capacity: studio default (' . Sentry_Registration::default_capacity() . ')'; }
    elseif ( ( $b['bulk_cap_mode'] ?? '' ) === 'number' && ( $b['bulk_cap'] ?? '' ) !== '' ) { $set['capacity'] = max( 0, min( 200, (int) $b['bulk_cap'] ) ); $msgs[] = 'capacity ' . $set['capacity']; }
    $spots_val = false;   // 1.17.0: spots are no longer set by hand

    $why = Sentry_Guard::refused( $b );
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } elseif ( ! $ids ) {
        $notice = '<div class="sentry-notice error">Tick at least one class first.</div>';
    } elseif ( ! $set && $spots_val === false ) {
        $notice = '<div class="sentry-notice error">Choose at least one change to make.</div>';
    } else {
        // The columns a bulk change can touch, kept for Undo. 2.4.1: other plugins add theirs (Studio Sentry Pro: wait list).
        $undo_cols = array_values( array_intersect(
            array_unique( array_merge( [ 'age_min', 'age_max', 'audition_required', 'is_active', 'capacity' ], (array) apply_filters( 'sentry_class_bulk_undo_columns', [] ) ) ),
            (array) $wpdb->get_col( $wpdb->prepare( "SHOW COLUMNS FROM %i", $wpdb->sentry_classes ) )
        ) );
        $keep   = array_flip( array_merge( [ 'id' ], $undo_cols ) );
        $prev = [
            'classes'  => array_map( function ( $row ) use ( $keep ) { return array_intersect_key( $row, $keep ); }, (array) $wpdb->get_results( $wpdb->prepare(
                'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
                array_merge( [ $wpdb->sentry_classes ], $ids )
            ), ARRAY_A ) ),
            'sessions' => [],
        ];
        $skipped = [];
        $done = 0;
        foreach ( $ids as $cid ) {
            $row = $set;
            // Ages must still make sense for each class (youngest not above oldest).
            if ( isset( $row['age_min'] ) || isset( $row['age_max'] ) ) {
                $cur = $wpdb->get_row( $wpdb->prepare( "SELECT title, age_min, age_max FROM %i WHERE id = %d", $wpdb->sentry_classes, $cid ) );
                $mn = $row['age_min'] ?? ( $cur ? $cur->age_min : null );
                $mx = $row['age_max'] ?? ( $cur ? $cur->age_max : null );
                if ( $mn !== null && $mx !== null && (int) $mn > (int) $mx ) {
                    unset( $row['age_min'], $row['age_max'] );
                    $skipped[] = $cur ? $cur->title : '#' . $cid;
                }
            }
            if ( $row ) $wpdb->update( $wpdb->sentry_classes, $row, [ 'id' => $cid ] );
            if ( array_key_exists( 'capacity', $row ) ) Sentry_Registration::sync_capacity( $cid );
            $done++;
        }
        set_transient( 'sentry_bulk_undo_' . get_current_user_id(), $prev, HOUR_IN_SECONDS );
        $notice = '<div class="sentry-notice success">Updated ' . $done . ' class' . ( $done === 1 ? '' : 'es' ) . ': ' . esc_html( implode( ', ', $msgs ) ) . '. '
            . '<form method="post" style="display:inline;">' . wp_nonce_field( 'sentry_bulk_undo', 'sentry_undo_nonce', true, false )
            . '<button type="submit" name="sentry_bulk_undo" class="button-link" style="font-weight:600;">Undo this change</button></form></div>';
        // Dependency warnings (1.10.2)
        $notice .= (string) apply_filters( 'sentry_class_bulk_notice', '', $set, $ids );
        if ( $skipped ) {
            $notice .= '<div class="sentry-notice error">Ages were not changed for ' . esc_html( implode( ', ', $skipped ) ) . ': the youngest age would have been above the oldest. Everything else was changed.</div>';
        }
    }
}
if ( isset( $_POST['sentry_bulk_undo'] ) && check_admin_referer( 'sentry_bulk_undo', 'sentry_undo_nonce' ) && current_user_can( 'manage_options' ) ) {
    $prev = get_transient( 'sentry_bulk_undo_' . get_current_user_id() );
    if ( is_array( $prev ) ) {
        foreach ( (array) $prev['classes'] as $r ) { $id = (int) $r['id']; unset( $r['id'] ); if ( array_key_exists( 'capacity', $r ) && $r['capacity'] !== null ) $r['capacity'] = (int) $r['capacity']; $wpdb->update( $wpdb->sentry_classes, $r, [ 'id' => $id ] ); Sentry_Registration::sync_capacity( $id ); }
        delete_transient( 'sentry_bulk_undo_' . get_current_user_id() );
        $notice = '<div class="sentry-notice success">The last bulk change was undone. ' . count( $prev['classes'] ) . ' classes are back as they were.</div>';
    } else {
        $notice = '<div class="sentry-notice error">There is no bulk change to undo (undo is kept for one hour).</div>';
    }
}

// ─── Save class ────────────────────────────────────────
if ( isset( $_POST['sentry_save_class'] ) && check_admin_referer( 'sentry_edit_class', 'sentry_class_nonce' ) ) {
    $in = Sentry_Guard::posted( [ // nonce checked above
        'class_id' => 'id', 'class_title' => 'text', 'class_description' => 'textarea', 'class_category' => 'text', 'class_age_min' => 'int', 'class_age_max' => 'int',
        'class_audition' => 'bool', 'class_active' => 'bool', 'class_capacity' => 'int', 'class_price' => 'text', 'class_price_label' => 'text', 'class_registration_fee' => 'text', 'class_instructor' => 'id',
        'class_waitlist' => 'bool', 'class_waitlist_size' => 'int', 'class_style_id' => 'id', 'class_level' => 'text',   // Studio Sentry Pro's, for the versions that do not declare them
    ], 'class_save' );
    $why = Sentry_Guard::refused( $in, [ 'class_id', 'class_title', 'class_description', 'class_category', 'class_age_min', 'class_age_max', 'class_capacity' ] );
    if ( $why === '' && trim( $in['class_title'] ) === '' ) $why = 'Type the class\'s title.';
    if ( $why === '' && (int) $in['class_id'] && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $wpdb->sentry_classes, $in['class_id'] ) ) ) $why = 'That class was not found, so nothing was saved.';
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } else {
        $cid = (int) ( $in[ 'class_id' ] ?? 0 );
        $data = [
            'title'             => sanitize_text_field( ( $in[ 'class_title' ] ?? '' ) ),
            'description'       => sanitize_textarea_field( ( $in[ 'class_description' ] ?? '' ) ),
            'category'          => sanitize_text_field( ( $in[ 'class_category' ] ?? '' ) ),
            'age_min'           => ( $in[ 'class_age_min' ] ?? '' ) !== '' ? max( 0, min( 99, (int) $in[ 'class_age_min' ] ) ) : null,   // 2.1.0: 0-99 (was 2-18 in the box)
            'age_max'           => ( $in[ 'class_age_max' ] ?? '' ) !== '' ? max( 0, min( 99, (int) $in[ 'class_age_max' ] ) ) : null,
            'audition_required' => ! empty( $in[ 'class_audition' ] ) ? 1 : 0,
            'is_active'         => ! empty( $in[ 'class_active' ] ) ? 1 : 0,
            // Class Capacity (1.17.0): blank = the studio default in Settings
            'capacity'          => isset( $in[ 'class_capacity' ] ) && ( $in[ 'class_capacity' ] ?? '' ) !== '' ? max( 0, min( 200, (int) ( $in[ 'class_capacity' ] ?? 0 ) ) ) : null,
        ];
        // Fees (1.21.0): what families pay online for this class. Blank = nothing to pay.
        if ( isset( $in[ 'class_price' ] ) ) {
            $money = function ( $v ) { $v = preg_replace( '/[^0-9.]/', '', (string) $v ); return $v === '' ? 0 : max( 0, min( 5000000, (int) round( (float) $v * 100 ) ) ); };
            $data['price_cents']            = $money( ( $in[ 'class_price' ] ?? '' ) );
            $data['price_label']            = sanitize_text_field( ( $in[ 'class_price_label' ] ?? '' ) ) ?: null;
            $data['registration_fee_cents'] = $money( $in[ 'class_registration_fee' ] ?? '' );
        }
        // Instructor (1.18.0): only sent while the Instructors section is on; otherwise the class keeps its instructor
        $data = apply_filters( 'sentry_class_save_data', $data, $in );   // 2.0.0: Pro's wait list fields
        if ( isset( $in[ 'class_instructor' ] ) ) $data['instructor_id'] = (int) ( $in[ 'class_instructor' ] ?? 0 ) ?: null;

        $before = $cid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_classes, $cid ) ) : null;
        if ( $cid ) {
            $wpdb->update( $wpdb->sentry_classes, $data, [ 'id' => $cid ] );
            $notice = '<div class="sentry-notice success">Class updated.</div>';
        } else {
            $wpdb->insert( $wpdb->sentry_classes, $data );
            $cid = $wpdb->insert_id;
            $notice = '<div class="sentry-notice success">Class created.</div>';
        }
        Sentry_Registration::sync_capacity( $cid );   // 1.17.0: its sessions take the class's capacity
        // 1.21.0: send changed prices to the payments service straight away
        if ( isset( $data['price_cents'] ) && Sentry_Payments::mode() === 'connect' && Sentry_Payments::collect() !== 'off' ) {
            $synced = Sentry_Payments::sync_prices();
            if ( is_wp_error( $synced ) ) $notice .= '<div class="sentry-notice error">Saved, but the new prices could not be sent to the payments service yet: ' . esc_html( $synced->get_error_message() ) . ' They are sent again before the next payment.</div>';
        }
        $notice .= (string) apply_filters( 'sentry_class_saved_notice', '', $cid, $data, $before );
        $edit_class = $cid;
    }
}

// ─── Save session ──────────────────────────────────────
if ( isset( $_POST['sentry_save_session'] ) && check_admin_referer( 'sentry_edit_session', 'sentry_session_nonce' ) ) {
    $in = Sentry_Guard::posted( [ 'session_id' => 'id', 'session_class_id' => 'id', 'session_day' => 'int', 'session_start' => 'text', 'session_end' => 'text', 'session_semester' => 'text', 'session_start_date' => 'date', 'session_end_date' => 'date', 'session_location' => 'text', 'session_sort_order' => 'int' ] ); // nonce checked above
    $why = Sentry_Guard::refused( $in, [ 'session_id', 'session_class_id', 'session_day', 'session_start', 'session_end', 'session_semester', 'session_start_date', 'session_end_date', 'session_location' ] );
    if ( $why === '' && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $wpdb->sentry_classes, (int) $in['session_class_id'] ) ) ) $why = 'That class was not found, so nothing was saved.';
    if ( $why === '' && (int) $in['session_id'] && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $wpdb->sentry_sessions, $in['session_id'] ) ) ) $why = 'That session was not found, so nothing was saved.';
    if ( $why === '' && in_array( '', [ $in['session_start'], $in['session_end'], $in['session_start_date'], $in['session_end_date'] ], true ) ) $why = 'Fill in the session\'s times and dates.';
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } else {
        $sid = (int) ( $in[ 'session_id' ] ?? 0 );
        $data = [
            'class_id'     => (int) ( $in[ 'session_class_id' ] ?? 0 ),
            'day_of_week'  => (int) ( $in[ 'session_day' ] ?? 0 ),
            'start_time'   => sanitize_text_field( ( $in[ 'session_start' ] ?? '' ) ),
            'end_time'     => sanitize_text_field( ( $in[ 'session_end' ] ?? '' ) ),
            'semester'     => sanitize_text_field( ( $in[ 'session_semester' ] ?? '' ) ),
            'start_date'   => sanitize_text_field( ( $in[ 'session_start_date' ] ?? '' ) ),
            'end_date'     => sanitize_text_field( ( $in[ 'session_end_date' ] ?? '' ) ),
            // 1.17.0: capacity comes from the class (Class Capacity, or the studio default); spots are counted
            'location'     => sanitize_text_field( ( $in[ 'session_location' ] ?? '' ) ),
            'sort_order'   => isset( $in[ 'session_sort_order' ] ) ? (int) ( $in[ 'session_sort_order' ] ?? 0 ) : 0,
        ];

        if ( $sid ) {
            $wpdb->update( $wpdb->sentry_sessions, $data, [ 'id' => $sid ] );
            $notice = '<div class="sentry-notice success">Session updated.</div>';
        } else {
            $data['current_enrolled'] = 0;
            $wpdb->insert( $wpdb->sentry_sessions, $data );
            $notice = '<div class="sentry-notice success">Session created.</div>';
        }
        Sentry_Registration::sync_capacity( (int) ( $in[ 'session_class_id' ] ?? 0 ) );
        $edit_class = (int) ( $in[ 'session_class_id' ] ?? 0 );
    }
}
?>

<div class="wrap sentry-admin-wrap">
    <h1>Classes & Sessions</h1>
    <?php echo wp_kses( $notice, Sentry_Kses::allowed() ); ?>
    <?php if ( $notice === '' ) do_action( 'sentry_classes_screen_notices' ); ?>

    <div class="sentry-notice info" style="font-size:14px; line-height:1.8;">
        <strong>🩰 Manage Your Class Schedule</strong><br>
        Add new classes, edit existing ones, and set up the day/time sessions for each class. Each class can have multiple sessions (e.g., Ballet on Monday AND Thursday). The schedule and class listings on the website update automatically when you make changes here.<br>
        <strong>How many places?</strong> Every class has the <strong>Default Class Capacity</strong> from Settings (now <?php echo (int) Sentry_Registration::default_capacity(); ?>) unless you give it its own <strong>Class Capacity</strong>. Spots left are counted automatically: each registration takes a place and each cancellation gives it back. <strong>Full?</strong> Set the Class Capacity to 0. Keep the class <strong>Active</strong>: an inactive class disappears from the website completely, including the Classes This Season page.
    </div>

<?php if ( $edit_class ) :
    $cls = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_classes, $edit_class ) );
    if ( $cls ) :
        $sessions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE class_id = %d ORDER BY day_of_week, start_time", $wpdb->sentry_sessions, $edit_class ) );
?>
    <div style="margin-bottom:16px;">
        <a href="<?php echo esc_url( $base_url ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">← Back to All Classes</a>
    </div>

    <form method="post">
        <?php wp_nonce_field( 'sentry_edit_class', 'sentry_class_nonce' ); ?>
        <input type="hidden" name="class_id" value="<?php echo (int) $cls->id; ?>">

        <div class="sentry-settings-form">
            <h2>Edit Class: <?php echo esc_html( $cls->title ); ?></h2>
            <div class="sentry-form-row"><label>Title</label><input type="text" name="class_title" value="<?php echo esc_attr( $cls->title ); ?>" required style="width:400px;"></div>
            <div class="sentry-form-row"><label>Category</label><input type="text" name="class_category" value="<?php echo esc_attr( $cls->category ); ?>" placeholder="Ballet, Hip Hop, Jazz..." style="width:200px;"></div>
            <div class="sentry-form-row"><label>Description</label><textarea name="class_description" rows="3" style="max-width:500px;"><?php echo esc_textarea( $cls->description ); ?></textarea></div>
            <div class="sentry-form-row"><label>Age Min</label><input type="number" name="class_age_min" value="<?php echo $cls->age_min !== null ? (int) $cls->age_min : ''; ?>" min="0" max="99" style="width:80px;"></div>
            <div class="sentry-form-row"><label>Age Max</label><input type="number" name="class_age_max" value="<?php echo $cls->age_max !== null ? (int) $cls->age_max : ''; ?>" min="0" max="99" style="width:80px;"></div>
            <div class="sentry-form-row"><label>Audition Required</label><label><input type="checkbox" name="class_audition" <?php checked( $cls->audition_required ); ?>> Yes</label></div>
            <div class="sentry-form-row"><label>Active</label><label><input type="checkbox" name="class_active" <?php checked( $cls->is_active ); ?>> Yes — visible to public</label></div>
            <?php do_action( 'sentry_class_form_rows', $cls ); ?>
            <?php if ( Sentry_Payments::mode() !== 'none' ) : // Fees (1.21.0) ?>
            <div class="sentry-form-row"><label>Price</label><span>$<input type="text" inputmode="decimal" name="class_price" class="sentry-fee" value="<?php echo (int) $cls->price_cents ? esc_attr( number_format( $cls->price_cents / 100, 2, '.', '' ) ) : ''; ?>" placeholder="0.00" style="width:90px;">
                <input type="text" name="class_price_label" value="<?php echo esc_attr( (string) $cls->price_label ); ?>" placeholder="per term" maxlength="60" style="width:140px;">
                <small style="color:#888;">what families pay online when they register (leave empty for no charge)</small></span></div>
            <div class="sentry-form-row"><label>Registration fee</label><span>$<input type="text" inputmode="decimal" name="class_registration_fee" class="sentry-fee" value="<?php echo (int) $cls->registration_fee_cents ? esc_attr( number_format( $cls->registration_fee_cents / 100, 2, '.', '' ) ) : ''; ?>" placeholder="0.00" style="width:90px;"> <small style="color:#888;">added once per class, if you charge one</small>
                <br><small class="sentry-fee-net" style="color:#555;"></small></span></div>
            <?php endif; ?>
            <?php $def_cap = Sentry_Registration::default_capacity(); ?>
            <div class="sentry-form-row"><label>Class Capacity</label><span><input type="number" name="class_capacity" value="<?php echo $cls->capacity !== null ? (int) $cls->capacity : ''; ?>" min="0" max="200" placeholder="<?php echo (int) $def_cap; ?>" style="width:80px;"> places <small style="color:#888;">(leave empty for the studio default of <?php echo (int) $def_cap; ?>, set in Settings; 0 = Full)</small>
                <br><small style="color:#666;">Spots left are counted automatically: capacity minus registrations. Each sign-up takes a place, each cancellation gives it back.</small></span></div>
            <?php if ( class_exists( 'Sentry_Instructors' ) && Sentry_Instructors::enabled() ) : $ins_list = Sentry_Instructors::all(); $ins_now = (int) ( $cls->instructor_id ?? 0 ); ?>
            <div class="sentry-form-row"><label>Instructor</label><span><select name="class_instructor" style="min-width:240px;"><option value="0">No instructor</option>
                <?php foreach ( $ins_list as $ins ) : ?><option value="<?php echo (int) $ins->id; ?>" <?php selected( $ins_now, (int) $ins->id ); ?>><?php echo esc_html( $ins->name . ( (int) $ins->is_active ? '' : ' (hidden)' ) ); ?></option><?php endforeach; ?>
                </select> <small style="color:#888;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-instructors' ) ); ?>">Manage instructors</a></small></span></div>
            <?php endif; ?>
        </div>

        <p><button type="submit" name="sentry_save_class" class="sentry-btn sentry-btn-primary" style="padding:10px 32px;font-size:14px;">Save Class</button></p>
    </form>

    <!-- Sessions for this class -->
    <div class="sentry-table-wrap" style="margin-top:24px;">
        <div class="sentry-table-header">
            <h2>Sessions (<?php echo count( $sessions ); ?>)</h2>
            <a href="<?php echo esc_url( $base_url . '&edit_class=' . $cls->id . '&edit_session=new' ); ?>" class="sentry-btn sentry-btn-primary sentry-btn-sm">+ Add Session</a>
        </div>

        <?php if ( $edit_session ) :
            $sess = ( $edit_session === 'new' || ! is_numeric( $edit_session ) ) ? null : $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_sessions, $edit_session ) );
        ?>
            <div style="padding:20px; background:#FAFAFA; border-bottom:1px solid #e0e0e0;">
                <form method="post">
                    <?php wp_nonce_field( 'sentry_edit_session', 'sentry_session_nonce' ); ?>
                    <input type="hidden" name="session_id" value="<?php echo (int) ( $sess ? $sess->id : 0 ); ?>">
                    <input type="hidden" name="session_class_id" value="<?php echo (int) $cls->id; ?>">
                    <h3 style="margin:0 0 16px;font-size:14px;"><?php echo $sess ? 'Edit Session' : 'New Session'; ?></h3>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px,1fr)); gap:12px; margin-bottom:16px;">
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Day</label>
                            <select name="session_day" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;">
                                <?php for ( $i = 0; $i <= 6; $i++ ) : ?>
                                    <option value="<?php echo (int) $i; ?>" <?php echo $sess && $sess->day_of_week == $i ? 'selected' : ''; ?>><?php echo esc_html( $days[ $i ] ); ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Start Time</label>
                            <input type="time" name="session_start" value="<?php echo $sess ? esc_attr( substr( $sess->start_time, 0, 5 ) ) : ''; ?>" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;" required>
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">End Time</label>
                            <input type="time" name="session_end" value="<?php echo $sess ? esc_attr( substr( $sess->end_time, 0, 5 ) ) : ''; ?>" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;" required>
                        </div>
                        <?php $cap_now = Sentry_Registration::class_capacity( $cls ); $enr_now = $sess ? (int) $sess->current_enrolled : 0; ?>
                        <div style="grid-column:span 2;">
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Places</label>
                            <div style="padding:8px 0;font-size:13px;line-height:1.5;"><?php echo (int) $cap_now; ?> (Class Capacity<?php echo $cls->capacity === null ? ', studio default' : ''; ?>) · <?php echo (int) $enr_now; ?> registered · <strong><?php echo (int) max( 0, $cap_now - $enr_now ); ?> left</strong>
                                <br><small style="color:#888;">Change it in the class above. Spots left are counted automatically.</small></div>
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Order <span style="font-weight:400;color:#888;">(same start time)</span></label>
                            <input type="number" name="session_sort_order" value="<?php echo $sess && isset( $sess->sort_order ) ? (int) $sess->sort_order : 0; ?>" step="1" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;" title="When two classes start at the same time on the same day, the lower number is listed first. Leave 0 to list them by class name.">
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Location</label>
                            <input type="text" name="session_location" value="<?php echo $sess ? esc_attr( $sess->location ) : ''; ?>" placeholder="Studio A" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;">
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Semester</label>
                            <input type="text" name="session_semester" value="<?php echo $sess ? esc_attr( $sess->semester ) : ''; ?>" placeholder="Fall 2026" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;">
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">Start Date</label>
                            <input type="date" name="session_start_date" value="<?php echo $sess ? esc_attr( $sess->start_date ) : ''; ?>" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;" required>
                        </div>
                        <div>
                            <label style="display:block;font-size:12px;font-weight:600;color:#555;margin-bottom:4px;">End Date</label>
                            <input type="date" name="session_end_date" value="<?php echo $sess ? esc_attr( $sess->end_date ) : ''; ?>" style="width:100%;padding:8px;border:1px solid #ddd;border-radius:4px;" required>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="submit" name="sentry_save_session" class="sentry-btn sentry-btn-primary sentry-btn-sm">Save Session</button>
                        <a href="<?php echo esc_url( $base_url . '&edit_class=' . $cls->id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if ( ! empty( $sessions ) ) : ?>
            <table class="sentry-table">
                <thead><tr><th>Day</th><th>Time</th><th>Semester</th><th>Dates</th><th>Enrolled</th><th>Capacity</th><th>Spots left</th><th>Location</th><th></th></tr></thead>
                <tbody>
                <?php foreach ( $sessions as $s ) : ?>
                    <tr>
                        <td><strong><?php echo esc_html( $days[ $s->day_of_week ] ?? '?' ); ?></strong></td>
                        <td><?php echo esc_html( gmdate( 'g:i A', strtotime( $s->start_time ) ) ); ?>–<?php echo esc_html( gmdate( 'g:i A', strtotime( $s->end_time ) ) ); ?></td>
                        <td><?php echo esc_html( $s->semester ?: '—' ); ?></td>
                        <td><small><?php echo esc_html( gmdate( 'M j', strtotime( $s->start_date ) ) ); ?> – <?php echo esc_html( gmdate( 'M j, Y', strtotime( $s->end_date ) ) ); ?></small></td>
                        <td><?php echo esc_html( $s->current_enrolled ); ?></td>
                        <td><?php echo esc_html( $s->max_capacity ); ?></td>
                        <td><?php $sl = Sentry_Registration::spots_left( $s ); echo $sl <= 0 ? '<span class="sentry-badge cancelled">FULL</span>' : (int) $sl; ?></td>
                        <td><?php echo $s->location ? esc_html( $s->location ) : '—'; ?></td>
                        <td><a href="<?php echo esc_url( $base_url . '&edit_class=' . $cls->id . '&edit_session=' . $s->id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else : ?>
            <div class="sentry-empty-state"><p>No sessions yet. Click "+ Add Session" to create one.</p></div>
        <?php endif; ?>
    </div>

<?php endif; else : ?>
    <!-- ═══════════════════════════════════════════
         CLASS LIST
         ═══════════════════════════════════════════ -->
    <?php
    $all_classes = $wpdb->get_results(
        $wpdb->prepare( "SELECT c.*, COUNT(s.id) AS session_count, SUM(s.current_enrolled) AS total_enrolled, SUM(s.max_capacity) AS total_capacity
         FROM %i c LEFT JOIN %i s ON c.id = s.class_id
         GROUP BY c.id ORDER BY c.is_active DESC, c.category, c.title", $wpdb->sentry_classes, $wpdb->sentry_sessions )
    );
    ?>

    <div style="margin-bottom:16px;">
        <a href="<?php echo esc_url( $base_url . '&edit_class=new' ); ?>" class="sentry-btn sentry-btn-primary sentry-btn-sm">+ Add New Class</a>
    </div>

    <?php
    // Handle "new" class form
    if ( isset( $_GET['edit_class'] ) && $_GET['edit_class'] === 'new' ) :
    ?>
        <form method="post">
            <?php wp_nonce_field( 'sentry_edit_class', 'sentry_class_nonce' ); ?>
            <input type="hidden" name="class_id" value="0">
            <div class="sentry-settings-form">
                <h2>New Class</h2>
                <div class="sentry-form-row"><label>Title</label><input type="text" name="class_title" required style="width:400px;"></div>
                <div class="sentry-form-row"><label>Category</label><input type="text" name="class_category" placeholder="Ballet, Hip Hop, Jazz..." style="width:200px;"></div>
                <div class="sentry-form-row"><label>Description</label><textarea name="class_description" rows="3" style="max-width:500px;"></textarea></div>
                <div class="sentry-form-row"><label>Age Min</label><input type="number" name="class_age_min" min="0" max="99" style="width:80px;"></div>
                <div class="sentry-form-row"><label>Age Max</label><input type="number" name="class_age_max" min="0" max="99" style="width:80px;"></div>
                <div class="sentry-form-row"><label>Audition Required</label><label><input type="checkbox" name="class_audition"> Yes</label></div>
                <div class="sentry-form-row"><label>Active</label><label><input type="checkbox" name="class_active" checked> Yes</label></div>
                <?php do_action( 'sentry_class_form_rows', null ); ?>
                <div class="sentry-form-row"><label>Class Capacity</label><span><input type="number" name="class_capacity" min="0" max="200" placeholder="<?php echo (int) Sentry_Registration::default_capacity(); ?>" style="width:80px;"> places <small style="color:#888;">(leave empty for the studio default of <?php echo (int) Sentry_Registration::default_capacity(); ?>, set in Settings)</small></span></div>
                <?php if ( Sentry_Payments::mode() !== 'none' ) : // Fees (1.21.0) ?>
                <div class="sentry-form-row"><label>Price</label><span>$<input type="text" inputmode="decimal" name="class_price" class="sentry-fee" placeholder="0.00" style="width:90px;"> <input type="text" name="class_price_label" placeholder="per term" maxlength="60" style="width:140px;"> <small style="color:#888;">what families pay online (leave empty for no charge)</small></span></div>
                <div class="sentry-form-row"><label>Registration fee</label><span>$<input type="text" inputmode="decimal" name="class_registration_fee" class="sentry-fee" placeholder="0.00" style="width:90px;"><br><small class="sentry-fee-net" style="color:#555;"></small></span></div>
                <?php endif; ?>
                <?php if ( class_exists( 'Sentry_Instructors' ) && Sentry_Instructors::enabled() ) : $ins_list = Sentry_Instructors::all(); $ins_now = (int) ( 0 ); ?>
                <div class="sentry-form-row"><label>Instructor</label><span><select name="class_instructor" style="min-width:240px;"><option value="0">No instructor</option>
                    <?php foreach ( $ins_list as $ins ) : ?><option value="<?php echo (int) $ins->id; ?>" <?php selected( $ins_now, (int) $ins->id ); ?>><?php echo esc_html( $ins->name . ( (int) $ins->is_active ? '' : ' (hidden)' ) ); ?></option><?php endforeach; ?>
                    </select> <small style="color:#888;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-instructors' ) ); ?>">Manage instructors</a></small></span></div>
                <?php endif; ?>
            </div>
            <p>
                <button type="submit" name="sentry_save_class" class="sentry-btn sentry-btn-primary" style="padding:10px 32px;font-size:14px;">Create Class</button>
                <a href="<?php echo esc_url( $base_url ); ?>" class="sentry-btn sentry-btn-outline" style="padding:10px 24px;font-size:14px;">Cancel</a>
            </p>
        </form>
    <?php endif; ?>

    <div class="sentry-table-wrap">
        <div class="sentry-table-header"><h2>All Classes (<?php echo count( $all_classes ); ?>)</h2></div>
        <div class="sentry-table-filters">
            <input type="text" class="sentry-table-filter" data-col="1" placeholder="Search class..." style="min-width:200px;">
            <select class="sentry-table-filter" data-col="2" data-exact="1"><option value="">All categories</option><?php foreach ( array_unique( array_filter( wp_list_pluck( $all_classes, 'category' ) ) ) as $cat ) : ?><option value="<?php echo esc_attr( strtolower( $cat ) ); ?>"><?php echo esc_html( $cat ); ?></option><?php endforeach; ?></select>
            <select class="sentry-table-filter" data-col=".sentry-class-status" data-exact="1"><option value="">Active and inactive</option><option value="active">Active only</option><option value="inactive">Inactive only</option></select>
        </div>
        <form method="post" id="sentry-bulk-form">
        <?php wp_nonce_field( 'sentry_bulk_classes', 'sentry_bulk_nonce' ); ?>
        <div class="sentry-bulk-bar" id="sentry-bulk-bar">
            <div class="sentry-bulk-head"><strong id="sentry-bulk-count">No classes ticked</strong> <span>Tick classes in the list (or use the box in the header to tick every class shown), choose the changes, then press Apply. Anything left on "No change" stays as it is.</span></div>
            <div class="sentry-bulk-fields">
                <label>Ages <span class="sentry-bulk-ages"><input type="number" name="bulk_age_min" min="0" max="99" placeholder="from"> to <input type="number" name="bulk_age_max" min="0" max="99" placeholder="to"></span><small>Leave empty for no change</small></label>
                <label>Audition <select name="bulk_audition"><option value="">No change</option><option value="yes">Yes, required</option><option value="no">No</option></select></label>
                <?php do_action( 'sentry_class_bulk_fields' ); ?>
                <label>Class Capacity <span class="sentry-bulk-ages"><select name="bulk_cap_mode" data-sentry-toggle-next><option value="">No change</option><option value="default">Studio default (<?php echo (int) Sentry_Registration::default_capacity(); ?>)</option><option value="number">Set to</option></select><input type="number" name="bulk_cap" min="0" max="200" style="display:none;width:64px;"></span><small>0 = Full. Spots left are counted automatically</small></label>
                <label>Status <select name="bulk_status"><option value="">No change</option><option value="active">Active</option><option value="inactive">Inactive (hidden from the website)</option></select></label>
            </div>
            <div class="sentry-bulk-actions">
                <button type="submit" name="sentry_bulk_apply" value="1" class="sentry-btn sentry-btn-primary" id="sentry-bulk-apply" disabled>Apply to ticked classes</button>
                <span id="sentry-bulk-summary" class="sentry-bulk-summary"></span>
            </div>
        </div>
        <table class="sentry-table">
            <thead><tr><th style="width:28px;"><input type="checkbox" id="sentry-bulk-all" title="Tick every class shown" aria-label="Tick every class shown"></th><th>Title</th><th>Category</th><th>Ages</th><th>Audition</th><th>Sessions</th><th>Enrolled</th><?php do_action( 'sentry_class_list_head' ); ?><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ( $all_classes as $cls ) : ?>
                <tr>
                    <td><input type="checkbox" class="sentry-bulk-cb" name="bulk_ids[]" value="<?php echo (int) $cls->id; ?>" aria-label="Tick <?php echo esc_attr( $cls->title ); ?>"></td>
                    <td><strong><?php echo esc_html( $cls->title ); ?></strong></td>
                    <td><?php echo esc_html( $cls->category ); ?></td>
                    <td><?php echo esc_html( ( $cls->age_min !== null && $cls->age_max !== null ) ? ( $cls->age_min == $cls->age_max ? $cls->age_min : $cls->age_min . '–' . $cls->age_max ) : '—' ); ?></td>
                    <td><?php echo $cls->audition_required ? '<span class="sentry-badge yes">Yes</span>' : '—'; ?></td>
                    <td><?php echo (int) $cls->session_count; ?></td>
                    <td><?php
                        $en = (int) $cls->total_enrolled; $cap = (int) $cls->total_capacity;
                        $pct = $cap > 0 ? round( $en / $cap * 100 ) : 0;
                        echo esc_html( "{$en}/{$cap}" );
                        if ( $pct >= 100 ) echo ' <span class="sentry-badge cancelled">FULL</span>';
                        elseif ( $pct >= 80 ) echo ' <span class="sentry-badge waitlisted">' . (int) $pct . '%</span>';
                    ?></td>
                    <?php do_action( 'sentry_class_list_cell', $cls ); ?>
                    <td class="sentry-class-status"><span class="sentry-badge <?php echo $cls->is_active ? 'active' : 'inactive'; ?>"><?php echo $cls->is_active ? 'Active' : 'Inactive'; ?></span></td>
                    <td><a href="<?php echo esc_url( $base_url . '&edit_class=' . $cls->id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </form>
    </div>

    <!-- Weekly Schedule -->
    <?php $all_sessions = $wpdb->get_results( $wpdb->prepare( "SELECT s.*, c.title AS class_title, c.category FROM %i s JOIN %i c ON s.class_id = c.id ORDER BY s.day_of_week, s.start_time, s.sort_order, c.title", $wpdb->sentry_sessions, $wpdb->sentry_classes ) ); ?>
    <div class="sentry-table-wrap" style="margin-top:24px;">
        <div class="sentry-table-header"><h2>Weekly Schedule</h2></div>
        <p style="margin:0 0 10px;color:#666;font-size:13px;">This is the order shown on the website's class schedule: by start time. When classes start at the same time, use the <strong>&uarr; &darr;</strong> buttons to choose which is listed first.</p>
        <?php
        // How many classes share each day + start time (only those can be reordered).
        $tie = [];
        foreach ( $all_sessions as $s ) { $k = $s->day_of_week . '|' . $s->start_time; $tie[ $k ] = ( $tie[ $k ] ?? 0 ) + 1; }
        $pos = [];
        ?>
        <form method="post" id="sentry-move-form">
            <?php wp_nonce_field( 'sentry_move_session', 'sentry_move_nonce' ); ?>
            <input type="hidden" name="sentry_move_dir" value="">
        </form>
        <table class="sentry-table">
            <thead><tr><th>Day</th><th>Time</th><th>Class</th><th>Category</th><th>Enrolled</th><th>Capacity</th><th>Spots left</th><th>Location</th><th>Order</th></tr></thead>
            <tbody>
            <?php foreach ( $all_sessions as $s ) :
                $k = $s->day_of_week . '|' . $s->start_time;
                $pos[ $k ] = ( $pos[ $k ] ?? 0 ) + 1;
                $shared = $tie[ $k ] > 1; ?>
                <tr<?php echo $shared ? ' style="background:#fdf6fa;"' : ''; ?>>
                    <td><strong><?php echo esc_html( $days[ $s->day_of_week ] ?? '?' ); ?></strong></td>
                    <td><?php echo esc_html( gmdate( 'g:i A', strtotime( $s->start_time ) ) ); ?>–<?php echo esc_html( gmdate( 'g:i A', strtotime( $s->end_time ) ) ); ?></td>
                    <td><?php echo esc_html( $s->class_title ); ?></td>
                    <td><?php echo esc_html( $s->category ); ?></td>
                    <td><?php echo esc_html( $s->current_enrolled ); ?></td>
                    <td><?php echo esc_html( $s->max_capacity ); ?></td>
                    <td><?php $sl = Sentry_Registration::spots_left( $s ); echo $sl <= 0 ? '<span class="sentry-badge cancelled">FULL</span>' : (int) $sl; ?></td>
                    <td><?php echo $s->location ? esc_html( $s->location ) : '—'; ?></td>
                    <td style="white-space:nowrap;">
                        <?php if ( $shared ) : ?>
                            <button type="submit" form="sentry-move-form" name="sentry_move_session" value="<?php echo (int) $s->id; ?>" class="button button-small" title="List this class earlier"
                                data-sentry-move-dir="up" <?php disabled( $pos[ $k ] === 1 ); ?>>&uarr;</button>
                            <button type="submit" form="sentry-move-form" name="sentry_move_session" value="<?php echo (int) $s->id; ?>" class="button button-small" title="List this class later"
                                data-sentry-move-dir="down" <?php disabled( $pos[ $k ] === $tie[ $k ] ); ?>>&darr;</button>
                        <?php else : ?>
                            <span style="color:#bbb;">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
</div>

<?php $sentry_sc_groups = [ 'Classes and schedule' ]; include __DIR__ . '/shortcode-reference.php'; ?>


<?php Sentry_Inline::start(); ?>
(function () {
    var form = document.getElementById('sentry-bulk-form');
    if (!form) return;
    var all = document.getElementById('sentry-bulk-all'), bar = document.getElementById('sentry-bulk-bar'),
        count = document.getElementById('sentry-bulk-count'), apply = document.getElementById('sentry-bulk-apply'),
        sum = document.getElementById('sentry-bulk-summary');
    function boxes() { return Array.prototype.slice.call(form.querySelectorAll('.sentry-bulk-cb')); }
    function visible(cb) { return cb.closest('tr').style.display !== 'none'; }
    function val(n) { var e = form.querySelector('[name="' + n + '"]'); return e ? e.value : ''; }
    function changes() {
        var c = [];
        if (val('bulk_age_min') || val('bulk_age_max')) c.push('ages ' + (val('bulk_age_min') || 'same') + ' to ' + (val('bulk_age_max') || 'same'));
        if (val('bulk_audition')) c.push('audition ' + val('bulk_audition'));
        // 2.4.1: other plugins' bulk fields describe themselves: data-bulk-summary is a JSON map of value
        // to wording ("*" for any value, {v} for the value); hidden fields are skipped.
        Array.prototype.forEach.call(form.querySelectorAll('[data-bulk-summary]'), function (el) {
            if (!el.value || el.offsetParent === null) return;
            var m; try { m = JSON.parse(el.getAttribute('data-bulk-summary')); } catch (e) { return; }
            var t = m[el.value] || m['*'];
            if (t) c.push(String(t).replace('{v}', el.value));
        });
        if (val('bulk_cap_mode') === 'default') c.push('Class Capacity: studio default');
        if (val('bulk_cap_mode') === 'number' && val('bulk_cap') !== '') c.push('Class Capacity ' + val('bulk_cap') + (val('bulk_cap') === '0' ? ' (Full)' : ''));
        if (val('bulk_status')) c.push(val('bulk_status') === 'inactive' ? 'INACTIVE (hidden from the website)' : 'active');
        return c;
    }
    function refresh() {
        var ticked = boxes().filter(function (b) { return b.checked; }), n = ticked.length, c = changes();
        count.textContent = n ? n + ' class' + (n === 1 ? '' : 'es') + ' ticked' : 'No classes ticked';
        bar.classList.toggle('is-on', n > 0);
        apply.disabled = !(n && c.length);
        apply.textContent = n ? 'Apply to ' + n + ' class' + (n === 1 ? '' : 'es') : 'Apply to ticked classes';
        sum.textContent = n && c.length ? 'Will set ' + c.join(', ') + ' for ' + n + ' class' + (n === 1 ? '' : 'es') + '.' : '';
        sum.classList.toggle('is-warn', val('bulk_status') === 'inactive');
        var vis = boxes().filter(visible);
        all.checked = vis.length > 0 && vis.every(function (b) { return b.checked; });
        all.indeterminate = !all.checked && vis.some(function (b) { return b.checked; });
    }
    all.addEventListener('change', function () { boxes().forEach(function (b) { if (visible(b)) b.checked = all.checked; }); refresh(); });
    form.addEventListener('change', refresh);
    form.addEventListener('input', refresh);
    // Hidden (filtered out) rows are never changed: untick them before sending.
    form.addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.name !== 'sentry_bulk_apply') return;
        boxes().forEach(function (b) { if (!visible(b)) b.checked = false; });
    });
    document.addEventListener('keyup', function (e) { if (e.target.classList && e.target.classList.contains('sentry-table-filter')) setTimeout(refresh, 0); });
    document.addEventListener('change', function (e) { if (e.target.classList && e.target.classList.contains('sentry-table-filter')) setTimeout(refresh, 0); });
    refresh();
})();
<?php Sentry_Inline::script( 'sentry-classes-js2', [] ); ?>

<?php if ( Sentry_Payments::mode() === 'connect' ) : // 1.21.0: what the studio keeps from an online card payment ?>
<?php Sentry_Inline::start(); ?>
(function () {
    function cents(v) { v = String(v || '').replace(/[^0-9.]/g, ''); return v ? Math.round(parseFloat(v) * 100) : 0; }
    function fmt(c) { return '$' + (c / 100).toFixed(2); }
    document.querySelectorAll('form').forEach(function (form) {
        var out = form.querySelector('.sentry-fee-net'); if (!out) return;
        function upd() {
            var total = 0; form.querySelectorAll('.sentry-fee').forEach(function (i) { total += cents(i.value); });
            if (!total) { out.textContent = ''; return; }
            var stripe = Math.round(total * 0.029) + 30, ours = Math.round(total * <?php echo (int) Sentry_Pay_Client::fee_bps(); ?> / 10000);
            out.textContent = 'Families pay ' + fmt(total) + ' for this class. Paid by card, you receive about ' + fmt(total - stripe - ours) +
                ' after Stripe (2.9% + 30¢, ' + fmt(stripe) + ') and Studio Sentry (<?php echo esc_js( Sentry_Pay_Client::fee_label() ); ?>, ' + fmt(ours) + ').';
        }
        form.querySelectorAll('.sentry-fee').forEach(function (i) { i.addEventListener('input', upd); }); upd();
    });
})();
<?php Sentry_Inline::script( 'sentry-classes-js3', [] ); ?>
<?php endif; ?>
