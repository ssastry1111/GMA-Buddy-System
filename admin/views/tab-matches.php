<?php
defined( 'ABSPATH' ) || exit;
$show_active_only = isset( $_GET['active_only'] ) && $_GET['active_only'] === '1';
$all_matches      = GMA_Buddy_Request::get_all_matches( $show_active_only );

if ( isset( $gma_panel_return_url ) ) {
    $base = add_query_arg( 'gma_panel_tab', 'matches', $panel_url ?? get_permalink() );
    $active_url = add_query_arg( 'active_only', '1', $base );
    $all_url    = add_query_arg( 'active_only', '0', $base );
} else {
    $active_url = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'matches', 'active_only' => '1' ], admin_url( 'admin.php' ) );
    $all_url    = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'matches', 'active_only' => '0' ], admin_url( 'admin.php' ) );
}
?>

<div class="gma-toolbar">
    <div class="gma-filter-bar">
        <a href="<?php echo esc_url( $all_url ); ?>"    class="button button-small <?php echo ! $show_active_only ? 'button-primary' : ''; ?>">All Matches</a>
        <a href="<?php echo esc_url( $active_url ); ?>" class="button button-small <?php echo   $show_active_only ? 'button-primary' : ''; ?>">Active Only</a>
    </div>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'gma_export_csv' ); ?>
        <input type="hidden" name="action"      value="gma_export_csv">
        <input type="hidden" name="export_type" value="matches">
        <button type="submit" class="button">&#11123; Export CSV</button>
    </form>
</div>

<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th style="width:30px">#</th>
            <th>Newbie</th>
            <th>Buddy</th>
            <th>Matched On</th>
            <th>Released On</th>
            <th>Release Reason</th>
            <th>Action</th>
        </tr>
    </thead>
    <tbody>
        <?php if ( empty( $all_matches ) ) : ?>
            <tr><td colspan="7"><em>No matches found.</em></td></tr>
        <?php endif; ?>
        <?php foreach ( $all_matches as $m ) :
            $newbie = get_user_by( 'ID', $m->newbie_id );
            $buddy  = get_user_by( 'ID', $m->buddy_id  );
        ?>
        <tr class="<?php echo $m->released_at ? '' : 'gma-row--active'; ?>">
            <td><?php echo esc_html( $m->id ); ?></td>
            <td>
                <?php echo $newbie ? esc_html( $newbie->display_name ) : '<em>Unknown</em>'; ?>
                <?php if ( $newbie ) : ?><br><small><?php echo esc_html( $newbie->user_email ); ?></small><?php endif; ?>
            </td>
            <td>
                <?php echo $buddy ? esc_html( $buddy->display_name ) : '<em>Unknown</em>'; ?>
                <?php if ( $buddy ) : ?><br><small><?php echo esc_html( $buddy->user_email ); ?></small><?php endif; ?>
            </td>
            <td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $m->matched_at ) ) ); ?></td>
            <td><?php echo $m->released_at ? esc_html( date_i18n( 'd M Y', strtotime( $m->released_at ) ) ) : '<span class="gma-status-badge gma-status--green">Active</span>'; ?></td>
            <td><?php echo esc_html( $m->release_reason ?: '—' ); ?></td>
            <td>
                <?php if ( ! $m->released_at ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                          onsubmit="return confirm('Release this match? Both parties will be notified.');">
                        <?php wp_nonce_field( 'gma_release_match_admin' ); ?>
                        <input type="hidden" name="action"   value="gma_release_match_admin">
                        <input type="hidden" name="match_id" value="<?php echo esc_attr( $m->id ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <input type="text"   name="reason"   placeholder="Reason (optional)" style="width:160px">
                        <button type="submit" class="button button-small">Release</button>
                    </form>
                <?php else : ?>
                    —
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
