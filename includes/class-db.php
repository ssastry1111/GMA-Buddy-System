<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy_DB {

    const REQUESTS_TABLE  = 'gma_buddy_requests';
    const MATCHES_TABLE   = 'gma_buddy_matches';
    const EMAIL_LOG_TABLE = 'gma_email_log';

    /**
     * Create the custom tables.
     * Called on plugin activation.
     */
    public static function create_tables(): void {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $requests_sql = "CREATE TABLE {$wpdb->prefix}" . self::REQUESTS_TABLE . " (
            id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            newbie_id      BIGINT UNSIGNED NOT NULL,
            first_name     VARCHAR(100)    NOT NULL DEFAULT '',
            last_name      VARCHAR(100)    NOT NULL DEFAULT '',
            email          VARCHAR(200)    NOT NULL DEFAULT '',
            mobile         VARCHAR(50)     NOT NULL DEFAULT '',
            dest_city      VARCHAR(120)    NOT NULL,
            dest_country   VARCHAR(120)    NOT NULL DEFAULT '',
            arrival_date   DATE                     DEFAULT NULL,
            is_married     TINYINT(1)      NOT NULL DEFAULT 0,
            has_children   TINYINT(1)      NOT NULL DEFAULT 0,
            university     VARCHAR(200)    NOT NULL DEFAULT '',
            course         VARCHAR(200)    NOT NULL DEFAULT '',
            description    TEXT,
            status         VARCHAR(30)     NOT NULL DEFAULT 'pending',
            buddy_id       BIGINT UNSIGNED          DEFAULT NULL,
            proposed_by    VARCHAR(20)              DEFAULT NULL,
            token          VARCHAR(64)              DEFAULT NULL,
            token_expires  DATETIME                 DEFAULT NULL,
            created_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_newbie (newbie_id),
            INDEX idx_status (status),
            INDEX idx_token  (token(20))
        ) $charset;";

        $matches_sql = "CREATE TABLE {$wpdb->prefix}" . self::MATCHES_TABLE . " (
            id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            request_id      BIGINT UNSIGNED NOT NULL,
            newbie_id       BIGINT UNSIGNED NOT NULL,
            buddy_id        BIGINT UNSIGNED NOT NULL,
            matched_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            initiated_by    VARCHAR(20)     NOT NULL DEFAULT 'newbie',
            released_at     DATETIME                 DEFAULT NULL,
            released_by_id  BIGINT UNSIGNED          DEFAULT NULL,
            release_reason  TEXT                     DEFAULT NULL,
            rating          TINYINT UNSIGNED             DEFAULT NULL,
            rating_note     TEXT                     DEFAULT NULL,
            PRIMARY KEY (id),
            INDEX idx_newbie  (newbie_id),
            INDEX idx_buddy   (buddy_id),
            INDEX idx_request (request_id)
        ) $charset;";

        $email_log_sql = "CREATE TABLE {$wpdb->prefix}" . self::EMAIL_LOG_TABLE . " (
            id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sent_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            type        VARCHAR(60)     NOT NULL,
            to_email    VARCHAR(200)    NOT NULL DEFAULT '',
            to_name     VARCHAR(200)    NOT NULL DEFAULT '',
            subject     VARCHAR(255)    NOT NULL DEFAULT '',
            request_id  BIGINT UNSIGNED          DEFAULT NULL,
            match_id    BIGINT UNSIGNED          DEFAULT NULL,
            PRIMARY KEY (id),
            INDEX idx_type       (type),
            INDEX idx_request_id (request_id),
            INDEX idx_match_id   (match_id),
            INDEX idx_sent_at    (sent_at)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $requests_sql );
        dbDelta( $matches_sql );
        dbDelta( $email_log_sql );
        // NOTE: do NOT update gma_buddy_db_version here.
        // maybe_upgrade() owns that — it must run ALTER TABLEs first.
    }

    /**
     * Run on plugins_loaded every request until the stored version matches.
     * Owns the version option — create_tables() deliberately does not set it.
     *
     * v2.4.0 migration also:
     *  - Renames option gma_page_register → gma_page_become
     *  - Renames option gma_page_deregister → absorbed into gma_page_stop
     *  - Renames option gma_page_release    → gma_page_stop
     *  - Migrates usermeta gma_buddy_registered_at → gma_buddy_started_at
     *  - Updates WP page titles and shortcodes to new terminology
     */
    public static function maybe_upgrade(): void {
        // Always verify initiated_by column exists — critical for match creation.
        global $wpdb;
        $mtbl_check  = $wpdb->prefix . self::MATCHES_TABLE;
        $table_ok    = $wpdb->get_var( "SHOW TABLES LIKE '{$mtbl_check}'" ) === $mtbl_check;
        if ( $table_ok ) {
            $mcols_check = $wpdb->get_col( "SHOW COLUMNS FROM {$mtbl_check}", 0 ) ?: [];
            if ( ! in_array( 'initiated_by', $mcols_check, true ) ) {
                $wpdb->hide_errors();
                $wpdb->query( "ALTER TABLE {$mtbl_check} ADD COLUMN IF NOT EXISTS `initiated_by` VARCHAR(20) NOT NULL DEFAULT 'newbie'" );
                $wpdb->show_errors();
                $mcols_after = $wpdb->get_col( "SHOW COLUMNS FROM {$mtbl_check}", 0 ) ?: [];
                $added       = in_array( 'initiated_by', $mcols_after, true );
                GMA_Logger::info( 'upgrade', 'initiated_by column check: ' . ( $added ? 'ADDED OK' : 'ADD FAILED — will retry on INSERT' ) );
            }
        }

        if ( get_option( 'gma_buddy_db_version' ) === GMA_BUDDY_VERSION ) {
            return;
        }

        global $wpdb;
        $tbl = $wpdb->prefix . self::REQUESTS_TABLE;

        $table_exists = $wpdb->get_var( "SHOW TABLES LIKE '{$tbl}'" ) === $tbl;
        if ( ! $table_exists ) {
            self::create_tables();
        }

        $cols = $wpdb->get_col( "SHOW COLUMNS FROM {$tbl}", 0 ) ?: [];

        $required_cols = [
            'first_name'   => "VARCHAR(100) NOT NULL DEFAULT ''",
            'last_name'    => "VARCHAR(100) NOT NULL DEFAULT ''",
            'email'        => "VARCHAR(200) NOT NULL DEFAULT ''",
            'mobile'       => "VARCHAR(50)  NOT NULL DEFAULT ''",
            'arrival_date' => "DATE DEFAULT NULL",
            'is_married'   => "TINYINT(1) NOT NULL DEFAULT 0",
            'has_children' => "TINYINT(1) NOT NULL DEFAULT 0",
            'university'   => "VARCHAR(200) NOT NULL DEFAULT ''",
            'course'       => "VARCHAR(200) NOT NULL DEFAULT ''",
        ];

        $failures = 0;
        foreach ( $required_cols as $col => $definition ) {
            if ( ! in_array( $col, $cols, true ) ) {
                GMA_Logger::info( 'upgrade', "Adding column: {$col}" );
                $result = $wpdb->query( "ALTER TABLE {$tbl} ADD COLUMN `{$col}` {$definition}" );
                if ( $result === false ) {
                    GMA_Logger::error( 'upgrade', "Failed to add column: {$col}", [ 'db_error' => $wpdb->last_error ] );
                    $failures++;
                } else {
                    GMA_Logger::info( 'upgrade', "Column added successfully: {$col}" );
                }
            }
        }

        // Upgrade matches table (rating + initiated_by columns).
        $mtbl    = $wpdb->prefix . self::MATCHES_TABLE;
        $mtbl_ok = $wpdb->get_var( "SHOW TABLES LIKE '{$mtbl}'" ) === $mtbl;
        if ( $mtbl_ok ) {
            $mcols = $wpdb->get_col( "SHOW COLUMNS FROM {$mtbl}", 0 ) ?: [];
            foreach ( [ 'rating' => 'TINYINT UNSIGNED DEFAULT NULL', 'rating_note' => 'TEXT DEFAULT NULL', 'initiated_by' => "VARCHAR(20) NOT NULL DEFAULT 'newbie'" ] as $col => $def ) {
                if ( ! in_array( $col, $mcols, true ) ) {
                    $result = $wpdb->query( "ALTER TABLE {$mtbl} ADD COLUMN `{$col}` {$def}" );
                    if ( $result === false ) {
                        GMA_Logger::error( 'upgrade', "Failed to add matches column: {$col}", [ 'db_error' => $wpdb->last_error ] );
                        $failures++;
                    }
                }
            }
        }

        // ── v2.4.0: Rename option keys (safe at plugins_loaded — no wp_update_post) ──
        // WP page title/content updates are deferred to maybe_migrate_pages() on init
        // because wp_update_post() requires WP_POST_REVISIONS which is not defined yet.

        // 1. Rename gma_page_register → gma_page_become (option key only).
        $old_become_id = get_option( 'gma_page_register' );
        if ( $old_become_id && ! get_option( 'gma_page_become' ) ) {
            update_option( 'gma_page_become', $old_become_id );
            delete_option( 'gma_page_register' );
            GMA_Logger::info( 'upgrade', 'Option renamed: gma_page_register → gma_page_become' );
        }

        // 2. Point gma_page_stop at the old release/deregister page (option key only).
        if ( ! get_option( 'gma_page_stop' ) ) {
            $old_release_id    = get_option( 'gma_page_release' );
            $old_deregister_id = get_option( 'gma_page_deregister' );
            if ( $old_release_id ) {
                update_option( 'gma_page_stop', $old_release_id );
                delete_option( 'gma_page_release' );
                GMA_Logger::info( 'upgrade', 'Option renamed: gma_page_release → gma_page_stop' );
            } elseif ( $old_deregister_id ) {
                update_option( 'gma_page_stop', $old_deregister_id );
                delete_option( 'gma_page_deregister' );
                GMA_Logger::info( 'upgrade', 'Option renamed: gma_page_deregister → gma_page_stop' );
            }
        } else {
            // gma_page_stop already exists — clean up any stale old option keys.
            delete_option( 'gma_page_release' );
            delete_option( 'gma_page_deregister' );
        }

        // 3. Migrate usermeta gma_buddy_registered_at → gma_buddy_started_at for all
        //    existing buddies. Skip users who already have the new key set.
        $users_with_old_meta = get_users( [
            'meta_key'   => 'gma_buddy_registered_at',
            'fields'     => 'ID',
            'number'     => 1000,
        ] );
        foreach ( $users_with_old_meta as $uid ) {
            $existing_new = get_user_meta( (int) $uid, 'gma_buddy_started_at', true );
            if ( ! $existing_new ) {
                $old_val = get_user_meta( (int) $uid, 'gma_buddy_registered_at', true );
                update_user_meta( (int) $uid, 'gma_buddy_started_at', $old_val );
            }
            delete_user_meta( (int) $uid, 'gma_buddy_registered_at' );
        }
        if ( ! empty( $users_with_old_meta ) ) {
            GMA_Logger::info( 'upgrade', 'Migrated gma_buddy_registered_at → gma_buddy_started_at for ' . count( $users_with_old_meta ) . ' users' );
        }

        // Run dbDelta to handle any other schema diffs.
        self::create_tables();

        if ( $failures === 0 ) {
            update_option( 'gma_buddy_db_version', GMA_BUDDY_VERSION );
            GMA_Logger::info( 'upgrade', 'All columns verified. DB at version ' . GMA_BUDDY_VERSION );
        } else {
            GMA_Logger::error( 'upgrade', "{$failures} column(s) failed to add — upgrade will retry on next page load" );
        }
        GMA_Logger::info( 'upgrade', 'DB schema now at version ' . GMA_BUDDY_VERSION );
    }


    /**
     * Deferred page-content migration — hooked on 'init' where wp_update_post() is safe.
     * Runs once after v2.4.0 upgrade to update WP page titles and shortcode content.
     * Uses a dedicated flag option so it only runs once regardless of version gate.
     */
    public static function maybe_migrate_pages(): void {
        if ( get_option( 'gma_buddy_pages_migrated_240' ) ) {
            return;
        }

        $done = false;

        // Update the Become a Buddy page title and shortcode.
        $become_id = get_option( 'gma_page_become' );
        if ( $become_id && get_post( (int) $become_id ) ) {
            wp_update_post( [
                'ID'           => (int) $become_id,
                'post_title'   => 'Become a Buddy',
                'post_content' => '[gma_buddy_become]',
            ] );
            $done = true;
            GMA_Logger::info( 'upgrade', 'Page updated: Become a Buddy' );
        }

        // Update the Stop Buddying page title and shortcode.
        $stop_id = get_option( 'gma_page_stop' );
        if ( $stop_id && get_post( (int) $stop_id ) ) {
            wp_update_post( [
                'ID'           => (int) $stop_id,
                'post_title'   => 'Stop Buddying',
                'post_content' => '[gma_buddy_stop]',
            ] );
            $done = true;
            GMA_Logger::info( 'upgrade', 'Page updated: Stop Buddying' );
        }

        // Trash the old separate deregister page if it still exists and differs from stop page.
        $old_deregister_id = get_option( 'gma_page_deregister' );
        if ( $old_deregister_id ) {
            if ( ! $stop_id || (int) $old_deregister_id !== (int) $stop_id ) {
                wp_trash_post( (int) $old_deregister_id );
            }
            delete_option( 'gma_page_deregister' );
            $done = true;
        }

        if ( $done ) {
            GMA_Logger::info( 'upgrade', 'Page content migration complete (v2.4.0)' );
        }

        // Mark as done regardless — even a fresh install needs to skip this.
        update_option( 'gma_buddy_pages_migrated_240', '1' );
    }

        /**
     * Auto-create the front-end pages on activation (idempotent).
     */
    public static function create_pages(): void {
        $pages = [
            'gma_page_become'         => [ 'title' => 'Become a Buddy',            'shortcode' => '[gma_buddy_become]'          ],
            'gma_page_stop'           => [ 'title' => 'Stop Buddying',             'shortcode' => '[gma_buddy_stop]'            ],
            'gma_page_request'        => [ 'title' => 'Request a Buddy',           'shortcode' => '[gma_buddy_request]'         ],
            'gma_page_response'       => [ 'title' => 'Buddy Request Response',    'shortcode' => '[gma_buddy_response]'        ],
            'gma_page_offer_response' => [ 'title' => 'Buddying Offer Response',   'shortcode' => '[gma_buddy_offer_response]'  ],
            'gma_page_status'         => [ 'title' => 'My Buddy Status',           'shortcode' => '[gma_buddy_status]'          ],
            'gma_page_guide'          => [ 'title' => 'Buddy System Guide',        'shortcode' => '[gma_buddy_guide]'           ],
            'gma_page_admin_panel'    => [ 'title' => 'GMA Buddy Admin Panel',     'shortcode' => '[gma_buddy_admin_panel]'     ],
        ];

        foreach ( $pages as $option_key => $page ) {
            $existing_id = get_option( $option_key );
            if ( $existing_id && get_post( $existing_id ) ) {
                continue;
            }
            $id = wp_insert_post( [
                'post_title'   => $page['title'],
                'post_content' => $page['shortcode'],
                'post_status'  => 'publish',
                'post_type'    => 'page',
            ] );
            if ( $id && ! is_wp_error( $id ) ) {
                update_option( $option_key, $id );
            }
        }
    }

    public static function on_deactivation(): void {}

    /**
     * Called from uninstall.php.
     */
    public static function drop_tables(): void {
        global $wpdb;

        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . self::EMAIL_LOG_TABLE );
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . self::MATCHES_TABLE );
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}" . self::REQUESTS_TABLE );

        foreach ( [
            'gma_page_become', 'gma_page_stop',
            'gma_page_request', 'gma_page_response',
            'gma_page_offer_response', 'gma_page_status',
            'gma_page_guide', 'gma_page_admin_panel',
            // Legacy keys (cleaned up if present).
            'gma_page_register', 'gma_page_deregister', 'gma_page_release',
        ] as $key ) {
            $page_id = get_option( $key );
            if ( $page_id ) {
                wp_delete_post( (int) $page_id, true );
                delete_option( $key );
            }
        }

        delete_option( 'gma_buddy_db_version' );
        delete_option( 'gma_buddy_settings' );
    }
}
