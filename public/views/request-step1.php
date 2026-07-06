<?php defined( 'ABSPATH' ) || exit;
/**
 * Variables available:
 *   $fields        array   – GMA-specific form values (mobile, city, country, etc.)
 *   $open_request  object|null
 *   $wp_user       WP_User – current logged-in user
 */
?>
<div class="gma-buddy-form-wrap">

    <h3>Find a Buddy in Your Destination City</h3>

    <p>Submitting as: <strong><?php echo esc_html( $wp_user->display_name ); ?></strong>
       &nbsp;·&nbsp; <?php echo esc_html( $wp_user->user_email ); ?></p>

    <?php if ( isset( $open_request->status ) && $open_request->status === 'rejected' ) : ?>
        <div class="gma-alert gma-alert-warning">
            &#9888; Your previous buddy request was declined. Please search again to choose a different buddy.
        </div>
    <?php endif; ?>

    <form method="post" class="gma-form" novalidate>
        <?php wp_nonce_field( 'gma_buddy_search', 'gma_search_nonce' ); ?>

        <!-- ── Contact ───────────────────────────────────────────────── -->
        <h4 class="gma-section-heading">Contact</h4>

        <div class="gma-field" style="max-width:340px">
            <label for="gma-mobile">Mobile Number <span class="gma-required">*</span></label>
            <input type="tel" id="gma-mobile" name="mobile" required
                   autocomplete="tel"
                   placeholder="e.g. +91 98765 43210"
                   value="<?php echo esc_attr( $fields['mobile'] ); ?>">
            <p class="gma-field-desc">Include your country code, e.g. +91 for India.</p>
        </div>

        <!-- ── Family ────────────────────────────────────────────────── -->
        <h4 class="gma-section-heading">Family</h4>

        <div class="gma-field-row">
            <div class="gma-field">
                <label>Are you married?</label>
                <div class="gma-radio-group">
                    <label class="gma-radio-option">
                        <input type="radio" name="is_married" value="1"
                               <?php checked( 1, (int) $fields['is_married'] ); ?>> Yes
                    </label>
                    <label class="gma-radio-option">
                        <input type="radio" name="is_married" value="0"
                               <?php checked( 0, (int) $fields['is_married'] ); ?>> No
                    </label>
                </div>
            </div>
            <div class="gma-field">
                <label>Do you have children?</label>
                <div class="gma-radio-group">
                    <label class="gma-radio-option">
                        <input type="radio" name="has_children" value="1"
                               <?php checked( 1, (int) $fields['has_children'] ); ?>> Yes
                    </label>
                    <label class="gma-radio-option">
                        <input type="radio" name="has_children" value="0"
                               <?php checked( 0, (int) $fields['has_children'] ); ?>> No
                    </label>
                </div>
            </div>
        </div>

        <!-- ── Destination ───────────────────────────────────────────── -->
        <h4 class="gma-section-heading">Destination</h4>

        <div class="gma-field-row">
            <div class="gma-field">
                <label for="gma-dest-city">Destination City <span class="gma-required">*</span></label>
                <input type="text" id="gma-dest-city" name="dest_city" required
                       placeholder="e.g. Melbourne"
                       value="<?php echo esc_attr( $fields['dest_city'] ); ?>">
                <p class="gma-field-desc">The city you are moving to or have recently arrived in.</p>
            </div>
            <div class="gma-field">
                <label for="gma-dest-country">Country <span class="gma-required">*</span></label>
                <input type="text" id="gma-dest-country" name="dest_country" required
                       placeholder="e.g. Australia"
                       value="<?php echo esc_attr( $fields['dest_country'] ); ?>">
            </div>
        </div>

        <div class="gma-field" style="max-width:280px">
            <label for="gma-arrival-date">Arrival Date</label>
            <input type="date" id="gma-arrival-date" name="arrival_date"
                   value="<?php echo esc_attr( $fields['arrival_date'] ); ?>">
            <p class="gma-field-desc">Your expected or actual arrival date.</p>
        </div>

        <!-- ── Joining University ─────────────────────────────────────── -->
        <h4 class="gma-section-heading">Joining University</h4>

        <div class="gma-field" style="max-width:420px">
            <label for="gma-university">Which University are you joining? <span class="gma-required">*</span></label>
            <input type="text" id="gma-university" name="university" required
                   placeholder="e.g. University of Melbourne — or NA"
                   value="<?php echo esc_attr( $fields['university'] ); ?>"
                   oninput="gmaCourseToggle(this.value)">
            <p class="gma-field-desc">Enter the full name of the university you are joining. If not applicable, type <strong>NA</strong>.</p>
        </div>

        <div class="gma-field" style="max-width:420px" id="gma-course-wrap"
             <?php echo ( $fields['university'] === '' || strtolower( $fields['university'] ) === 'na' ) ? 'hidden' : ''; ?>>
            <label for="gma-course">Course / Programme <span class="gma-required">*</span></label>
            <input type="text" id="gma-course" name="course"
                   placeholder="e.g. Master of Information Technology"
                   value="<?php echo esc_attr( $fields['course'] ); ?>">
        </div>

        <!-- ── Optional note ─────────────────────────────────────────── -->
        <div class="gma-field">
            <label for="gma-description">A note for your buddy (optional)</label>
            <textarea id="gma-description" name="description" rows="3"
                      placeholder="e.g. I would love help finding accommodation and getting a local SIM card."
                      ><?php echo esc_textarea( $fields['description'] ); ?></textarea>
        </div>

        <!-- ── Acknowledgement ───────────────────────────────────────── -->
        <div class="gma-field gma-checkbox-field" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:14px 16px">
            <label class="gma-checkbox-label">
                <input type="checkbox" name="ack_newbie" value="1" required
                       style="width:20px;height:20px;accent-color:#2563eb;cursor:pointer;flex-shrink:0">
                <span>I acknowledge that buddies are <strong>unpaid volunteers</strong>, I will be respectful of their time and availability, and I will <strong>not share information about my buddy</strong> with anyone without their consent.</span>
            </label>
        </div>

        <div class="gma-field">
            <button type="submit" class="gma-btn gma-btn-primary">
                Show available buddies &#8594;
            </button>
        </div>
    </form>
</div>

<script>
function gmaCourseToggle(val) {
    var wrap = document.getElementById('gma-course-wrap');
    var input = document.getElementById('gma-course');
    if (val.trim().toLowerCase() === 'na' || val.trim() === '') {
        wrap.hidden = true;
        input.removeAttribute('required');
        input.value = '';
    } else {
        wrap.hidden = false;
        input.setAttribute('required', 'required');
    }
}
document.addEventListener('DOMContentLoaded', function() {
    var uni = document.getElementById('gma-university');
    if (uni) gmaCourseToggle(uni.value);
});
</script>
