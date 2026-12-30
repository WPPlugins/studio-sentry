<?php
/**
 * Merges two records of the same student (2.5.1).
 *
 * All or nothing: every write is checked, inside one database transaction, and the second student is deleted
 * only after everything that belonged to them has been moved. When both are in the same class (the table allows
 * one registration per student and class), the two registrations become one.
 *
 * Add-ons move their own records with the sentry_merge_students filter.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Sentry_Student_Merge {

    /** Which payment state is worth keeping when two registrations become one. */
    const PAYMENT_RANK = [ 'paid' => 6, 'partially_refunded' => 5, 'processing' => 4, 'scheduled' => 3, 'due' => 2, 'failed' => 1, 'refunded' => 1 ];
    const STATUS_RANK  = [ 'CONFIRMED' => 3, 'PENDING' => 2, 'WAITLISTED' => 1, 'CANCELLED' => 0 ];

    /**
     * @param int   $keep    The student who stays.
     * @param int   $drop    The student whose records move, and who is then deleted.
     * @param array $student Merged student columns.
     * @param array $contact Merged contact columns.
     * @return array|WP_Error [ 'joined' => classes both were in, 'payments' => those where both had a payment ]
     */
    public static function run( $keep, $drop, array $student, array $contact ) {
        global $wpdb;
        $keep = (int) $keep;
        $drop = (int) $drop;
        if ( ! $keep || ! $drop || $keep === $drop ) return new WP_Error( 'merge', __( 'Choose two different student records.', 'studio-sentry' ) );

        $quiet = $wpdb->suppress_errors( true );
        $wpdb->query( 'START TRANSACTION' );
        try {
            $out = self::merge( $keep, $drop, $student, $contact );
            self::ok( $wpdb->query( 'COMMIT' ) );
        } catch ( Throwable $e ) {
            $wpdb->query( 'ROLLBACK' );
            $out = new WP_Error( 'merge', $e->getMessage() );
        }
        $wpdb->suppress_errors( $quiet );
        return $out;
    }

    /** Stops the merge when a query failed. */
    private static function ok( $result ) {
        global $wpdb;
        if ( $result === false ) throw new RuntimeException( $wpdb->last_error !== '' ? $wpdb->last_error : 'database error' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it is shown
        return $result;
    }

    private static function merge( $keep, $drop, array $student, array $contact ) {
        global $wpdb;
        $regs_t = $wpdb->sentry_registrations;

        $old = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $wpdb->sentry_students, $drop ), ARRAY_A );
        $has = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $wpdb->sentry_students, $keep ) );
        if ( ! $old || ! $has ) throw new RuntimeException( 'one of the two students no longer exists' );
        $old_contacts = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE student_id = %d ORDER BY id', $wpdb->sentry_contacts, $drop ), ARRAY_A );
        $keep_contact = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE student_id = %d ORDER BY id LIMIT 1', $wpdb->sentry_contacts, $keep ) );

        // Classes both are in
        $mine = $theirs = [];
        foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE student_id IN ( %d, %d ) FOR UPDATE', $regs_t, $keep, $drop ) ) as $r ) {
            if ( (int) $r->student_id === $keep ) $mine[ (int) $r->session_id ] = $r; else $theirs[ (int) $r->session_id ] = $r;
        }
        $joined = $both_paid = $removed = $map = $freed = [];
        foreach ( array_intersect_key( $theirs, $mine ) as $sid => $b ) {
            $a = $mine[ $sid ];
            list( $stay, $go ) = self::better( $b, $a ) ? [ $b, $a ] : [ $a, $b ];
            $set = [];
            $two_active = $stay->status !== 'CANCELLED' && $go->status !== 'CANCELLED';
            if ( $two_active && self::STATUS_RANK[ $go->status ] > self::STATUS_RANK[ $stay->status ] ) {
                $set['status'] = $go->status;
                $set['confirmed_at'] = $go->confirmed_at;
            }
            $notes = array_unique( array_filter( [ trim( (string) $stay->notes ), trim( (string) $go->notes ) ] ) );
            if ( implode( "\n", $notes ) !== (string) $stay->notes ) $set['notes'] = implode( "\n", $notes );
            if ( ! $stay->prereg_id && $go->prereg_id ) $set['prereg_id'] = (int) $go->prereg_id;
            if ( $set ) self::ok( $wpdb->update( $regs_t, $set, [ 'id' => (int) $stay->id ] ) );

            $title = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT c.title FROM %i s JOIN %i c ON c.id = s.class_id WHERE s.id = %d', $wpdb->sentry_sessions, $wpdb->sentry_classes, $sid ) );
            $joined[] = $title;
            if ( $go->payment_id && (int) $go->payment_id !== (int) $stay->payment_id ) $both_paid[] = $title;
            $map[ (int) $go->id ] = (int) $stay->id;
            $removed[] = $go;
            $freed[ $sid ] = $two_active ? 1 : 0;   // two places were held, one is needed
            self::ok( $wpdb->delete( $regs_t, [ 'id' => (int) $go->id ] ) );
        }

        self::ok( $wpdb->insert( $wpdb->sentry_merge_log, [
            'surviving_dancer_id'   => $keep,
            'archived_dancer_id'    => $drop,
            'archived_dancer_data'  => wp_json_encode( $old + ( $removed ? [ 'joined_registrations' => $removed ] : [] ) ),
            'archived_contact_data' => wp_json_encode( $old_contacts[0] ?? null ),
            'merged_by'             => wp_get_current_user()->user_login,
        ] ) );
        self::ok( $wpdb->update( $wpdb->sentry_students, $student, [ 'id' => $keep ] ) );

        // One contact record: the staying student's, or the other's when they have none
        $gone = array_map( 'intval', array_column( $old_contacts, 'id' ) );
        if ( ! $keep_contact && $gone ) {
            $keep_contact = array_shift( $gone );
            self::ok( $wpdb->update( $wpdb->sentry_contacts, [ 'student_id' => $keep ], [ 'id' => $keep_contact ] ) );
        }
        if ( $keep_contact ) self::ok( $wpdb->update( $wpdb->sentry_contacts, $contact, [ 'id' => $keep_contact ] ) );

        foreach ( [ $regs_t, $wpdb->sentry_student_answers ] as $t ) {
            self::ok( $wpdb->update( $t, [ 'student_id' => $keep ], [ 'student_id' => $drop ] ) );
            // before the old contact goes: older sites' foreign keys delete its registrations with it
            foreach ( $gone as $c ) self::ok( $wpdb->update( $t, [ 'contact_id' => $keep_contact ], [ 'contact_id' => $c ] ) );
        }
        foreach ( $map as $from => $to ) self::ok( $wpdb->update( $wpdb->sentry_student_answers, [ 'registration_id' => $to ], [ 'registration_id' => $from ] ) );
        self::ok( self::swap_ids( $wpdb->sentry_payments, $map ) );

        /**
         * Two student records are being merged (2.5.1). Move the add-on's own records to the staying student;
         * return a WP_Error to stop: nothing is changed then. Runs inside the database transaction.
         *
         * @param null|WP_Error $error
         * @param array         $merge [ 'keep', 'drop' (students), 'contact', 'old_contacts', 'registrations' => [ removed id => kept id ] ]
         */
        $error = apply_filters( 'sentry_merge_students', null, [ 'keep' => $keep, 'drop' => $drop, 'contact' => $keep_contact, 'old_contacts' => $gone, 'registrations' => $map ] );
        if ( is_wp_error( $error ) ) throw new RuntimeException( $error->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it is shown

        // Only now is there nothing left on the old records
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE student_id = %d', $regs_t, $drop ) ) ) throw new RuntimeException( 'a registration could not be moved' );
        self::ok( $wpdb->delete( $wpdb->sentry_contacts, [ 'student_id' => $drop ] ) );
        self::ok( $wpdb->delete( $wpdb->sentry_students, [ 'id' => $drop ] ) );
        foreach ( $freed as $sid => $n ) {
            Sentry_Registration::recount_session( $sid );
            Sentry_Registration::adjust_hand_spots( $sid, $n );
        }
        return [ 'joined' => $joined, 'payments' => $both_paid ];
    }

    /** Is $b the registration to keep, rather than $a? In the class first, then the payment, then the status. */
    private static function better( $b, $a ) {
        $rank = function ( $r ) {
            return [ $r->status === 'CANCELLED' ? 0 : 1, self::PAYMENT_RANK[ $r->payment_status ] ?? 0, self::STATUS_RANK[ $r->status ] ?? 0 ];
        };
        return $rank( $b ) > $rank( $a );
    }

    /**
     * Replaces registration ids in a table's comma-separated registration_ids column.
     * @return bool False when a query failed.
     */
    public static function swap_ids( $table, array $map ) {
        global $wpdb;
        foreach ( $map as $from => $to ) {
            foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, registration_ids FROM %i WHERE FIND_IN_SET( %s, registration_ids )', $table, (string) $from ) ) as $row ) {
                $ids = array_map( 'intval', explode( ',', (string) $row->registration_ids ) );
                $ids = array_unique( array_map( function ( $i ) use ( $from, $to ) { return $i === (int) $from ? (int) $to : $i; }, $ids ) );
                if ( $wpdb->update( $table, [ 'registration_ids' => implode( ',', $ids ) ], [ 'id' => (int) $row->id ] ) === false ) return false;
            }
        }
        return true;
    }
}
