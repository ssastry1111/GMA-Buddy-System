<?php
defined( 'ABSPATH' ) || exit;
$all_buddies = GMA_Buddy::get_all_buddies();
?>

<div class="gma-toolbar">
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'gma_export_csv' ); ?>
        <input type="hidden" name="action"      value="gma_export_csv">
        <input type="hidden" name="export_type" value="buddies">
        <button type="submit" class="button">&#11123; Export CSV</button>
    </form>
</div>

<table class="widefat fixed striped gma-table">
    <thead>
        <tr>
            <th>Name &amp; WP Account</th>
            <th>Contact</th>
            <th>City / Country</th>
            <th>University / Course</th>
            <th>Expertise</th>
            <th>Buddy since</th>
            <th>Avg Rating</th>
            <th>Availability</th>
        </tr>
    </thead>
    <tbody>
        <?php if ( empty( $all_buddies ) ) : ?>
            <tr><td colspan="8"><em>No active buddies yet.</em></td></tr>
        <?php endif; ?>
        <?php foreach ( $all_buddies as $b ) : ?>
        <tr>
            <td>
                <?php if ( $b['wp_edit_url'] ) : ?>
                    <strong><a href="<?php echo esc_url( $b['wp_edit_url'] ); ?>"><?php echo esc_html( $b['name'] ); ?></a></strong>
                <?php else : ?>
                    <strong><?php echo esc_html( $b['name'] ); ?></strong>
                <?php endif; ?>
                <br><small style="color:#6b7280">
                    @<?php echo esc_html( $b['wp_username'] ); ?>
                    &nbsp;&middot;&nbsp;
                    <?php echo esc_html( $b['wp_role'] ); ?>
                    <?php if ( $b['wp_registered'] ) : ?>
                        &nbsp;&middot;&nbsp; WP member since <?php echo esc_html( date_i18n( 'd M Y', strtotime( $b['wp_registered'] ) ) ); ?>
                    <?php endif; ?>
                </small>
            </td>
            <td>
                <a href="mailto:<?php echo esc_attr( $b['email'] ); ?>"><?php echo esc_html( $b['email'] ); ?></a><br>
                <small><?php echo esc_html( $b['mobile'] ?: '—' ); ?></small>
            </td>
            <td><?php echo esc_html( ( $b['city'] ?: '—' ) . ( ! empty( $b['country'] ) ? ', ' . $b['country'] : '' ) ); ?></td>
            <td>
                <?php if ( ! empty( $b['university'] ) ) : ?>
                    <strong><?php echo esc_html( $b['university'] ); ?></strong>
                    <?php if ( strtolower( $b['university'] ) !== 'na' && ! empty( $b['course'] ) ) : ?>
                        <br><small><?php echo esc_html( $b['course'] ); ?></small>
                    <?php endif; ?>
                <?php else : ?>
                    <span style="color:#9ca3af">—</span>
                <?php endif; ?>
            </td>
            <td><?php echo esc_html( $b['expertise'] ?: '—' ); ?></td>
            <td><?php echo $b['started_at'] ? esc_html( date_i18n( 'd M Y', strtotime( $b['started_at'] ) ) ) : '—'; ?></td>
            <td>
                <?php
                global $wpdb;
                $avg = $wpdb->get_var( $wpdb->prepare(
                    "SELECT AVG(rating) FROM {$wpdb->prefix}gma_buddy_matches WHERE buddy_id = %d AND rating IS NOT NULL",
                    $b['id']
                ) );
                if ( $avg ) {
                    $avg_rounded = round( (float) $avg, 1 );
                    $full_stars  = floor( $avg_rounded );
                    echo esc_html( str_repeat( '★', $full_stars ) . str_repeat( '☆', 5 - $full_stars ) );
                    echo ' <small style="color:#6b7280">(' . esc_html( $avg_rounded ) . ')</small>';
                } else {
                    echo '<span style="color:#9ca3af">—</span>';
                }
                ?>
            </td>
            <td>
                <?php if ( $b['is_paused'] ?? false ) : ?>
                    <span class="gma-status-badge gma-status--amber">Paused</span>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;margin-left:6px">
                        <?php wp_nonce_field( 'gma_admin_resume_buddy' ); ?>
                        <input type="hidden" name="action"  value="gma_admin_resume_buddy">
                        <input type="hidden" name="user_id" value="<?php echo esc_attr( $b['id'] ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <button type="submit" class="button button-small" style="color:#166534;border-color:#166534">&#9654; Resume</button>
                    </form>
                <?php elseif ( $b['is_matched'] ) : ?>
                    <span class="gma-status-badge gma-status--green">
                        Matched (<?php echo esc_html( GMA_Buddy::get_active_match_count_for_buddy( $b['id'] ) ); ?>/3)
                    </span>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:block;margin-top:4px"
                          onsubmit="return confirm('Pause this buddy? Their matched newbies will be notified and returned to the queue.');">
                        <?php wp_nonce_field( 'gma_admin_pause_buddy' ); ?>
                        <input type="hidden" name="action"  value="gma_admin_pause_buddy">
                        <input type="hidden" name="user_id" value="<?php echo esc_attr( $b['id'] ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <button type="submit" class="button button-small" style="color:#b45309;border-color:#b45309">&#9646;&#9646; Pause</button>
                    </form>
                <?php else : ?>
                    <span class="gma-status-badge">Available</span>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;margin-left:6px"
                          onsubmit="return confirm('Pause this buddy?');">
                        <?php wp_nonce_field( 'gma_admin_pause_buddy' ); ?>
                        <input type="hidden" name="action"  value="gma_admin_pause_buddy">
                        <input type="hidden" name="user_id" value="<?php echo esc_attr( $b['id'] ); ?>">
                        <?php if ( isset( $gma_panel_return_url ) ) echo '<input type="hidden" name="gma_return_url" value="' . esc_attr( $gma_panel_return_url ) . '">'; ?>
                        <button type="submit" class="button button-small" style="color:#b45309;border-color:#b45309">&#9646;&#9646; Pause</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
