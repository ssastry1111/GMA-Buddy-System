<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy {

    // ── Becoming a Buddy ──────────────────────────────────────────────────────

    /**
     * Make a user a buddy ("Become a Buddy").
     *
     * Data stored in wp_usermeta (survives plugin uninstall):
     *   gma_is_buddy, gma_buddy_first_name, gma_buddy_last_name,
     *   gma_buddy_email, gma_buddy_mobile, gma_buddy_city,
     *   gma_buddy_expertise, gma_buddy_bio, gma_buddy_started_at
     *
     * @param int   $user_id
     * @param array $data  Keys: first_name, last_name, email, mobile, dest_city, expertise, bio
     * @return true|WP_Error
     */
    public static function become( int $user_id, array $data ) {
        $wp_user = get_user_by( 'ID', $user_id );
        if ( ! $wp_user ) {
            return new WP_Error( 'invalid_user', 'User not found.' );
        }

        $first_name = sanitize_text_field( $data['first_name'] ?? '' );
        $last_name  = sanitize_text_field( $data['last_name']  ?? '' );
        $email      = sanitize_email(      $data['email']      ?? '' );
        $mobile     = sanitize_text_field( $data['mobile']     ?? '' );
        $city       = sanitize_text_field( $data['dest_city']   ?? '' );
        $country    = sanitize_text_field( $data['dest_country'] ?? '' );
        $university = sanitize_text_field( $data['university']  ?? '' );
        $course     = sanitize_text_field( $data['course']      ?? '' );

        if ( ! $mobile ) {
            return new WP_Error( 'missing_fields', 'Please enter your mobile number with country code.' );
        }
        if ( ! $city ) {
            return new WP_Error( 'missing_fields', 'Please enter the city you are based in.' );
        }
        if ( ! $university ) {
            return new WP_Error( 'missing_fields', 'Please enter your university or institution (or NA if not applicable).' );
        }

        update_user_meta( $user_id, 'gma_is_buddy',           1 );
        update_user_meta( $user_id, 'gma_buddy_first_name',   $first_name );
        update_user_meta( $user_id, 'gma_buddy_last_name',    $last_name );
        update_user_meta( $user_id, 'gma_buddy_email',        $email );
        update_user_meta( $user_id, 'gma_buddy_mobile',       $mobile );
        update_user_meta( $user_id, 'gma_buddy_city',         $city );
        update_user_meta( $user_id, 'gma_buddy_country',      $country );
        update_user_meta( $user_id, 'gma_buddy_university',   $university );
        update_user_meta( $user_id, 'gma_buddy_course',        strtolower( $university ) !== 'na' ? $course : '' );

        // Expertise is a multi-select — store as JSON array.
        $raw_expertise = $data['expertise'] ?? [];
        if ( ! is_array( $raw_expertise ) ) {
            $raw_expertise = array_filter( [ $raw_expertise ] );
        }
        $allowed_expertise = [ 'university_studies', 'career_growth', 'living_abroad', 'all' ];
        $clean_expertise   = array_values( array_intersect( $raw_expertise, $allowed_expertise ) );
        if ( in_array( 'all', $clean_expertise, true ) ) {
            $clean_expertise = [ 'university_studies', 'career_growth', 'living_abroad' ];
        }
        update_user_meta( $user_id, 'gma_buddy_expertise', wp_json_encode( $clean_expertise ) );
        update_user_meta( $user_id, 'gma_buddy_bio',        sanitize_textarea_field( $data['bio'] ?? '' ) );
        update_user_meta( $user_id, 'gma_buddy_started_at', current_time( 'mysql' ) );

        $was_buddy = self::is_buddy( $user_id );
        GMA_Logger::info( 'become', $was_buddy ? 'Buddy profile updated' : 'Buddy registered', [
            'user_id'    => $user_id,
            'email'      => $wp_user->user_email,
            'city'       => $city,
            'country'    => $country,
            'university' => $university,
        ] );

        return true;
    }

    /**
     * Stop a user from being a buddy ("Stop Buddying").
     * Sets gma_is_buddy = 0; all other meta retained for audit.
     * Any active matches are released and newbies notified.
     *
     * @param int $user_id
     * @return true|WP_Error
     */
    public static function stop_buddying( int $user_id ) {
        if ( ! self::is_buddy( $user_id ) ) {
            return new WP_Error( 'not_a_buddy', 'You are not currently an active buddy.' );
        }

        // Release ALL active matches and notify each newbie.
        // reopen_request=true puts each newbie back to 'pending'.
        $matches = GMA_Buddy_Request::get_active_matches_for_buddy( $user_id );
        foreach ( $matches as $match ) {
            GMA_Buddy_Notifications::send_buddy_stopped( $match->id );
            GMA_Buddy_Request::release(
                $match->id,
                $user_id,
                'Buddy stopped buddying via the GMA Buddy System.',
                true,  // reopen_request
                true   // suppress_notification — send_buddy_stopped handles it
            );
        }

        // Cancel any pending awaiting-response requests where this user is the chosen buddy.
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'pending', buddy_id = NULL, token = NULL, token_expires = NULL
              WHERE buddy_id = %d AND status = 'awaiting_response'",
            $user_id
        ) );

        GMA_Logger::info( 'stop_buddying', 'Buddy stopped buddying', [
            'user_id'          => $user_id,
            'matches_released' => count( $matches ),
        ] );

        update_user_meta( $user_id, 'gma_is_buddy', 0 );
        delete_user_meta( $user_id, 'gma_buddy_is_paused' );
        return true;
    }

    // ── Profile helpers ───────────────────────────────────────────────────────

    public static function get_profile( int $user_id ): array {
        $wp_user = get_user_by( 'ID', $user_id );

        $wp_first = (string) get_user_meta( $user_id, 'first_name', true );
        $wp_last  = (string) get_user_meta( $user_id, 'last_name',  true );
        if ( ! $wp_first && ! $wp_last && $wp_user ) {
            $parts    = explode( ' ', $wp_user->display_name, 2 );
            $wp_first = $parts[0] ?? '';
            $wp_last  = $parts[1] ?? '';
        }
        $legacy_first = (string) get_user_meta( $user_id, 'gma_buddy_first_name', true );
        $legacy_last  = (string) get_user_meta( $user_id, 'gma_buddy_last_name',  true );

        // Read started_at; fall back to legacy registered_at for pre-migration installs.
        $started_at = (string) get_user_meta( $user_id, 'gma_buddy_started_at', true );
        if ( ! $started_at ) {
            $started_at = (string) get_user_meta( $user_id, 'gma_buddy_registered_at', true );
        }

        return [
            'is_buddy'      => (bool)   get_user_meta( $user_id, 'gma_is_buddy',         true ),
            'first_name'    => $wp_first  ?: $legacy_first,
            'last_name'     => $wp_last   ?: $legacy_last,
            'email'         => $wp_user   ? $wp_user->user_email : '',
            'wp_username'   => $wp_user   ? $wp_user->user_login    : '',
            'wp_role'       => $wp_user   ? self::get_display_role( $wp_user ) : '',
            'wp_registered' => $wp_user   ? $wp_user->user_registered : '',
            'wp_edit_url'   => $wp_user   ? get_edit_user_link( $user_id ) : '',
            'mobile'        => (string) get_user_meta( $user_id, 'gma_buddy_mobile',     true ),
            'city'          => (string) get_user_meta( $user_id, 'gma_buddy_city',       true ),
            'country'       => (string) get_user_meta( $user_id, 'gma_buddy_country',    true ),
            'is_paused'     => (bool)   get_user_meta( $user_id, 'gma_buddy_is_paused',  true ),
            'university'    => (string) get_user_meta( $user_id, 'gma_buddy_university', true ),
            'course'        => (string) get_user_meta( $user_id, 'gma_buddy_course',     true ),
            'expertise_raw' => (string) get_user_meta( $user_id, 'gma_buddy_expertise',  true ),
            'expertise'     => self::decode_expertise( (string) get_user_meta( $user_id, 'gma_buddy_expertise', true ) ),
            'bio'           => (string) get_user_meta( $user_id, 'gma_buddy_bio',        true ),
            'started_at'    => $started_at,
        ];
    }

    public static function decode_expertise( string $raw ): array {
        if ( empty( $raw ) ) return [];
        $decoded = json_decode( $raw, true );
        if ( is_array( $decoded ) ) return $decoded;
        return [ $raw ];
    }

    public static function expertise_labels(): array {
        return [
            'university_studies' => 'University Studies',
            'career_growth'      => 'Career Growth',
            'living_abroad'      => 'Living Abroad',
        ];
    }

    private static function get_display_role( WP_User $user ): string {
        $labels = [
            'administrator' => 'Administrator',
            'editor'        => 'Editor',
            'mentor'        => 'Mentor',
            'subscriber'    => 'Subscriber',
            'customer'      => 'Customer',
        ];
        foreach ( $labels as $role => $label ) {
            if ( in_array( $role, (array) $user->roles, true ) ) {
                return $label;
            }
        }
        return ucfirst( $user->roles[0] ?? '' );
    }


    // ── Admin removal from buddy system ──────────────────────────────────────

    public static function remove_from_buddy_system( int $user_id ) {
        if ( ! get_user_by( 'ID', $user_id ) ) {
            return new WP_Error( 'invalid_user', 'User not found.' );
        }

        $matches = GMA_Buddy_Request::get_active_matches_for_buddy( $user_id );
        foreach ( $matches as $match ) {
            GMA_Buddy_Notifications::send_buddy_stopped( $match->id );
            GMA_Buddy_Request::release( $match->id, $user_id, 'Removed from buddy system by admin.', true, true );
        }

        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'pending', buddy_id = NULL, token = '', token_expires = NULL
              WHERE buddy_id = %d AND status = 'awaiting_response'",
            $user_id
        ) );

        $meta_keys = [
            'gma_is_buddy', 'gma_buddy_first_name', 'gma_buddy_last_name',
            'gma_buddy_email', 'gma_buddy_mobile', 'gma_buddy_city',
            'gma_buddy_university', 'gma_buddy_course', 'gma_buddy_expertise',
            'gma_buddy_bio', 'gma_buddy_started_at', 'gma_buddy_registered_at',
        ];
        foreach ( $meta_keys as $key ) {
            delete_user_meta( $user_id, $key );
        }

        GMA_Logger::info( 'admin_remove', 'Buddy removed from buddy system', [ 'user_id' => $user_id ] );
        return true;
    }

    public static function remove_newbie_from_buddy_system( int $user_id ) {
        if ( ! get_user_by( 'ID', $user_id ) ) {
            return new WP_Error( 'invalid_user', 'User not found.' );
        }

        $match = GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
        if ( $match ) {
            GMA_Buddy_Request::release( $match->id, $user_id, 'Newbie removed from buddy system by admin.' );
        }

        // Email the newbie before cancelling requests — provides an audit trail.
        GMA_Buddy_Notifications::send_newbie_removed_by_admin( $user_id );

        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'cancelled', buddy_id = NULL, token = '', token_expires = NULL
              WHERE newbie_id = %d AND status IN ('pending','rejected','awaiting_response','released')",
            $user_id
        ) );

        GMA_Logger::info( 'admin_remove', 'Newbie removed from buddy system', [ 'user_id' => $user_id ] );
        return true;
    }


    // ── Pause / Unpause ───────────────────────────────────────────────────────

    public static function pause( int $user_id ): void {
        update_user_meta( $user_id, 'gma_buddy_is_paused', 1 );

        // Release all active matches and notify each newbie.
        $matches = GMA_Buddy_Request::get_active_matches_for_buddy( $user_id );
        foreach ( $matches as $match ) {
            GMA_Buddy_Notifications::send_buddy_paused_notification( $match->id );
            GMA_Buddy_Request::release( $match->id, $user_id, 'Buddy temporarily paused service.', true, true );
        }

        // Also reset any awaiting_response requests (newbies waiting for this buddy
        // to approve their request) back to pending — otherwise they are left hanging.
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'pending', buddy_id = NULL, token = NULL, token_expires = NULL
              WHERE buddy_id = %d AND status = 'awaiting_response'",
            $user_id
        ) );

        GMA_Logger::info( 'pause', 'Buddy paused', [ 'user_id' => $user_id ] );
    }

    public static function unpause( int $user_id ): void {
        delete_user_meta( $user_id, 'gma_buddy_is_paused' );
        GMA_Logger::info( 'pause', 'Buddy unpaused', [ 'user_id' => $user_id ] );
    }

    // ── Capacity ──────────────────────────────────────────────────────────────

    public static function get_active_match_count_for_buddy( int $user_id ): int {
        return count( GMA_Buddy_Request::get_active_matches_for_buddy( $user_id ) );
    }

    public static function is_at_capacity( int $user_id ): bool {
        return self::get_active_match_count_for_buddy( $user_id ) >= 3;
    }

    public static function is_buddy( int $user_id ): bool {
        return (bool) get_user_meta( $user_id, 'gma_is_buddy', true );
    }

    // ── Availability query ────────────────────────────────────────────────────

    public static function get_available_buddies( string $city, string $country ): array {
        $meta_query = [
            'relation' => 'AND',
            [ 'key' => 'gma_is_buddy',   'value' => '1', 'compare' => '=' ],
            [ 'key' => 'gma_buddy_city', 'value' => $city, 'compare' => 'LIKE' ],
            [
                'relation' => 'OR',
                [ 'key' => 'gma_buddy_is_paused', 'compare' => 'NOT EXISTS' ],
                [ 'key' => 'gma_buddy_is_paused', 'value'   => '0', 'compare' => '=' ],
            ],
        ];
        if ( $country ) {
            $meta_query[] = [ 'key' => 'gma_buddy_country', 'value' => $country, 'compare' => 'LIKE' ];
        }

        $users = get_users( [
            'meta_query' => $meta_query,
            'fields'     => 'ID',
            'number'     => 200,
        ] );

        $available = [];
        foreach ( $users as $uid ) {
            if ( self::get_active_match_count_for_buddy( (int) $uid ) >= 3 ) {
                continue;
            }
            $user      = get_user_by( 'ID', $uid );
            $profile   = self::get_profile( (int) $uid );
            $full_name = trim( $profile['first_name'] . ' ' . $profile['last_name'] )
                       ?: $user->display_name;
            $available[] = [
                'id'        => (int) $uid,
                'name'      => $full_name,
                'email'     => $profile['email'] ?: $user->user_email,
                'mobile'    => $profile['mobile'],
                'city'      => $profile['city'],
                'expertise' => $profile['expertise'],
                'bio'       => $profile['bio'],
            ];
        }

        return $available;
    }

    public static function get_all_buddies(): array {
        $users = get_users( [
            'meta_key'   => 'gma_is_buddy',
            'meta_value' => '1',
            'fields'     => 'ID',
            'number'     => 500,
        ] );

        $result = [];
        foreach ( $users as $uid ) {
            $user      = get_user_by( 'ID', $uid );
            $profile   = self::get_profile( (int) $uid );
            $match     = GMA_Buddy_Request::get_active_match_for_buddy( (int) $uid );
            $full_name = trim( $profile['first_name'] . ' ' . $profile['last_name'] )
                       ?: $user->display_name;
            $result[] = [
                'id'            => (int) $uid,
                'name'          => $full_name,
                'first_name'    => $profile['first_name'],
                'last_name'     => $profile['last_name'],
                'email'         => $profile['email'],
                'wp_username'   => $profile['wp_username'],
                'wp_role'       => $profile['wp_role'],
                'wp_registered' => $profile['wp_registered'],
                'wp_edit_url'   => $profile['wp_edit_url'],
                'mobile'        => $profile['mobile'],
                'city'          => $profile['city'],
                'country'       => $profile['country'],
                'is_paused'     => $profile['is_paused'],
                'university'    => $profile['university'],
                'course'        => $profile['course'],
                'expertise'     => $profile['expertise'],
                'bio'           => $profile['bio'],
                'started_at'    => $profile['started_at'],
                'is_matched'    => (bool) $match,
                'match_id'      => $match ? $match->id : null,
            ];
        }

        return $result;
    }
}
