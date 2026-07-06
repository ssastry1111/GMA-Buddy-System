<?php
defined( 'ABSPATH' ) || exit;
$counts = GMA_Buddy_Request::get_counts();
?>

<?php
// ── Version banner ─────────────────────────────────────────────────────────
$gma_version = defined( 'GMA_BUDDY_VERSION' ) ? GMA_BUDDY_VERSION : '—';
?>
<div style="display:inline-flex;align-items:center;gap:8px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:6px 14px;margin-bottom:16px;font-size:13px">
    <span style="font-weight:700;color:#166534">GMA Buddy System</span>
    <span style="background:#166534;color:#fff;border-radius:4px;padding:2px 8px;font-size:12px;font-weight:600">v<?php echo esc_html( $gma_version ); ?></span>
    <span style="color:#6b7280">currently installed</span>
</div>
<?php
$notice = sanitize_key( $_GET['notice'] ?? '' );
if ( $notice === 'buddy_removed' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Buddy removed from the buddy system. Their WP account and history are intact.</p></div>
<?php elseif ( $notice === 'newbie_removed' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Newbie removed from the buddy system. Their WP account and history are intact.</p></div>
<?php elseif ( $notice === 'admin_request_placed' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Buddy request placed and assignment email sent to buddy. The newbie has been notified by email.</p></div>
<?php elseif ( $notice === 'buddy_paused_admin' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Buddy paused. Their matched newbies have been notified.</p></div>
<?php elseif ( $notice === 'buddy_resumed_admin' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Buddy availability resumed.</p></div>
<?php elseif ( $notice === 'match_unassigned' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Match released. The newbie is back in the unmatched queue. The buddy is free and available.</p></div>
<?php elseif ( sanitize_key( $_GET['pages_created'] ?? '' ) === '1' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Missing pages created. Check the table below for their URLs.</p></div>
<?php endif; ?>

<!-- ── Stat cards ─────────────────────────────────────────────────────── -->
<?php
// Build card destination URLs for both contexts:
// - WP admin panel: page=gma-buddies&tab=... on admin_url
// - Front-end shortcode panel: gma_panel_tab=... on $panel_url
if ( isset( $panel_url ) ) {
    // Front-end panel context
    $card_url_buddies  = add_query_arg( 'gma_panel_tab', 'buddies', $panel_url );
    $card_url_matches  = add_query_arg( [ 'gma_panel_tab' => 'matches', 'active_only'    => '1' ], $panel_url );
    $card_url_pending  = add_query_arg( [ 'gma_panel_tab' => 'newbies', 'status_filter' => 'pending'           ], $panel_url );
    $card_url_awaiting = add_query_arg( [ 'gma_panel_tab' => 'newbies', 'status_filter' => 'awaiting_response' ], $panel_url );
} else {
    // WP admin context
    $admin_base        = admin_url( 'admin.php' );
    $card_url_buddies  = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'buddies' ], $admin_base );
    $card_url_matches  = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'matches', 'active_only'    => '1'                ], $admin_base );
    $card_url_pending  = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'newbies', 'status_filter' => 'pending'           ], $admin_base );
    $card_url_awaiting = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'newbies', 'status_filter' => 'awaiting_response' ], $admin_base );
}
?>
<div class="gma-stat-cards">
    <a href="<?php echo esc_url( $card_url_buddies ); ?>" class="gma-stat-card gma-stat-card--link">
        <span class="gma-stat-number"><?php echo esc_html( $counts['total_buddies'] ); ?></span>
        <span class="gma-stat-label">Active Buddies</span>
        <span class="gma-stat-cta">View &rarr;</span>
    </a>
    <a href="<?php echo esc_url( $card_url_matches ); ?>" class="gma-stat-card gma-stat-card--green gma-stat-card--link">
        <span class="gma-stat-number"><?php echo esc_html( $counts['active_matches'] ); ?></span>
        <span class="gma-stat-label">Active Matches</span>
        <span class="gma-stat-cta">View &rarr;</span>
    </a>
    <a href="<?php echo esc_url( $card_url_pending ); ?>" class="gma-stat-card gma-stat-card--amber gma-stat-card--link">
        <span class="gma-stat-number"><?php echo esc_html( $counts['pending_requests'] ); ?></span>
        <span class="gma-stat-label">Newbies Pending</span>
        <span class="gma-stat-cta">View &rarr;</span>
    </a>
    <a href="<?php echo esc_url( $card_url_awaiting ); ?>" class="gma-stat-card gma-stat-card--blue gma-stat-card--link">
        <span class="gma-stat-number"><?php echo esc_html( $counts['awaiting_response'] ); ?></span>
        <span class="gma-stat-label">Newbies Awaiting Buddy Response</span>
        <span class="gma-stat-cta">View &rarr;</span>
    </a>
</div>

<!-- ── Active matches ─────────────────────────────────────────────────── -->
<h2 style="margin-top:28px">Active newbie–buddy pairs</h2>
<?php
$active_matches = GMA_Buddy_Request::get_all_matches( true );
if ( empty( $active_matches ) ) : ?>
    <p><em>No active matches at the moment.</em></p>
<?php else : ?>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th>Newbie</th>
            <th>Buddy</th>
            <th>Destination City</th>
            <th>Arrival Date</th>
            <th>Matched On</th>
            <th>Days Active</th>
            <th>Break Match</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $active_matches as $m ) :
        $request = GMA_Buddy_Request::get_request( $m->request_id );

        $newbie_wp      = get_user_by( 'ID', $m->newbie_id );
        $buddy_wp       = get_user_by( 'ID', $m->buddy_id );
        $buddy_profile  = GMA_Buddy::get_profile( (int) $m->buddy_id );

        $newbie_full = $request
            ? trim( ( $request->first_name ?? '' ) . ' ' . ( $request->last_name ?? '' ) )
            : ( $newbie_wp ? $newbie_wp->display_name : 'Unknown' );
        $newbie_email = $request ? ( $request->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' ) ) : '';

        $buddy_full  = trim( ( $buddy_profile['first_name'] ?? '' ) . ' ' . ( $buddy_profile['last_name'] ?? '' ) )
                     ?: ( $buddy_wp ? $buddy_wp->display_name : 'Unknown' );
        $buddy_email = $buddy_profile['email'] ?: ( $buddy_wp ? $buddy_wp->user_email : '' );

        $days_active = (int) floor( ( time() - strtotime( $m->matched_at ) ) / DAY_IN_SECONDS );
    ?>
    <tr>
        <td>
            <strong><?php echo esc_html( $newbie_full ); ?></strong><br>
            <small><a href="mailto:<?php echo esc_attr( $newbie_email ); ?>"><?php echo esc_html( $newbie_email ); ?></a></small>
        </td>
        <td>
            <strong><?php echo esc_html( $buddy_full ); ?></strong><br>
            <small><a href="mailto:<?php echo esc_attr( $buddy_email ); ?>"><?php echo esc_html( $buddy_email ); ?></a></small>
        </td>
        <td><?php echo $request ? esc_html( $request->dest_city . ( $request->dest_country ? ', ' . $request->dest_country : '' ) ) : '—'; ?></td>
        <td><?php echo ( $request && $request->arrival_date ) ? esc_html( date_i18n( 'd M Y', strtotime( $request->arrival_date ) ) ) : '—'; ?></td>
        <td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $m->matched_at ) ) ); ?></td>
        <td><?php echo esc_html( $days_active ); ?> day<?php echo $days_active !== 1 ? 's' : ''; ?></td>
        <td style="white-space:nowrap">
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                  onsubmit="return confirm('Break this match? Both newbie and buddy will be notified by email. The newbie returns to the pending queue.');">
                <?php wp_nonce_field( 'gma_unassign_match' ); ?>
                <input type="hidden" name="action"   value="gma_unassign_match">
                <input type="hidden" name="match_id" value="<?php echo esc_attr( $m->id ); ?>">
                <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                <button type="submit" class="button button-small" style="color:#b45309;border-color:#b45309">&#10006; Break &amp; Email</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- ── Unmatched newbies ───────────────────────────────────────────────── -->
<h2 style="margin-top:32px">Pending/Rejected Newbies</h2>
<?php
$open_requests = GMA_Buddy_Request::get_all_requests();
$unmatched = array_filter( $open_requests, fn( $r ) => in_array( $r->status, [ 'pending', 'rejected' ], true ) );
if ( empty( $unmatched ) ) :
    // Distinguish: no active newbies at all vs everyone is matched/in-progress.
    $any_active_request = array_filter( $open_requests, fn( $r ) => ! in_array( $r->status, [ 'cancelled', 'released' ], true ) );
?>
    <p><em><?php echo empty( $any_active_request )
        ? 'No newbies are currently active in the system.'
        : 'Every newbie currently has a buddy or a request in progress.';
    ?></em></p>
<?php else : ?>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th>Newbie</th>
            <th>Destination</th>
            <th>Arrival Date</th>
            <th>University / Course</th>
            <th>Requested On</th>
            <th>Status</th>
            <th>Assign Buddy</th>
            <th>Remove</th>
        </tr>
    </thead>
    <tbody>
    <?php
    foreach ( $unmatched as $r ) :
        // Use same LIKE-based city matching as the front-end so spelling variants
        // (e.g. "Brisbane" vs "Greater Brisbane") are treated consistently.
        $assignable = GMA_Buddy::get_available_buddies( $r->dest_city, $r->dest_country ?? '' );
        $newbie_wp   = get_user_by( 'ID', $r->newbie_id );
        $newbie_full = trim( ( $r->first_name ?? '' ) . ' ' . ( $r->last_name ?? '' ) )
                     ?: ( $newbie_wp ? $newbie_wp->display_name : 'Unknown' );
        $newbie_email = $r->email ?: ( $newbie_wp ? $newbie_wp->user_email : '' );
        $status_class = $r->status === 'rejected' ? 'gma-status--amber' : '';
    ?>
    <tr>
        <td>
            <strong><?php echo esc_html( $newbie_full ); ?></strong><br>
            <small><a href="mailto:<?php echo esc_attr( $newbie_email ); ?>"><?php echo esc_html( $newbie_email ); ?></a></small>
        </td>
        <td><?php echo esc_html( $r->dest_city . ( $r->dest_country ? ', ' . $r->dest_country : '' ) ); ?></td>
        <td><?php echo $r->arrival_date ? esc_html( date_i18n( 'd M Y', strtotime( $r->arrival_date ) ) ) : '—'; ?></td>
        <td>
            <?php if ( ! empty( $r->university ) && strtolower( $r->university ) !== 'na' ) : ?>
                <strong><?php echo esc_html( $r->university ); ?></strong>
                <?php if ( ! empty( $r->course ) ) : ?>
                    <br><small><?php echo esc_html( $r->course ); ?></small>
                <?php endif; ?>
            <?php else : ?>
                <span style="color:#9ca3af">—</span>
            <?php endif; ?>
        </td>
        <td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $r->created_at ) ) ); ?></td>
        <td><span class="gma-status-badge <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( ucfirst( $r->status ) ); ?></span></td>
        <td>
            <?php if ( ! empty( $assignable ) ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'gma_assign_buddy' ); ?>
                <input type="hidden" name="action"     value="gma_assign_buddy">
                <input type="hidden" name="request_id" value="<?php echo esc_attr( $r->id ); ?>">
                <select name="buddy_id" required>
                    <option value="">— Assign buddy —</option>
                    <?php foreach ( $assignable as $b ) : ?>
                        <option value="<?php echo esc_attr( $b['id'] ); ?>">
                            <?php echo esc_html( $b['name'] . ' (' . $b['city'] . ( ! empty( $b['country'] ) ? ', ' . $b['country'] : '' ) . ')' ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button button-primary button-small">Assign &amp; Email</button>
            </form>
            <?php else : ?>
                <span style="color:#9ca3af;font-size:12px"><em>No available buddies in <?php echo esc_html( $r->dest_city ); ?></em></span>
            <?php endif; ?>
        </td>
        <td>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                  onsubmit="return confirm('Remove <?php echo esc_js( $newbie_full ); ?> from the buddy system? Open requests will be cancelled. WP account and history are kept.');">
                <?php wp_nonce_field( 'gma_remove_newbie' ); ?>
                <input type="hidden" name="action"  value="gma_remove_newbie">
                <input type="hidden" name="user_id" value="<?php echo esc_attr( $r->newbie_id ); ?>">
                <?php if ( isset( $_POST['gma_return_url'] ) || isset( $gma_panel_return_url ) ) : ?>
                    <input type="hidden" name="gma_return_url" value="<?php echo esc_attr( $gma_panel_return_url ?? '' ); ?>">
                <?php endif; ?>
                <button type="submit" class="button button-small" style="color:#dc2626;border-color:#dc2626">&#10005; Remove</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>


<!-- ── Buddies without a newbie ───────────────────────────────────────── -->
<h2 style="margin-top:32px">Buddies Available to Assign to Pending/Rejected Newbies</h2>

<?php
// A buddy is truly available only if they have neither active matches nor
// awaiting_response requests that already fill their capacity (max 3).
$available_buddies = array_filter( GMA_Buddy::get_all_buddies(), function( $b ) {
    if ( $b['is_matched'] ) return false;
    if ( $b['is_paused'] ) return false;
    // Count awaiting_response requests for this buddy.
    global $wpdb;
    $awaiting = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}gma_buddy_requests WHERE buddy_id = %d AND status = 'awaiting_response'",
        $b['id']
    ) );
    $matched = GMA_Buddy::get_active_match_count_for_buddy( $b['id'] );
    return ( $matched + $awaiting ) < 3;
} );

// Newbies available to be assigned: pending, rejected, or released.
// Released means their previous buddy arrangement ended (buddy stopped buddying,
// newbie released, or admin released) — they still need a buddy.
// Deduplicate by newbie_id — show only the latest request per newbie.
// A newbie who has cycled through multiple requests appears only once.
$all_assignable_raw = array_filter(
    GMA_Buddy_Request::get_all_requests(),
    fn( $r ) => in_array( $r->status, [ 'pending', 'rejected' ], true )
);
$_seen_newbies      = [];
$assignable_requests = [];
foreach ( $all_assignable_raw as $r ) {
    if ( ! isset( $_seen_newbies[ $r->newbie_id ] ) ) {
        $_seen_newbies[ $r->newbie_id ] = true;
        $assignable_requests[]           = $r;
    }
}
unset( $_seen_newbies, $all_assignable_raw );
?>
<?php
$all_buddies_list = GMA_Buddy::get_all_buddies();
if ( empty( $all_buddies_list ) ) : ?>
    <p><em>No buddies are registered yet.</em></p>
<?php elseif ( empty( $available_buddies ) ) : ?>
    <p><em>All registered buddies are currently matched or paused.</em></p>
<?php else : ?>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th>Buddy</th>
            <th>City</th>
            <th>University / Course</th>
            <th>Can help with</th>
            <th>Buddy since</th>
            <th>Assign a newbie</th>
            <th>Remove</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $available_buddies as $b ) : ?>
    <tr>
        <td>
            <?php if ( $b['wp_edit_url'] ) : ?>
                <strong><a href="<?php echo esc_url( $b['wp_edit_url'] ); ?>"><?php echo esc_html( $b['name'] ); ?></a></strong>
            <?php else : ?>
                <strong><?php echo esc_html( $b['name'] ); ?></strong>
            <?php endif; ?>
            <br><small style="color:#6b7280"><a href="mailto:<?php echo esc_attr( $b['email'] ); ?>"><?php echo esc_html( $b['email'] ); ?></a></small>
        </td>
        <td><?php echo esc_html( ( $b['city'] ?: '—' ) . ( ! empty( $b['country'] ) ? ', ' . $b['country'] : '' ) ); ?></td>
        <td>
            <?php if ( ! empty( $b['university'] ) && strtolower( $b['university'] ) !== 'na' ) : ?>
                <?php echo esc_html( $b['university'] ); ?>
                <?php if ( ! empty( $b['course'] ) ) : ?>
                    <br><small><?php echo esc_html( $b['course'] ); ?></small>
                <?php endif; ?>
            <?php else : ?>
                <span style="color:#9ca3af">—</span>
            <?php endif; ?>
        </td>
        <td>
            <?php
            $labels   = GMA_Buddy::expertise_labels();
            $exp_list = array_map( fn( $k ) => $labels[ $k ] ?? $k, $b['expertise'] ?? [] );
            echo $exp_list ? esc_html( implode( ', ', $exp_list ) ) : '<span style="color:#9ca3af">—</span>';
            ?>
        </td>
        <td><?php echo $b['started_at'] ? esc_html( date_i18n( 'd M Y', strtotime( $b['started_at'] ) ) ) : '—'; ?></td>
        <td>
            <?php
            // Use same LIKE-based city matching as the front-end.
            $city_matched_newbies = GMA_Buddy_Request::get_unmatched_newbies_for_buddy_city( $b['city'] );
            // Filter to only those with an assignable request status.
            $assignable_ids = array_column( iterator_to_array( ( function() use ( $assignable_requests ) {
                foreach ( $assignable_requests as $ar ) yield $ar->newbie_id => $ar;
            } )(), true ), null );
            // Simpler: cross-reference with $assignable_requests by newbie_id.
            $assignable_req_by_newbie = [];
            foreach ( $assignable_requests as $ar ) {
                $assignable_req_by_newbie[ (int) $ar->newbie_id ] = $ar;
            }
            $city_matched_requests = array_filter( $city_matched_newbies, fn( $n ) =>
                isset( $assignable_req_by_newbie[ (int) $n['newbie_id'] ] )
            );
            ?>
            <?php if ( ! empty( $city_matched_requests ) ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'gma_assign_buddy' ); ?>
                <input type="hidden" name="action"   value="gma_assign_buddy">
                <input type="hidden" name="buddy_id" value="<?php echo esc_attr( $b['id'] ); ?>">
                <select name="request_id" required>
                    <option value="">— Select newbie —</option>
                    <?php foreach ( $city_matched_requests as $n ) :
                        $ar           = $assignable_req_by_newbie[ (int) $n['newbie_id'] ];
                        $status_label = match ( $ar->status ) {
                            'rejected' => 'buddy declined',
                            'released' => 'buddy ended',
                            default    => 'waiting',
                        };
                    ?>
                        <option value="<?php echo esc_attr( $ar->id ); ?>">
                            <?php echo esc_html( $n['name'] . ' — ' . $n['dest_city'] . ' (' . $status_label . ')' ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button button-primary button-small" style="margin-top:4px">Assign &amp; Email</button>
            </form>
            <?php else : ?>
                <span style="color:#9ca3af;font-size:12px"><em>No unassigned newbies in <?php echo esc_html( $b['city'] ); ?></em></span>
            <?php endif; ?>
        </td>
        <td style="white-space:nowrap;width:90px">
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                  onsubmit="return confirm('Remove <?php echo esc_js( $b['name'] ); ?> from the buddy system? Their buddy profile will be cleared. Their WP account and all history are kept.');">
                <?php wp_nonce_field( 'gma_remove_buddy' ); ?>
                <input type="hidden" name="action"  value="gma_remove_buddy">
                <input type="hidden" name="user_id" value="<?php echo esc_attr( $b['id'] ); ?>">
                <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                <button type="submit" class="button button-small" style="color:#dc2626;border-color:#dc2626">&#10005; Remove</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>



<!-- ── State reference ──────────────────────────────────────────────────── -->
<div style="margin-top:36px;margin-bottom:4px">
    <h2 style="margin-bottom:6px">State Reference</h2>
    <p style="color:#6b7280;font-size:13px;margin-top:0;margin-bottom:10px">Quick guide to what each state means across the system.</p>
    <table class="widefat fixed gma-table" style="font-size:13px">
        <thead>
            <tr>
                <th style="width:100px">Entity</th>
                <th style="width:150px">State</th>
                <th>Meaning</th>
            </tr>
        </thead>
        <tbody>
            <tr><td rowspan="5" style="font-weight:700;vertical-align:top;padding-top:12px">Newbie</td>
                <td><span class="gma-status-badge gma-status--amber">Pending</span></td>
                <td>Request submitted, no buddy selected yet — or previous buddy declined</td></tr>
            <tr><td><span class="gma-status-badge gma-status--blue">Awaiting Response</span></td>
                <td>A buddy has been proposed and notified — waiting for their answer</td></tr>
            <tr><td><span class="gma-status-badge gma-status--green">Matched</span></td>
                <td>Buddy accepted — active arrangement in place</td></tr>
            <tr><td><span class="gma-status-badge gma-status--amber">Rejected</span></td>
                <td>Chosen buddy declined — newbie can select another</td></tr>
            <tr><td><span class="gma-status-badge">Cancelled</span></td>
                <td>Newbie withdrew their request or was removed by admin</td></tr>
            <tr><td rowspan="3" style="font-weight:700;vertical-align:top;padding-top:12px;border-top:2px solid #e2e8f0">Buddy</td>
                <td style="border-top:2px solid #e2e8f0"><span class="gma-status-badge gma-status--green">Active</span></td>
                <td style="border-top:2px solid #e2e8f0">Buddying and available (up to 3 newbies at a time)</td></tr>
            <tr><td><span class="gma-status-badge gma-status--amber">Paused</span></td>
                <td>Temporarily unavailable — profile kept, any current newbies returned to Pending</td></tr>
            <tr><td><span class="gma-status-badge">Stopped</span></td>
                <td>No longer buddying — profile cleared, any current newbies returned to Pending</td></tr>
            <tr><td rowspan="2" style="font-weight:700;vertical-align:top;padding-top:12px;border-top:2px solid #e2e8f0">Match</td>
                <td style="border-top:2px solid #e2e8f0"><span class="gma-status-badge gma-status--green">Active</span></td>
                <td style="border-top:2px solid #e2e8f0">Newbie and buddy are currently paired</td></tr>
            <tr><td><span class="gma-status-badge">Ended</span></td>
                <td>Arrangement closed — by newbie, buddy stopping/pausing, or admin</td></tr>
        </tbody>
    </table>
</div>

<!-- ── Newbies with no active request (admin can place one) ─────────────── -->
<?php
$all_wp_users      = get_users( [ 'number' => 200, 'fields' => [ 'ID', 'display_name', 'user_email' ] ] );
$all_request_data  = GMA_Buddy_Request::get_all_requests();

// Build a set of newbie_ids who have any open/active request (don't show these).
$newbies_with_open_request = [];
foreach ( $all_request_data as $rr ) {
    if ( in_array( $rr->status, [ 'pending', 'awaiting_response', 'matched', 'cancelled', 'released' ], true ) ) {
        $newbies_with_open_request[ (int) $rr->newbie_id ] = true;
    }
}

// Build a list of newbies who have prior data but no active request.
$newbies_no_request = [];
foreach ( $all_request_data as $rr ) {
    $nid = (int) $rr->newbie_id;
    if ( isset( $newbies_with_open_request[ $nid ] ) ) continue;
    if ( isset( $newbies_no_request[ $nid ] ) ) continue;
    if ( ! GMA_Buddy::is_buddy( $nid ) && ! empty( $rr->dest_city ) ) {
        $nwp = get_user_by( 'ID', $nid );
        $newbies_no_request[ $nid ] = [
            'id'    => $nid,
            'name'  => trim( ( $rr->first_name ?? '' ) . ' ' . ( $rr->last_name ?? '' ) ) ?: ( $nwp ? $nwp->display_name : 'Unknown' ),
            'email' => $rr->email ?: ( $nwp ? $nwp->user_email : '' ),
            'city'  => $rr->dest_city,
            'country' => $rr->dest_country ?? '',
        ];
    }
}
?>
<?php if ( ! empty( $newbies_no_request ) ) : ?>
<h2 style="margin-top:32px">Place a buddy request for a newbie</h2>
<p style="color:#6b7280;margin-top:-8px;font-size:13px">
    These members have submitted details before but have no active request. Select a buddy in their city and GMA will send the request on their behalf.
</p>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th>Newbie</th>
            <th>Destination</th>
            <th>Assign buddy</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $newbies_no_request as $nr ) :
        // Find buddies in the same city.
        $city_buddies = array_filter( GMA_Buddy::get_all_buddies(), function( $b ) use ( $nr ) {
            if ( $b['is_paused'] ) return false;
            $matched  = GMA_Buddy::get_active_match_count_for_buddy( $b['id'] );
            global $wpdb;
            $awaiting = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}gma_buddy_requests WHERE buddy_id = %d AND status = 'awaiting_response'",
                $b['id']
            ) );
            if ( ( $matched + $awaiting ) >= 3 ) return false;
            return strcasecmp( trim( $b['city'] ), trim( $nr['city'] ) ) === 0;
        } );
    ?>
    <tr>
        <td>
            <strong><?php echo esc_html( $nr['name'] ); ?></strong><br>
            <small><a href="mailto:<?php echo esc_attr( $nr['email'] ); ?>"><?php echo esc_html( $nr['email'] ); ?></a></small>
        </td>
        <td><?php echo esc_html( $nr['city'] . ( $nr['country'] ? ', ' . $nr['country'] : '' ) ); ?></td>
        <td>
            <?php if ( ! empty( $city_buddies ) ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'gma_admin_place_request' ); ?>
                <input type="hidden" name="action"    value="gma_admin_place_request">
                <input type="hidden" name="newbie_id" value="<?php echo esc_attr( $nr['id'] ); ?>">
                <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                <select name="buddy_id" required>
                    <option value="">— Select buddy —</option>
                    <?php foreach ( $city_buddies as $b ) : ?>
                        <option value="<?php echo esc_attr( $b['id'] ); ?>">
                            <?php echo esc_html( $b['name'] . ' (' . $b['city'] . ( $b['country'] ? ', ' . $b['country'] : '' ) . ')' ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button button-primary button-small" style="margin-top:4px">Place &amp; Email</button>
            </form>
            <?php else : ?>
                <span style="color:#9ca3af"><em>No available buddies in <?php echo esc_html( $nr['city'] ); ?></em></span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- ── Plugin pages (hidden in front-end admin panel) ──────────────────── -->
<?php if ( ! isset( $gma_panel_return_url ) ) : ?>
<div style="display:flex;align-items:center;justify-content:space-between;margin-top:32px;flex-wrap:wrap;gap:10px">
    <h2 style="margin:0">Shortcodes &amp; page URLs</h2>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'gma_create_pages' ); ?>
        <input type="hidden" name="action" value="gma_create_pages">
        <button type="submit" class="button">&#43; Create missing pages</button>
    </form>
</div>
<div class="notice notice-warning inline" style="margin-bottom:12px">
    <p><strong>&#9888; Action required:</strong> The <strong>GMA Buddy Admin Panel</strong> page is publicly listed.
    Go to <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">Pages</a>, find it,
    and set its <strong>Visibility to Private</strong> so only logged-in admins can access it.</p>
</div>
<table class="widefat fixed gma-table">
    <thead><tr><th>Page</th><th>Shortcode</th><th>URL</th></tr></thead>
    <tbody>
        <?php
        $plugin_pages = [
            'gma_page_become'         => [ 'Become a Buddy',            '[gma_buddy_become]'         ],
            'gma_page_stop'           => [ 'Stop Buddying',             '[gma_buddy_stop]'           ],
            'gma_page_request'        => [ 'Request a Buddy',           '[gma_buddy_request]'        ],
            'gma_page_response'       => [ 'Buddy Request Response',    '[gma_buddy_response]'       ],
            'gma_page_offer_response' => [ 'Buddying Offer Response',   '[gma_buddy_offer_response]' ],
            'gma_page_status'         => [ 'My Buddy Status',           '[gma_buddy_status]'         ],
            'gma_page_guide'          => [ 'Buddy System Guide',        '[gma_buddy_guide]'          ],
            'gma_page_admin_panel'    => [ 'GMA Buddy Admin Panel',     '[gma_buddy_admin_panel]'    ],
        ];
        foreach ( $plugin_pages as $key => [ $title, $sc ] ) :
            $pid = get_option( $key );
            $url = $pid ? get_permalink( $pid ) : '';
        ?>
        <tr>
            <td><?php echo esc_html( $title ); ?></td>
            <td><code><?php echo esc_html( $sc ); ?></code></td>
            <td>
                <?php if ( $url ) : ?>
                    <a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php echo esc_url( $url ); ?></a>
                <?php else : ?>
                    <em style="color:#c62828">Not found</em>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; // not panel context ?>