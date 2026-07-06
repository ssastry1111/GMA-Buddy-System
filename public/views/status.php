<?php defined( 'ABSPATH' ) || exit;
/**
 * Variables from render_status():
 *   $user_id, $wp_user
 *   $is_buddy, $profile, $is_paused, $match_count
 *   $active_matches_buddy      array    — matches where user is the buddy
 *   $active_match_newbie       ?object  — match where user is the newbie
 *   $open_request              ?object  — pending/awaiting/rejected request (newbie role)
 *   $pending_requests_for_buddy array   — all requests awaiting THIS buddy's response
 *   $pending_offer_for_newbie  ?object  — offer awaiting THIS newbie's response
 *   $has_buddy_role, $has_newbie_role   bool
 *   $status_notice             string   — from ?gma_status_notice= URL param
 */

// ── Shared notice handler ─────────────────────────────────────────────────
$notice_map = [
    'accepted'         => [ 'success', '&#10003; You accepted! Both parties have been sent each other\'s contact details.' ],
    'declined'         => [ 'success', '&#10003; You declined. The other party has been notified.' ],
    'already_processed'=> [ 'warning', '&#9888; This request has already been responded to.' ],
    'unauthorized'     => [ 'error',   '&#10007; You are not authorised to respond to that request.' ],
    'error'            => [ 'error',   '&#10007; Something went wrong. Please try again or contact GMA support.' ],
];
?>
<div class="gma-buddy-form-wrap">

<?php if ( $status_notice && isset( $notice_map[ $status_notice ] ) ) :
    [ $type, $msg ] = $notice_map[ $status_notice ];
?>
    <div class="gma-alert gma-alert-<?php echo esc_attr( $type ); ?>" style="margin-bottom:20px">
        <?php echo wp_kses_post( $msg ); ?>
    </div>
<?php endif; ?>

<?php
// ══ PENDING ACTIONS — buddy needs to respond to newbie requests (may be multiple) ═
foreach ( $pending_requests_for_buddy as $pending_req ) :
    $req_newbie_wp  = get_user_by( 'ID', $pending_req->newbie_id );
    $pnname         = trim( ( $pending_req->first_name ?? '' ) . ' ' . ( $pending_req->last_name ?? '' ) )
                    ?: ( $req_newbie_wp ? $req_newbie_wp->display_name : 'Someone' );
    $proposed_label  = $pending_req->proposed_by === 'admin' ? 'The GMA team' : $pnname;
    $pr_email        = $pending_req->email ?? ( $req_newbie_wp ? $req_newbie_wp->user_email : '' );
    $pr_mobile       = $pending_req->mobile ?? '';
    $pr_married      = isset( $pending_req->is_married )   ? ( $pending_req->is_married   ? 'Married'      : 'Single' )       : '';
    $pr_children     = isset( $pending_req->has_children ) ? ( $pending_req->has_children ? 'Has children' : 'No children' )  : '';
    $pr_family       = implode( ', ', array_filter( [ $pr_married, $pr_children ] ) );
    $pr_dest         = $pending_req->dest_city . ( $pending_req->dest_country ? ', ' . $pending_req->dest_country : '' );
?>
<div style="background:#f0fdf4;border:2px solid #22c55e;border-radius:10px;padding:20px 24px;margin-bottom:28px">
    <p style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#166534;margin:0 0 8px">
        &#9654; Action required &mdash; buddy request
    </p>
    <p style="font-size:17px;font-weight:700;margin:0 0 12px">
        <?php echo esc_html( $proposed_label ); ?> has asked you to be their buddy
        in <strong><?php echo esc_html( $pr_dest ); ?></strong>.
    </p>

    <table style="font-size:13px;border-collapse:collapse;width:100%;max-width:480px;margin-bottom:4px">
        <colgroup><col style="width:110px"><col></colgroup>
        <tbody>
            <tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top">Name</td><td style="padding:4px 0"><?php echo esc_html( $pnname ); ?></td></tr>
            <?php if ( $pr_email ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Email</td><td style="padding:4px 0"><?php echo esc_html( $pr_email ); ?></td></tr><?php endif; ?>
            <?php if ( $pr_mobile ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Mobile</td><td style="padding:4px 0"><?php echo esc_html( $pr_mobile ); ?></td></tr><?php endif; ?>
            <tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Destination</td><td style="padding:4px 0"><?php echo esc_html( $pr_dest ); ?></td></tr>
            <?php if ( $pending_req->arrival_date ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Arrival</td><td style="padding:4px 0"><?php echo esc_html( date_i18n( 'j F Y', strtotime( $pending_req->arrival_date ) ) ); ?></td></tr><?php endif; ?>
            <?php if ( $pr_family ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Family</td><td style="padding:4px 0"><?php echo esc_html( $pr_family ); ?></td></tr><?php endif; ?>
            <?php if ( ! empty( $pending_req->university ) && strtolower( $pending_req->university ) !== 'na' ) : ?>
                <tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">University</td><td style="padding:4px 0"><?php echo esc_html( $pending_req->university ); ?></td></tr>
                <?php if ( $pending_req->course ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Course</td><td style="padding:4px 0"><?php echo esc_html( $pending_req->course ); ?></td></tr><?php endif; ?>
            <?php endif; ?>
            <?php if ( $pending_req->description ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top">Note</td><td style="padding:4px 0;font-style:italic">"<?php echo esc_html( $pending_req->description ); ?>"</td></tr><?php endif; ?>
        </tbody>
    </table>

    <div style="display:flex;gap:12px;margin-top:16px;flex-wrap:wrap;align-items:flex-start">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gma_accept_from_status' ); ?>
            <input type="hidden" name="action"     value="gma_accept_from_status">
            <input type="hidden" name="request_id" value="<?php echo esc_attr( $pending_req->id ); ?>">
            <button type="submit" class="gma-btn gma-btn-primary">&#10003; Accept &mdash; be their buddy</button>
        </form>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="flex:1;min-width:260px">
            <?php wp_nonce_field( 'gma_decline_from_status' ); ?>
            <input type="hidden" name="action"     value="gma_decline_from_status">
            <input type="hidden" name="request_id" value="<?php echo esc_attr( $pending_req->id ); ?>">
            <textarea name="decline_reason" rows="2"
                      style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:6px"
                      placeholder="Reason for declining (optional &mdash; shared with the requester)"></textarea>
            <button type="submit" class="gma-btn gma-btn-secondary">&#10007; Decline</button>
        </form>
    </div>
</div>
<?php endforeach; // pending_requests_for_buddy ?>

<?php
// ══ PENDING ACTION — newbie needs to respond to a buddy's offer ═══════════
if ( $pending_offer_for_newbie ) :
    $offer_buddy_profile = GMA_Buddy::get_profile( (int) $pending_offer_for_newbie->buddy_id );
    $offer_buddy_wp      = get_user_by( 'ID', $pending_offer_for_newbie->buddy_id );
    $obname = GMA_Buddy_Notifications::full_name_from_profile( $offer_buddy_profile, $offer_buddy_wp );
?>
<div style="background:#eff6ff;border:2px solid #3b82f6;border-radius:10px;padding:20px 24px;margin-bottom:28px">
    <p style="font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#1e40af;margin:0 0 8px">
        &#9654; Action required — buddy offer
    </p>
    <p style="font-size:17px;font-weight:700;margin:0 0 4px">
        <strong><?php echo esc_html( $obname ); ?></strong> has offered to be your buddy
        in <strong><?php echo esc_html( $pending_offer_for_newbie->dest_city . ( $pending_offer_for_newbie->dest_country ? ', ' . $pending_offer_for_newbie->dest_country : '' ) ); ?></strong>.
    </p>

    <?php if ( $offer_buddy_profile['city'] ) : ?>
        <p style="color:#6b7280;font-size:13px;margin:4px 0">Based in: <?php echo esc_html( $offer_buddy_profile['city'] . ( $offer_buddy_profile['country'] ? ', ' . $offer_buddy_profile['country'] : '' ) ); ?></p>
    <?php endif; ?>
    <?php if ( ! empty( $offer_buddy_profile['university'] ) && strtolower( $offer_buddy_profile['university'] ) !== 'na' ) : ?>
        <p style="color:#6b7280;font-size:13px;margin:4px 0">University: <?php echo esc_html( $offer_buddy_profile['university'] ); ?><?php echo $offer_buddy_profile['course'] ? ' &mdash; ' . esc_html( $offer_buddy_profile['course'] ) : ''; ?></p>
    <?php endif; ?>
    <?php if ( $offer_buddy_profile['bio'] ) : ?>
        <p style="font-style:italic;font-size:13px;margin:8px 0 0;color:#374151">"<?php echo esc_html( $offer_buddy_profile['bio'] ); ?>"</p>
    <?php endif; ?>

    <div style="display:flex;gap:12px;margin-top:16px;flex-wrap:wrap;align-items:flex-start">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gma_accept_from_status' ); ?>
            <input type="hidden" name="action"     value="gma_accept_from_status">
            <input type="hidden" name="request_id" value="<?php echo esc_attr( $pending_offer_for_newbie->id ); ?>">
            <button type="submit" class="gma-btn gma-btn-primary">&#10003; Accept <?php echo esc_html( $obname ); ?> as my buddy</button>
        </form>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="flex:1;min-width:260px">
            <?php wp_nonce_field( 'gma_decline_from_status' ); ?>
            <input type="hidden" name="action"     value="gma_decline_from_status">
            <input type="hidden" name="request_id" value="<?php echo esc_attr( $pending_offer_for_newbie->id ); ?>">
            <textarea name="decline_reason" rows="2"
                      style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:6px"
                      placeholder="Reason for declining (optional — shared with the buddy)"></textarea>
            <button type="submit" class="gma-btn gma-btn-secondary">&#10007; Decline this offer</button>
        </form>
    </div>
</div>
<?php endif; // pending_offer_for_newbie ?>

<?php if ( $has_buddy_role ) : ?>
<!-- ══ YOUR BUDDY ROLE ══════════════════════════════════════════════════════ -->
<div style="<?php echo $has_newbie_role ? 'padding-bottom:28px;margin-bottom:28px;border-bottom:2px solid #e5e7eb' : ''; ?>">

    <h3 style="margin-top:0">Your Buddy Status</h3>
    <p style="color:#6b7280;margin-top:-8px">You are an active buddy.</p>

    <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
        <span class="gma-status-badge <?php echo $is_paused ? 'gma-status--amber' : 'gma-status--green'; ?>" style="font-size:14px;padding:4px 14px">
            <?php echo $is_paused ? '&#9646;&#9646; Paused' : '&#9679; Available'; ?>
        </span>
        <span style="color:#6b7280;font-size:13px">
            <?php echo esc_html( $match_count ); ?> / 3 active newbi<?php echo $match_count !== 1 ? 'es' : 'e'; ?>
        </span>
        <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_become' ) ) ); ?>"
           class="gma-btn gma-btn-secondary" style="margin-left:auto;font-size:13px;padding:8px 16px">
            <?php echo $is_paused ? '&#9654; Resume availability' : '&#9646;&#9646; Pause availability'; ?>
            &rarr; Become a Buddy page
        </a>
    </div>

    <?php if ( ! empty( $active_matches_buddy ) ) : ?>
        <h4 style="margin-top:0">Your current newbi<?php echo count( $active_matches_buddy ) > 1 ? 'es' : 'e'; ?></h4>
        <?php foreach ( $active_matches_buddy as $m ) :
            $req_b   = GMA_Buddy_Request::get_request( $m->request_id );
            $nwp_b   = get_user_by( 'ID', $m->newbie_id );
            $nname_b = '';
            if ( $req_b ) {
                $nname_b = trim( ( $req_b->first_name ?? '' ) . ' ' . ( $req_b->last_name ?? '' ) );
            }
            // Always fall back to WP display_name if request fields are empty
            if ( ! $nname_b ) $nname_b = $nwp_b ? $nwp_b->display_name : 'Unknown';
            $nemail_b  = $req_b ? ( $req_b->email ?: ( $nwp_b ? $nwp_b->user_email : '' ) ) : '';
            $nmobile_b = $req_b->mobile ?? '';
        ?>
        <div class="gma-current-profile" style="margin-bottom:14px">
            <p class="gma-buddy-display-name" style="font-size:17px;margin-bottom:8px"><?php echo esc_html( $nname_b ); ?></p>
            <table style="font-size:13px;border-collapse:collapse;width:100%">
                <?php if ( $nemail_b ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;white-space:nowrap">Email</td><td><a href="mailto:<?php echo esc_attr( $nemail_b ); ?>"><?php echo esc_html( $nemail_b ); ?></a></td></tr><?php endif; ?>
                <?php if ( $nmobile_b ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Mobile</td><td><?php echo esc_html( $nmobile_b ); ?></td></tr><?php endif; ?>
                <?php if ( $req_b && $req_b->dest_city ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Destination</td><td><?php echo esc_html( $req_b->dest_city . ( $req_b->dest_country ? ', ' . $req_b->dest_country : '' ) ); ?></td></tr><?php endif; ?>
                <?php if ( $req_b && $req_b->arrival_date ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Arrival</td><td><?php echo esc_html( date_i18n( 'j F Y', strtotime( $req_b->arrival_date ) ) ); ?></td></tr><?php endif; ?>
                <?php if ( $req_b && ! empty( $req_b->university ) && strtolower( $req_b->university ) !== 'na' ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">University</td><td><?php echo esc_html( $req_b->university ); ?></td></tr><?php endif; ?>
                <?php if ( $req_b && ! empty( $req_b->course ) ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Course</td><td><?php echo esc_html( $req_b->course ); ?></td></tr><?php endif; ?>
                <?php if ( $req_b && $req_b->description ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top">Note</td><td style="font-style:italic"><?php echo esc_html( $req_b->description ); ?></td></tr><?php endif; ?>
                <tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Matched on</td><td><?php echo esc_html( date_i18n( 'j F Y', strtotime( $m->matched_at ) ) ); ?></td></tr>
            </table>
        </div>
        <?php endforeach; ?>
    <?php else : ?>
        <p style="color:#6b7280"><em>
            You have no active newbies at the moment.
            <?php if ( ! $is_paused ) : ?>
                If there are unmatched newbies in your city, you can offer your help below.
            <?php else : ?>
                You are currently paused — go to the <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_become' ) ) ); ?>">Become a Buddy page</a> to resume your availability.
            <?php endif; ?>
        </em></p>
    <?php endif; ?>

</div>
<?php endif; // has_buddy_role ?>

<?php if ( $has_newbie_role ) : ?>
<!-- ══ YOUR NEWBIE ROLE ══════════════════════════════════════════════════════ -->
<div>
    <h3 style="margin-top:0">Your Buddy Assignment</h3>
    <p style="color:#6b7280;margin-top:-8px">Your status as someone seeking a buddy in your destination city.</p>

    <?php if ( $active_match_newbie ) :
        $bprofile_n = GMA_Buddy::get_profile( (int) $active_match_newbie->buddy_id );
        $buddy_wp_n = get_user_by( 'ID', $active_match_newbie->buddy_id );
        $bname_n    = GMA_Buddy_Notifications::full_name_from_profile( $bprofile_n, $buddy_wp_n );
        $bemail_n   = $bprofile_n['email'] ?: ( $buddy_wp_n ? $buddy_wp_n->user_email : '' );
    ?>
        <div class="gma-current-profile">
            <p class="gma-buddy-label">Your current buddy<?php if ( ( $active_match_initiated_by ?? '' ) === 'admin' ) : ?>
                <span style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:4px;padding:1px 7px;font-size:11px;font-weight:600;margin-left:8px">&#9998; GMA Admin arranged</span>
            <?php endif; ?></p>
            <p class="gma-buddy-display-name"><?php echo esc_html( $bname_n ); ?></p>
            <table style="font-size:13px;border-collapse:collapse;width:100%">
                <?php if ( $bemail_n ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;white-space:nowrap">Email</td><td><a href="mailto:<?php echo esc_attr( $bemail_n ); ?>"><?php echo esc_html( $bemail_n ); ?></a></td></tr><?php endif; ?>
                <?php if ( $bprofile_n['mobile'] ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Mobile</td><td><?php echo esc_html( $bprofile_n['mobile'] ); ?></td></tr><?php endif; ?>
                <?php if ( $bprofile_n['city'] ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">City</td><td><?php echo esc_html( $bprofile_n['city'] . ( $bprofile_n['country'] ? ', ' . $bprofile_n['country'] : '' ) ); ?></td></tr><?php endif; ?>
                <?php if ( ! empty( $bprofile_n['university'] ) && strtolower( $bprofile_n['university'] ) !== 'na' ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">University</td><td><?php echo esc_html( $bprofile_n['university'] ); ?></td></tr><?php endif; ?>
                <?php if ( ! empty( $bprofile_n['course'] ) ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Course</td><td><?php echo esc_html( $bprofile_n['course'] ); ?></td></tr><?php endif; ?>
                <?php if ( $bprofile_n['bio'] ) : ?><tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top">About</td><td style="font-style:italic"><?php echo esc_html( $bprofile_n['bio'] ); ?></td></tr><?php endif; ?>
                <tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Matched on</td><td><?php echo esc_html( date_i18n( 'j F Y', strtotime( $active_match_newbie->matched_at ) ) ); ?></td></tr>
            </table>
        </div>
        <p style="margin-top:12px">
            <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_stop' ) ) ); ?>" class="gma-btn gma-btn-secondary" style="font-size:13px;padding:8px 16px">Release this buddy arrangement</a>
        </p>

    <?php elseif ( $open_request && ! $pending_offer_for_newbie ) :
        $req_status  = $open_request->status;
        $dest_str    = $open_request->dest_city . ( $open_request->dest_country ? ', ' . $open_request->dest_country : '' );
        $arrival_str = $open_request->arrival_date ? ' &nbsp;&middot;&nbsp; Arriving ' . date_i18n( 'j M Y', strtotime( $open_request->arrival_date ) ) : '';
        $is_admin_arranged = ( $open_request->proposed_by ?? '' ) === 'admin';

        // Chosen buddy name for awaiting_response state
        $awaiting_buddy_full = '';
        if ( $req_status === 'awaiting_response' && ! empty( $open_request->buddy_id ) ) {
            $ab_wp      = get_user_by( 'ID', $open_request->buddy_id );
            $ab_profile = GMA_Buddy::get_profile( (int) $open_request->buddy_id );
            $awaiting_buddy_full = GMA_Buddy_Notifications::full_name_from_profile( $ab_profile, $ab_wp );
        }
    ?>

        <?php if ( $req_status === 'pending' ) : ?>
        <!-- ── Pending: no buddy selected yet ─────────────────────────── -->
        <div style="background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;padding:16px 18px;margin-bottom:12px">
            <p style="margin:0 0 6px"><span class="gma-status-badge" style="background:#e0f2fe;color:#0369a1">Pending</span>
            <?php if ( $is_admin_arranged ) : ?>
                <span style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:4px;padding:1px 7px;font-size:11px;font-weight:600;margin-left:4px">&#9998; GMA Admin arranged</span>
            <?php endif; ?>
            </p>
            <p style="margin:4px 0"><strong>Your request for <?php echo esc_html( $dest_str ); ?><?php echo $arrival_str; ?> is saved but no buddy has been selected yet.</strong></p>
            <p style="margin:6px 0 0;font-size:13px;color:#374151">
                &#128073; Go to <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_request' ) ) ); ?>"><strong>Request a Buddy</strong></a> to find and select an available buddy in your city.<br>
                &#9888; To update your details or withdraw your request, go to <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_stop' ) ) ); ?>"><strong>Stop Buddying</strong></a>.
            </p>
        </div>

        <?php elseif ( $req_status === 'awaiting_response' ) : ?>
        <!-- ── Awaiting response: buddy has been contacted ─────────────── -->
        <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:16px 18px;margin-bottom:12px">
            <p style="margin:0 0 6px"><span class="gma-status-badge gma-status--blue">Awaiting Response</span>
            <?php if ( $is_admin_arranged ) : ?>
                <span style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:4px;padding:1px 7px;font-size:11px;font-weight:600;margin-left:4px">&#9998; GMA Admin arranged</span>
            <?php endif; ?>
            </p>
            <p style="margin:4px 0"><strong>Your request has been sent to <?php echo esc_html( $awaiting_buddy_full ); ?></strong> — waiting for their response.</p>
            <p style="margin:4px 0;font-size:13px;color:#374151">Destination: <?php echo esc_html( $dest_str ); ?><?php echo $arrival_str; ?></p>
            <p style="margin:8px 0 0;font-size:13px;color:#374151">
                &#9989; If they accept, you will be notified by email and your match will appear here.<br>
                &#8505; You cannot change your details or request a different buddy while a response is pending.<br>
                &#128073; To request a different buddy instead, go to <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_stop' ) ) ); ?>"><strong>Stop Buddying</strong></a> to withdraw first.
            </p>
        </div>

        <?php elseif ( $req_status === 'rejected' ) : ?>
        <!-- ── Rejected: buddy declined ────────────────────────────────── -->
        <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:16px 18px;margin-bottom:12px">
            <p style="margin:0 0 6px"><span class="gma-status-badge gma-status--amber">Rejected</span></p>
            <p style="margin:4px 0"><strong>Your chosen buddy was unable to accept your request for <?php echo esc_html( $dest_str ); ?>.</strong></p>
            <p style="margin:8px 0 0;font-size:13px;color:#374151">
                &#128073; Go to <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_request' ) ) ); ?>"><strong>Request a Buddy</strong></a> to choose a different available buddy.<br>
                &#9888; To withdraw your request entirely, go to <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_stop' ) ) ); ?>"><strong>Stop Buddying</strong></a>.
            </p>
        </div>

        <?php else : ?>
        <!-- ── Fallback for any other status ──────────────────────────── -->
        <div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px 16px;margin-bottom:12px">
            <p style="margin:0"><span class="gma-status-badge"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $req_status ) ) ); ?></span>
            &nbsp; Destination: <?php echo esc_html( $dest_str ); ?></p>
            <div style="margin-top:10px;display:flex;gap:10px;flex-wrap:wrap">
                <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_stop' ) ) ); ?>" class="gma-btn gma-btn-secondary" style="font-size:13px;padding:8px 16px">Withdraw this request</a>
                <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_request' ) ) ); ?>" class="gma-btn gma-btn-primary" style="font-size:13px;padding:8px 16px">Request a Buddy</a>
            </div>
        </div>
        <?php endif; ?>

    <?php endif; ?>

</div>
<?php endif; // has_newbie_role ?>


<?php if ( $has_buddy_role && ! empty( $newbies_for_buddy ) ) : ?>
<!-- ══ NEWBIES IN YOUR CITY YOU CAN HELP ════════════════════════════════════ -->
<div style="border-top:2px solid #e5e7eb;margin-top:28px;padding-top:24px">
    <h3 style="margin-top:0">&#127979; Newbies in <?php echo esc_html( $profile['city'] ); ?> looking for a buddy</h3>
    <p style="color:#6b7280;margin-top:-8px">Select one and send them an offer — they will see it on their Status page and receive an email notification.</p>

    <?php
    $offerable_newbies = array_filter( $newbies_for_buddy, fn( $n ) => (int) $n['request_id'] !== $offered_request_id );
    $offered_newbie    = $offered_request_id ? array_filter( $newbies_for_buddy, fn( $n ) => (int) $n['request_id'] === $offered_request_id ) : [];
    ?>

    <!-- Already-offered newbie: greyed out, not selectable -->
    <div class="gma-buddy-cards" style="margin-bottom:16px">
        <?php foreach ( $offered_newbie as $n ) : ?>
        <div class="gma-buddy-card" style="opacity:.65;cursor:default;border-color:#d1d5db">
            <div class="gma-buddy-card-inner">
                <div class="gma-buddy-avatar" style="background:#9ca3af"><?php echo esc_html( mb_substr( $n['name'], 0, 1 ) ); ?></div>
                <div class="gma-buddy-info">
                    <strong class="gma-buddy-name"><?php echo esc_html( $n['name'] ); ?></strong>
                    <span class="gma-buddy-location">&#x1F4CD; <?php echo esc_html( $n['dest_city'] . ( $n['dest_country'] ? ', ' . $n['dest_country'] : '' ) ); ?></span>
                    <?php if ( $n['arrival_date'] ) : ?>
                        <span class="gma-buddy-location">&#128197; Arriving <?php echo esc_html( date_i18n( 'j M Y', strtotime( $n['arrival_date'] ) ) ); ?></span>
                    <?php endif; ?>
                    <?php if ( ! empty( $n['university'] ) && strtolower( $n['university'] ) !== 'na' ) : ?>
                        <span class="gma-tag">&#127979; <?php echo esc_html( $n['university'] ); ?><?php echo $n['course'] ? ' &mdash; ' . esc_html( $n['course'] ) : ''; ?></span>
                    <?php endif; ?>
                    <?php if ( $n['description'] ) : ?>
                        <p class="gma-buddy-bio"><?php echo esc_html( wp_trim_words( $n['description'], 20 ) ); ?></p>
                    <?php endif; ?>
                    <span class="gma-status-badge gma-status--blue" style="margin-top:8px;display:inline-block">
                        &#9203; Offer sent — awaiting response
                    </span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Offerable newbies: selectable -->
    <?php if ( ! empty( $offerable_newbies ) ) : ?>
    <form method="post" class="gma-form">
        <?php wp_nonce_field( 'gma_buddy_offer', 'gma_buddy_offer_nonce' ); ?>
        <div class="gma-buddy-cards">
            <?php foreach ( $offerable_newbies as $n ) : ?>
            <label class="gma-buddy-card">
                <input type="radio" name="request_id" value="<?php echo esc_attr( $n['request_id'] ); ?>" required>
                <div class="gma-buddy-card-inner">
                    <div class="gma-buddy-avatar"><?php echo esc_html( mb_substr( $n['name'], 0, 1 ) ); ?></div>
                    <div class="gma-buddy-info">
                        <strong class="gma-buddy-name"><?php echo esc_html( $n['name'] ); ?></strong>
                        <span class="gma-buddy-location">&#x1F4CD; <?php echo esc_html( $n['dest_city'] . ( $n['dest_country'] ? ', ' . $n['dest_country'] : '' ) ); ?></span>
                        <?php if ( $n['arrival_date'] ) : ?>
                            <span class="gma-buddy-location">&#128197; Arriving <?php echo esc_html( date_i18n( 'j M Y', strtotime( $n['arrival_date'] ) ) ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! empty( $n['university'] ) && strtolower( $n['university'] ) !== 'na' ) : ?>
                            <span class="gma-tag">&#127979; <?php echo esc_html( $n['university'] ); ?><?php echo $n['course'] ? ' &mdash; ' . esc_html( $n['course'] ) : ''; ?></span>
                        <?php endif; ?>
                        <?php if ( $n['description'] ) : ?>
                            <p class="gma-buddy-bio"><?php echo esc_html( wp_trim_words( $n['description'], 20 ) ); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </label>
            <?php endforeach; ?>
        </div>
        <div class="gma-field gma-field-actions" style="margin-top:12px">
            <button type="submit" class="gma-btn gma-btn-primary">Send buddy offer to selected person &#8594;</button>
        </div>
    </form>
    <?php elseif ( $offered_request_id ) : ?>
        <p style="color:#6b7280;font-size:13px"><em>No other newbies are currently unmatched in your city. Your offer above is still pending.</em></p>
    <?php endif; ?>
</div>
<?php endif; // newbies_for_buddy ?>
</div><!-- .gma-buddy-form-wrap -->
