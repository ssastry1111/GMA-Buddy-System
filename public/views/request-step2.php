<?php defined( 'ABSPATH' ) || exit;
// Variables available: $buddies (array), $fields (array)
$city    = $fields['dest_city']    ?? '';
$country = $fields['dest_country'] ?? '';
?>
<div class="gma-buddy-form-wrap">

    <h3>Available buddies in <?php echo esc_html( $city . ', ' . $country ); ?></h3>
    <p><?php echo count( $buddies ); ?> buddy<?php echo count( $buddies ) !== 1 ? 's are' : ' is'; ?> currently available. Select one and we will send them an email to confirm.</p>

    <form method="post" class="gma-form">
        <?php wp_nonce_field( 'gma_buddy_pick', 'gma_pick_nonce' ); ?>

        <!-- Pass all form data through to the pick handler -->
        <?php foreach ( [
            'mobile',
            'dest_city', 'dest_country', 'arrival_date',
            'is_married', 'has_children', 'university', 'course', 'description',
        ] as $field ) : ?>
            <input type="hidden" name="<?php echo esc_attr( $field ); ?>"
                   value="<?php echo esc_attr( $fields[ $field ] ?? '' ); ?>">
        <?php endforeach; ?>

        <div class="gma-buddy-cards">
            <?php foreach ( $buddies as $b ) : ?>
            <label class="gma-buddy-card">
                <input type="radio" name="buddy_id" value="<?php echo esc_attr( $b['id'] ); ?>" required>
                <div class="gma-buddy-card-inner">
                    <div class="gma-buddy-avatar"><?php echo esc_html( mb_substr( $b['name'], 0, 1 ) ); ?></div>
                    <div class="gma-buddy-info">
                        <strong class="gma-buddy-name"><?php echo esc_html( $b['name'] ); ?></strong>
                        <span class="gma-buddy-location">
                            &#x1F4CD; <?php echo esc_html( $b['city'] . ( ! empty( $b['country'] ) ? ', ' . $b['country'] : '' ) ); ?>
                        </span>
                        <?php
                        $exp_arr    = is_array( $b['expertise'] ) ? $b['expertise'] : [];
                        $exp_labels = GMA_Buddy::expertise_labels();
                        $exp_list   = array_map( fn( $k ) => $exp_labels[ $k ] ?? ucfirst( str_replace( '_', ' ', $k ) ), $exp_arr );
                        if ( $exp_list ) : ?>
                            <span class="gma-buddy-expertise gma-tag">
                                <?php echo esc_html( implode( ', ', $exp_list ) ); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( $b['bio'] ) : ?>
                            <p class="gma-buddy-bio"><?php echo esc_html( wp_trim_words( $b['bio'], 30 ) ); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </label>
            <?php endforeach; ?>
        </div>

        <div class="gma-field gma-field-actions">
            <button type="submit" class="gma-btn gma-btn-primary">Send request to selected buddy &#8594;</button>
            &nbsp;
            <a href="<?php echo esc_url( get_permalink() ); ?>" class="gma-btn gma-btn-secondary">&#8592; Search again</a>
        </div>
    </form>


    <?php if ( ! empty( $show_save_without_buddy ) ) : ?>
    <div style="margin-top:12px;padding-top:12px;border-top:1px solid #e5e7eb">
        <p style="font-size:13px;color:#6b7280;margin-bottom:8px">
            None of these match what you are looking for? You can save your request and the GMA team will assist you.
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'gma_save_without_buddy' ); ?>
            <input type="hidden" name="action" value="gma_save_without_buddy">
            <?php foreach ( [
                'mobile','dest_city','dest_country','arrival_date',
                'is_married','has_children','university','course','description',
            ] as $field ) : ?>
                <input type="hidden" name="<?php echo esc_attr( $field ); ?>"
                       value="<?php echo esc_attr( $fields[ $field ] ?? '' ); ?>">
            <?php endforeach; ?>
            <button type="submit" class="gma-btn gma-btn-secondary" style="font-size:13px;padding:8px 16px">
                Save my request without selecting a buddy
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>
