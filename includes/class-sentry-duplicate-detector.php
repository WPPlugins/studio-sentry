<?php
/**
 * Duplicate detection for registrations.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Duplicate_Detector {

    /**
     * Check if a student is already registered for a specific session.
     * Uses the UNIQUE KEY (student_id, session_id) on sentry_registrations.
     *
     * @param int $student_id
     * @param int $session_id
     * @return bool|array False if not duplicate, or the existing registration row.
     */
    public static function check_registration( $student_id, $session_id ) {
        global $wpdb;
        $table = $wpdb->sentry_registrations;

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM %i WHERE student_id = %d AND session_id = %d AND status != 'CANCELLED'",
            $wpdb->sentry_registrations, $student_id, $session_id
        ) );

        return $existing ?: false;
    }

    /**
     * Find an existing student by name + birthdate, only when the email is already on file for them.
     * Used to match across registrations.
     *
     * @param string $first_name
     * @param string $last_name
     * @param string $birth_date (Y-m-d)
     * @param string $email      Email given on the form.
     * @return int|false Student ID or false.
     */
    public static function find_dancer( $first_name, $last_name, $birth_date, $email = '' ) {
        global $wpdb;

        // 2.4.1: a public form can only reach a dancer already on file when it also gives an email
        // address the studio has for that dancer. A name and birth date alone are not proof of
        // being the family, so without a matching email the submission starts a new record.
        $email = sanitize_email( (string) $email );
        if ( '' === $email ) {
            return false;
        }

        $id = $wpdb->get_var( $wpdb->prepare(
            "SELECT s.id FROM %i s
             JOIN %i c ON c.student_id = s.id
             WHERE s.first_name = %s AND s.last_name = %s AND s.birth_date = %s
               AND ( LOWER(c.email) = LOWER(%s) OR LOWER(c.parent2_email) = LOWER(%s) )
             ORDER BY s.id LIMIT 1",
            $wpdb->sentry_students, $wpdb->sentry_contacts, $first_name, $last_name, $birth_date, $email, $email
        ) );

        return $id ? (int) $id : false;
    }
}
