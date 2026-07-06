<?php defined( 'ABSPATH' ) || exit;
/**
 * Variables: $user_id, $profile, $wp_user, $is_buddy, $is_paused,
 *            $active_matches_buddy, $effective_slots_used, $slots_available,
 *            $pending_incoming, $pending_outgoing
 */
$wp_user   = $wp_user ?? get_user_by( 'ID', $user_id );
$stop_url  = esc_url( get_permalink( get_option( 'gma_page_stop' ) ) );

// ── Shared: read-only profile table ──────────────────────────────────────────
function gma_buddy_profile_table( array $profile, object $wp_user ): string {
    $exp_labels  = GMA_Buddy::expertise_labels();
    $exp_list    = is_array( $profile['expertise'] ?? null )
                 ? array_map( fn( $k ) => $exp_labels[ $k ] ?? ucfirst( str_replace( '_', ' ', $k ) ), $profile['expertise'] )
                 : [];
    $lc = 'padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top';
    $vc = 'padding:4px 0';
    $rows = '';
    $rows .= '<tr><td style="' . $lc . '">Name</td><td style="' . $vc . '">' . esc_html( $wp_user->display_name ) . '</td></tr>';
    $rows .= '<tr><td style="' . $lc . '">Email</td><td style="' . $vc . '">' . esc_html( $wp_user->user_email ) . '</td></tr>';
    if ( ! empty( $profile['mobile'] ) )    $rows .= '<tr><td style="' . $lc . '">Mobile</td><td style="' . $vc . '">' . esc_html( $profile['mobile'] ) . '</td></tr>';
    if ( ! empty( $profile['city'] ) )      $rows .= '<tr><td style="' . $lc . '">City</td><td style="' . $vc . '">' . esc_html( $profile['city'] . ( ! empty( $profile['country'] ) ? ', ' . $profile['country'] : '' ) ) . '</td></tr>';
    if ( ! empty( $profile['university'] ) ) $rows .= '<tr><td style="' . $lc . '">University</td><td style="' . $vc . '">' . esc_html( $profile['university'] ) . '</td></tr>';
    if ( ! empty( $profile['course'] ) && strtolower( $profile['university'] ?? '' ) !== 'na' )
        $rows .= '<tr><td style="' . $lc . '">Course</td><td style="' . $vc . '">' . esc_html( $profile['course'] ) . '</td></tr>';
    if ( ! empty( $exp_list ) )             $rows .= '<tr><td style="' . $lc . '">Can help with</td><td style="' . $vc . '">' . esc_html( implode( ', ', $exp_list ) ) . '</td></tr>';
    if ( ! empty( $profile['bio'] ) )       $rows .= '<tr><td style="' . $lc . '">About you</td><td style="' . $vc . '"><em>' . esc_html( $profile['bio'] ) . '</em></td></tr>';
    return '<table style="font-size:14px;border-collapse:collapse;width:100%;max-width:540px">'
         . '<colgroup><col style="width:130px"><col></colgroup>'
         . '<tbody>' . $rows . '</tbody></table>';
}

// ── Shared: pause/resume button ───────────────────────────────────────────────
function gma_pause_button( bool $is_paused ): string {
    $label  = $is_paused ? '&#9654; Resume my availability' : '&#9646;&#9646; Pause my availability temporarily';
    $action = $is_paused ? 'unpause' : 'pause';
    $class  = $is_paused ? 'gma-btn-primary' : 'gma-btn-secondary';
    $conf   = $is_paused ? '' : ' onclick="return confirm(\'Pause your availability? Any current newbies will be notified.\')"';
    ob_start(); ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
        <?php wp_nonce_field( 'gma_buddy_pause', 'gma_pause_nonce' ); ?>
        <input type="hidden" name="action"       value="gma_buddy_pause">
        <input type="hidden" name="pause_action" value="<?php echo esc_attr( $action ); ?>">
        <button type="submit" class="gma-btn <?php echo esc_attr( $class ); ?>" style="font-size:13px;padding:8px 16px"<?php echo $conf; ?>>
            <?php echo $label; ?>
        </button>
    </form>
    <?php return ob_get_clean();
}
?>

<div class="gma-buddy-form-wrap">

<?php
// ════════════════════════════════════════════════════════════════════════════
// CASE 1 — Not yet a buddy (first time or previously stopped)
// ════════════════════════════════════════════════════════════════════════════
if ( ! $is_buddy ) : ?>

    <h3 style="margin-top:0">Become a Buddy</h3>
    <p>Help new arrivals settle into your city. Once active, newbies in your city can send you requests — you are always free to accept or decline. You can help up to <strong>3 newbies</strong> at a time and can pause at any time.</p>
    <p>Signing up as: <strong><?php echo esc_html( $wp_user->display_name ); ?></strong>
       &nbsp;&middot;&nbsp; <?php echo esc_html( $wp_user->user_email ); ?></p>
    <?php if ( ! empty( $profile['city'] ) ) : ?>
    <div class="gma-alert gma-alert-info">
        &#8505; Your previous details have been filled in for convenience. Update anything that has changed before submitting.
    </div>
    <?php endif; ?>

    <?php include GMA_BUDDY_DIR . 'public/views/become-form.php'; ?>

<?php
// ════════════════════════════════════════════════════════════════════════════
// CASE PAUSED — Active buddy, currently paused
// ════════════════════════════════════════════════════════════════════════════
elseif ( $is_paused ) : ?>

    <div class="gma-alert gma-alert-warning" style="margin-bottom:16px">
        &#9646;&#9646; <strong>Your availability is currently paused.</strong>
        Resume your availability using the button below before searching for newbies.
    </div>

    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
        <span class="gma-status-badge gma-status--amber" style="font-size:14px;padding:4px 14px">&#9646;&#9646; Paused</span>
        <?php echo gma_pause_button( true ); ?>
    </div>

    <h4 style="margin-top:20px;margin-bottom:8px">Your buddy profile</h4>
    <?php echo gma_buddy_profile_table( $profile, $wp_user ); ?>

    <p style="margin-top:20px;font-size:13px;color:#374151">
        &#8505; To update your profile details, you must first release all your newbies from the
        <a href="<?php echo $stop_url; ?>"><strong>Stop Buddying</strong></a> page.
    </p>

<?php
// ════════════════════════════════════════════════════════════════════════════
// CASE 3 — Active, not paused, at full capacity (3/3 effective slots used)
// ════════════════════════════════════════════════════════════════════════════
elseif ( $slots_available <= 0 ) : ?>

    <div class="gma-alert gma-alert-info" style="margin-bottom:16px">
        &#9679; <strong>You are at full capacity</strong> — you have <?php echo esc_html( (string) $effective_slots_used ); ?>/3 slots used (active matches plus any pending approvals).
    </div>

    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
        <span class="gma-status-badge gma-status--green" style="font-size:14px;padding:4px 14px">&#9679; Available</span>
        <span style="color:#6b7280;font-size:13px"><?php echo esc_html( (string) count( $active_matches_buddy ) ); ?>/3 active newbies</span>
        <?php echo gma_pause_button( false ); ?>
    </div>

    <h4 style="margin-top:20px;margin-bottom:8px">Your buddy profile</h4>
    <?php echo gma_buddy_profile_table( $profile, $wp_user ); ?>

    <p style="margin-top:20px;font-size:13px;color:#374151">
        &#8505; To take on more newbies, release one of your current matches from the
        <a href="<?php echo $stop_url; ?>"><strong>Stop Buddying</strong></a> page.<br>
        &#8505; To update your profile details, you must also first release all your newbies from
        <a href="<?php echo $stop_url; ?>"><strong>Stop Buddying</strong></a>.
    </p>

<?php
// ════════════════════════════════════════════════════════════════════════════
// CASE 2 — Active, not paused, slots available
// ════════════════════════════════════════════════════════════════════════════
else : ?>

    <div class="gma-alert gma-alert-success" style="margin-bottom:16px">
        &#9679; <strong>You are an active buddy</strong> with <?php echo esc_html( (string) $slots_available ); ?> slot<?php echo $slots_available !== 1 ? 's' : ''; ?> available
        (<?php echo esc_html( (string) $effective_slots_used ); ?>/3 used).
    </div>

    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
        <span class="gma-status-badge gma-status--green" style="font-size:14px;padding:4px 14px">&#9679; Available</span>
        <span style="color:#6b7280;font-size:13px"><?php echo esc_html( (string) count( $active_matches_buddy ) ); ?>/3 active newbies</span>
        <?php echo gma_pause_button( false ); ?>
    </div>

    <h4 style="margin-top:20px;margin-bottom:8px">Your buddy profile</h4>
    <?php echo gma_buddy_profile_table( $profile, $wp_user ); ?>

    <?php if ( ! empty( $profile['city'] ) ) : ?>
    <form method="post" style="margin-top:20px">
        <?php wp_nonce_field( 'gma_become_search', 'gma_become_search_nonce' ); ?>
        <button type="submit" class="gma-btn gma-btn-primary">
            Find available newbies in <?php echo esc_html( $profile['city'] ); ?> &#8594;
        </button>
    </form>
    <?php endif; ?>

    <p style="margin-top:16px;font-size:13px;color:#374151">
        &#8505; To update your profile details, you must first release all your newbies from the
        <a href="<?php echo $stop_url; ?>"><strong>Stop Buddying</strong></a> page.
    </p>

<?php endif; ?>

</div>
