<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts
global $wpdb;

$active_tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'current';
$filter_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
$filter_class  = isset( $_GET['class_id'] ) ? (int) $_GET['class_id'] : 0;
$edit_id       = isset( $_GET['edit'] ) ? (int) $_GET['edit'] : 0;
$edit_dancer   = isset( $_GET['edit_dancer'] ) ? (int) $_GET['edit_dancer'] : 0;
$delete_id     = isset( $_GET['delete'] ) ? (int) $_GET['delete'] : 0;
$merge_a       = isset( $_GET['merge_a'] ) ? (int) $_GET['merge_a'] : 0;
$merge_b       = isset( $_GET['merge_b'] ) ? (int) $_GET['merge_b'] : 0;

$base_url  = admin_url( 'admin.php?page=sentry-registrations' );
$days_list = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
$notice    = '';

// ─── Handle delete ─────────────────────────────────────
$del_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
if ( $delete_id && $del_nonce !== '' ) {
    // Delete registration
    if ( isset( $_GET['del_type'] ) && sanitize_key( wp_unslash( $_GET['del_type'] ) ) === 'student' && wp_verify_nonce( $del_nonce, 'sentry_delete_dancer_' . $delete_id ) ) {
        // Delete student + contacts + migration history
        // Remember which classes this student held seats in, so the spots are freed after the delete.
        // 1.16.1: count only the registrations that held a seat (not CANCELLED), for hand-set spots.
        $freed_sessions = $wpdb->get_results( $wpdb->prepare( "SELECT session_id, SUM( status <> 'CANCELLED' ) AS held FROM %i WHERE student_id = %d GROUP BY session_id", $wpdb->sentry_registrations, $delete_id ) );
        /**
         * Registrations about to be deleted (2.4.2).
         *
         * @param int[] $ids Registration IDs.
         */
        do_action( 'sentry_registrations_deleting', array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE student_id = %d", $wpdb->sentry_registrations, $delete_id ) ) ) );
        $wpdb->delete( $wpdb->sentry_contacts, [ 'student_id' => $delete_id ] );
        $wpdb->delete( $wpdb->sentry_registrations, [ 'student_id' => $delete_id ] );
        $wpdb->delete( $wpdb->sentry_student_answers, [ 'student_id' => $delete_id ] );   // 2.1.0
        $wpdb->delete( $wpdb->sentry_students, [ 'id' => $delete_id ] );
        foreach ( $freed_sessions as $fs ) {
            Sentry_Registration::recount_session( $fs->session_id );
            Sentry_Registration::adjust_hand_spots( $fs->session_id, (int) $fs->held );
        }
        $notice = '<div class="sentry-notice success">Student record deleted.</div>';
    } elseif ( wp_verify_nonce( $del_nonce, 'sentry_delete_reg_' . $delete_id ) ) {
        $freed = $wpdb->get_row( $wpdb->prepare( "SELECT session_id, status FROM %i WHERE id = %d", $wpdb->sentry_registrations, $delete_id ) );
        if ( $freed ) {
            /** This action is documented above (student delete). */
            do_action( 'sentry_registrations_deleting', [ (int) $delete_id ] );
        }
        $wpdb->delete( $wpdb->sentry_registrations, [ 'id' => $delete_id ] );
        if ( $freed ) {
            Sentry_Registration::recount_session( $freed->session_id );   // frees the spot
            if ( $freed->status !== 'CANCELLED' ) Sentry_Registration::adjust_hand_spots( $freed->session_id, 1 );   // 1.16.1
        }
        $notice = '<div class="sentry-notice success">Registration deleted.</div>';
    }
}

// ─── Handle merge save ────────────────────────────────
if ( isset( $_POST['sentry_merge_save'] ) && check_admin_referer( 'sentry_merge_dancers', 'sentry_merge_nonce' ) ) {
    $dancer_fields = [ 'first_name', 'last_name', 'birth_date', 'age', 'grade_as_sept', 'school_hours', 'physical_limitations', 'previous_training', 'referred_by' ];
    $contact_fields = [ 'email', 'street_address', 'city', 'state', 'zip', 'home_phone', 'parent1_name', 'parent1_cell_phone', 'parent1_work_phone', 'parent2_name', 'parent2_email', 'parent2_cell_phone', 'parent2_work_phone' ];
    $fields = [ 'survive_id' => 'id', 'archive_id' => 'id' ];
    foreach ( array_merge( $dancer_fields, $contact_fields ) as $f ) $fields += [ "pick_{$f}" => 'key', "{$f}_a" => $f === 'birth_date' ? 'date' : 'text', "{$f}_b" => $f === 'birth_date' ? 'date' : 'text' ];
    $in = Sentry_Guard::posted( $fields ); // nonce checked above
    // Every field of the record that stays is written, so each chosen value must be here.
    $need = [ 'survive_id', 'archive_id' ];
    foreach ( array_merge( $dancer_fields, $contact_fields ) as $f ) {
        $need[] = 'pick_' . $f;
        $need[] = $f . '_' . ( ( $in[ 'pick_' . $f ] ?? '' ) === 'b' ? 'b' : 'a' );
        if ( ! in_array( $in[ 'pick_' . $f ] ?? 'a', [ 'a', 'b' ], true ) ) unset( $in[ 'pick_' . $f ] );
    }
    $why = Sentry_Guard::refused( $in, $need );
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } else {
        $survive_id = (int) ( $in['survive_id'] ?? 0 );
        $archive_id = (int) ( $in['archive_id'] ?? 0 );

        if ( $survive_id && $archive_id && $survive_id !== $archive_id ) {
            // Build merged student record from chosen fields
            $dancer_update = [];
            foreach ( $dancer_fields as $f ) {
                $choice = ( $in[ 'pick_' . $f ] ?? 'a' ) === 'b' ? 'b' : 'a';
                $dancer_update[ $f ] = sanitize_text_field( $in[ $f . '_' . $choice ] ?? '' );
            }

            // Build merged contact
            $contact_update = [];
            foreach ( $contact_fields as $f ) {
                $choice = ( $in[ 'pick_' . $f ] ?? 'a' ) === 'b' ? 'b' : 'a';
                $contact_update[ $f ] = sanitize_text_field( $in[ $f . '_' . $choice ] ?? '' );
            }
            // 2.5.1: all or nothing, and two registrations for the same class become one (Sentry_Student_Merge)
            $merged = Sentry_Student_Merge::run( $survive_id, $archive_id, $dancer_update, $contact_update );
            if ( is_wp_error( $merged ) ) {
                /* translators: %s: the reason */
                $notice = '<div class="sentry-notice error">' . esc_html( sprintf( __( 'The records were not merged, and nothing was changed: %s.', 'studio-sentry' ), rtrim( $merged->get_error_message(), '.' ) ) ) . '</div>';
            } else {
                $notice = '<div class="sentry-notice success">Records merged successfully. Archived originals saved for reference.';
                /* translators: %s: class names */
                if ( $merged['joined'] ) $notice .= ' ' . esc_html( sprintf( __( 'Both were registered for %s, so those registrations are now one.', 'studio-sentry' ), implode( ', ', $merged['joined'] ) ) );
                $notice .= '</div>';
                /* translators: %s: class names */
                if ( $merged['payments'] ) $notice .= '<div class="sentry-notice warning">' . esc_html( sprintf( __( 'Both registrations for %s had an online payment. Check Payments: the family may have been charged, or asked to pay, twice.', 'studio-sentry' ), implode( ', ', $merged['payments'] ) ) ) . '</div>';
            }
            $edit_dancer = $survive_id; // Show the merged profile
        }
    }
}

// ─── Handle saves ──────────────────────────────────────
if ( isset( $_POST['sentry_save_registration'] ) && check_admin_referer( 'sentry_edit_reg', 'sentry_edit_nonce' ) ) {
    $in = Sentry_Guard::posted( [ // nonce checked above
        'reg_id' => 'id', 'reg_notes' => 'textarea', 'student_id' => 'id', 'dancer_first' => 'text', 'dancer_last' => 'text', 'dancer_dob' => 'date', 'dancer_age' => 'int', 'dancer_grade' => 'text', 'dancer_school_hours' => 'text', 'dancer_limitations' => 'textarea', 'dancer_training' => 'textarea', 'dancer_referred' => 'text',
        'contact_id' => 'id', 'contact_email' => 'email', 'contact_street' => 'text', 'contact_city' => 'text', 'contact_state' => 'text', 'contact_zip' => 'text', 'contact_home_phone' => 'text',
        'contact_parent1' => 'text', 'contact_parent1_cell' => 'text', 'contact_parent1_work' => 'text', 'contact_parent2' => 'text', 'contact_parent2_email' => 'email', 'contact_parent2_cell' => 'text', 'contact_parent2_work' => 'text',
    ] );
    $need = [ 'reg_id', 'reg_notes', 'student_id', 'dancer_first', 'dancer_last', 'dancer_dob', 'dancer_age', 'dancer_grade', 'dancer_school_hours', 'dancer_limitations', 'dancer_training', 'dancer_referred' ];
    if ( ! empty( $in['contact_id'] ) ) $need = array_merge( $need, [ 'contact_email', 'contact_street', 'contact_city', 'contact_state', 'contact_zip', 'contact_home_phone', 'contact_parent1', 'contact_parent1_cell', 'contact_parent1_work', 'contact_parent2', 'contact_parent2_email', 'contact_parent2_cell', 'contact_parent2_work' ] );
    $why = Sentry_Guard::refused( $in, $need );
    if ( $why === '' && ( trim( $in['dancer_first'] ) === '' || trim( $in['dancer_last'] ) === '' ) ) $why = 'Type the student\'s first and last name.';
    if ( $why === '' && $in['dancer_dob'] === '' ) $why = 'Type the student\'s date of birth.';
    foreach ( [ 'contact_email', 'contact_parent2_email' ] as $e ) {   // 2.5.2: a wrong address does not replace a saved one
        if ( $why === '' && trim( $in[ $e ] ?? '' ) !== '' && ! is_email( $in[ $e ] ) ) $why = 'Nothing was saved: ' . $in[ $e ] . ' is not a valid email address.';
    }
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } else {
        $reg_id = (int) ( $in['reg_id'] ?? 0 );
        $wpdb->update( $wpdb->sentry_students, [
            'first_name' => sanitize_text_field( ( $in['dancer_first'] ?? '' ) ), 'last_name' => sanitize_text_field( ( $in['dancer_last'] ?? '' ) ),
            'birth_date' => sanitize_text_field( ( $in['dancer_dob'] ?? '' ) ), 'age' => (int) ( $in['dancer_age'] ?? 0 ),
            'grade_as_sept' => sanitize_text_field( ( $in['dancer_grade'] ?? '' ) ), 'school_hours' => sanitize_text_field( ( $in['dancer_school_hours'] ?? '' ) ),
            'physical_limitations' => sanitize_textarea_field( ( $in['dancer_limitations'] ?? '' ) ), 'previous_training' => sanitize_textarea_field( ( $in['dancer_training'] ?? '' ) ),
            'referred_by' => sanitize_text_field( ( $in['dancer_referred'] ?? '' ) ),
        ], [ 'id' => (int) ( $in['student_id'] ?? 0 ) ] );
        $wpdb->update( $wpdb->sentry_contacts, [
            'email' => sanitize_email( ( $in['contact_email'] ?? '' ) ), 'street_address' => sanitize_text_field( ( $in['contact_street'] ?? '' ) ),
            'city' => sanitize_text_field( ( $in['contact_city'] ?? '' ) ), 'state' => sanitize_text_field( ( $in['contact_state'] ?? '' ) ),
            'zip' => sanitize_text_field( ( $in['contact_zip'] ?? '' ) ), 'home_phone' => sanitize_text_field( ( $in['contact_home_phone'] ?? '' ) ),
            'parent1_name' => sanitize_text_field( ( $in['contact_parent1'] ?? '' ) ), 'parent1_cell_phone' => sanitize_text_field( ( $in['contact_parent1_cell'] ?? '' ) ),
            'parent1_work_phone' => sanitize_text_field( ( $in['contact_parent1_work'] ?? '' ) ), 'parent2_name' => sanitize_text_field( ( $in['contact_parent2'] ?? '' ) ), 'parent2_email' => sanitize_email( ( $in['contact_parent2_email'] ?? '' ) ),
            'parent2_cell_phone' => sanitize_text_field( ( $in['contact_parent2_cell'] ?? '' ) ), 'parent2_work_phone' => sanitize_text_field( ( $in['contact_parent2_work'] ?? '' ) ),
        ], [ 'id' => (int) ( $in['contact_id'] ?? 0 ) ] );
        if ( $reg_id ) $wpdb->update( $wpdb->sentry_registrations, [ 'notes' => sanitize_textarea_field( ( $in['reg_notes'] ?? '' ) ) ], [ 'id' => $reg_id ] );
        $notice = '<div class="sentry-notice success">Record updated.</div>';
    }
}
if ( isset( $_POST['sentry_save_dancer'] ) && check_admin_referer( 'sentry_edit_dancer', 'sentry_dancer_nonce' ) ) {
    $in = Sentry_Guard::posted( [ // nonce checked above
        'student_id' => 'id', 'dancer_first' => 'text', 'dancer_last' => 'text', 'dancer_dob' => 'date', 'dancer_age' => 'int', 'dancer_grade' => 'text', 'dancer_school_hours' => 'text', 'dancer_limitations' => 'textarea', 'dancer_training' => 'textarea', 'dancer_referred' => 'text',
        'contact_id' => 'id', 'contact_email' => 'email', 'contact_street' => 'text', 'contact_city' => 'text', 'contact_state' => 'text', 'contact_zip' => 'text', 'contact_home_phone' => 'text',
        'contact_parent1' => 'text', 'contact_parent1_cell' => 'text', 'contact_parent1_work' => 'text', 'contact_parent2' => 'text', 'contact_parent2_email' => 'email', 'contact_parent2_cell' => 'text', 'contact_parent2_work' => 'text',
    ] );
    $need = [ 'student_id', 'dancer_first', 'dancer_last', 'dancer_dob', 'dancer_age', 'dancer_grade', 'dancer_school_hours', 'dancer_limitations', 'dancer_training', 'dancer_referred' ];
    if ( ! empty( $in['contact_id'] ) ) $need = array_merge( $need, [ 'contact_email', 'contact_street', 'contact_city', 'contact_state', 'contact_zip', 'contact_home_phone', 'contact_parent1', 'contact_parent1_cell', 'contact_parent1_work', 'contact_parent2', 'contact_parent2_email', 'contact_parent2_cell', 'contact_parent2_work' ] );
    $why = Sentry_Guard::refused( $in, $need );
    if ( $why === '' && ( trim( $in['dancer_first'] ) === '' || trim( $in['dancer_last'] ) === '' ) ) $why = 'Type the student\'s first and last name.';
    if ( $why === '' && $in['dancer_dob'] === '' ) $why = 'Type the student\'s date of birth.';
    foreach ( [ 'contact_email', 'contact_parent2_email' ] as $e ) {   // 2.5.2: a wrong address does not replace a saved one
        if ( $why === '' && trim( $in[ $e ] ?? '' ) !== '' && ! is_email( $in[ $e ] ) ) $why = 'Nothing was saved: ' . $in[ $e ] . ' is not a valid email address.';
    }
    if ( $why !== '' ) {
        $notice = '<div class="sentry-notice error">' . esc_html( $why ) . '</div>';
    } else {
        $did = (int) ( $in['student_id'] ?? 0 );
        $wpdb->update( $wpdb->sentry_students, [
            'first_name' => sanitize_text_field( ( $in['dancer_first'] ?? '' ) ), 'last_name' => sanitize_text_field( ( $in['dancer_last'] ?? '' ) ),
            'birth_date' => sanitize_text_field( ( $in['dancer_dob'] ?? '' ) ), 'age' => (int) ( $in['dancer_age'] ?? 0 ),
            'grade_as_sept' => sanitize_text_field( ( $in['dancer_grade'] ?? '' ) ), 'school_hours' => sanitize_text_field( ( $in['dancer_school_hours'] ?? '' ) ),
            'physical_limitations' => sanitize_textarea_field( ( $in['dancer_limitations'] ?? '' ) ), 'previous_training' => sanitize_textarea_field( ( $in['dancer_training'] ?? '' ) ),
            'referred_by' => sanitize_text_field( ( $in['dancer_referred'] ?? '' ) ),
        ], [ 'id' => $did ] );
        $cid = (int) ( $in['contact_id'] ?? 0 );
        if ( $cid ) {
            $wpdb->update( $wpdb->sentry_contacts, [
                'email' => sanitize_email( ( $in['contact_email'] ?? '' ) ), 'street_address' => sanitize_text_field( ( $in['contact_street'] ?? '' ) ),
                'city' => sanitize_text_field( ( $in['contact_city'] ?? '' ) ), 'state' => sanitize_text_field( ( $in['contact_state'] ?? '' ) ),
                'zip' => sanitize_text_field( ( $in['contact_zip'] ?? '' ) ), 'home_phone' => sanitize_text_field( ( $in['contact_home_phone'] ?? '' ) ),
                'parent1_name' => sanitize_text_field( ( $in['contact_parent1'] ?? '' ) ), 'parent1_cell_phone' => sanitize_text_field( ( $in['contact_parent1_cell'] ?? '' ) ),
                'parent1_work_phone' => sanitize_text_field( ( $in['contact_parent1_work'] ?? '' ) ), 'parent2_name' => sanitize_text_field( ( $in['contact_parent2'] ?? '' ) ), 'parent2_email' => sanitize_email( ( $in['contact_parent2_email'] ?? '' ) ),
                'parent2_cell_phone' => sanitize_text_field( ( $in['contact_parent2_cell'] ?? '' ) ), 'parent2_work_phone' => sanitize_text_field( ( $in['contact_parent2_work'] ?? '' ) ),
            ], [ 'id' => $cid ] );
        }
        $notice = '<div class="sentry-notice success">Student record updated.</div>';
    }
}

// ─── Counts ────────────────────────────────────────────
$counts = [
    'all' => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_registrations ) ),
    'PENDING' => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'PENDING'", $wpdb->sentry_registrations ) ),
    'CONFIRMED' => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'CONFIRMED'", $wpdb->sentry_registrations ) ),
    'WAITLISTED' => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'WAITLISTED'", $wpdb->sentry_registrations ) ),
    'CANCELLED' => $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'CANCELLED'", $wpdb->sentry_registrations ) ),
];
$dancer_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $wpdb->sentry_students ) );
$classes = $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM %i WHERE is_active = 1 ORDER BY title", $wpdb->sentry_classes ) );

// ─── Helpers ───────────────────────────────────────────
function sentry_render_edit_fields( $student, $contact, $reg = null ) { ?>
    <input type="hidden" name="student_id" value="<?php echo (int) $student->id; ?>">
    <input type="hidden" name="contact_id" value="<?php echo (int) ( $contact ? $contact->id : 0 ); ?>">
    <?php if ( $reg ) : ?><input type="hidden" name="reg_id" value="<?php echo (int) $reg->id; ?>"><?php endif; ?>
    <div class="sentry-settings-form">
        <h2>Student Information</h2>
        <div class="sentry-form-row"><label>First Name</label><input type="text" name="dancer_first" value="<?php echo esc_attr( $student->first_name ); ?>" required></div>
        <div class="sentry-form-row"><label>Last Name</label><input type="text" name="dancer_last" value="<?php echo esc_attr( $student->last_name ); ?>" required></div>
        <div class="sentry-form-row"><label>Date of Birth</label><input type="date" name="dancer_dob" value="<?php echo esc_attr( $student->birth_date ); ?>" required></div>
        <div class="sentry-form-row"><label>Age</label><input type="number" name="dancer_age" value="<?php echo (int) $student->age; ?>" style="width:80px;"></div>
        <div class="sentry-form-row"><label>Grade (as of Sept)</label><input type="text" name="dancer_grade" value="<?php echo esc_attr( $student->grade_as_sept ); ?>"></div>
        <div class="sentry-form-row"><label>School Hours</label><input type="text" name="dancer_school_hours" value="<?php echo esc_attr( $student->school_hours ); ?>"></div>
        <div class="sentry-form-row"><label>Physical Limitations</label><textarea name="dancer_limitations" rows="2" style="max-width:400px;"><?php echo esc_textarea( $student->physical_limitations ); ?></textarea></div>
        <div class="sentry-form-row"><label>Previous Training</label><textarea name="dancer_training" rows="2" style="max-width:400px;"><?php echo esc_textarea( $student->previous_training ); ?></textarea></div>
        <div class="sentry-form-row"><label>Referred By</label><input type="text" name="dancer_referred" value="<?php echo esc_attr( $student->referred_by ); ?>"></div>
    </div>
    <?php if ( $contact ) : ?>
    <div class="sentry-settings-form">
        <h2>Contact Information</h2>
        <div class="sentry-form-row"><label>Email</label><input type="email" name="contact_email" value="<?php echo esc_attr( $contact->email ); ?>" required></div>
        <div class="sentry-form-row"><label>Street Address</label><input type="text" name="contact_street" value="<?php echo esc_attr( $contact->street_address ); ?>"></div>
        <div class="sentry-form-row"><label>City</label><input type="text" name="contact_city" value="<?php echo esc_attr( $contact->city ); ?>"></div>
        <div class="sentry-form-row"><label>State</label><input type="text" name="contact_state" value="<?php echo esc_attr( $contact->state ); ?>" style="width:80px;"></div>
        <div class="sentry-form-row"><label>Zip</label><input type="text" name="contact_zip" value="<?php echo esc_attr( $contact->zip ); ?>" style="width:120px;"></div>
        <div class="sentry-form-row"><label>Home Phone</label><input type="text" name="contact_home_phone" value="<?php echo esc_attr( $contact->home_phone ); ?>"></div>
        <h3 style="margin:20px 0 12px; font-size:14px; color:#555;">Parent / Guardian #1</h3>
        <div class="sentry-form-row"><label>Name</label><input type="text" name="contact_parent1" value="<?php echo esc_attr( $contact->parent1_name ); ?>"></div>
        <div class="sentry-form-row"><label>Cell Phone</label><input type="text" name="contact_parent1_cell" value="<?php echo esc_attr( $contact->parent1_cell_phone ); ?>"></div>
        <div class="sentry-form-row"><label>Work Phone</label><input type="text" name="contact_parent1_work" value="<?php echo esc_attr( $contact->parent1_work_phone ); ?>"></div>
        <h3 style="margin:20px 0 12px; font-size:14px; color:#555;">Parent / Guardian #2</h3>
        <div class="sentry-form-row"><label>Name</label><input type="text" name="contact_parent2" value="<?php echo esc_attr( $contact->parent2_name ); ?>"></div>
        <div class="sentry-form-row"><label>Email</label><input type="email" name="contact_parent2_email" value="<?php echo esc_attr( $contact->parent2_email ?? '' ); ?>"></div>
        <div class="sentry-form-row"><label>Cell Phone</label><input type="text" name="contact_parent2_cell" value="<?php echo esc_attr( $contact->parent2_cell_phone ); ?>"></div>
        <div class="sentry-form-row"><label>Work Phone</label><input type="text" name="contact_parent2_work" value="<?php echo esc_attr( $contact->parent2_work_phone ); ?>"></div>
    </div>
    <?php endif;
    // 2.1.0: emergency contact and other answers from the registration form (as submitted)
    $answers = Sentry_Fields::get_answers( $student->id, ( $reg && $contact ) ? $contact->id : null );   // student view: the latest
    ?>
    <div class="sentry-settings-form">
        <h2><?php esc_html_e( 'Emergency Contact', 'studio-sentry' ); ?></h2>
        <?php if ( ! empty( $answers['self_registered'] ) ) : ?>
            <p style="margin:-6px 0 12px;"><span style="font-size:12px; background:#E3F2FD; color:#1565C0; padding:3px 10px; border-radius:10px;"><?php esc_html_e( 'Adult student, registered themselves (Parent / Guardian #1 is the student)', 'studio-sentry' ); ?></span></p>
        <?php endif; ?>
        <?php if ( ( $answers['emergency_name'] ?? '' ) === '' ) : ?>
            <p style="color:#888; font-size:13px;"><?php esc_html_e( 'None on file. Registrations made before Studio Sentry 2.1.0 did not ask for one.', 'studio-sentry' ); ?></p>
        <?php else : ?>
            <div class="sentry-form-row"><label><?php esc_html_e( 'Name', 'studio-sentry' ); ?></label><span><?php echo esc_html( $answers['emergency_name'] ); ?></span></div>
            <div class="sentry-form-row"><label><?php esc_html_e( 'Phone', 'studio-sentry' ); ?></label><span><?php echo esc_html( $answers['emergency_phone'] ?? '' ); ?></span></div>
            <div class="sentry-form-row"><label><?php esc_html_e( 'Relationship', 'studio-sentry' ); ?></label><span><?php echo esc_html( $answers['emergency_relationship'] ?? '' ); ?></span></div>
        <?php endif;
        ?>
    </div>
    <?php
    // Answers to questions a studio-type pack added; health answers in their own box (2.3.0)
    $groups = [ 'other' => [], 'health' => [] ];
    foreach ( Sentry_Fields::all() as $f ) {
        if ( $f['storage'] !== 'answer' || $f['step'] === 'emergency' || ! isset( $answers[ $f['key'] ] ) ) continue;
        $groups[ $f['sensitive'] ? 'health' : 'other' ][] = [ $f['label'], Sentry_Fields::display_value( $f, $answers[ $f['key'] ] ) ];
    }
    $badges = Sentry_Fields::badges( $answers );
    if ( $badges && ! $groups['other'] ) $groups['other'] = [];
    $titles = [ 'other' => __( 'More About the Student', 'studio-sentry' ), 'health' => __( 'Health Information', 'studio-sentry' ) ];
    foreach ( $groups as $g => $rows ) :
        if ( ! $rows && ! ( $g === 'other' && $badges ) ) continue; ?>
    <div class="sentry-settings-form"<?php if ( $g === 'health' ) echo ' style="border-left:4px solid #C62828;"'; ?>>
        <h2><?php echo esc_html( $titles[ $g ] ); ?></h2>
        <?php if ( $g === 'health' ) : ?><p style="margin:-6px 0 12px; color:#666; font-size:12px;"><?php esc_html_e( 'Private: share only with the instructors who need it.', 'studio-sentry' ); ?></p><?php endif; ?>
        <?php if ( $g === 'other' && $badges ) : ?><p style="margin:-6px 0 12px;"><?php foreach ( $badges as $b ) echo '<span style="display:inline-block;font-size:12px;background:#FFF3E0;color:#8A4B00;padding:2px 9px;border-radius:10px;margin:0 6px 4px 0;">' . esc_html( $b ) . '</span>'; ?></p><?php endif; ?>
        <?php foreach ( $rows as $r ) echo '<div class="sentry-form-row"><label>' . esc_html( $r[0] ) . '</label><span>' . esc_html( $r[1] ) . '</span></div>'; ?>
    </div>
    <?php endforeach; ?>
    <?php
    if ( $reg ) : ?>
    <div class="sentry-settings-form"><h2>Registration Notes</h2>
        <div class="sentry-form-row"><label>Notes</label><textarea name="reg_notes" rows="3" style="max-width:400px;"><?php echo esc_textarea( $reg->notes ); ?></textarea></div>
    </div>
    <?php endif;
}

function sentry_render_student_profile( $student_id ) {
    global $wpdb;
    $days_map = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
    $history = []; // Migration history was Center Stage-specific; not present in Studio Sentry
    $current_regs = $wpdb->get_results( $wpdb->prepare( "SELECT r.status, c.title AS class_title, c.category, s.day_of_week, s.start_time, s.end_time FROM %i r JOIN %i s ON r.session_id = s.id JOIN %i c ON s.class_id = c.id WHERE r.student_id = %d ORDER BY s.day_of_week", $wpdb->sentry_registrations, $wpdb->sentry_sessions, $wpdb->sentry_classes, $student_id ) );
    $merge_logs = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE surviving_dancer_id = %d ORDER BY created_at DESC", $wpdb->sentry_merge_log, $student_id ) );
    $first_year = ! empty( $history ) ? $history[0]->registration_year : null;
    $total_years = ! empty( $history ) ? count( array_unique( array_column( $history, 'registration_year' ) ) ) : 0;
    if ( empty( $history ) && empty( $current_regs ) && empty( $merge_logs ) ) return;
    ?>
    <div class="sentry-settings-form" style="border-left: 4px solid #7C3AED;">
        <h2 style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            Student Profile
            <?php if ( $first_year ) : ?>
                <span style="font-size:12px; font-weight:400; background:#FFF0F6; color:#7C3AED; padding:4px 12px; border-radius:12px;">Member since <?php echo esc_html( $first_year ); ?></span>
                <span style="font-size:12px; font-weight:400; background:#E3F2FD; color:#1565C0; padding:4px 12px; border-radius:12px;"><?php echo (int) $total_years; ?> year<?php echo $total_years !== 1 ? 's' : ''; ?> at the studio</span>
            <?php endif; ?>
        </h2>
        <?php if ( ! empty( $current_regs ) ) : ?>
            <h3 style="font-size:13px; font-weight:600; color:#2E7D32; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px;">Current Registrations</h3>
            <table style="width:100%; border-collapse:collapse; font-size:13px; margin-bottom:20px;">
                <?php foreach ( $current_regs as $cr ) : ?>
                    <tr style="border-bottom:1px solid #f0f0f0;">
                        <td style="padding:6px 12px; font-weight:600;"><?php echo esc_html( $cr->class_title ); ?></td>
                        <td style="padding:6px 12px; color:#888;"><?php echo esc_html( $cr->category ); ?></td>
                        <td style="padding:6px 12px; color:#555;"><?php echo esc_html( $days_map[ $cr->day_of_week ] ?? '' ); ?> <?php echo esc_html( gmdate( 'g:i', strtotime( $cr->start_time ) ) ); ?>–<?php echo esc_html( gmdate( 'g:i A', strtotime( $cr->end_time ) ) ); ?></td>
                        <td style="padding:6px 12px;"><span class="sentry-badge <?php echo esc_attr( strtolower( $cr->status ) ); ?>"><?php echo esc_html( $cr->status ); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
        <?php if ( ! empty( $history ) ) : ?>
            <h3 style="font-size:13px; font-weight:600; color:#1565C0; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:8px;">Class History</h3>
            <?php
            $by_year = []; foreach ( $history as $h ) $by_year[ $h->registration_year ][] = $h;
            foreach ( $by_year as $year => $records ) : ?>
                <div style="margin-bottom:12px;">
                    <span class="sentry-badge" style="background:#E3F2FD; color:#1565C0;"><?php echo esc_html( $year ); ?></span>
                    <?php foreach ( $records as $rec ) :
                        $sel = $rec->class_selections;
                        if ( $sel && $sel !== 'No classes selected' && $sel !== 'Registration on file' ) :
                            foreach ( explode( ';', $sel ) as $part ) :
                                $clean = trim( preg_replace( '/\s*\(ID:\d+\)/', '', $part ) );
                                if ( ! $clean ) continue;
                                if ( strpos( $clean, ' — ' ) !== false ) :
                                    list( $cname, $dt ) = explode( ' — ', $clean, 2 ); ?>
                            <div style="font-size:13px; padding:2px 0 2px 24px;"><strong><?php echo esc_html( $cname ); ?></strong> <span style="color:#888;">— <?php echo esc_html( $dt ); ?></span></div>
                    <?php   else : ?>
                            <div style="font-size:13px; padding:2px 0 2px 24px;"><?php echo esc_html( $clean ); ?></div>
                    <?php   endif; endforeach;
                        elseif ( $sel === 'Registration on file' ) : ?>
                            <div style="font-size:13px; padding:2px 0 2px 24px; color:#999; font-style:italic;">Registration on file — class details not recorded</div>
                    <?php endif; endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if ( ! empty( $merge_logs ) ) : ?>
            <h3 style="font-size:13px; font-weight:600; color:#888; text-transform:uppercase; letter-spacing:0.5px; margin:16px 0 8px;">Merged Records</h3>
            <?php foreach ( $merge_logs as $ml ) :
                $archived = json_decode( $ml->archived_dancer_data, true );
                $archived_contact = json_decode( $ml->archived_contact_data, true );
            ?>
                <div style="font-size:12px; padding:8px 12px; background:#FAFAFA; border:1px solid #f0f0f0; border-radius:6px; margin-bottom:8px;">
                    <strong>Archived record #<?php echo (int) $ml->archived_dancer_id; ?></strong> — merged on <?php echo esc_html( gmdate( 'M j, Y', strtotime( $ml->created_at ) ) ); ?> by <?php echo esc_html( $ml->merged_by ); ?>
                    <div style="margin-top:4px; color:#666;">
                        <?php echo esc_html( ($archived['first_name'] ?? '') . ' ' . ($archived['last_name'] ?? '') ); ?>
                        | DOB: <?php echo esc_html( $archived['birth_date'] ?? '' ); ?>
                        <?php if ( $archived_contact ) : ?>
                            | Email: <?php echo esc_html( $archived_contact['email'] ?? '' ); ?>
                            | Parent: <?php echo esc_html( $archived_contact['parent1_name'] ?? '' ); ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}
?>

<div class="wrap sentry-admin-wrap">
    <h1>Registrations</h1>
    <?php echo wp_kses_post( $notice ); ?>

    <div class="sentry-notice info" style="font-size:14px; line-height:1.8;">
        <strong>👥 Manage Student Registrations</strong><br>
        <strong>Current Registrants</strong> — students who have submitted a full registration. Change their status to Confirmed, Waitlisted, or Cancelled (an email is sent automatically).<br>
        <strong>View All</strong> — every student in the system. Click a name to see their profile and history.
    </div>

<?php
// ═══════════════════════════════════════════
// MERGE COMPARISON SCREEN
// ═══════════════════════════════════════════
if ( $merge_a && $merge_b && $merge_a !== $merge_b ) :
    $da = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_students, $merge_a ) );
    $db = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_students, $merge_b ) );
    $ca = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE student_id = %d LIMIT 1", $wpdb->sentry_contacts, $merge_a ) );
    $cb = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE student_id = %d LIMIT 1", $wpdb->sentry_contacts, $merge_b ) );

    if ( $da && $db ) :
?>
    <a href="<?php echo esc_url( $base_url . '&tab=students' ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="margin-bottom:16px;display:inline-block;">← Back to All Students</a>

    <div class="sentry-notice info">
        <strong>Merge Records:</strong> Select which value to keep for each field. The unchosen record will be archived.
        All registration history and class records from both students will be combined into the surviving record.
    </div>

    <form method="post">
        <?php wp_nonce_field( 'sentry_merge_dancers', 'sentry_merge_nonce' ); ?>
        <input type="hidden" name="survive_id" value="<?php echo (int) $merge_a; ?>" id="sentry-survive-id">
        <input type="hidden" name="archive_id" value="<?php echo (int) $merge_b; ?>" id="sentry-archive-id">

        <div class="sentry-settings-form">
            <h2>Student Information</h2>
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead>
                    <tr style="background:#F0ECF0;">
                        <th style="padding:10px 12px; text-align:left; width:160px;">Field</th>
                        <th style="padding:10px 12px; text-align:left;">Record A (ID: <?php echo (int) $merge_a; ?>)</th>
                        <th style="padding:10px 12px; text-align:left;">Record B (ID: <?php echo (int) $merge_b; ?>)</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $dancer_fields = [
                    'first_name' => 'First Name', 'last_name' => 'Last Name', 'birth_date' => 'Date of Birth',
                    'age' => 'Age', 'grade_as_sept' => 'Grade', 'school_hours' => 'School Hours',
                    'physical_limitations' => 'Limitations', 'previous_training' => 'Training', 'referred_by' => 'Referred By',
                ];
                foreach ( $dancer_fields as $field => $label ) :
                    $va = $da->$field ?? '';
                    $vb = $db->$field ?? '';
                    $diff = ( trim( $va ) !== trim( $vb ) );
                ?>
                    <tr style="border-bottom:1px solid #f0f0f0; <?php echo $diff ? 'background:#FFFDE7;' : ''; ?>">
                        <td style="padding:8px 12px; font-weight:600; color:#555;"><?php echo esc_html( $label ); ?></td>
                        <td style="padding:8px 12px;">
                            <label style="cursor:pointer;"><input type="radio" name="pick_<?php echo esc_attr( $field ); ?>" value="a" checked>
                            <input type="hidden" name="<?php echo esc_attr( $field ); ?>_a" value="<?php echo esc_attr( $va ); ?>">
                            <?php echo esc_html( $va ?: '(empty)' ); ?></label>
                        </td>
                        <td style="padding:8px 12px;">
                            <label style="cursor:pointer;"><input type="radio" name="pick_<?php echo esc_attr( $field ); ?>" value="b">
                            <input type="hidden" name="<?php echo esc_attr( $field ); ?>_b" value="<?php echo esc_attr( $vb ); ?>">
                            <?php echo esc_html( $vb ?: '(empty)' ); ?></label>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="sentry-settings-form">
            <h2>Contact Information</h2>
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                <thead>
                    <tr style="background:#F0ECF0;">
                        <th style="padding:10px 12px; text-align:left; width:160px;">Field</th>
                        <th style="padding:10px 12px; text-align:left;">Record A</th>
                        <th style="padding:10px 12px; text-align:left;">Record B</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $contact_fields = [
                    'email' => 'Email', 'street_address' => 'Address', 'city' => 'City', 'state' => 'State', 'zip' => 'Zip',
                    'home_phone' => 'Home Phone', 'parent1_name' => 'Parent 1 Name', 'parent1_cell_phone' => 'Parent 1 Cell',
                    'parent1_work_phone' => 'Parent 1 Work', 'parent2_name' => 'Parent 2 Name', 'parent2_email' => 'Parent 2 Email',
                    'parent2_cell_phone' => 'Parent 2 Cell', 'parent2_work_phone' => 'Parent 2 Work',
                ];
                foreach ( $contact_fields as $field => $label ) :
                    $va = $ca->$field ?? '';
                    $vb = $cb->$field ?? '';
                    $diff = ( trim( $va ) !== trim( $vb ) );
                ?>
                    <tr style="border-bottom:1px solid #f0f0f0; <?php echo $diff ? 'background:#FFFDE7;' : ''; ?>">
                        <td style="padding:8px 12px; font-weight:600; color:#555;"><?php echo esc_html( $label ); ?></td>
                        <td style="padding:8px 12px;">
                            <label style="cursor:pointer;"><input type="radio" name="pick_<?php echo esc_attr( $field ); ?>" value="a" checked>
                            <input type="hidden" name="<?php echo esc_attr( $field ); ?>_a" value="<?php echo esc_attr( $va ); ?>">
                            <?php echo esc_html( $va ?: '(empty)' ); ?></label>
                        </td>
                        <td style="padding:8px 12px;">
                            <label style="cursor:pointer;"><input type="radio" name="pick_<?php echo esc_attr( $field ); ?>" value="b">
                            <input type="hidden" name="<?php echo esc_attr( $field ); ?>_b" value="<?php echo esc_attr( $vb ); ?>">
                            <?php echo esc_html( $vb ?: '(empty)' ); ?></label>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div style="margin-top:20px; display:flex; gap:12px;">
            <button type="submit" name="sentry_merge_save" class="sentry-btn sentry-btn-primary" style="padding:12px 32px; font-size:14px;" data-sentry-confirm="This will merge these two records. The archived original will be saved for reference. Continue?">Merge Records</button>
            <a href="<?php echo esc_url( $base_url . '&tab=students' ); ?>" class="sentry-btn sentry-btn-outline" style="padding:12px 24px; font-size:14px;">Cancel</a>
        </div>
    </form>
<?php endif;

// ═══════════════════════════════════════════
// EDIT REGISTRATION
// ═══════════════════════════════════════════
elseif ( $edit_id ) :
    $reg = $wpdb->get_row( $wpdb->prepare(
        "SELECT r.*, d.first_name, d.last_name, s.day_of_week, s.start_time, s.end_time, c.title AS class_title
         FROM %i r JOIN %i d ON r.student_id = d.id JOIN %i s ON r.session_id = s.id JOIN %i c ON s.class_id = c.id WHERE r.id = %d",
        $wpdb->sentry_registrations, $wpdb->sentry_students, $wpdb->sentry_sessions, $wpdb->sentry_classes, $edit_id
    ) );
    if ( $reg ) :
        $student = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_students, $reg->student_id ) );
        $contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_contacts, $reg->contact_id ) );
?>
    <a href="<?php echo esc_url( $base_url . '&tab=current' ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="margin-bottom:16px;display:inline-block;">← Back</a>
    <?php sentry_render_student_profile( $student->id ); ?>
    <form method="post">
        <?php wp_nonce_field( 'sentry_edit_reg', 'sentry_edit_nonce' ); sentry_render_edit_fields( $student, $contact, $reg ); ?>
        <p><button type="submit" name="sentry_save_registration" class="sentry-btn sentry-btn-primary" style="padding:10px 32px;">Save Changes</button>
        <a href="<?php echo esc_url( $base_url . '&tab=current' ); ?>" class="sentry-btn sentry-btn-outline" style="padding:10px 24px;">Cancel</a></p>
    </form>
<?php endif;

// ═══════════════════════════════════════════
// EDIT/VIEW STUDENT
// ═══════════════════════════════════════════
elseif ( $edit_dancer ) :
    $student = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", $wpdb->sentry_students, $edit_dancer ) );
    $contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE student_id = %d LIMIT 1", $wpdb->sentry_contacts, $edit_dancer ) );
    if ( $student ) :
?>
    <a href="<?php echo esc_url( $base_url . '&tab=students' ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="margin-bottom:16px;display:inline-block;">← Back</a>
    <?php sentry_render_student_profile( $student->id ); ?>
    <form method="post">
        <?php wp_nonce_field( 'sentry_edit_dancer', 'sentry_dancer_nonce' ); sentry_render_edit_fields( $student, $contact ); ?>
        <p><button type="submit" name="sentry_save_dancer" class="sentry-btn sentry-btn-primary" style="padding:10px 32px;">Save Changes</button>
        <a href="<?php echo esc_url( $base_url . '&tab=students' ); ?>" class="sentry-btn sentry-btn-outline" style="padding:10px 24px;">Cancel</a></p>
    </form>
<?php endif;

// ═══════════════════════════════════════════
// TAB VIEW
// ═══════════════════════════════════════════
else :
?>
    <div style="margin-bottom:16px; border-bottom:2px solid #e0e0e0; display:flex; gap:0;">
        <a href="<?php echo esc_url( $base_url . '&tab=current' ); ?>" style="padding:10px 20px; font-size:14px; font-weight:<?php echo $active_tab === 'current' ? '700' : '400'; ?>; color:<?php echo $active_tab === 'current' ? '#7C3AED' : '#888'; ?>; text-decoration:none; border-bottom:<?php echo $active_tab === 'current' ? '3px solid #7C3AED' : '3px solid transparent'; ?>; margin-bottom:-2px;">Current Registrants (<?php echo (int) $counts['all']; ?>)</a>
        <a href="<?php echo esc_url( $base_url . '&tab=students' ); ?>" style="padding:10px 20px; font-size:14px; font-weight:<?php echo $active_tab === 'students' ? '700' : '400'; ?>; color:<?php echo $active_tab === 'students' ? '#7C3AED' : '#888'; ?>; text-decoration:none; border-bottom:<?php echo $active_tab === 'students' ? '3px solid #7C3AED' : '3px solid transparent'; ?>; margin-bottom:-2px;">View All (<?php echo (int) $dancer_count; ?>)</a>
    </div>

<?php if ( $active_tab === 'current' ) : ?>
    <div style="margin-bottom:16px;">
        <a href="<?php echo esc_url( $base_url . '&tab=current' ); ?>" class="sentry-btn <?php echo !$filter_status ? 'sentry-btn-primary' : 'sentry-btn-outline'; ?> sentry-btn-sm">All (<?php echo (int) $counts['all']; ?>)</a>
        <?php foreach ( [ 'PENDING', 'CONFIRMED', 'WAITLISTED', 'CANCELLED' ] as $s ) : ?>
            <a href="<?php echo esc_url( $base_url . '&tab=current&status=' . $s ); ?>" class="sentry-btn <?php echo $filter_status === $s ? 'sentry-btn-primary' : 'sentry-btn-outline'; ?> sentry-btn-sm"><?php echo esc_html( ucfirst( strtolower( $s ) ) ); ?> (<?php echo (int) $counts[ $s ]; ?>)</a>
        <?php endforeach; ?>
    </div>
    <?php

    // ─── Sorting (Item 2): sortable Name / Class / Submitted ───
    $orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'date';
    $order   = ( isset( $_GET['order'] ) && strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) === 'asc' ) ? 'ASC' : 'DESC';
    $orderby_map = [
        'name'  => [ 'last_name', 'first_name' ],
        'class' => [ 'class_title', 'class_title' ],
        'date'  => [ 'created_at', 'created_at' ],
    ];
    if ( ! isset( $orderby_map[ $orderby ] ) ) $orderby = 'date';
    $order_cols = $orderby_map[ $orderby ];

    // Helper to build a sortable header link with arrow indicator
    $sort_link = function( $col, $label ) use ( $orderby, $order, $base_url, $filter_status, $filter_class ) {
        $next = ( $orderby === $col && $order === 'ASC' ) ? 'desc' : 'asc';
        $arrow = '';
        if ( $orderby === $col ) $arrow = $order === 'ASC' ? ' ▲' : ' ▼';
        $url = $base_url . '&tab=current&orderby=' . $col . '&order=' . $next;
        if ( $filter_status ) $url .= '&status=' . urlencode( $filter_status );
        if ( $filter_class ) $url .= '&class_id=' . (int) $filter_class;
        return '<a href="' . esc_url( $url ) . '" style="color:inherit; text-decoration:none; white-space:nowrap;">' . esc_html( $label ) . $arrow . '</a>';
    };

    // The newest or last first is the same list the other way round.
    $registrations = (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT r.*, d.id AS student_id, d.first_name, d.last_name, d.age, co.email, co.parent1_name, co.parent1_cell_phone, co.parent1_sms_consent, s.day_of_week, s.start_time, s.end_time, c.title AS class_title, c.category
         FROM %i r JOIN %i d ON r.student_id = d.id JOIN %i co ON r.contact_id = co.id JOIN %i s ON r.session_id = s.id JOIN %i c ON s.class_id = c.id
         WHERE ( %s = '' OR r.status = %s ) AND ( %d = 0 OR s.class_id = %d )
         ORDER BY %i, %i, r.id",
        $wpdb->sentry_registrations, $wpdb->sentry_students, $wpdb->sentry_contacts, $wpdb->sentry_sessions, $wpdb->sentry_classes,
        $filter_status, $filter_status, $filter_class, $filter_class, $order_cols[0], $order_cols[1]
    ) );
    if ( $order === 'DESC' ) $registrations = array_reverse( $registrations );
    ?>
    <div class="sentry-table-wrap">
        <div class="sentry-table-header">
            <h2><?php echo esc_html( $filter_status ? ucfirst( strtolower( $filter_status ) ) : 'All' ); ?> (<?php echo count( $registrations ); ?>)</h2>
            <select data-sentry-nav="<?php echo esc_url( $base_url . '&tab=current' ); ?>" data-sentry-nav-arg="class_id" style="font-size:13px;padding:4px 8px;">
                <option value="">All Classes</option>
                <?php foreach ( $classes as $cls ) : ?><option value="<?php echo (int) $cls->id; ?>" <?php selected( $filter_class, $cls->id ); ?>><?php echo esc_html( $cls->title ); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="sentry-table-filters">
            <input type="text" class="sentry-table-filter" data-col="0" placeholder="Search student..." style="min-width:150px;">
            <input type="text" class="sentry-table-filter" data-col="3" placeholder="Search email..." style="min-width:150px;">
        </div>
        <?php if ( empty( $registrations ) ) : ?>
            <div class="sentry-empty-state"><span class="dashicons dashicons-clipboard"></span><p>No registrations yet.</p></div>
        <?php else : ?>
            <table class="sentry-table"><thead><tr><th><?php echo wp_kses( $sort_link( 'name', 'Student' ), Sentry_Kses::allowed() ); ?></th><th>Age</th><th><?php echo wp_kses( $sort_link( 'class', 'Class' ), Sentry_Kses::allowed() ); ?></th><th>Email</th><th>Parent</th><th>Day / Time</th><th>Status</th><th>Change</th><th><?php echo wp_kses( $sort_link( 'date', 'Submitted' ), Sentry_Kses::allowed() ); ?></th><th>Actions</th></tr></thead><tbody>
            <?php foreach ( $registrations as $reg ) : ?>
                <tr>
                    <td><a href="<?php echo esc_url( $base_url . '&edit=' . $reg->id ); ?>" style="color:#7C3AED; text-decoration:none; font-weight:700;"><?php echo esc_html( $reg->first_name . ' ' . $reg->last_name ); ?></a></td>
                    <td><?php echo (int) $reg->age; ?></td>
                    <td><?php echo esc_html( $reg->class_title ); ?><br><small style="color:#888;"><?php echo esc_html( $reg->category ); ?></small></td>
                    <td><a href="mailto:<?php echo esc_attr( $reg->email ); ?>"><?php echo esc_html( $reg->email ); ?></a></td>
                    <td><?php echo esc_html( $reg->parent1_name ); ?><?php if ( $reg->parent1_sms_consent ) echo ' <small style="color:#7C3AED;">SMS✓</small>'; ?></td>
                    <td><?php echo esc_html( $days_list[ $reg->day_of_week ] ?? '' ); ?> <?php echo esc_html( gmdate( 'g:i A', strtotime( $reg->start_time ) ) ); ?>–<?php echo esc_html( gmdate( 'g:i A', strtotime( $reg->end_time ) ) ); ?></td>
                    <td><span class="sentry-badge sentry-status-badge <?php echo esc_attr( strtolower( $reg->status ) ); ?>"><?php echo esc_html( $reg->status ); ?></span></td>
                    <td><select class="sentry-status-select sentry-action-select" data-id="<?php echo (int) $reg->id; ?>" data-original="<?php echo esc_attr( $reg->status ); ?>"><?php foreach ( [ 'PENDING', 'CONFIRMED', 'WAITLISTED', 'CANCELLED' ] as $s ) : ?><option value="<?php echo esc_attr( $s ); ?>" <?php selected( $reg->status, $s ); ?>><?php echo esc_html( ucfirst( strtolower( $s ) ) ); ?></option><?php endforeach; ?></select></td>
                    <td><?php echo esc_html( gmdate( 'M j, g:i A', strtotime( $reg->created_at ) ) ); ?></td>
                    <td style="white-space:nowrap;">
                        <a href="<?php echo esc_url( $base_url . '&edit_dancer=' . $reg->student_id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="font-size:11px;padding:3px 9px;" title="View full registration">View</a>
                        <a href="<?php echo esc_url( $base_url . '&edit=' . $reg->id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="font-size:11px;padding:3px 9px;" title="Edit this class registration">Edit</a>
                        <?php do_action( 'sentry_registration_row_actions', $reg ); /* 2.4.1: other plugins' buttons (Studio Sentry Pro: Print) */ ?>
                        <a href="<?php echo esc_url( wp_nonce_url( $base_url . '&tab=current&delete=' . $reg->id, 'sentry_delete_reg_' . $reg->id ) ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="color:#C62828;border-color:#C62828;font-size:11px;padding:3px 9px;" data-sentry-confirm="Delete this registration?" title="Delete this class registration">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>
    </div>

<?php elseif ( $active_tab === 'students' ) : ?>
    <?php $students = $wpdb->get_results( $wpdb->prepare( "SELECT d.*, co.email, co.parent1_name, co.parent1_cell_phone, NULL AS member_since, 0 AS years_active FROM %i d LEFT JOIN %i co ON co.student_id = d.id GROUP BY d.id ORDER BY d.last_name, d.first_name LIMIT 1000", $wpdb->sentry_students, $wpdb->sentry_contacts ) ); ?>
    <div class="sentry-table-wrap">
        <div class="sentry-table-header">
            <h2>All Students (<?php echo count( $students ); ?>)</h2>
            <button type="button" id="sentry-merge-btn" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="display:none;">Merge Selected</button>
        </div>
        <div class="sentry-table-filters">
            <input type="text" class="sentry-table-filter" data-col="1" placeholder="Search student..." style="min-width:150px;">
            <input type="text" class="sentry-table-filter" data-col="2" placeholder="Search email..." style="min-width:150px;">
            <input type="text" class="sentry-table-filter" data-col="3" placeholder="Search parent..." style="min-width:150px;">
        </div>
        <table class="sentry-table"><thead><tr><th style="width:30px;"><input type="checkbox" id="sentry-check-all" title="Select all"></th><th>Student</th><th style="min-width:160px;">Date of Birth / Age</th><th>Email</th><th>Parent</th><th>Phone</th><th>Years Active</th><th></th></tr></thead><tbody>
        <?php foreach ( $students as $d ) : ?>
            <tr>
                <td><input type="checkbox" class="sentry-merge-check" value="<?php echo (int) $d->id; ?>"></td>
                <td><a href="<?php echo esc_url( $base_url . '&edit_dancer=' . $d->id ); ?>" style="color:#7C3AED; text-decoration:none; font-weight:700;"><?php echo esc_html( $d->first_name . ' ' . $d->last_name ); ?></a></td>
                <td><?php echo esc_html( gmdate( 'M j, Y', strtotime( $d->birth_date ) ) ); ?> <span style="color:#7C3AED; font-weight:600; margin-left:6px;">(<?php echo (int) $d->age; ?>)</span></td>
                <td><?php echo $d->email ? '<a href="mailto:' . esc_attr( $d->email ) . '">' . esc_html( $d->email ) . '</a>' : '—'; ?></td>
                <td><?php echo $d->parent1_name ? esc_html( $d->parent1_name ) : '—'; ?></td>
                <td><?php echo $d->parent1_cell_phone ? esc_html( $d->parent1_cell_phone ) : '—'; ?></td>
                <td style="text-align:center;"><?php echo $d->years_active > 0 ? '<strong>' . (int) $d->years_active . '</strong>' : '—'; ?></td>
                <td style="white-space:nowrap;">
                    <a href="<?php echo esc_url( $base_url . '&edit_dancer=' . $d->id ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm">View</a>
                    <a href="<?php echo esc_url( wp_nonce_url( $base_url . '&tab=students&delete=' . $d->id . '&del_type=student', 'sentry_delete_dancer_' . $d->id ) ); ?>" class="sentry-btn sentry-btn-outline sentry-btn-sm" style="color:#C62828;border-color:#C62828;font-size:11px;padding:3px 10px;margin-left:4px;" data-sentry-confirm="Delete this student and all their records? This cannot be undone.">✕</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
    </div>

    <?php Sentry_Inline::start(); ?>
    (function(){
        var checks = document.querySelectorAll('.sentry-merge-check');
        var btn = document.getElementById('sentry-merge-btn');
        var allCheck = document.getElementById('sentry-check-all');

        function updateBtn() {
            var selected = document.querySelectorAll('.sentry-merge-check:checked');
            btn.style.display = selected.length === 2 ? 'inline-block' : 'none';
        }
        checks.forEach(function(c){ c.addEventListener('change', updateBtn); });
        if(allCheck) allCheck.addEventListener('change', function(){ checks.forEach(function(c){ c.checked = allCheck.checked; }); updateBtn(); });

        btn.addEventListener('click', function() {
            var selected = document.querySelectorAll('.sentry-merge-check:checked');
            if (selected.length !== 2) { alert('Select exactly 2 records to merge.'); return; }
            window.location = <?php echo wp_json_encode( esc_url_raw( $base_url ) ); ?> + '&merge_a=' + selected[0].value + '&merge_b=' + selected[1].value;
        });
    })();
    <?php Sentry_Inline::script( 'sentry-registrations-js1', [] ); ?>

<?php endif; endif; ?>
</div>
