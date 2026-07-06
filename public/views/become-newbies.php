<?php defined( 'ABSPATH' ) || exit;
/**
 * Newbie card grid shown after buddy clicks "Find available newbies".
 * Variables: $become_newbies (array), $incoming_newbie_ids (array of int),
 *            $outgoing_newbie_ids (array of int), $slots_available (int),
 *            $profile (array), $stop_url (string)
 */

$selectable = [];
$incoming   = [];
$outgoing   = [];

foreach ( $become_newbies as $n ) {
    $nid = (int) $n['newbie_id'];
    if ( in_array( $nid, $incoming_newbie_ids, true ) ) {
        $incoming[] = $n;
    } elseif ( in_array( $nid, $outgoing_newbie_ids, true ) ) {
        $outgoing[] = $n;
    } else {
        $selectable[] = $n;
    }
}
?>
<div class="gma-buddy-form-wrap">

    <h3 style="margin-top:0">
        Newbies in <?php echo esc_html( $profile['city'] ); ?> looking for a buddy
    </h3>
    <p style="color:#6b7280;margin-top:-8px">
        You have <strong><?php echo esc_html( (string) $slots_available ); ?> slot<?php echo $slots_available !== 1 ? 's' : ''; ?> available</strong>.
        Select up to <?php echo esc_html( (string) $slots_available ); ?> newbi<?php echo $slots_available !== 1 ? 'es' : 'e'; ?> and send them your offer.
    </p>

    <?php if ( empty( $become_newbies ) ) : ?>
        <div class="gma-alert gma-alert-info">
            No unmatched newbies in <?php echo esc_html( $profile['city'] ); ?> at the moment.
            Check back later or wait for the GMA team to match you.
        </div>

    <?php else : ?>

        <?php // ── Group 1: Newbies who have requested THIS buddy (greyed, not selectable) ──
        if ( ! empty( $incoming ) ) : ?>
        <h4 style="margin-top:20px;margin-bottom:8px;color:#6b7280">Already requested you</h4>
        <div class="gma-buddy-cards" style="margin-bottom:16px">
            <?php foreach ( $incoming as $n ) : ?>
            <div class="gma-buddy-card" style="opacity:.6;cursor:default;border-color:#d1d5db">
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
                            &#9203; Awaiting your approval &mdash; respond on your
                            <a href="<?php echo esc_url( get_permalink( get_option( 'gma_page_status' ) ) ); ?>" style="color:inherit;text-decoration:underline">My Buddy Status</a> page
                        </span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php // ── Group 2: Newbies this buddy already offered to (greyed, not selectable) ──
        if ( ! empty( $outgoing ) ) : ?>
        <h4 style="margin-top:20px;margin-bottom:8px;color:#6b7280">Offer already sent</h4>
        <div class="gma-buddy-cards" style="margin-bottom:16px">
            <?php foreach ( $outgoing as $n ) : ?>
            <div class="gma-buddy-card" style="opacity:.6;cursor:default;border-color:#d1d5db">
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
                        <span class="gma-status-badge gma-status--amber" style="margin-top:8px;display:inline-block">
                            &#9203; Offer sent &mdash; awaiting their response
                        </span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php // ── Group 3: Selectable newbies ──────────────────────────────────────────
        if ( ! empty( $selectable ) ) : ?>
        <h4 style="margin-top:20px;margin-bottom:8px">Available to offer</h4>
        <form method="post" class="gma-form">
            <?php wp_nonce_field( 'gma_become_offer', 'gma_become_offer_nonce' ); ?>
            <div class="gma-buddy-cards">
                <?php foreach ( $selectable as $n ) : ?>
                <label class="gma-buddy-card">
                    <input type="checkbox" name="request_ids[]" value="<?php echo esc_attr( (string) $n['request_id'] ); ?>">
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
            <div class="gma-field gma-field-actions" style="margin-top:16px;display:flex;gap:12px;flex-wrap:wrap;align-items:center">
                <button type="submit" class="gma-btn gma-btn-primary">
                    Send offer to selected newbi<?php echo count( $selectable ) !== 1 ? 'es' : 'e'; ?> &#8594;
                </button>
                <a href="<?php echo esc_url( add_query_arg( 'v', time(), get_permalink() ) ); ?>"
                   class="gma-btn gma-btn-secondary">Continue without offering</a>
            </div>
            <p style="font-size:12px;color:#9ca3af;margin-top:8px">
                You can select up to <?php echo esc_html( (string) $slots_available ); ?> newbi<?php echo $slots_available !== 1 ? 'es' : 'e'; ?>.
                If you select more, only the first <?php echo esc_html( (string) $slots_available ); ?> will be sent an offer.
            </p>
        </form>

        <?php elseif ( empty( $incoming ) && empty( $outgoing ) ) : ?>
            <div class="gma-alert gma-alert-info">
                No other newbies are currently available in <?php echo esc_html( $profile['city'] ); ?>.
                Check back later or wait — you will be notified when a new newbie registers in your city.
            </div>
        <?php else : ?>
            <p style="color:#6b7280;font-size:13px;margin-top:16px">
                <em>No other newbies are currently available to offer. Your pending offers and requests are shown above.</em>
            </p>
        <?php endif; ?>

    <?php endif; ?>

    <p style="margin-top:20px;font-size:13px;color:#374151;border-top:1px solid #e5e7eb;padding-top:14px">
        &#8505; To update your profile details, you must first release all your newbies from the
        <a href="<?php echo $stop_url; ?>"><strong>Stop Buddying</strong></a> page.
    </p>

</div>
