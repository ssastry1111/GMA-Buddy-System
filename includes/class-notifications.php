<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy_Notifications {

    // ── Settings ──────────────────────────────────────────────────────────────

    public static function get_settings(): array {
        return wp_parse_args( get_option( 'gma_buddy_settings', [] ), [
            'cc_emails'         => 'ssastry1111@gmail.com, naik.nitin@gmail.com',
            'token_expiry_days' => 7,
            'from_name'         => 'Global Mentoring Academy',
            'from_email'        => 'support@globalmentoringacademy.com',
        ] );
    }

    /** @return string[]  Validated admin notification email addresses (plain, no display name) */
    public static function get_cc_emails(): array {
        $settings = self::get_settings();
        $raw      = $settings['cc_emails'] ?? '';
        return array_values( array_filter(
            array_map( 'trim', explode( ',', $raw ) ),
            'is_email'
        ) );
    }

    /** URL of the buddy-response page (accept/reject links). */
    public static function get_response_url(): string {
        $page_id = get_option( 'gma_page_response' );
        return $page_id ? (string) get_permalink( (int) $page_id ) : home_url( '/buddy-request-response/' );
    }

    // ── Email: buddy receives a request ──────────────────────────────────────

    /**
     * Sent to the buddy when a newbie (or admin) proposes them.
     * Contains one-click Accept and Decline links.
     * CC: configured admin addresses.
     */
    public static function send_buddy_request( int $request_id, string $token ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $newbie_wp     = get_user_by( 'ID', $request->newbie_id );

        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $newbie_full = self::full_name_from_request( $request, $newbie_wp );
        $buddy_email = $buddy_profile['email'] ?: $buddy_wp->user_email;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $expiry_days = max( 1, (int) ( $settings['token_expiry_days'] ?? 7 ) );

        $accept_url = esc_url_raw( add_query_arg(
            [ 'gma_action' => 'accept', 'token' => $token ],
            self::get_response_url()
        ) );
        $reject_url = esc_url_raw( add_query_arg(
            [ 'gma_action' => 'reject', 'token' => $token ],
            self::get_response_url()
        ) );

        $proposed_label = $request->proposed_by === 'admin'
            ? "The {$site_name} support team"
            : $newbie_full;

        $status_url   = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();
        $subject = "[{$site_name}] Buddy request from {$newbie_full}";
        $newbie_details = self::format_newbie_details( $request );
        $body    =
            "Dear {$buddy_full},\n\n" .
            "{$newbie_full} is looking for a buddy in {$request->dest_city}" .
            ( $request->dest_country ? ", {$request->dest_country}" : '' ) .
            " and {$proposed_label} has suggested you as their buddy.\n\n" .
            "Here are their details:\n{$newbie_details}\n\n";

        $body .=
            "Please respond within {$expiry_days} day" . ( $expiry_days !== 1 ? 's' : '' ) .
            " by clicking one of the links below:\n\n" .
            "ACCEPT this request:\n{$accept_url}\n\n" .
            "DECLINE this request (you will be asked for a brief reason):\n{$reject_url}\n\n" .
            "You can also respond directly from your Status page on the website\n" .
            "(even if this email goes to your spam folder):\n{$status_url}\n\n" .
            "If you have any questions, reply to this email and our support team will be happy to help.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $headers = self::build_headers( $settings['from_name'], $settings['from_email'], [] );
        self::send_mail( self::format_address( $buddy_full, $buddy_email ), $subject, $body, $headers, 'buddy_request' );
        GMA_Email_Log::record( 'buddy_request', $buddy_email, $buddy_full, $subject, (int) $request_id );

        $arranged_by = $request->proposed_by === 'admin' ? 'Admin-arranged' : 'Newbie-initiated';
        self::send_admin_notification(
            'Buddy Request Sent',
            "{$arranged_by} buddy request.\n\n"
            . "Newbie: {$newbie_full}\n"
            . "Buddy:  {$buddy_full} ({$buddy_email})\n\n"
            . "Newbie details:\n{$newbie_details}\n\n"
            . "Action taken: {$buddy_full} was notified by email with full newbie details and asked to accept or decline."
        );
    }

    // ── Email: match confirmed ────────────────────────────────────────────────

    /**
     * Sent to both newbie and buddy when the buddy accepts.
     * Each email personalised; both include the other party's contact details.
     */
    public static function send_match_confirmed( int $request_id ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $newbie_wp     = get_user_by( 'ID', $request->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );

        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: $newbie_wp->user_email;
        $buddy_full   = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email  = $buddy_profile['email'] ?: $buddy_wp->user_email;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $headers     = self::build_headers( $settings['from_name'], $settings['from_email'], [] );
        $release_url = get_permalink( get_option( 'gma_page_stop' ) );
        $city        = $request->dest_city . ( $request->dest_country ? ", {$request->dest_country}" : '' );

        // Check if admin-arranged.
        $admin_note = $request->proposed_by === 'admin'
            ? "\n\nNote: This match was arranged by the GMA administration team."
            : '';

        // ── To newbie ──
        $buddy_details = self::format_buddy_details( $buddy_profile, $buddy_email );
        $subject_n = "[{$site_name}] Great news — {$buddy_full} is your new buddy!";
        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject_n,
            "Dear {$newbie_full},\n\n" .
            "Wonderful news! {$buddy_full} has agreed to be your buddy in {$city}.{$admin_note}\n\n" .
            "Here are your buddy's full details:\n{$buddy_details}\n\n" .
            "When you are ready to close this arrangement, visit:\n{$release_url}\n\n" .
            "We wish you a smooth and happy transition,\n{$site_name} Support Team",
            $headers
        );
        GMA_Email_Log::record( 'match_confirmed_newbie', $newbie_email, $newbie_full, $subject_n, (int) $request_id );

        // ── To buddy ──
        $newbie_details_confirmed = self::format_newbie_details( $request );
        $subject_b = "[{$site_name}] You are now matched with {$newbie_full}";
        wp_mail(
            self::format_address( $buddy_full, $buddy_email ),
            $subject_b,
            "Dear {$buddy_full},\n\n" .
            "Thank you for accepting! You are now matched with {$newbie_full} " .
            "as they settle in {$city}.{$admin_note}\n\n" .
            "Here are their full details:\n{$newbie_details_confirmed}\n\n" .
            "Thank you for giving back to the GMA community,\n{$site_name} Support Team",
            $headers
        );
        GMA_Email_Log::record( 'match_confirmed_buddy', $buddy_email, $buddy_full, $subject_b, (int) $request_id );

        $buddy_details_admin  = self::format_buddy_details( $buddy_profile, $buddy_email );
        $newbie_details_admin = self::format_newbie_details( $request );
        $arranged_note = $admin_note ? '\nNote: Admin-arranged match.' : '';
        self::send_admin_notification(
            'Match Confirmed',
            "Buddy accepted a newbie request. Both parties are now matched.{$arranged_note}\n\n"
            . "Newbie: {$newbie_full} ({$newbie_email})\nBuddy:  {$buddy_full} ({$buddy_email})\n\n"
            . "Newbie details:\n{$newbie_details_admin}\n\n"
            . "Buddy details:\n{$buddy_details_admin}\n\n"
            . "Action taken: Both parties were notified by email with each other's full contact details."
        );
    }

    // ── Email: buddy declined a request ──────────────────────────────────────

    /**
     * Sent to the newbie when their chosen buddy declines.
     */
    public static function send_match_rejected( int $request_id, string $reason = '' ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $newbie_wp    = get_user_by( 'ID', $request->newbie_id );
        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: $newbie_wp->user_email;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $request_url = get_permalink( get_option( 'gma_page_request' ) );

        $body =
            "Dear {$newbie_full},\n\n" .
            "Unfortunately the buddy you selected was unable to accept your request at this time.\n\n";

        if ( $reason ) {
            $body .= "Their reason: {$reason}\n\n";
        }

        $body .=
            "No worries — please visit the link below to choose another available buddy:\n{$request_url}\n\n" .
            "Our support team is also happy to help you find the right match — just reply to this email.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $subject_r = "[{$site_name}] Update on your buddy request";
        $headers_r  = self::build_headers( $settings['from_name'], $settings['from_email'], [] );
        self::send_mail( self::format_address( $newbie_full, $newbie_email ), $subject_r, $body, $headers_r, 'match_rejected' );
        GMA_Email_Log::record( 'match_rejected', $newbie_email, $newbie_full, $subject_r, (int) $request_id );

        $rejected_buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $rejected_buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $rejected_buddy_full    = self::full_name_from_profile( $rejected_buddy_profile, $rejected_buddy_wp );
        $reason_note = $reason ? "\nReason given: {$reason}" : '';
        self::send_admin_notification(
            'Buddy Declined Request',
            "A buddy declined a newbie request.{$reason_note}\n\n"
            . "Newbie: {$newbie_full} ({$newbie_email})\n"
            . "Buddy:  {$rejected_buddy_full}\n\n"
            . "Action taken: {$newbie_full} was notified by email that their request was declined and invited to choose another buddy."
        );
    }

    // ── Email: newbie releases their buddy ────────────────────────────────────

    /**
     * Sent to the buddy when the newbie (or admin) releases the arrangement.
     * CC: configured admin addresses.
     */
    public static function send_match_released( int $match_id, string $reason = '' ): void {
        $match = GMA_Buddy_Request::get_match( $match_id );
        if ( ! $match ) return;

        $newbie_wp     = get_user_by( 'ID', $match->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $match->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $match->buddy_id );

        // Reconstruct newbie name from the original request if available.
        $request     = GMA_Buddy_Request::get_request( $match->request_id );
        $newbie_full = $request
            ? self::full_name_from_request( $request, $newbie_wp )
            : ( $newbie_wp ? $newbie_wp->display_name : 'Your newbie' );
        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email = $buddy_profile['email'] ?: $buddy_wp->user_email;

        $settings  = self::get_settings();
        $site_name = get_bloginfo( 'name' );

        $body =
            "Dear {$buddy_full},\n\n" .
            "{$newbie_full} has released you from the buddy arrangement. " .
            "You are now free and available to support other new arrivals.\n\n";

        if ( $reason ) {
            $body .= "Reason given: {$reason}\n\n";
        }

        $body .=
            "Thank you for the time and support you gave to {$newbie_full} — " .
            "it makes a real difference to new arrivals.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $subject_rel = "[{$site_name}] You have been released as a buddy by {$newbie_full}";
        $headers_rel = self::build_headers( $settings['from_name'], $settings['from_email'], [] );
        self::send_mail( self::format_address( $buddy_full, $buddy_email ), $subject_rel, $body, $headers_rel, 'match_released' );
        GMA_Email_Log::record( 'match_released', $buddy_email, $buddy_full, $subject_rel, null, (int) $match_id );

        $release_reason_note = $reason ? "\nReason: {$reason}" : '';
        $rel_newbie_wp   = get_user_by( 'ID', $match->newbie_id );
        $rel_request     = GMA_Buddy_Request::get_request( $match->request_id );
        $rel_newbie_full = $rel_request
            ? self::full_name_from_request( $rel_request, $rel_newbie_wp )
            : ( $rel_newbie_wp ? $rel_newbie_wp->display_name : 'Unknown newbie' );
        self::send_admin_notification(
            'Match Released by Newbie',
            "A newbie released their buddy arrangement.{$release_reason_note}\n\n"
            . "Newbie: {$rel_newbie_full}\n"
            . "Buddy:  {$buddy_full} ({$buddy_email})\n\n"
            . "Action taken: {$buddy_full} was notified by email. The buddy remains active and available."
        );
    }

    // ── Email: buddy stops buddying while still matched ──────────────────────────

    /**
     * Sent to the newbie (and CC admins) when their buddy stops buddying.
     * Called from GMA_Buddy::stop_buddying() before the match is released.
     */
    public static function send_buddy_stopped( int $match_id ): void {
        $match = GMA_Buddy_Request::get_match( $match_id );
        if ( ! $match ) return;

        $newbie_wp     = get_user_by( 'ID', $match->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $match->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $match->buddy_id );
        $request       = GMA_Buddy_Request::get_request( $match->request_id );

        // Null-safe name and email resolution.
        $newbie_full  = $request
            ? self::full_name_from_request( $request, $newbie_wp )
            : ( $newbie_wp ? $newbie_wp->display_name : 'there' );
        $newbie_email = '';
        if ( $request && ! empty( $request->email ) )          $newbie_email = $request->email;
        elseif ( $newbie_wp && ! empty( $newbie_wp->user_email ) ) $newbie_email = $newbie_wp->user_email;

        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email = $buddy_profile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $status_url  = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();

        // ── Email to newbie ──────────────────────────────────────────────
        if ( $newbie_email ) {
            $body_newbie =
                "Dear {$newbie_full},\n\n" .
                "We wanted to let you know that {$buddy_full}, your current buddy, " .
                "has stopped buddying and is no longer available.\n\n" .
                "We apologise for any inconvenience. The GMA team will work to assign you " .
                "a new buddy as soon as possible. In the meantime, please visit your " .
                "Status page where you may find another available buddy you can connect with:\n{$status_url}\n\n" .
                "You can also reply to this email and our support team will be happy to assist you directly.\n\n" .
                "Warm regards,\n{$site_name} Support Team";

            $subject_newbie = "[{$site_name}] Your buddy {$buddy_full} is no longer available";
            wp_mail(
                self::format_address( $newbie_full, $newbie_email ),
                $subject_newbie,
                $body_newbie,
                self::build_headers( $settings['from_name'], $settings['from_email'], [] )
            );
            GMA_Email_Log::record( 'buddy_stopped', $newbie_email, $newbie_full, $subject_newbie, null, (int) $match_id );
        }

        // ── Confirmation email to the buddy who stopped buddying ─────────────
        if ( $buddy_email ) {
            $register_url = get_permalink( get_option( 'gma_page_become' ) ) ?: home_url();
            $body_buddy =
                "Dear {$buddy_full},\n\n" .
                "You have successfully stopped buddying from the GMA Buddy System.\n\n" .
                "Your matched newbies have been notified and the GMA team will assist them in finding " .
                "new buddies. Thank you for the time and support you gave — it makes a real difference.\n\n" .
                "If you would like to volunteer as a buddy again in the future, you are always welcome " .
                "to become a buddy again:\n{$register_url}\n\n" .
                "Warm regards,\n{$site_name} Support Team";

            $subject_buddy = "[{$site_name}] You have stopped buddying as a GMA Buddy";
            wp_mail(
                self::format_address( $buddy_full, $buddy_email ),
                $subject_buddy,
                $body_buddy,
                self::build_headers( $settings['from_name'], $settings['from_email'], [] )
            );
            GMA_Email_Log::record( 'buddy_stopped_confirm', $buddy_email, $buddy_full, $subject_buddy, null, (int) $match_id );
        }

        self::send_admin_notification(
            'Buddy Stopped Buddying',
            "A buddy stopped buddying. All active matches were released.\n\n"
            . "Buddy: {$buddy_full}" . ( $buddy_email ? " ({$buddy_email})" : '' ) . "\n\n"
            . "Affected newbie: {$newbie_full}\n\n"
            . "Action taken: {$newbie_full} was notified by email and their request returned to Pending state. "
            . "{$buddy_full} received a confirmation email."
        );
    }


    // ── Email: buddy offers themselves to a newbie ────────────────────────────

    /**
     * Sent to the NEWBIE when a buddy proactively offers to help them.
     * (proposed_by = 'buddy')
     * Accept and Decline links point to the Buddying Offer Response page.
     */
    public static function send_buddy_offer( int $request_id, string $token ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $newbie_wp     = get_user_by( 'ID', $request->newbie_id );

        $buddy_full   = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email  = $buddy_profile['email'] ?: $buddy_wp->user_email;
        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: $newbie_wp->user_email;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $expiry_days = max( 1, (int) ( $settings['token_expiry_days'] ?? 7 ) );

        // Links go to the Buddying Offer Response page.
        $response_url = self::get_offer_response_url();
        $accept_url   = esc_url_raw( add_query_arg( [ 'gma_action' => 'accept', 'token' => $token ], $response_url ) );
        $reject_url   = esc_url_raw( add_query_arg( [ 'gma_action' => 'reject', 'token' => $token ], $response_url ) );

        $city_str     = $request->dest_city . ( $request->dest_country ? ", {$request->dest_country}" : '' );
        $status_url   = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();
        $buddy_details_offer = self::format_buddy_details( $buddy_profile, $buddy_email );
        $subject  = "[{$site_name}] {$buddy_full} would like to be your buddy in {$request->dest_city}";
        $body     =
            "Dear {$newbie_full},\n\n" .
            "Great news! {$buddy_full} has seen your request and would like to be your buddy in {$city_str}.\n\n" .
            "Here are their full details:\n{$buddy_details_offer}\n\n";

        $body .=
            "Please respond within {$expiry_days} day" . ( $expiry_days !== 1 ? 's' : '' ) . ":\n\n" .
            "ACCEPT {$buddy_full} as my buddy:\n{$accept_url}\n\n" .
            "DECLINE this offer:\n{$reject_url}\n\n" .
            "You can also respond directly from your Status page on the website\n" .
            "(even if this email goes to your spam folder):\n{$status_url}\n\n" .
            "If you have any questions, just reply to this email.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'buddy_offer', $newbie_email, $newbie_full, $subject, (int) $request_id );

        $buddy_details_offer_admin = self::format_buddy_details( $buddy_profile, $buddy_email );
        $newbie_details_offer_admin = self::format_newbie_details( $request );
        self::send_admin_notification(
            'Buddy Offered to Newbie',
            "A buddy proactively offered to help a newbie.\n\n"
            . "Buddy:  {$buddy_full} ({$buddy_email})\n"
            . "Newbie: {$newbie_full} ({$newbie_email})\n\n"
            . "Buddy details:\n{$buddy_details_offer_admin}\n\n"
            . "Newbie details:\n{$newbie_details_offer_admin}\n\n"
            . "Action taken: {$newbie_full} was notified by email with the buddy's full details and asked to accept or decline."
        );
    }

    // ── Email: newbie declines a buddy's offer ────────────────────────────────

    /**
     * Sent to the BUDDY when the newbie declines their offer.
     */
    public static function send_offer_rejected_by_newbie( int $request_id, string $reason = '' ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $newbie_wp     = get_user_by( 'ID', $request->newbie_id );

        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email = $buddy_profile['email'] ?: $buddy_wp->user_email;
        $newbie_full = self::full_name_from_request( $request, $newbie_wp );

        $settings  = self::get_settings();
        $site_name = get_bloginfo( 'name' );

        $body =
            "Dear {$buddy_full},\n\n" .
            "{$newbie_full} was unable to accept your buddy offer at this time.\n\n";
        if ( $reason ) $body .= "Their reason: {$reason}\n\n";
        $body .=
            "Thank you for offering \xe2\x80\x94 your generosity is appreciated. " .
            "You can offer to help other newbies from the Become a Buddy page.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $subject = "[{$site_name}] {$newbie_full} was unable to accept your buddy offer";
        wp_mail(
            self::format_address( $buddy_full, $buddy_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'offer_declined', $buddy_email, $buddy_full, $subject, (int) $request_id );

        $decline_reason_note = $reason ? "\nReason: {$reason}" : '';
        self::send_admin_notification(
            'Newbie Declined Buddy Offer',
            "A newbie declined a buddy offer.{$decline_reason_note}\n\n"
            . "Buddy:  {$buddy_full} ({$buddy_email})\n"
            . "Newbie: {$newbie_full}\n\n"
            . "Action taken: {$buddy_full} was notified by email (newbie name only). The buddy remains active and available."
        );
    }

    // ── URL helpers ───────────────────────────────────────────────────────────

    /** URL of the Buddying Offer Response page. */
    public static function get_offer_response_url(): string {
        $page_id = get_option( 'gma_page_offer_response' );
        return $page_id ? (string) get_permalink( (int) $page_id ) : home_url( '/buddying-offer-response/' );
    }


    // ── Email: token expired (cron) ───────────────────────────────────────────

    public static function send_token_expired( int $request_id ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $newbie_wp    = get_user_by( 'ID', $request->newbie_id );
        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' );
        $settings     = self::get_settings();
        $site_name    = get_bloginfo( 'name' );
        $request_url  = get_permalink( get_option( 'gma_page_request' ) );

        $subject = "[{$site_name}] Your buddy request has not yet been accepted";
        $body =
            "Dear {$newbie_full},\n\n" .
            "The buddy you selected did not respond within the allotted time. " .
            "Your request has been reset and you can now choose another available buddy.\n\n" .
            "Please visit the link below to select again:\n{$request_url}\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'token_expired', $newbie_email, $newbie_full, $subject, (int) $request_id );

        $expired_buddy_id   = $request->buddy_id ?? 0;
        $expired_buddy_wp   = $expired_buddy_id ? get_user_by( 'ID', $expired_buddy_id ) : null;
        $expired_buddy_prof = $expired_buddy_id ? GMA_Buddy::get_profile( $expired_buddy_id ) : [];
        $expired_buddy_full = $expired_buddy_id
            ? self::full_name_from_profile( $expired_buddy_prof, $expired_buddy_wp )
            : 'Unknown buddy';
        self::send_admin_notification(
            'Buddy Request Token Expired',
            "A newbie request timed out with no response from the buddy.\n\n"
            . "Newbie: {$newbie_full}" . ( $newbie_email ? " ({$newbie_email})" : '' ) . "\n"
            . "Buddy:  {$expired_buddy_full}\n\n"
            . "Action taken: The request was reset to Pending. {$newbie_full} was notified by email and invited to choose another buddy."
        );
    }

    // ── Email: new newbie in buddy's city ─────────────────────────────────────

    /**
     * Notifies all available (non-paused, under-capacity) buddies in the city
     * that a new newbie has requested help there.
     * Called when a request is saved but no buddies were shown (all busy/paused).
     */
    public static function send_new_newbie_in_city( int $request_id ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $settings  = self::get_settings();
        $site_name = get_bloginfo( 'name' );
        $register_url = get_permalink( get_option( 'gma_page_become' ) );
        $newbie_full  = self::full_name_from_request( $request, get_user_by( 'ID', $request->newbie_id ) );

        // Find buddies in city regardless of current capacity (they may be under it soon).
        $all_city_buddies = get_users( [
            'meta_query' => [
                'relation' => 'AND',
                [ 'key' => 'gma_is_buddy',        'value' => '1', 'compare' => '=' ],
                [ 'key' => 'gma_buddy_city',       'value' => $request->dest_city, 'compare' => 'LIKE' ],
                [ 'key' => 'gma_buddy_is_paused',  'compare' => 'NOT EXISTS' ],
            ],
            'fields' => 'ID',
            'number' => 100,
        ] ) ?: [];

        $notified_buddies = [];
        foreach ( $all_city_buddies as $buddy_id ) {
            if ( GMA_Buddy::is_at_capacity( (int) $buddy_id ) ) continue;

            $bprofile    = GMA_Buddy::get_profile( (int) $buddy_id );
            $buddy_wp    = get_user_by( 'ID', $buddy_id );
            $buddy_full  = self::full_name_from_profile( $bprofile, $buddy_wp );
            $buddy_email = $bprofile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );
            if ( ! $buddy_email ) continue;

            $newbie_details_city = self::format_newbie_details( $request );
            $subject = "[{$site_name}] A new person needs a buddy in {$request->dest_city}";
            $body =
                "Dear {$buddy_full},\n\n" .
                "{$newbie_full} is looking for a buddy in {$request->dest_city}" .
                ( $request->dest_country ? ", {$request->dest_country}" : '' ) . ".\n\n" .
                "Here are their details:\n{$newbie_details_city}\n\n" .
                "Visit your Status page to see their full profile and offer your help:\n" .
                ( get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() ) . "\n\n" .
                "Thank you for being part of the GMA community,\n{$site_name} Support Team";

            wp_mail(
                self::format_address( $buddy_full, $buddy_email ),
                $subject,
                $body,
                self::build_headers( $settings['from_name'], $settings['from_email'], [] )
            );
            GMA_Email_Log::record( 'new_newbie_in_city', $buddy_email, $buddy_full, $subject, (int) $request_id );
            $notified_buddies[] = $buddy_full;
        }

        $newbie_details_city_admin = self::format_newbie_details( $request );
        $notified_count = count( $notified_buddies );
        $notified_list  = $notified_count > 0
            ? implode( ', ', $notified_buddies )
            : 'None (no available buddies in city)';
        self::send_admin_notification(
            'New Newbie in City — Buddies Alerted',
            "A new newbie registered in {$request->dest_city} with no buddy selected.\n\n"
            . "Newbie details:\n{$newbie_details_city_admin}\n\n"
            . "Action taken: {$notified_count} available buddy/buddies in {$request->dest_city} were notified.\n"
            . "Buddies notified: {$notified_list}"
        );
    }

    // ── Email: buddy paused — notify matched newbies ──────────────────────────

    public static function send_buddy_paused_notification( int $match_id ): void {
        $match = GMA_Buddy_Request::get_match( $match_id );
        if ( ! $match ) return;

        $newbie_wp     = get_user_by( 'ID', $match->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $match->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $match->buddy_id );
        $request       = GMA_Buddy_Request::get_request( $match->request_id );

        // Null-safe resolution.
        $newbie_full  = $request
            ? self::full_name_from_request( $request, $newbie_wp )
            : ( $newbie_wp ? $newbie_wp->display_name : 'there' );
        $newbie_email = '';
        if ( $request && ! empty( $request->email ) )              $newbie_email = $request->email;
        elseif ( $newbie_wp && ! empty( $newbie_wp->user_email ) ) $newbie_email = $newbie_wp->user_email;

        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email = $buddy_profile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $status_url  = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();

        // ── Email to newbie ──────────────────────────────────────────────
        if ( $newbie_email ) {
            $subject_newbie = "[{$site_name}] Your buddy {$buddy_full} has temporarily paused their service";
            $body_newbie =
                "Dear {$newbie_full},\n\n" .
                "We wanted to let you know that {$buddy_full}, your current buddy, has temporarily " .
                "paused their availability and is no longer able to assist you at this time.\n\n" .
                "The GMA team will work to assign you a new buddy as soon as possible. In the meantime, " .
                "please visit your Status page where you may find another available buddy to connect with:\n{$status_url}\n\n" .
                "We apologise for any inconvenience \xe2\x80\x94 just reply to this email if you need help directly.\n\n" .
                "Warm regards,\n{$site_name} Support Team";

            wp_mail(
                self::format_address( $newbie_full, $newbie_email ),
                $subject_newbie,
                $body_newbie,
                self::build_headers( $settings['from_name'], $settings['from_email'], [] )
            );
            GMA_Email_Log::record( 'buddy_paused', $newbie_email, $newbie_full, $subject_newbie, null, (int) $match_id );
        }

        // ── Confirmation email to the buddy who paused ───────────────────
        if ( $buddy_email ) {
            $status_url_buddy = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();
            $body_buddy =
                "Dear {$buddy_full},\n\n" .
                "You have successfully paused your availability as a GMA Buddy. " .
                "Your matched newbies have been notified.\n\n" .
                "Whenever you are ready to resume, simply visit your Status page and click Resume:\n{$status_url_buddy}\n\n" .
                "Thank you for your continued support of the GMA community.\n\n" .
                "Warm regards,\n{$site_name} Support Team";

            $subject_buddy = "[{$site_name}] Your GMA Buddy availability has been paused";
            wp_mail(
                self::format_address( $buddy_full, $buddy_email ),
                $subject_buddy,
                $body_buddy,
                self::build_headers( $settings['from_name'], $settings['from_email'], [] )
            );
            GMA_Email_Log::record( 'buddy_paused_confirm', $buddy_email, $buddy_full, $subject_buddy, null, (int) $match_id );
        }

        self::send_admin_notification(
            'Buddy Paused',
            "A buddy temporarily paused their availability. All active matches and pending incoming requests were released.\n\n"
            . "Buddy:  {$buddy_full}" . ( $buddy_email ? " ({$buddy_email})" : '' ) . "\n"
            . "Affected newbie: {$newbie_full}\n\n"
            . "Action taken: {$newbie_full} was notified by email (buddy name only) and their request returned to Pending. "
            . "{$buddy_full} received a confirmation email."
        );
    }

    // ── Email: test emails (simulated real emails) ───────────────────────────

    // ── Email: admin breaks an active match ───────────────────────────────────

    public static function send_admin_break_match( int $match_id ): void {
        $match = GMA_Buddy_Request::get_match( $match_id );
        if ( ! $match ) return;

        $newbie_wp     = get_user_by( 'ID', $match->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $match->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $match->buddy_id );
        $request       = GMA_Buddy_Request::get_request( $match->request_id );

        $newbie_full  = $request ? self::full_name_from_request( $request, $newbie_wp )
                                 : ( $newbie_wp ? $newbie_wp->display_name : 'there' );
        $newbie_email = '';
        if ( $request && ! empty( $request->email ) )              $newbie_email = $request->email;
        elseif ( $newbie_wp && ! empty( $newbie_wp->user_email ) ) $newbie_email = $newbie_wp->user_email;

        $buddy_full  = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email = $buddy_profile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );

        $settings   = self::get_settings();
        $site_name  = get_bloginfo( 'name' );
        $status_url = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();
        $headers    = self::build_headers( $settings['from_name'], $settings['from_email'], [] );

        if ( $newbie_email ) {
            $body_newbie =
                "Dear {$newbie_full},\n\n" .
                "We wanted to let you know that your buddy arrangement with {$buddy_full} has been " .
                "ended by the GMA administration team.\n\n" .
                "We apologise for any inconvenience. The GMA team will work to find you a new buddy " .
                "as soon as possible. In the meantime, please visit your Status page where you may " .
                "find another available buddy to connect with:\n{$status_url}\n\n" .
                "If you have any questions please reply to this email.\n\n" .
                "Warm regards,\n{$site_name} Support Team";
            $subject_newbie = "[{$site_name}] Your buddy arrangement has been ended by GMA";
            self::send_mail( self::format_address( $newbie_full, $newbie_email ), $subject_newbie, $body_newbie, $headers, 'admin_break_match' );
            GMA_Email_Log::record( 'admin_break_match', $newbie_email, $newbie_full, $subject_newbie, null, (int) $match_id );
        }

        if ( $buddy_email ) {
            $body_buddy =
                "Dear {$buddy_full},\n\n" .
                "Your buddy arrangement with {$newbie_full} has been ended by the GMA administration team.\n\n" .
                "You remain an active buddy and are available to help other new arrivals. " .
                "Thank you for your continued support.\n\n" .
                "Warm regards,\n{$site_name} Support Team";
            $subject_buddy = "[{$site_name}] Your buddy arrangement with {$newbie_full} has been ended by GMA";
            wp_mail( self::format_address( $buddy_full, $buddy_email ), $subject_buddy, $body_buddy,
                     self::build_headers( $settings['from_name'], $settings['from_email'], [] ) );
            GMA_Email_Log::record( 'admin_break_match', $buddy_email, $buddy_full, $subject_buddy, null, (int) $match_id );
        }

        self::send_admin_notification(
            'Admin Broke Match',
            "An admin manually ended a buddy-newbie match.\n\n"
            . "Newbie: {$newbie_full}" . ( $newbie_email ? " ({$newbie_email})" : '' ) . "\n"
            . "Buddy:  {$buddy_full}" . ( $buddy_email ? " ({$buddy_email})" : '' ) . "\n\n"
            . "Action taken: Both parties were notified by email (names only). "
            . "The newbie's request was returned to Pending. The buddy remains active and available."
        );
    }

    // ── Email: admin withdraws an awaiting_response assignment ───────────────

    public static function send_admin_withdraw_assignment( int $request_id ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request || empty( $request->buddy_id ) ) return;

        $newbie_wp     = get_user_by( 'ID', $request->newbie_id );
        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );

        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' );
        $buddy_full   = self::full_name_from_profile( $buddy_profile, $buddy_wp );
        $buddy_email  = $buddy_profile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );

        $settings   = self::get_settings();
        $site_name  = get_bloginfo( 'name' );
        $status_url = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();
        $headers    = self::build_headers( $settings['from_name'], $settings['from_email'], [] );

        if ( $newbie_email ) {
            $body_newbie =
                "Dear {$newbie_full},\n\n" .
                "The GMA team has withdrawn the pending buddy request that was sent to {$buddy_full}. " .
                "Your request has been returned to the queue and we will work to find you a new buddy.\n\n" .
                "In the meantime you can visit your Status page to see if another buddy is available:\n{$status_url}\n\n" .
                "If you have any questions please reply to this email.\n\n" .
                "Warm regards,\n{$site_name} Support Team";
            $subject_newbie = "[{$site_name}] Your pending buddy assignment has been withdrawn by GMA";
            self::send_mail( self::format_address( $newbie_full, $newbie_email ), $subject_newbie, $body_newbie, $headers, 'admin_withdraw' );
            GMA_Email_Log::record( 'admin_withdraw', $newbie_email, $newbie_full, $subject_newbie, $request_id );
        }

        if ( $buddy_email ) {
            $body_buddy =
                "Dear {$buddy_full},\n\n" .
                "The GMA team has withdrawn the pending buddy request from {$newbie_full} that was " .
                "awaiting your response. No action is required from you.\n\n" .
                "You remain an active buddy and available to help other new arrivals.\n\n" .
                "Warm regards,\n{$site_name} Support Team";
            $subject_buddy = "[{$site_name}] A pending buddy request has been withdrawn by GMA";
            wp_mail( self::format_address( $buddy_full, $buddy_email ), $subject_buddy, $body_buddy,
                     self::build_headers( $settings['from_name'], $settings['from_email'], [] ) );
            GMA_Email_Log::record( 'admin_withdraw', $buddy_email, $buddy_full, $subject_buddy, $request_id );
        }

        self::send_admin_notification(
            'Admin Withdrew Assignment',
            "An admin withdrew a pending buddy assignment before the buddy responded.\n\n"
            . "Newbie: {$newbie_full}" . ( $newbie_email ? " ({$newbie_email})" : '' ) . "\n"
            . "Buddy:  {$buddy_full}" . ( $buddy_email ? " ({$buddy_email})" : '' ) . "\n\n"
            . "Action taken: Both parties were notified by email (names only). "
            . "The newbie's request was returned to Pending. The buddy was told no action is needed."
        );
    }

    // ── Email: admin places a request on behalf of a newbie ──────────────────

    public static function send_admin_placed_request( int $request_id ): void {
        $request  = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $newbie_wp    = get_user_by( 'ID', $request->newbie_id );
        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' );
        if ( ! $newbie_email ) return;

        $buddy_wp      = get_user_by( 'ID', $request->buddy_id );
        $buddy_profile = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $buddy_full    = self::full_name_from_profile( $buddy_profile, $buddy_wp );

        $settings   = self::get_settings();
        $site_name  = get_bloginfo( 'name' );
        $status_url = get_permalink( get_option( 'gma_page_status' ) ) ?: home_url();

        $subject = "[{$site_name}] The GMA team has sent a buddy request on your behalf";
        $body =
            "Dear {$newbie_full},\n\n" .
            "The GMA administration team has sent a buddy request to {$buddy_full} on your behalf.\n\n" .
            "You will receive a confirmation email once they accept. You can track the status of " .
            "your request from your Status page:\n{$status_url}\n\n" .
            "If you did not expect this or have any questions, please reply to this email.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'admin_placed_request', $newbie_email, $newbie_full, $subject, $request_id );

        $placed_buddy_wp    = get_user_by( 'ID', $request->buddy_id );
        $placed_buddy_prof  = GMA_Buddy::get_profile( (int) $request->buddy_id );
        $placed_buddy_full  = self::full_name_from_profile( $placed_buddy_prof, $placed_buddy_wp );
        $placed_buddy_email = $placed_buddy_prof['email'] ?: ( $placed_buddy_wp ? $placed_buddy_wp->user_email : '' );
        $newbie_details_placed = self::format_newbie_details( $request );
        self::send_admin_notification(
            'Admin Placed Buddy Request',
            "An admin placed a buddy request on behalf of a newbie.\n\n"
            . "Newbie: {$newbie_full} ({$newbie_email})\n"
            . "Buddy:  {$placed_buddy_full}" . ( $placed_buddy_email ? " ({$placed_buddy_email})" : '' ) . "\n\n"
            . "Newbie details:\n{$newbie_details_placed}\n\n"
            . "Action taken: {$placed_buddy_full} was notified by email with full newbie details and asked to accept or decline. "
            . "{$newbie_full} was notified by email that a buddy request was placed on their behalf."
        );
    }

    // ── Email: newbie withdraws their own request ────────────────────────────────

    /**
     * Sent to the newbie when they withdraw their own buddy request.
     * Provides a confirmation trail so they and admin can see what happened.
     */
    public static function send_request_withdrawn( int $request_id ): void {
        $request = GMA_Buddy_Request::get_request( $request_id );
        if ( ! $request ) return;

        $newbie_wp    = get_user_by( 'ID', $request->newbie_id );
        $newbie_full  = self::full_name_from_request( $request, $newbie_wp );
        $newbie_email = $request->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' );
        if ( ! $newbie_email ) return;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $request_url = get_permalink( get_option( 'gma_page_request' ) );

        $subject = "[{$site_name}] Your buddy request has been withdrawn";
        $body =
            "Dear {$newbie_full},\n\n" .
            "This is a confirmation that your buddy request for {$request->dest_city}" .
            ( $request->dest_country ? ", {$request->dest_country}" : '' ) .
            " has been withdrawn.\n\n" .
            "If you change your mind, you are welcome to submit a new request at any time:\n{$request_url}\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'request_withdrawn', $newbie_email, $newbie_full, $subject, (int) $request_id );

        $dest_withdrawn = $request->dest_city . ( $request->dest_country ? ', ' . $request->dest_country : '' );
        self::send_admin_notification(
            'Newbie Withdrew Request',
            "A newbie withdrew their buddy request.\n\n"
            . "Newbie:      {$newbie_full} ({$newbie_email})\n"
            . "Destination: {$dest_withdrawn}\n\n"
            . "Action taken: {$newbie_full} received an email confirmation. No buddy was notified."
        );
    }

    // ── Email: admin removes a newbie from the system ─────────────────────────

    /**
     * Sent to the newbie when an admin removes them from the buddy system.
     * All their open requests are cancelled at the same time.
     */
    public static function send_newbie_removed_by_admin( int $newbie_id ): void {
        $newbie_wp    = get_user_by( 'ID', $newbie_id );
        if ( ! $newbie_wp ) return;

        // Resolve name: prefer first_name/last_name meta, fall back to display_name.
        $first = (string) get_user_meta( $newbie_id, 'first_name', true );
        $last  = (string) get_user_meta( $newbie_id, 'last_name',  true );
        $newbie_full  = trim( "$first $last" ) ?: $newbie_wp->display_name;
        $newbie_email = $newbie_wp->user_email;
        if ( ! $newbie_email ) return;

        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $request_url = get_permalink( get_option( 'gma_page_request' ) );

        $subject = "[{$site_name}] Your buddy request has been cancelled by GMA";
        $body =
            "Dear {$newbie_full},\n\n" .
            "We are writing to let you know that your buddy request has been cancelled " .
            "by the GMA administration team. Your GMA membership account is unaffected.\n\n" .
            "If you believe this was done in error or you would still like a buddy, " .
            "please reply to this email and our support team will be happy to assist you. " .
            "You can also submit a new request at any time:\n{$request_url}\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        wp_mail(
            self::format_address( $newbie_full, $newbie_email ),
            $subject,
            $body,
            self::build_headers( $settings['from_name'], $settings['from_email'], [] )
        );
        GMA_Email_Log::record( 'newbie_removed_admin', $newbie_email, $newbie_full, $subject );

        self::send_admin_notification(
            'Admin Removed Newbie',
            "An admin removed a newbie from the buddy system. All open requests were cancelled.\n\n"
            . "Newbie: {$newbie_full} ({$newbie_email})\n\n"
            . "Action taken: {$newbie_full} was notified by email that their request was cancelled. Their GMA membership account is unaffected."
        );
    }

        /**
     * Sends two simulated real emails to verify mail configuration:
     *  1. To $newbie_email  — simulates "You have a buddy" notification to a newbie
     *  2. To $buddy_email   — simulates "Buddy request" notification to a buddy
     *
     * Returns [ 'newbie' => bool, 'buddy' => bool ]
     */
    public static function send_test_email( string $newbie_email, string $buddy_email ): array {
        $settings    = self::get_settings();
        $site_name   = get_bloginfo( 'name' );
        $headers     = self::build_headers( $settings['from_name'], $settings['from_email'], [] );
        $results     = [];

        // ── Email 1: to the test newbie address ──────────────────────────────
        $subject_n = "[{$site_name}] TEST — Great news, you have a buddy! (simulated)";
        $body_n =
            "*** THIS IS A TEST EMAIL — no action required ***\n\n" .
            "Dear Test Newbie,\n\n" .
            "This simulates the email a newbie receives when a buddy accepts their request.\n\n" .
            "Great news! Test Buddy has agreed to be your buddy in Melbourne, Australia.\n\n" .
            "You can reach them at:\n" .
            "  Email:  testbuddy@example.com\n" .
            "  Mobile: +61 400 000 000\n\n" .
            "--- Email configuration details ---\n" .
            "From:    {$settings['from_email']}\n" .
            "To:      {$newbie_email}\n" .
            "Site:    " . home_url() . "\n" .
            "Time:    " . current_time( 'Y-m-d H:i:s' ) . "\n\n" .
            "If you received this, your mail setup is working correctly for newbie notifications.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $results['newbie'] = (bool) wp_mail(
            $newbie_email,
            $subject_n,
            $body_n,
            $headers
        );

        // ── Email 2: to the test buddy address ───────────────────────────────
        $subject_b = "[{$site_name}] TEST — Buddy request from Test Newbie (simulated)";
        $body_b =
            "*** THIS IS A TEST EMAIL — no action required ***\n\n" .
            "Dear Test Buddy,\n\n" .
            "This simulates the email a buddy receives when a newbie selects them.\n\n" .
            "Test Newbie is looking for a buddy in Melbourne, Australia and the GMA team\n" .
            "has suggested you as their buddy.\n\n" .
            "In a real email, Accept and Decline links would appear here.\n\n" .
            "--- Email configuration details ---\n" .
            "From:    {$settings['from_email']}\n" .
            "To:      {$buddy_email}\n" .
            "Site:    " . home_url() . "\n" .
            "Time:    " . current_time( 'Y-m-d H:i:s' ) . "\n\n" .
            "If you received this, your mail setup is working correctly for buddy notifications.\n\n" .
            "Warm regards,\n{$site_name} Support Team";

        $results['buddy'] = (bool) wp_mail(
            $buddy_email,
            $subject_b,
            $body_b,
            $headers
        );

        GMA_Logger::info( 'test_email', 'Test emails sent', [
            'newbie_to'     => $newbie_email,
            'newbie_result' => $results['newbie'] ? 'OK' : 'FAILED',
            'buddy_to'      => $buddy_email,
            'buddy_result'  => $results['buddy']  ? 'OK' : 'FAILED',
        ] );

        return $results;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Formats an RFC 5321 address: "First Last <email@example.com>"
     * wp_mail() accepts this format in the $to parameter.
     */
    public static function format_address( string $display_name, string $email ): string {
        $display_name = trim( $display_name );
        return $display_name ? "{$display_name} <{$email}>" : $email;
    }

    /**
     * Resolve a buddy's display name from their profile meta, falling back to
     * the WP account display_name if profile meta not yet populated.
     */
    public static function full_name_from_profile( array $profile, ?object $wp_user ): string {
        $name = trim( ( $profile['first_name'] ?? '' ) . ' ' . ( $profile['last_name'] ?? '' ) );
        return $name ?: ( $wp_user ? $wp_user->display_name : 'Buddy' );
    }

    /**
     * Resolve a newbie's display name from the request row (first_name/last_name
     * columns), falling back to WP display_name.
     */
    public static function full_name_from_request( object $request, ?object $wp_user ): string {
        $name = trim( ( $request->first_name ?? '' ) . ' ' . ( $request->last_name ?? '' ) );
        return $name ?: ( $wp_user ? $wp_user->display_name : 'Newbie' );
    }

    /**
     * Build the email headers array.
     * From, Reply-To, Content-Type, and one Cc header per admin address.
     */
    /**
     * Format a full newbie detail block for inclusion in buddy-facing emails.
     * Covers: name, email, mobile, city/country, university, course,
     *         marital/children status, and their personal note.
     */
    private static function format_newbie_details( object $request ): string {
        $lines = [];
        $name  = trim( ( $request->first_name ?? '' ) . ' ' . ( $request->last_name ?? '' ) );
        if ( $name )                  $lines[] = "  Name:        {$name}";
        if ( ! empty( $request->email ) )  $lines[] = "  Email:       {$request->email}";
        if ( ! empty( $request->mobile ) ) $lines[] = "  Mobile:      {$request->mobile}";

        $city = $request->dest_city ?? '';
        if ( ! empty( $request->dest_country ) ) $city .= ", {$request->dest_country}";
        if ( $city )                  $lines[] = "  Destination: {$city}";

        if ( ! empty( $request->arrival_date ) ) {
            $lines[] = "  Arrival:     " . date_i18n( 'j F Y', strtotime( $request->arrival_date ) );
        }
        if ( ! empty( $request->university ) && strtolower( $request->university ) !== 'na' ) {
            $lines[] = "  University:  {$request->university}";
            if ( ! empty( $request->course ) ) {
                $lines[] = "  Course:      {$request->course}";
            }
        }

        $married  = isset( $request->is_married )   ? ( $request->is_married   ? 'Married'        : 'Single' )      : null;
        $children = isset( $request->has_children ) ? ( $request->has_children ? 'Has children'   : 'No children' ) : null;
        if ( $married || $children ) {
            $lines[] = "  Family:      " . implode( ', ', array_filter( [ $married, $children ] ) );
        }

        if ( ! empty( $request->description ) ) {
            $lines[] = '  Note:        ' . chr(34) . $request->description . chr(34);
        }

        return implode( "\n", $lines );
    }

    /**
     * Format a full buddy detail block for inclusion in newbie-facing emails.
     * Covers: name, email, mobile, city, areas of expertise, and bio.
     */
    private static function format_buddy_details( array $profile, string $email ): string {
        $lines = [];
        $name  = trim( ( $profile['first_name'] ?? '' ) . ' ' . ( $profile['last_name'] ?? '' ) );
        if ( $name )                      $lines[] = "  Name:      {$name}";
        if ( $email )                     $lines[] = "  Email:     {$email}";
        if ( ! empty( $profile['mobile'] ) ) $lines[] = "  Mobile:    {$profile['mobile']}";

        $city = $profile['city'] ?? '';
        if ( ! empty( $profile['country'] ) ) $city .= ", {$profile['country']}";
        if ( $city )                      $lines[] = "  City:      {$city}";

        if ( ! empty( $profile['expertise'] ) ) {
            $labels     = GMA_Buddy::expertise_labels();
            $exp_labels = array_map( fn( $k ) => $labels[ $k ] ?? $k, (array) $profile['expertise'] );
            $lines[]    = "  Can help with: " . implode( ', ', $exp_labels );
        }
        if ( ! empty( $profile['bio'] ) ) {
            $lines[] = '  About them: ' . chr(34) . $profile['bio'] . chr(34);
        }

        return implode( "\n", $lines );
    }

    /**
     * Send a dedicated notification email to each configured admin address.
     * Called once per transaction — admins receive their own email, not a CC.
     *
     * @param string $event_label  Plain-English event name used as subject suffix.
     * @param string $body         Full admin-facing body (after the salutation).
     */
    private static function send_admin_notification( string $event_label, string $body ): void {
        $admins = self::get_cc_emails();
        if ( empty( $admins ) ) return;

        $settings  = self::get_settings();
        $site_name = get_bloginfo( 'name' );
        $subject   = "[{$site_name}] Admin Notification: {$event_label}";
        $full_body = "Dear Buddy System Admin,\n\n" . $body . "\n\nRegards,\n{$site_name} Buddy System";
        $headers   = self::build_headers( $settings['from_name'], $settings['from_email'], [] );

        foreach ( $admins as $admin_email ) {
            wp_mail( $admin_email, $subject, $full_body, $headers );
        }
    }

    /**
     * Wrapper around wp_mail() that logs success or failure.
     * Always use this instead of calling wp_mail() directly.
     */
    private static function send_mail(
        string $to,
        string $subject,
        string $body,
        $headers,
        string $context
    ): bool {
        $result = wp_mail( $to, $subject, $body, $headers );
        if ( $result ) {
            GMA_Logger::info( 'email_send', "Email sent [{$context}]", [ 'to' => $to, 'subject' => $subject ] );
        } else {
            GMA_Logger::error( 'email_send', "Email FAILED [{$context}]", [ 'to' => $to, 'subject' => $subject ] );
        }
        return $result;
    }

    private static function build_headers( string $from_name, string $from_email, array $cc_emails ): array {
        $from    = self::format_address( $from_name, $from_email );
        $headers = [
            "From: {$from}",
            "Reply-To: {$from}",
            'Content-Type: text/plain; charset=UTF-8',
        ];
        foreach ( $cc_emails as $email ) {
            $headers[] = "Cc: {$email}";
        }
        return $headers;
    }
}
