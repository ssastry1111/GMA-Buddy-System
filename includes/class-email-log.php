<?php
defined( 'ABSPATH' ) || exit;

/**
 * Thin read/write wrapper around wp_gma_email_log.
 * Call GMA_Email_Log::record() immediately after every wp_mail() call.
 */
class GMA_Email_Log {

    /**
     * Record one sent email.
     *
     * @param string   $type        Short machine name, e.g. 'buddy_request', 'match_confirmed'
     * @param string   $to_email    Recipient email address (plain, no display name)
     * @param string   $to_name     Recipient display name
     * @param string   $subject     Email subject line
     * @param int|null $request_id  Related request row ID, if any
     * @param int|null $match_id    Related match row ID, if any
     */
    public static function record(
        string $type,
        string $to_email,
        string $to_name,
        string $subject,
        ?int   $request_id = null,
        ?int   $match_id   = null
    ): void {
        global $wpdb;
        $wpdb->insert(
            $wpdb->prefix . GMA_Buddy_DB::EMAIL_LOG_TABLE,
            [
                'type'       => sanitize_key( $type ),
                'to_email'   => sanitize_email( $to_email ),
                'to_name'    => sanitize_text_field( $to_name ),
                'subject'    => sanitize_text_field( $subject ),
                'request_id' => $request_id,
                'match_id'   => $match_id,
                'sent_at'    => current_time( 'mysql' ),
            ],
            [ '%s', '%s', '%s', '%s', '%d', '%d', '%s' ]
        );
    }

    /**
     * Fetch log rows, newest first.
     *
     * @param int    $limit   Max rows to return (default 200)
     * @param string $type    Optional type filter
     */
    public static function get_rows( int $limit = 200, string $type = '' ): array {
        global $wpdb;
        $tbl = $wpdb->prefix . GMA_Buddy_DB::EMAIL_LOG_TABLE;

        if ( $type ) {
            return $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $tbl WHERE type = %s ORDER BY sent_at DESC LIMIT %d",
                $type, $limit
            ) ) ?: [];
        }

        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $tbl ORDER BY sent_at DESC LIMIT %d",
            $limit
        ) ) ?: [];
    }

    /** Human-readable label for each email type. */
    public static function type_label( string $type ): string {
        return match ( $type ) {
            'buddy_request'       => 'Buddy request sent to buddy',
            'match_confirmed_newbie' => 'Match confirmed — newbie',
            'match_confirmed_buddy'  => 'Match confirmed — buddy',
            'match_rejected'      => 'Buddy declined request',
            'match_released'      => 'Newbie released buddy',
            'buddy_stopped'  => 'Buddy stopped buddying (newbie notified)',
            'buddy_offer'            => 'Buddy offered to newbie',
            'offer_declined'              => 'Newbie declined buddy offer',
            'offer_rejected_by_newbie'    => 'Newbie rejected buddy offer',
            'token_expired'               => 'Token expired — reset to pending',
            'buddy_paused'                => 'Buddy paused — newbie notified',
            'new_newbie_in_city'          => 'New newbie city alert to buddy',
            'test_email'                  => 'Test email',
            'buddy_stopped_confirm'  => 'Buddy stopped buddying — buddy confirmed',
            'buddy_paused_confirm'        => 'Buddy paused — buddy confirmed',
            'admin_break_match'           => 'Admin broke match — both notified',
            'admin_withdraw'              => 'Admin withdrew assignment — both notified',
            'admin_placed_request'        => 'Admin placed request for newbie',
            'request_withdrawn'           => 'Newbie withdrew their request',
            'newbie_removed_admin'        => 'Newbie removed by admin',
            default                       => ucfirst( str_replace( '_', ' ', $type ) ),
        };
    }
}
