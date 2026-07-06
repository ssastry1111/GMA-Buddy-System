<?php defined( 'ABSPATH' ) || exit;
/**
 * Variables:
 *   $user_id              int
 *   $is_buddy             bool
 *   $is_paused            bool
 *   $profile              array  — GMA_Buddy::get_profile()
 *   $active_matches_buddy array  — active matches where this user is the buddy
 *   $match                object|null — active match where this user is the newbie
 *   $open_request         object|null — open/pending request (newbie side)
 *   $buddy_full           string — display name of the newbie's current buddy
 *   $buddy_profile        array  — profile of the newbie's current buddy
 *   $has_newbie_action       bool
 *   $has_buddy_action        bool
 *   $pending_incoming_count  int  — awaiting_response requests from newbies
 *   $pending_outgoing_count  int  — awaiting_response offers made by this buddy
 *   $message                 string — accumulated success/error messages
 */
?>
<div class="gma-buddy-form-wrap">
    <?php if ( ! empty( $message ) ) : ?>
        <?php echo $message; ?>
    <?php endif; ?>
    <h2 style="margin-top:0">Stop Buddying</h2>

    <?php
    // ════════════════════════════════════════════════════════════════════
    // SECTION A — Buddy stopping: shown when the logged-in user is a buddy
    // ════════════════════════════════════════════════════════════════════
    if ( $has_buddy_action ) :
        $mc = count( $active_matches_buddy );
    ?>
    <div style="border:1px solid #e5e7eb;border-radius:8px;padding:20px;margin-bottom:28px;background:#fff">
        <h3 style="margin-top:0">&#128100; Stop Buddying</h3>

        <p>You are currently <?php echo $is_paused ? '<strong>paused</strong>' : 'an active buddy'; ?>
           in <strong><?php echo esc_html( $profile['city'] . ', ' . $profile['country'] ); ?></strong>.</p>

        <?php if ( $mc > 0 || $pending_incoming_count > 0 || $pending_outgoing_count > 0 ) : ?>
            <div class="gma-alert gma-alert-warning">
                <?php if ( $mc > 0 ) : ?>
                    &#9888; You are currently matched with <strong><?php echo esc_html( $mc ); ?> newbi<?php echo $mc > 1 ? 'es' : 'e'; ?></strong>.
                    Stopping will release <?php echo $mc > 1 ? 'all these arrangements' : 'this arrangement'; ?> and the <?php echo $mc > 1 ? 'newbies' : 'newbie'; ?> will be notified by email.<br>
                <?php endif; ?>
                <?php if ( $pending_incoming_count > 0 ) : ?>
                    &#9888; <strong><?php echo esc_html( $pending_incoming_count ); ?> newbi<?php echo $pending_incoming_count > 1 ? 'es have' : 'e has'; ?> sent <?php echo $pending_incoming_count > 1 ? 'requests' : 'a request'; ?> awaiting your approval</strong> — stopping will cancel <?php echo $pending_incoming_count > 1 ? 'these' : 'this'; ?> and return the newbi<?php echo $pending_incoming_count > 1 ? 'es' : 'e'; ?> to the waiting list.<br>
                <?php endif; ?>
                <?php if ( $pending_outgoing_count > 0 ) : ?>
                    &#9888; You have <strong><?php echo esc_html( $pending_outgoing_count ); ?> pending offer<?php echo $pending_outgoing_count > 1 ? 's' : ''; ?> awaiting a newbie response</strong> — stopping will cancel <?php echo $pending_outgoing_count > 1 ? 'these' : 'this'; ?>.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <p>Stopping will remove you from the buddy pool. You can <strong>become a buddy again</strong> at any time from the <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_become' ) ) ); ?>">Become a Buddy</a> page.</p>

        <form method="post" class="gma-form"
              onsubmit="return confirm('Are you sure you want to stop buddying?<?php echo $mc > 0 ? ' Your ' . ( $mc > 1 ? $mc . ' matched newbies' : 'matched newbie' ) . ' will be notified.' : ''; ?>');">
            <?php wp_nonce_field( 'gma_stop_buddying', 'gma_stop_nonce' ); ?>
            <div class="gma-field" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
                <button type="submit" class="gma-btn gma-btn-danger">Stop Buddying</button>
                <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_become' ) ) ); ?>" class="gma-btn gma-btn-secondary">Cancel</a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php
    // ════════════════════════════════════════════════════════════════════
    // SECTION B — Newbie releasing: shown when the logged-in user has a
    //             current buddy or an open pending request
    // ════════════════════════════════════════════════════════════════════
    if ( $has_newbie_action ) :
        $scenario_a = ! empty( $match );
        $scenario_b = ! $scenario_a && ! empty( $open_request );
    ?>
    <div style="border:1px solid #e5e7eb;border-radius:8px;padding:20px;background:#fff">
        <h3 style="margin-top:0">&#128279; Release Your Buddy</h3>

        <?php if ( $scenario_a ) : ?>

            <!-- Scenario A: has an active matched buddy -->
            <div class="gma-current-profile">
                <p class="gma-buddy-label">Your current buddy</p>
                <p class="gma-buddy-display-name"><?php echo esc_html( $buddy_full ); ?></p>
                <?php if ( ! empty( $buddy_profile['city'] ) ) : ?>
                    <p class="gma-buddy-city">&#x1F4CD; <?php echo esc_html( $buddy_profile['city'] ); ?></p>
                <?php endif; ?>
                <p class="gma-matched-since">
                    Matched on <?php echo esc_html( date_i18n( 'j F Y', strtotime( $match->matched_at ) ) ); ?>
                </p>
            </div>

            <p>Releasing <strong><?php echo esc_html( $buddy_full ); ?></strong> will notify them by email
               and make them available to help other new arrivals.</p>

            <form method="post" class="gma-form">
                <?php wp_nonce_field( 'gma_buddy_release', 'gma_release_nonce' ); ?>

                <div class="gma-field gma-checkbox-field">
                    <label class="gma-checkbox-label">
                        <input type="checkbox" name="confirm_release" value="1" required>
                        <span>I no longer need a buddy — release <strong><?php echo esc_html( $buddy_full ); ?></strong></span>
                    </label>
                </div>

                <!-- Optional rating -->
                <div class="gma-field" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;margin-top:8px">
                    <label style="font-weight:600;display:block;margin-bottom:10px">How was your experience with <?php echo esc_html( $buddy_full ); ?>? (optional)</label>
                    <div style="display:flex;gap:12px;margin-bottom:10px">
                        <?php for ( $i = 1; $i <= 5; $i++ ) : ?>
                        <label style="display:flex;align-items:center;gap:4px;cursor:pointer;font-size:15px">
                            <input type="radio" name="rating" value="<?php echo esc_attr( $i ); ?>"
                                   style="accent-color:#f59e0b;cursor:pointer">
                            <?php echo str_repeat( '&#9733;', $i ); ?>
                        </label>
                        <?php endfor; ?>
                    </div>
                    <textarea name="rating_note" rows="2"
                              style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #d1d5db;border-radius:4px;font-size:14px"
                              placeholder="Any feedback for your buddy? (optional)"></textarea>
                </div>

                <div class="gma-field">
                    <button type="submit" class="gma-btn gma-btn-danger">Confirm &amp; release buddy</button>
                </div>
            </form>

        <?php elseif ( $scenario_b ) : ?>

            <!-- Scenario B: open request only, no active buddy -->
            <?php
                $stop_status_labels = [
                    'pending'            => 'Pending',
                    'awaiting_response'  => 'Awaiting Response',
                    'rejected'           => 'Rejected',
                ];
                $stop_status_label = $stop_status_labels[ $open_request->status ] ?? ucfirst( str_replace( '_', ' ', $open_request->status ) );
                $request_page_url  = esc_url( get_permalink( get_option( 'gma_page_request' ) ) );
            ?>
            <p>
                <span class="gma-status-badge <?php echo $open_request->status === 'awaiting_response' ? 'gma-status--blue' : ( $open_request->status === 'rejected' ? 'gma-status--amber' : '' ); ?>">
                    <?php echo esc_html( $stop_status_label ); ?>
                </span>
                &nbsp; Your buddy request for <strong><?php echo esc_html( $open_request->dest_city ); ?></strong>.
            </p>
            <?php if ( $open_request->status === 'awaiting_response' ) : ?>
                <p style="font-size:13px;color:#374151">A buddy has been contacted and their response is pending. Withdrawing will cancel the request and return you to the waiting list.</p>
            <?php elseif ( $open_request->status === 'rejected' ) : ?>
                <p style="font-size:13px;color:#374151">Your chosen buddy was unable to accept. You can <a href="<?php echo $request_page_url; ?>"><strong>choose a different buddy</strong></a> from the Request a Buddy page, or withdraw your request below.</p>
            <?php elseif ( $open_request->status === 'pending' ) : ?>
                <p style="font-size:13px;color:#374151">No buddy has been selected yet. You can <a href="<?php echo $request_page_url; ?>"><strong>find and select a buddy</strong></a> from the Request a Buddy page, or withdraw your request below.</p>
            <?php endif; ?>

            <form method="post" class="gma-form">
                <?php wp_nonce_field( 'gma_buddy_release', 'gma_release_nonce' ); ?>

                <div class="gma-field gma-checkbox-field">
                    <label class="gma-checkbox-label">
                        <input type="checkbox" name="delete_request" value="1" required>
                        <span>Withdraw my buddy request.
                            <small style="display:block;margin-top:2px;font-weight:400">
                                This will cancel your request. You can always submit a new one later.
                            </small>
                        </span>
                    </label>
                </div>

                <div class="gma-field">
                    <button type="submit" class="gma-btn gma-btn-danger">Withdraw my request</button>
                </div>
            </form>

        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>
