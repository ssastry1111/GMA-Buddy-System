<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy_Request {

    // ── Write operations ──────────────────────────────────────────────────────

    /**
     * Create a new pending buddy request.
     * Any existing pending or rejected requests from this newbie are cancelled first.
     *
     * @param array $data  Keys: first_name, last_name, email, mobile, dest_city,
     *                           dest_country, arrival_date, is_married, has_children, description
     * @return int|false  New request ID, or false on failure.
     */
    public static function create( int $newbie_id, array $data ) {
        global $wpdb;
        $tbl = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;

        if ( empty( $data['dest_city'] ) ) {
            return false;
        }

        // Cancel previous open requests.
        $wpdb->query( $wpdb->prepare(
            "UPDATE $tbl SET status = 'cancelled'
              WHERE newbie_id = %d AND status IN ('pending','rejected')",
            $newbie_id
        ) );

        // Normalise arrival date — store NULL if blank.
        $arrival_raw  = sanitize_text_field( $data['arrival_date'] ?? '' );
        $arrival_date = $arrival_raw ? date( 'Y-m-d', strtotime( $arrival_raw ) ) : null;

        $ok = $wpdb->insert( $tbl, [
            'newbie_id'    => $newbie_id,
            'first_name'   => sanitize_text_field( $data['first_name']   ?? '' ),
            'last_name'    => sanitize_text_field( $data['last_name']    ?? '' ),
            'email'        => sanitize_email(      $data['email']        ?? '' ),
            'mobile'       => sanitize_text_field( $data['mobile']       ?? '' ),
            'dest_city'    => sanitize_text_field( $data['dest_city']    ?? '' ),
            'dest_country' => sanitize_text_field( $data['dest_country'] ?? '' ),
            'arrival_date' => $arrival_date,
            'is_married'   => ! empty( $data['is_married']   ) ? 1 : 0,
            'has_children' => ! empty( $data['has_children'] ) ? 1 : 0,
            'university'   => sanitize_text_field( $data['university'] ?? '' ),
            'course'       => strtolower( $data['university'] ?? '' ) !== 'na' ? sanitize_text_field( $data['course'] ?? '' ) : '',
            'description'  => sanitize_textarea_field( $data['description'] ?? '' ),
            'status'       => 'pending',
        ], [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' ] );

        if ( $ok ) {
            GMA_Logger::info( 'db_insert', 'Request created', [
                'request_id' => (int) $wpdb->insert_id,
                'newbie_id'  => $newbie_id,
                'city'       => $data['dest_city'] ?? '',
                'status'     => 'pending',
            ] );
            return (int) $wpdb->insert_id;
        }

        GMA_Logger::error( 'db_insert', 'Request INSERT failed', [
            'newbie_id' => $newbie_id,
            'db_error'  => $wpdb->last_error,
            'data_keys' => array_keys( $data ),
        ] );
        return false;
    }


    /**
     * Admin creates a buddy request on behalf of a newbie using their most
     * recent request data, then immediately proposes a specific buddy.
     * Returns WP_Error on failure or the request_id on success.
     *
     * @return int|WP_Error
     */
    public static function admin_place_request( int $newbie_id, int $buddy_id ) {
        // Pull most recent request data for this newbie (any status).
        $last = self::get_last_request_for_newbie( $newbie_id );
        if ( ! $last || empty( $last->dest_city ) ) {
            return new WP_Error( 'no_data', 'No prior request data found for this newbie. Ask them to fill in the Request a Buddy page first.' );
        }

        // Re-create from prior data (cancel any existing open request first).
        $wp_user = get_user_by( 'ID', $newbie_id );
        $data = [
            'first_name'   => $last->first_name,
            'last_name'    => $last->last_name,
            'email'        => $last->email ?: ( $wp_user ? $wp_user->user_email : '' ),
            'mobile'       => $last->mobile,
            'dest_city'    => $last->dest_city,
            'dest_country' => $last->dest_country,
            'arrival_date' => $last->arrival_date,
            'is_married'   => $last->is_married,
            'has_children' => $last->has_children,
            'university'   => $last->university,
            'course'       => $last->course,
            'description'  => $last->description,
        ];

        $request_id = self::create( $newbie_id, $data );
        if ( ! $request_id ) {
            return new WP_Error( 'db_error', 'Could not create request. Please try again.' );
        }

        // Propose the buddy — proposed_by = 'admin'.
        $result = self::propose_buddy( $request_id, $buddy_id, 'admin' );
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // Notify newbie that admin placed a request on their behalf.
        GMA_Buddy_Notifications::send_admin_placed_request( $request_id );

        return $request_id;
    }

    /**
     * Propose a specific buddy for a request (by newbie choosing or admin assigning).
     * Generates a unique token, stores it on the request, and sends the email.
     *
     * @param string $proposed_by  'newbie' | 'admin'
     * @return true|WP_Error
     */
    public static function propose_buddy( int $request_id, int $buddy_id, string $proposed_by = 'newbie' ) {
        global $wpdb;

        $request = self::get_request( $request_id );
        if ( ! $request ) {
            return new WP_Error( 'not_found', 'Request not found.' );
        }

        if ( in_array( $request->status, [ 'matched', 'released', 'cancelled' ], true ) ) {
            return new WP_Error( 'wrong_status', 'This request can no longer be modified.' );
        }

        if ( ! GMA_Buddy::is_buddy( $buddy_id ) ) {
            return new WP_Error( 'not_buddy', 'The selected user is not a registered buddy.' );
        }

        // Read expiry days from settings.
        $settings     = GMA_Buddy_Notifications::get_settings();
        $expiry_days  = max( 1, (int) ( $settings['token_expiry_days'] ?? 7 ) );
        $token        = bin2hex( random_bytes( 32 ) );
        $token_expires = gmdate( 'Y-m-d H:i:s', time() + $expiry_days * DAY_IN_SECONDS );

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'awaiting_response',
                  buddy_id      = %d,
                  proposed_by   = %s,
                  token         = %s,
                  token_expires = %s
              WHERE id = %d",
            $buddy_id, $proposed_by, $token, $token_expires, $request_id
        ) );

        // Route email to the right party based on who initiated the proposal.
        if ( $proposed_by === 'buddy' ) {
            GMA_Buddy_Notifications::send_buddy_offer( $request_id, $token );
        } else {
            GMA_Buddy_Notifications::send_buddy_request( $request_id, $token );
        }
        GMA_Logger::info( 'propose', 'Buddy proposed', [ 'request_id' => $request_id, 'buddy_id' => $buddy_id, 'by' => $proposed_by ] );

        return true;
    }

    /**
     * A buddy accepts a request via their email token link.
     *
     * @return true|WP_Error
     */
    public static function accept( string $token ) {
        global $wpdb;

        $request = self::get_request_by_token( $token );
        if ( ! $request ) {
            return new WP_Error( 'invalid_token', 'This link is invalid or has expired. Please ask the requester to send a new invitation.' );
        }

        if ( $request->status !== 'awaiting_response' ) {
            return new WP_Error( 'already_processed', 'This request has already been processed.' );
        }

        // Create the match record.
        $initiated_by = $request->proposed_by === 'admin' ? 'admin'
                      : ( $request->proposed_by === 'buddy' ? 'buddy' : 'newbie' );

        // Defensively check whether initiated_by column exists — the ALTER TABLE
        // migration may have silently failed on some hosts. Try to add it now if
        // missing, then include or exclude it from the INSERT accordingly.
        $mtbl      = $wpdb->prefix . GMA_Buddy_DB::MATCHES_TABLE;
        $mcols     = $wpdb->get_col( "SHOW COLUMNS FROM {$mtbl}", 0 ) ?: [];
        $has_col   = in_array( 'initiated_by', $mcols, true );
        if ( ! $has_col ) {
            // Attempt to add the column inline — ignore error if it already exists.
            $wpdb->query( "ALTER TABLE {$mtbl} ADD COLUMN `initiated_by` VARCHAR(20) NOT NULL DEFAULT 'newbie'" );
            $mcols2  = $wpdb->get_col( "SHOW COLUMNS FROM {$mtbl}", 0 ) ?: [];
            $has_col = in_array( 'initiated_by', $mcols2, true );
            GMA_Logger::info( 'upgrade', 'Inline initiated_by add — result: ' . ( $has_col ? 'OK' : 'FAILED' ) );
        }

        $insert_data   = [
            'request_id' => $request->id,
            'newbie_id'  => $request->newbie_id,
            'buddy_id'   => $request->buddy_id,
            'matched_at' => current_time( 'mysql' ),
        ];
        $insert_format = [ '%d', '%d', '%d', '%s' ];
        if ( $has_col ) {
            $insert_data['initiated_by'] = $initiated_by;
            $insert_format[]             = '%s';
        }

        $ok = $wpdb->insert( $mtbl, $insert_data, $insert_format );

        if ( ! $ok ) {
            return new WP_Error( 'db_error', 'Could not save the match. Please try again.' );
        }

        // Mark request as matched and clear the one-time token.
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'matched', token = '', token_expires = NULL WHERE id = %d",
            $request->id
        ) );

        GMA_Buddy_Notifications::send_match_confirmed( $request->id );
        GMA_Logger::info( 'accept', 'Buddy accepted request', [ 'request_id' => $request->id, 'buddy_id' => $request->buddy_id, 'newbie_id' => $request->newbie_id ] );

        return true;
    }

    /**
     * A buddy rejects a request via their email token link.
     * The request reverts to 'rejected' so the newbie can choose another buddy.
     *
     * @return true|WP_Error
     */
    public static function reject( string $token, string $reason = '' ) {
        global $wpdb;

        $request = self::get_request_by_token( $token );
        if ( ! $request ) {
            return new WP_Error( 'invalid_token', 'This link is invalid or has expired.' );
        }

        if ( $request->status !== 'awaiting_response' ) {
            return new WP_Error( 'already_processed', 'This request has already been processed.' );
        }

        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = 'rejected', buddy_id = NULL, token = '', token_expires = NULL WHERE id = %d",
            $request->id
        ) );

        // If a buddy made the offer, the newbie is now declining — notify the buddy.
        // If a newbie/admin made the request, the buddy declined — notify the newbie.
        if ( $request->proposed_by === 'buddy' ) {
            GMA_Buddy_Notifications::send_offer_rejected_by_newbie( $request->id, $reason );
        } else {
            GMA_Buddy_Notifications::send_match_rejected( $request->id, $reason );
        }
        GMA_Logger::info( 'reject', 'Declined request', [ 'request_id' => $request->id, 'reason' => $reason ] );

        return true;
    }

    /**
     * Release an active match (by either party or by admin).
     *
     * @return true|WP_Error
     */
    public static function release( int $match_id, int $released_by_id, string $reason = '', bool $reopen_request = false, bool $suppress_notification = false ) {
        global $wpdb;

        $match = self::get_match( $match_id );
        if ( ! $match ) {
            return new WP_Error( 'not_found', 'Match not found.' );
        }

        if ( $match->released_at ) {
            return new WP_Error( 'already_released', 'This buddy arrangement has already been released.' );
        }

        // Update the match record.
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE .
            " SET released_at = %s, released_by_id = %d, release_reason = %s WHERE id = %d",
            current_time( 'mysql' ), $released_by_id, $reason, $match_id
        ) );

        // Mark the originating request.
        // $reopen_request = true sets it back to 'pending' (admin unassigning —
        // newbie still needs a buddy and should reappear in the queue).
        // Default 'released' is used when the newbie or buddy ends the arrangement.
        $new_request_status = $reopen_request ? 'pending' : 'cancelled';
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " SET status = %s, buddy_id = NULL, token = '', token_expires = NULL WHERE id = %d",
            $new_request_status, $match->request_id
        ) );

        if ( ! $suppress_notification ) {
            GMA_Buddy_Notifications::send_match_released( $match_id, $reason );
        }
        GMA_Logger::info( 'release', 'Match released', [ 'match_id' => $match_id, 'by' => $released_by_id, 'reason' => $reason ] );

        return true;
    }

    // ── Query helpers ─────────────────────────────────────────────────────────


    /**
     * Cancel an open request by ID (sets status to 'cancelled').
     * Used when a newbie withdraws their request.
     * The row is kept for history — only the status changes.
     *
     * @return true|WP_Error
     */
    public static function cancel_request( int $request_id, int $cancelled_by_id ) {
        global $wpdb;
        $tbl     = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;
        $request = self::get_request( $request_id );

        if ( ! $request ) {
            return new WP_Error( 'not_found', 'Request not found.' );
        }
        if ( in_array( $request->status, [ 'cancelled', 'matched' ], true ) ) {
            return new WP_Error( 'wrong_status', 'This request cannot be cancelled.' );
        }

        $wpdb->query( $wpdb->prepare(
            "UPDATE $tbl SET status = 'cancelled', buddy_id = NULL, token = '', token_expires = NULL WHERE id = %d",
            $request_id
        ) );

        // Notify the newbie so there is always an email trail of why they left the system.
        GMA_Buddy_Notifications::send_request_withdrawn( $request_id );

        GMA_Logger::info( 'cancel_request', 'Request cancelled', [
            'request_id'       => $request_id,
            'cancelled_by_id'  => $cancelled_by_id,
        ] );

        return true;
    }


    /**
     * Return open (unmatched) requests for a given destination city.
     * Used after buddy registration to show the buddy which newbies need help.
     */
    public static function get_unmatched_newbies_for_buddy_city( string $city ): array {
        global $wpdb;
        $tbl  = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;

        // Also fetch newbie_ids who currently have an awaiting_response row —
        // these must be excluded even if they also have older pending/released rows,
        // otherwise stale rows surface and the same newbie appears twice.
        $awaiting_newbie_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT newbie_id FROM $tbl
             WHERE dest_city LIKE %s AND status = 'awaiting_response'",
            '%' . $wpdb->esc_like( trim( $city ) ) . '%'
        ) ) ?: [];
        $awaiting_newbie_ids = array_map( 'intval', $awaiting_newbie_ids );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $tbl
             WHERE dest_city LIKE %s
               AND status IN ('pending','rejected')
             ORDER BY created_at DESC",
            '%' . $wpdb->esc_like( trim( $city ) ) . '%'
        ) ) ?: [];

        // Deduplicate by newbie_id — keep only the most recent row per newbie.
        $seen   = [];
        $result = [];
        foreach ( $rows as $r ) {
            // Skip if the newbie already has an active match.
            if ( self::get_active_match_for_newbie( (int) $r->newbie_id ) ) continue;
            // Skip if this newbie currently has an awaiting_response row anywhere in
            // this city — that row is handled by the greyed-out inject in render_status.
            if ( in_array( (int) $r->newbie_id, $awaiting_newbie_ids, true ) ) continue;
            // Skip duplicates — rows are ordered newest first within each newbie.
            if ( isset( $seen[ $r->newbie_id ] ) ) continue;
            $seen[ $r->newbie_id ] = true;

            $wp_user  = get_user_by( 'ID', $r->newbie_id );
            $result[] = [
                'request_id'   => (int) $r->id,
                'newbie_id'    => (int) $r->newbie_id,
                'name'         => trim( ( $r->first_name ?? '' ) . ' ' . ( $r->last_name ?? '' ) )
                                ?: ( $wp_user ? $wp_user->display_name : 'Unknown' ),
                'dest_city'    => $r->dest_city,
                'dest_country' => $r->dest_country,
                'arrival_date' => $r->arrival_date,
                'university'   => $r->university ?? '',
                'course'       => $r->course ?? '',
                'description'  => $r->description ?? '',
                'status'       => $r->status,
            ];
        }
        return $result;
    }

    /**
     * Return an outstanding offer made BY this buddy (proposed_by = 'buddy')
     * that is still awaiting the newbie's response.
     */
    public static function get_open_offer_for_buddy( int $buddy_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE buddy_id = %d
                AND proposed_by = 'buddy'
                AND status = 'awaiting_response'
              ORDER BY updated_at DESC LIMIT 1",
            $buddy_id
        ) ) ?: null;
    }


    /**
     * Return a request awaiting THIS BUDDY's response (proposed by newbie or admin).
     * Used on the status page so the buddy can accept/decline without an email link.
     * @deprecated Use get_all_pending_requests_for_buddy() to show all pending requests.
     */
    public static function get_pending_request_for_buddy( int $buddy_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE buddy_id = %d
                AND status = 'awaiting_response'
                AND (proposed_by = 'newbie' OR proposed_by = 'admin')
              ORDER BY updated_at DESC LIMIT 1",
            $buddy_id
        ) ) ?: null;
    }

    /**
     * Return ALL requests awaiting THIS BUDDY's response (proposed by newbie or admin).
     * Used on the status page — multiple newbies may have requested the same buddy.
     */
    public static function get_all_pending_requests_for_buddy( int $buddy_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE buddy_id = %d
                AND status = 'awaiting_response'
                AND (proposed_by = 'newbie' OR proposed_by = 'admin')
              ORDER BY updated_at ASC",
            $buddy_id
        ) ) ?: [];
    }

    /**
     * Return ALL outstanding offers made BY this buddy (proposed_by = 'buddy')
     * still awaiting the newbie's response.
     * Used on the Become a Buddy page to show greyed-out outgoing offers.
     */
    public static function get_all_pending_offers_by_buddy( int $buddy_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE buddy_id = %d
                AND proposed_by = 'buddy'
                AND status = 'awaiting_response'
              ORDER BY updated_at ASC",
            $buddy_id
        ) ) ?: [];
    }

    /**
     * Count effective slots used by a buddy: active matches + all awaiting_response rows.
     * Used on the Become a Buddy page to prevent over-commitment.
     */
    public static function get_effective_slots_used( int $buddy_id ): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE buddy_id = %d
                AND (
                    (status = 'matched')
                    OR (status = 'awaiting_response')
                )",
            $buddy_id
        ) );
    }

    /**
     * Return a buddy-initiated offer awaiting THIS NEWBIE's response.
     * Used on the status page so the newbie can accept/decline without an email link.
     */
    public static function get_pending_offer_for_newbie( int $newbie_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE newbie_id = %d
                AND status = 'awaiting_response'
                AND proposed_by = 'buddy'
              ORDER BY updated_at DESC LIMIT 1",
            $newbie_id
        ) ) ?: null;
    }

    public static function get_request( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE . " WHERE id = %d",
            $id
        ) ) ?: null;
    }

    public static function get_request_by_token( string $token ): ?object {
        global $wpdb;
        if ( ! $token ) return null;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE token = %s AND token_expires > %s",
            $token, current_time( 'mysql' )
        ) ) ?: null;
    }

    public static function get_match( int $id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE . " WHERE id = %d",
            $id
        ) ) ?: null;
    }

    /** Active (not yet released) match where this user is the newbie. */
    public static function get_active_match_for_newbie( int $newbie_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE .
            " WHERE newbie_id = %d AND released_at IS NULL ORDER BY matched_at DESC LIMIT 1",
            $newbie_id
        ) ) ?: null;
    }

    /** Active (not yet released) match where this user is the buddy (most recent). */
    public static function get_active_match_for_buddy( int $buddy_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE .
            " WHERE buddy_id = %d AND released_at IS NULL ORDER BY matched_at DESC LIMIT 1",
            $buddy_id
        ) ) ?: null;
    }

    /** All active (not yet released) matches where this user is the buddy. */
    public static function get_active_matches_for_buddy( int $buddy_id ): array {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE .
            " WHERE buddy_id = %d AND released_at IS NULL ORDER BY matched_at DESC",
            $buddy_id
        ) ) ?: [];
    }

    /**
     * Save a 1–5 star rating for a completed match.
     *
     * @param int    $match_id
     * @param int    $rating    1–5
     * @param string $note      Optional free-text feedback
     */
    public static function rate_match( int $match_id, int $rating, string $note = '' ): void {
        global $wpdb;
        $rating = max( 1, min( 5, $rating ) );
        $wpdb->update(
            $wpdb->prefix . GMA_Buddy_DB::MATCHES_TABLE,
            [ 'rating' => $rating, 'rating_note' => sanitize_textarea_field( $note ) ],
            [ 'id'     => $match_id ],
            [ '%d', '%s' ],
            [ '%d' ]
        );
        GMA_Logger::info( 'rating', 'Match rated', [ 'match_id' => $match_id, 'rating' => $rating ] );
    }

    /**
     * WP Cron handler — resets expired awaiting_response requests back to pending
     * and notifies the newbie to choose again.
     */
    public static function process_expired_tokens(): void {
        global $wpdb;
        $tbl     = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;
        $expired = $wpdb->get_results(
            "SELECT * FROM {$tbl} WHERE status = 'awaiting_response' AND token_expires < NOW()"
        ) ?: [];

        foreach ( $expired as $request ) {
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$tbl} SET status = 'pending', buddy_id = NULL, token = '', token_expires = NULL WHERE id = %d",
                $request->id
            ) );
            GMA_Buddy_Notifications::send_token_expired( (int) $request->id );
            GMA_Logger::info( 'cron', 'Expired token reset to pending', [ 'request_id' => $request->id ] );
        }
    }

    /**
     * Most recent open (pending / awaiting_response / rejected) request for a newbie.
     */

    /**
     * Return the most recent request for a newbie regardless of status.
     * Used ONLY for pre-filling the request form after withdrawal/cancellation.
     * Never use this for guards or matching logic.
     */
    public static function get_last_request_for_newbie( int $newbie_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE newbie_id = %d
              ORDER BY created_at DESC LIMIT 1",
            $newbie_id
        ) ) ?: null;
    }

    public static function get_open_request_for_newbie( int $newbie_id ): ?object {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE .
            " WHERE newbie_id = %d AND status IN ('pending','awaiting_response','rejected')
              ORDER BY created_at DESC LIMIT 1",
            $newbie_id
        ) ) ?: null;
    }

    /** All requests, newest first. Optional status filter. */
    public static function get_all_requests( string $status = '' ): array {
        global $wpdb;
        $tbl = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;

        if ( $status ) {
            return $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $tbl WHERE status = %s ORDER BY created_at DESC",
                $status
            ) ) ?: [];
        }

        return $wpdb->get_results( "SELECT * FROM $tbl ORDER BY created_at DESC" ) ?: [];
    }

    /** All matches. Pass true to get only active (not released) ones. */
    public static function get_all_matches( bool $active_only = false ): array {
        global $wpdb;
        $tbl = $wpdb->prefix . GMA_Buddy_DB::MATCHES_TABLE;
        $where = $active_only ? ' WHERE released_at IS NULL' : '';
        return $wpdb->get_results( "SELECT * FROM $tbl{$where} ORDER BY matched_at DESC" ) ?: [];
    }

    /** Dashboard counts. */
    public static function get_counts(): array {
        global $wpdb;
        $rt = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;
        $mt = $wpdb->prefix . GMA_Buddy_DB::MATCHES_TABLE;

        return [
            'total_buddies'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} m ON u.ID = m.user_id WHERE m.meta_key = 'gma_is_buddy' AND m.meta_value = '1'" ),
            'active_matches'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $mt WHERE released_at IS NULL" ),
            'pending_requests'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $rt WHERE status IN ('pending','rejected')" ),
            'awaiting_response'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $rt WHERE status = 'awaiting_response'" ),
        ];
    }
}
