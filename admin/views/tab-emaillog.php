<?php
defined( 'ABSPATH' ) || exit;

$type_filter = sanitize_key( $_GET['type_filter'] ?? '' );
$rows        = GMA_Email_Log::get_rows( 500, $type_filter );

$all_types = [
    ''                       => 'All types',
    'buddy_request'          => 'Buddy request',
    'match_confirmed_newbie' => 'Match confirmed (newbie)',
    'match_confirmed_buddy'  => 'Match confirmed (buddy)',
    'match_rejected'         => 'Buddy declined',
    'match_released'         => 'Buddy released',
    'buddy_stopped'      => 'Buddy stopped buddying',
    'buddy_offer'             => 'Buddy offered to newbie',
    'offer_declined'          => 'Newbie declined offer',
    'offer_rejected_by_newbie'=> 'Newbie rejected offer',
    'buddy_paused'            => 'Buddy paused — newbie notified',
    'token_expired'           => 'Token expired',
    'new_newbie_in_city'      => 'New newbie city alert',
    'test_email'              => 'Test email',
    'buddy_stopped_confirm' => 'Buddy stopped buddying (buddy confirmed)',
    'buddy_paused_confirm'    => 'Buddy paused (buddy confirmed)',
    'admin_break_match'       => 'Admin broke match (both notified)',
    'admin_withdraw'          => 'Admin withdrew assignment (both notified)',
    'admin_placed_request'    => 'Admin placed request for newbie',
];
?>

<div class="gma-toolbar">
    <div class="gma-filter-bar">
        <strong>Filter:</strong>
        <?php foreach ( $all_types as $slug => $label ) :
            if ( isset( $gma_panel_return_url ) ) {
                $url = add_query_arg( [ 'gma_panel_tab' => 'emaillog', 'type_filter' => $slug ], $panel_url ?? get_permalink() );
            } else {
                $url = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'emaillog', 'type_filter' => $slug ], admin_url( 'admin.php' ) );
            }
        ?>
            <a href="<?php echo esc_url( $url ); ?>"
               class="button button-small <?php echo $type_filter === $slug ? 'button-primary' : ''; ?>">
                <?php echo esc_html( $label ); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'gma_export_csv' ); ?>
        <input type="hidden" name="action"      value="gma_export_csv">
        <input type="hidden" name="export_type" value="emaillog">
        <button type="submit" class="button">&#11123; Export CSV</button>
    </form>
</div>

<p style="color:#6b7280;margin-top:0">
    Showing the most recent <?php echo count( $rows ); ?> email<?php echo count( $rows ) !== 1 ? 's' : ''; ?> sent by the buddy system.
    All emails are sent from <strong>support@globalmentoringacademy.com</strong>
    and CC'd to the addresses configured in Settings.
</p>

<?php if ( empty( $rows ) ) : ?>
    <p><em>No emails have been sent yet.</em></p>
<?php else : ?>
<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th style="width:150px">Sent At</th>
            <th style="width:200px">Type</th>
            <th>To</th>
            <th>Subject</th>
            <th style="width:70px">Req #</th>
            <th style="width:70px">Match #</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $rows as $row ) :
        $type_badge = match ( $row->type ) {
            'matched', 'match_confirmed_newbie', 'match_confirmed_buddy' => 'gma-status--green',
            'buddy_request' => 'gma-status--blue',
            default         => '',
        };
    ?>
    <tr>
        <td style="white-space:nowrap"><?php echo esc_html( date_i18n( 'd M Y, H:i', strtotime( $row->sent_at ) ) ); ?></td>
        <td><span class="gma-status-badge <?php echo esc_attr( $type_badge ); ?>"><?php echo esc_html( GMA_Email_Log::type_label( $row->type ) ); ?></span></td>
        <td>
            <?php echo esc_html( $row->to_name ); ?>
            <?php if ( $row->to_email ) : ?>
                <br><small><a href="mailto:<?php echo esc_attr( $row->to_email ); ?>"><?php echo esc_html( $row->to_email ); ?></a></small>
            <?php endif; ?>
        </td>
        <td><?php echo esc_html( $row->subject ); ?></td>
        <td><?php echo $row->request_id ? esc_html( '#' . $row->request_id ) : '—'; ?></td>
        <td><?php echo $row->match_id   ? esc_html( '#' . $row->match_id   ) : '—'; ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
