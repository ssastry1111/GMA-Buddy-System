<?php
defined( 'ABSPATH' ) || exit;

$all_requests = GMA_Buddy_Request::get_all_requests();
$all_matches  = GMA_Buddy_Request::get_all_matches();

// Build a unified timeline: one row per request status change + match event
$events = [];

foreach ( $all_requests as $r ) {
    $newbie_wp   = get_user_by( 'ID', $r->newbie_id );
    $newbie_full = trim( ( $r->first_name ?? '' ) . ' ' . ( $r->last_name ?? '' ) )
                 ?: ( $newbie_wp ? $newbie_wp->display_name : 'Unknown' );

    $buddy_full = '';
    if ( $r->buddy_id ) {
        $bprofile   = GMA_Buddy::get_profile( (int) $r->buddy_id );
        $buddy_wp   = get_user_by( 'ID', $r->buddy_id );
        $buddy_full = trim( ( $bprofile['first_name'] ?? '' ) . ' ' . ( $bprofile['last_name'] ?? '' ) )
                    ?: ( $buddy_wp ? $buddy_wp->display_name : '' );
    }

    $events[] = [
        'date'       => $r->created_at,
        'type'       => 'request_created',
        'label'      => 'Request submitted',
        'newbie'     => $newbie_full,
        'buddy'      => '—',
        'city'       => $r->dest_city . ( $r->dest_country ? ', ' . $r->dest_country : '' ),
        'request_id' => $r->id,
        'match_id'   => null,
        'status'     => $r->status,
    ];

    if ( $r->status === 'awaiting_response' && $r->updated_at !== $r->created_at ) {
        $events[] = [
            'date'       => $r->updated_at,
            'type'       => 'buddy_proposed',
            'label'      => $r->proposed_by === 'admin' ? 'Buddy assigned by admin' : 'Buddy selected by newbie',
            'newbie'     => $newbie_full,
            'buddy'      => $buddy_full ?: '—',
            'city'       => $r->dest_city,
            'request_id' => $r->id,
            'match_id'   => null,
            'status'     => $r->status,
        ];
    }
}

foreach ( $all_matches as $m ) {
    $newbie_wp     = get_user_by( 'ID', $m->newbie_id );
    $buddy_wp      = get_user_by( 'ID', $m->buddy_id );
    $bprofile      = GMA_Buddy::get_profile( (int) $m->buddy_id );
    $request       = GMA_Buddy_Request::get_request( $m->request_id );

    $newbie_full = $request
        ? trim( ( $request->first_name ?? '' ) . ' ' . ( $request->last_name ?? '' ) )
        : ( $newbie_wp ? $newbie_wp->display_name : 'Unknown' );
    $buddy_full  = trim( ( $bprofile['first_name'] ?? '' ) . ' ' . ( $bprofile['last_name'] ?? '' ) )
                 ?: ( $buddy_wp ? $buddy_wp->display_name : 'Unknown' );
    $city        = $request ? $request->dest_city : '—';

    $events[] = [
        'date'       => $m->matched_at,
        'type'       => 'matched',
        'label'      => 'Buddy accepted — match created',
        'newbie'     => $newbie_full,
        'buddy'      => $buddy_full,
        'city'       => $city,
        'request_id' => $m->request_id,
        'match_id'   => $m->id,
        'status'     => 'matched',
    ];

    if ( $m->released_at ) {
        $rating_str = '';
        if ( ! empty( $m->rating ) ) {
            $rating_str = ' — ' . str_repeat( '★', (int) $m->rating ) . str_repeat( '☆', 5 - (int) $m->rating );
            if ( $m->rating_note ) $rating_str .= ' "' . wp_trim_words( $m->rating_note, 8 ) . '"';
        }
        $events[] = [
            'date'       => $m->released_at,
            'type'       => 'released',
            'label'      => 'Match released' . ( $m->release_reason ? ': ' . wp_trim_words( $m->release_reason, 8 ) : '' ),
            'extra'      => $rating_str,
            'newbie'     => $newbie_full,
            'buddy'      => $buddy_full,
            'city'       => $city,
            'request_id' => $m->request_id,
            'match_id'   => $m->id,
            'status'     => 'released',
        ];
    }
}

// Sort newest first
usort( $events, fn( $a, $b ) => strcmp( $b['date'], $a['date'] ) );
?>

<div class="gma-toolbar">
    <strong><?php echo count( $events ); ?> transaction<?php echo count( $events ) !== 1 ? 's' : ''; ?> recorded</strong>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'gma_export_csv' ); ?>
        <input type="hidden" name="action"      value="gma_export_csv">
        <input type="hidden" name="export_type" value="transactions">
        <button type="submit" class="button">&#11123; Export CSV</button>
    </form>
</div>

<?php if ( empty( $events ) ) : ?>
    <p><em>No transactions recorded yet.</em></p>
<?php else : ?>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th style="width:140px">Date &amp; Time</th>
            <th style="width:200px">Event</th>
            <th>Newbie</th>
            <th>Buddy</th>
            <th>City</th>
            <th style="width:80px">Req #</th>
            <th style="width:80px">Match #</th>
            <th>Rating</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $events as $e ) :
        $type_classes = [
            'matched'       => 'gma-status--green',
            'released'      => '',
            'request_created' => 'gma-status--blue',
            'buddy_proposed'  => 'gma-status--blue',
        ];
        $badge_class = $type_classes[ $e['type'] ] ?? 'gma-status--amber';
    ?>
    <tr>
        <td style="white-space:nowrap"><?php echo esc_html( date_i18n( 'd M Y, H:i', strtotime( $e['date'] ) ) ); ?></td>
        <td style="white-space:normal;word-wrap:break-word"><span class="gma-status-badge <?php echo esc_attr( $badge_class ); ?>" style="white-space:normal;word-break:break-word;display:inline-block"><?php echo esc_html( $e['label'] ); ?></span></td>
        <td><?php echo esc_html( $e['newbie'] ); ?></td>
        <td><?php echo esc_html( $e['buddy'] ); ?></td>
        <td><?php echo esc_html( $e['city'] ); ?></td>
        <td><?php echo $e['request_id'] ? esc_html( '#' . $e['request_id'] ) : '—'; ?></td>
        <td><?php echo $e['match_id']   ? esc_html( '#' . $e['match_id']   ) : '—'; ?></td>
        <td><?php echo ! empty( $e['extra'] ) ? esc_html( $e['extra'] ) : '—'; ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
