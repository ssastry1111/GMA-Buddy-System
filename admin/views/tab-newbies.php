<?php
defined( 'ABSPATH' ) || exit;

$filter       = sanitize_key( $_GET['status_filter'] ?? '' );
$all_requests_raw = GMA_Buddy_Request::get_all_requests( $filter );

// When showing All (no filter), deduplicate by newbie_id — show only the
// latest request per newbie. Filtered views (cancelled, matched, etc.) show
// all rows since those are intentionally transactional.
if ( $filter === '' ) {
    // Active view: keep only the latest request per newbie, excluding those whose
    // most recent request is cancelled or released (both mean "no longer looking").
    // Crucially, mark the newbie as seen BEFORE checking status — so older rows
    // for the same newbie are never surfaced even if they have a different status.
    $seen         = [];
    $all_requests = [];
    foreach ( $all_requests_raw as $req ) {
        if ( isset( $seen[ $req->newbie_id ] ) ) continue;          // already have latest
        $seen[ $req->newbie_id ] = true;                            // mark seen first
        if ( in_array( $req->status, [ 'cancelled', 'released' ], true ) ) continue;
        $all_requests[] = $req;
    }
} else {
    $all_requests = $all_requests_raw;
}

$all_buddies  = GMA_Buddy::get_all_buddies();

?>

<div class="gma-toolbar">
    <div class="gma-filter-bar">
        <strong>Filter by status:</strong>
        <?php
        $statuses = [
            ''                   => 'Active',
            'pending'            => 'Pending',
            'awaiting_response'  => 'Awaiting Response',
            'matched'            => 'Matched',
            'rejected'           => 'Rejected',
            'cancelled'          => 'Cancelled',
        ];
        foreach ( $statuses as $slug => $label ) :
            // Use panel URL when rendered inside the front-end shortcode panel.
            if ( isset( $gma_panel_return_url ) ) {
                $url = add_query_arg( [ 'gma_panel_tab' => 'newbies', 'status_filter' => $slug ], $panel_url ?? get_permalink() );
            } else {
                $url = add_query_arg( [ 'page' => 'gma-buddies', 'tab' => 'newbies', 'status_filter' => $slug ], admin_url( 'admin.php' ) );
            }
        ?>
            <a href="<?php echo esc_url( $url ); ?>"
               class="button button-small <?php echo $filter === $slug ? 'button-primary' : ''; ?>">
                <?php echo esc_html( $label ); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'gma_export_csv' ); ?>
        <input type="hidden" name="action" value="gma_export_csv">
        <input type="hidden" name="export_type" value="newbies">
        <button type="submit" class="button">&#11123; Export CSV</button>
    </form>
</div>

<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th style="width:30px">#</th>
            <th>Name</th>
            <th>Contact</th>
            <th>Destination</th>
            <th>Arrival</th>
            <th>Family</th>
            <th>University / Course</th>
            <th>Status</th>
            <th>Submitted</th>
            <th>Assign / Action</th>
        </tr>
    </thead>
    <tbody>
        <?php if ( empty( $all_requests ) ) : ?>
            <tr><td colspan="7"><em>No requests found.</em></td></tr>
        <?php endif; ?>
        <?php foreach ( $all_requests as $r ) :
            $newbie  = get_user_by( 'ID', $r->newbie_id );
            $status_class = match ( $r->status ) {
                'matched'           => 'gma-status--green',
                'pending', 'rejected' => 'gma-status--amber',
                'awaiting_response' => 'gma-status--blue',
                default             => '',
            };
            $display_name = trim( ( $r->first_name ?? '' ) . ' ' . ( $r->last_name ?? '' ) )
                          ?: ( $newbie ? $newbie->display_name : 'Unknown' );
            $display_email = $r->email ?: ( $newbie ? $newbie->user_email : '' );
        ?>
        <tr>
            <td><?php echo esc_html( $r->id ); ?></td>
            <td>
                <?php $edit_url = $newbie ? get_edit_user_link( $newbie->ID ) : ''; ?>
                <?php if ( $edit_url ) : ?>
                    <strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $display_name ); ?></a></strong>
                <?php else : ?>
                    <strong><?php echo esc_html( $display_name ); ?></strong>
                <?php endif; ?>
                <?php if ( $newbie ) : ?>
                    <br><small style="color:#6b7280">
                        @<?php echo esc_html( $newbie->user_login ); ?>
                        &nbsp;&middot;&nbsp;
                        <?php
                        $roles  = (array) $newbie->roles;
                        $labels = [ 'administrator' => 'Admin', 'mentor' => 'Mentor', 'subscriber' => 'Subscriber', 'customer' => 'Customer' ];
                        $role_label = '';
                        foreach ( $labels as $role_key => $role_lbl ) { if ( in_array( $role_key, $roles, true ) ) { $role_label = $role_lbl; break; } }
                        echo esc_html( $role_label ?: ucfirst( $roles[0] ?? '' ) );
                        ?>
                        &nbsp;&middot;&nbsp; WP since <?php echo esc_html( date_i18n( 'd M Y', strtotime( $newbie->user_registered ) ) ); ?>
                    </small>
                <?php endif; ?>
            </td>
            <td>
                <?php if ( $display_email ) : ?>
                    <a href="mailto:<?php echo esc_attr( $display_email ); ?>"><?php echo esc_html( $display_email ); ?></a><br>
                <?php endif; ?>
                <?php echo $r->mobile ? esc_html( $r->mobile ) : '<span style="color:#9ca3af">—</span>'; ?>
            </td>
            <td>
                <?php echo esc_html( $r->dest_city ); ?>,<br>
                <?php echo esc_html( $r->dest_country ); ?>
                <?php if ( $r->description ) : ?>
                    <br><small style="color:#6b7280"><?php echo esc_html( wp_trim_words( $r->description, 10 ) ); ?></small>
                <?php endif; ?>
            </td>
            <td>
                <?php echo $r->arrival_date
                    ? esc_html( date_i18n( 'd M Y', strtotime( $r->arrival_date ) ) )
                    : '<span style="color:#9ca3af">—</span>'; ?>
            </td>
            <td>
                <?php if ( isset( $r->is_married ) ) : ?>
                    <?php echo $r->is_married ? '&#128148; Married' : 'Single'; ?><br>
                    <?php echo $r->has_children ? '&#128100; Children' : 'No children'; ?>
                <?php else : ?>
                    <span style="color:#9ca3af">—</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ( ! empty( $r->university ) ) : ?>
                    <strong><?php echo esc_html( $r->university ); ?></strong>
                    <?php if ( strtolower( $r->university ) !== 'na' && ! empty( $r->course ) ) : ?>
                        <br><small><?php echo esc_html( $r->course ); ?></small>
                    <?php endif; ?>
                <?php else : ?>
                    <span style="color:#9ca3af">—</span>
                <?php endif; ?>
            </td>
            <td><span class="gma-status-badge <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $r->status ) ) ); ?></span></td>
            <td><?php echo esc_html( date_i18n( 'd M Y', strtotime( $r->created_at ) ) ); ?></td>
            <td>
                <?php if ( in_array( $r->status, [ 'pending', 'rejected' ], true ) ) :
                    // Use same LIKE-based city matching as the front-end.
                    $assignable = GMA_Buddy::get_available_buddies( $r->dest_city, $r->dest_country ?? '' );
                ?>
                    <?php if ( ! empty( $assignable ) ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'gma_assign_buddy' ); ?>
                        <input type="hidden" name="action"     value="gma_assign_buddy">
                        <input type="hidden" name="request_id" value="<?php echo esc_attr( $r->id ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <select name="buddy_id" required>
                            <option value="">— Select buddy —</option>
                            <?php foreach ( $assignable as $b ) : ?>
                                <option value="<?php echo esc_attr( $b['id'] ); ?>">
                                    <?php echo esc_html( $b['name'] . ' (' . $b['city'] . ( $b['country'] ? ', ' . $b['country'] : '' ) . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="button button-primary button-small">Assign &amp; Email</button>
                    </form>
                    <?php else : ?>
                        <span style="color:#9ca3af;font-size:12px"><em>No available buddies in <?php echo esc_html( $r->dest_city ); ?></em></span>
                    <?php endif; ?>
                <?php elseif ( $r->status === 'awaiting_response' ) :
                    $chosen = get_user_by( 'ID', $r->buddy_id );
                ?>
                    <div><em>Waiting on <?php echo $chosen ? esc_html( $chosen->display_name ) : 'buddy'; ?></em></div>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                          style="margin-top:4px"
                          onsubmit="return confirm('Withdraw this assignment? The newbie returns to pending and the buddy is notified.');">
                        <?php wp_nonce_field( 'gma_admin_withdraw' ); ?>
                        <input type="hidden" name="action"     value="gma_admin_withdraw">
                        <input type="hidden" name="request_id" value="<?php echo esc_attr( $r->id ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <button type="submit" class="button button-small" style="color:#b45309;border-color:#b45309">&#8617; Withdraw</button>
                    </form>
                <?php elseif ( $r->status === 'matched' ) : ?>
                    <span style="color:#2e7d32">&#10003; Matched</span>
                <?php else : ?>
                    —
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
