<?php
/**
 * Plugin activation: creates database tables, sets defaults, schedules cron.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Activator {

    /**
     * Run on plugin activation.
     */
    public static function activate() {
        self::create_tables();
        self::set_default_settings();
        flush_rewrite_rules();
        set_transient( 'sentry_setup_redirect', 1, 60 );   // 1.20.0: open Studio Sentry › Setup once on a new site
    }

    /** Studio Sentry Pro 2.10.0 schedules its own daily job. This stays for the Platform 0.28 and older, which call it. */
    public static function schedule_cron() {}

    /**
     * Run on plugin deactivation.
     */
    public static function deactivate() {
        wp_clear_scheduled_hook( 'sentry_daily_cron' );
        wp_clear_scheduled_hook( 'sentry_health_check' );
        flush_rewrite_rules();
    }

    /**
     * Create all custom tables.
     */
    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // ─── Classes ─────────────────────────────────────────────
        $sql_classes = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            age_min INT(11) DEFAULT NULL,
            age_max INT(11) DEFAULT NULL,
            category VARCHAR(100) DEFAULT NULL,
            image_url VARCHAR(500) DEFAULT NULL,
            audition_required TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            waitlist_enabled TINYINT(1) DEFAULT 0,
            waitlist_size INT(11) DEFAULT NULL,
            capacity INT(11) DEFAULT NULL,
            instructor_id BIGINT(20) UNSIGNED DEFAULT NULL,
            price_cents INT(10) UNSIGNED NOT NULL DEFAULT 0,
            price_label VARCHAR(60) DEFAULT NULL,
            registration_fee_cents INT(10) UNSIGNED NOT NULL DEFAULT 0,
            style_id BIGINT(20) UNSIGNED DEFAULT NULL,
            level VARCHAR(60) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_classes ) . $charset . ';';

        // ─── Class Sessions ──────────────────────────────────────
        $sql_sessions = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            class_id BIGINT(20) UNSIGNED NOT NULL,
            day_of_week TINYINT(4) NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            semester VARCHAR(50) DEFAULT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            max_capacity INT(11) DEFAULT 14,
            current_enrolled INT(11) DEFAULT 0,
            spots_left INT(11) DEFAULT NULL,
            location VARCHAR(255) DEFAULT NULL,
            sort_order INT(11) NOT NULL DEFAULT 0,
            google_event_id VARCHAR(255) DEFAULT NULL,
            outlook_event_id VARCHAR(255) DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_class_id (class_id),
            INDEX idx_day_of_week (day_of_week),
            INDEX idx_semester (semester),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_sessions ) . $charset . ';';

        // ─── Students ─────────────────────────────────────────────
        $sql_dancers = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            birth_date DATE NOT NULL,
            age INT(11) NOT NULL,
            grade_as_sept VARCHAR(20) DEFAULT NULL,
            school_hours VARCHAR(100) DEFAULT NULL,
            physical_limitations TEXT DEFAULT NULL,
            referred_by VARCHAR(255) DEFAULT NULL,
            previous_training TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_name_dob (last_name, first_name, birth_date),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_students ) . $charset . ';';

        // ─── Contacts (parents/guardians) ────────────────────────
        $sql_contacts = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            email VARCHAR(255) NOT NULL,
            street_address VARCHAR(255) DEFAULT NULL,
            city VARCHAR(100) DEFAULT NULL,
            state VARCHAR(50) DEFAULT NULL,
            zip VARCHAR(20) DEFAULT NULL,
            home_phone VARCHAR(50) DEFAULT NULL,
            parent1_name VARCHAR(255) NOT NULL,
            parent1_work_phone VARCHAR(50) DEFAULT NULL,
            parent1_cell_phone VARCHAR(50) NOT NULL,
            parent1_sms_consent TINYINT(1) DEFAULT 0,
            parent2_name VARCHAR(255) DEFAULT NULL,
            parent2_email VARCHAR(255) DEFAULT NULL,
            parent2_work_phone VARCHAR(50) DEFAULT NULL,
            parent2_cell_phone VARCHAR(50) DEFAULT NULL,
            parent2_sms_consent TINYINT(1) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dancer_id (student_id),
            INDEX idx_email (email),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_contacts ) . $charset . ';';

        // ─── Registrations ───────────────────────────────────────
        $sql_registrations = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            contact_id BIGINT(20) UNSIGNED NOT NULL,
            session_id BIGINT(20) UNSIGNED NOT NULL,
            status ENUM('PENDING','CONFIRMED','WAITLISTED','CANCELLED') DEFAULT 'PENDING',
            signature_name VARCHAR(255) NOT NULL,
            signature_date DATETIME NOT NULL,
            prereg_id BIGINT(20) UNSIGNED DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            confirmed_at DATETIME DEFAULT NULL,
            payment_status VARCHAR(20) NOT NULL DEFAULT 'none',
            payment_id BIGINT(20) UNSIGNED DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dancer_id (student_id),
            INDEX idx_session_id (session_id),
            INDEX idx_status (status),
            INDEX idx_prereg_id (prereg_id),
            UNIQUE KEY unique_dancer_session (student_id, session_id),
            KEY contact_id (contact_id),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_registrations ) . $charset . ';';




        // ─── Email Log ───────────────────────────────────────────
        $sql_email_log = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            recipient_email VARCHAR(255) NOT NULL,
            email_type VARCHAR(50) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            related_id BIGINT(20) UNSIGNED DEFAULT NULL,
            related_type VARCHAR(50) DEFAULT NULL,
            status ENUM('SENT','FAILED') DEFAULT 'SENT',
            error_message TEXT DEFAULT NULL,
            sent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_recipient (recipient_email),
            INDEX idx_type (email_type),
            INDEX idx_related (related_id, related_type),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_email_log ) . $charset . ';';

        // ─── Plugin Settings ─────────────────────────────────────
        $sql_settings = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            setting_key VARCHAR(100) NOT NULL,
            setting_value TEXT NOT NULL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_key (setting_key),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_settings ) . $charset . ';';

        // ─── Merge Log ───────────────────────────────────────────
        $sql_merge_log = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            surviving_dancer_id BIGINT(20) UNSIGNED NOT NULL,
            archived_dancer_id BIGINT(20) UNSIGNED NOT NULL,
            archived_dancer_data TEXT NOT NULL,
            archived_contact_data TEXT,
            merged_by VARCHAR(100),
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_surviving (surviving_dancer_id),
            INDEX idx_archived (archived_dancer_id),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_merge_log ) . $charset . ';';

        // ─── Contact Form Submissions ────────────────────────────
        $sql_contact = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(200) NOT NULL,
            email VARCHAR(200) NOT NULL,
            phone VARCHAR(50) DEFAULT '',
            subject VARCHAR(300) DEFAULT '',
            message TEXT NOT NULL,
            is_read TINYINT(1) DEFAULT 0,
            ip_address VARCHAR(45) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_is_read (is_read),
            KEY idx_created_at (created_at),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_contact_submissions ) . $charset . ';';

        // Execute all
        // ─── Instructors (1.18.0, optional section) ──────────────
        dbDelta( $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            role VARCHAR(255) DEFAULT NULL,
            experience TEXT,
            photo_id BIGINT(20) UNSIGNED DEFAULT NULL,
            email VARCHAR(255) DEFAULT NULL,
            phone VARCHAR(50) DEFAULT NULL,
            show_contact TINYINT(1) DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1,
            sort_order INT(11) DEFAULT 0,
            extra LONGTEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_instructors ) . $charset . ';' );

        dbDelta( $sql_classes );
        dbDelta( $sql_sessions );
        dbDelta( $sql_dancers );
        dbDelta( $sql_contacts );
        dbDelta( $sql_registrations );
        dbDelta( $sql_email_log );
        dbDelta( $sql_settings );
        dbDelta( $sql_merge_log );
        dbDelta( $sql_contact );


        // 2.1.0: answers to registration questions that have no column of their own (emergency contact,
        // studio-type questions), one row per question per submission, so answers are dated
        dbDelta( $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            registration_id BIGINT(20) UNSIGNED DEFAULT NULL,
            contact_id BIGINT(20) UNSIGNED DEFAULT NULL,
            field_key VARCHAR(64) NOT NULL,
            value LONGTEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student (student_id),
            KEY idx_field_key (field_key)
        ) ", $wpdb->sentry_student_answers ) . $charset . ';' );

        // 1.21.0: online payments
        $tables = self::TABLES;
        if ( class_exists( 'Sentry_Payments' ) ) {
            Sentry_Payments::create_tables();
            $tables = array_merge( $tables, [ 'payments', 'payment_events' ] );
        }
        $error = (string) $wpdb->last_error;

        // 2.4.5: record the version only when every table is really there, so a failed dbDelta() is
        // tried again (studio-sentry.php, plugins_loaded) and the admin sees why (db_notice()).
        $missing = self::missing_tables( $tables );
        if ( $missing ) {
            update_option( 'sentry_db_error', [ 'at' => time(), 'tables' => $missing, 'error' => $error ], false );
            return false;
        }
        delete_option( 'sentry_db_error' );
        if ( get_option( 'sentry_db_version' ) === false ) Sentry_DB::settle( array_keys( Sentry_DB::TABLES ) );   // 2.5.0: a new site
        update_option( 'sentry_db_version', SENTRY_VERSION );
        update_option( 'sentry_db_schema', SENTRY_DB_SCHEMA );
        return true;
    }

    /** 2.4.5: the plugin's own tables (without the prefix), created by create_tables(). */
    const TABLES = [ 'classes', 'sessions', 'students', 'contacts', 'registrations', 'email_log', 'settings',
                     'merge_log', 'contact_submissions', 'instructors', 'student_answers' ];

    /** 2.4.5: the full names of the tables in $names (without the prefix) that do not exist. */
    public static function missing_tables( array $names ) {
        global $wpdb;
        $missing = [];
        foreach ( $names as $name ) {
            $table = Sentry_DB::name( $name );
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks the schema, nothing to cache
                $missing[] = $table;
            }
        }
        return $missing;
    }

    /** 2.4.5: tables could not be created: say which, and that it is tried again. Goes away once they exist. */
    public static function db_notice() {
        if ( ! current_user_can( 'activate_plugins' ) ) return;
        $e = get_option( 'sentry_db_error' );
        if ( ! is_array( $e ) || empty( $e['tables'] ) ) return;
        echo '<div class="notice notice-error"><p><strong>Studio Sentry could not create its database tables:</strong> '
           . esc_html( implode( ', ', (array) $e['tables'] ) ) . '.</p>';
        if ( ! empty( $e['error'] ) ) {
            echo '<p>The database said: <code>' . esc_html( (string) $e['error'] ) . '</code></p>';
        }
        echo '<p>Studio Sentry tries again every few minutes; the parts that use these tables do not work until they exist. '
           . 'If this stays, check that the site&#8217;s database user is allowed to create tables (ask your host), then reload this page.</p></div>';
    }

    /**
     * 1.17.0: capacity moves from each session to the class. Each class gets the number of places
     * families see today plus its website registrations (Spots left + Enrolled when Spots left was set
     * by hand, otherwise the session's Capacity), so the website shows the same openings after the
     * update. A class whose number equals the studio default is left blank (it follows the default).
     * Hand-set Spots left are then cleared: from now on spots are always Capacity minus registrations.
     * The old session values are kept in the option sentry_capacity_migration_1170.
     */
    public static function migrate_class_capacity() {
        global $wpdb;
        $default = Sentry_Registration::default_capacity();
        $log     = [ 'at' => current_time( 'mysql' ), 'default' => $default, 'sessions' => [], 'classes' => [] ];
        $rows    = $wpdb->get_results( $wpdb->prepare( "SELECT id, class_id, max_capacity, spots_left, current_enrolled FROM %i ORDER BY class_id, id", $wpdb->sentry_sessions ) );
        $by      = [];
        foreach ( (array) $rows as $s ) {
            $log['sessions'][] = [ 'id' => (int) $s->id, 'max_capacity' => (int) $s->max_capacity, 'spots_left' => $s->spots_left === null ? null : (int) $s->spots_left, 'current_enrolled' => (int) $s->current_enrolled ];
            $cap = $s->spots_left !== null ? max( 0, (int) $s->spots_left ) + (int) $s->current_enrolled : (int) $s->max_capacity;
            $by[ (int) $s->class_id ][] = $cap;
        }
        foreach ( $by as $cid => $caps ) {
            $cap = max( $caps );   // sessions of one class that differed: the larger number, so none is closed by mistake
            $val = $cap === $default ? null : $cap;
            $wpdb->update( $wpdb->sentry_classes, [ 'capacity' => $val ], [ 'id' => $cid ] );
            $log['classes'][] = [ 'id' => $cid, 'capacity' => $val, 'sessions_differed' => count( array_unique( $caps ) ) > 1 ];
        }
        if ( ! get_option( 'sentry_capacity_migration_1170' ) ) add_option( 'sentry_capacity_migration_1170', $log, '', 'no' );
        Sentry_Registration::sync_capacity();
    }

    /**
     * Insert default settings if not already set.
     */
    public static function set_default_settings() {
        $defaults = [
            // Registration windows — sensible annual defaults; admin can override
            'registration_open_month'   => '6',    // June
            'registration_close_month'  => '1',    // January
            'registration_close_day'    => '31',
            // Business rules
            'max_classes_per_reg'       => '5',
            'default_capacity'          => '12',
            // Studio identity — populated by the first-run setup wizard
            'studio_name'               => '',
            'studio_address'            => '',
            'studio_phone'              => '',
            'studio_email'              => '',     // 2.5.0: not the WordPress admin's address, because the website shows this one
            'studio_website'            => home_url(),
            'timezone'                  => get_option( 'timezone_string', 'America/New_York' ),
            // Communications
            'from_email_name'           => '',
            'notification_email'        => '',     // Blank → falls back to WP admin email
            // Studio type (set by setup wizard) — drives optional feature modules
            'studio_type'               => '',
            // Setup wizard tracking
            'setup_complete'            => '0',
        ];

        global $wpdb;
        $table = $wpdb->sentry_settings;

        foreach ( $defaults as $key => $value ) {
            $exists = $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE setting_key = %s", $wpdb->sentry_settings, $key )
            );
            if ( ! $exists ) {
                $wpdb->insert( $table, [
                    'setting_key'   => $key,
                    'setting_value' => $value,
                ]);
            }
        }
    }
}
