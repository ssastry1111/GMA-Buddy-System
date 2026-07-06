<?php defined( 'ABSPATH' ) || exit;
/**
 * Editable become-a-buddy form. Shared by Case 1 (first time).
 * Variables: $profile, $wp_user, $user_id
 */
?>
<form method="post" class="gma-form" novalidate>
    <?php wp_nonce_field( 'gma_buddy_become', 'gma_become_nonce' ); ?>

    <h4 class="gma-section-heading">Contact</h4>
    <div class="gma-field" style="max-width:340px">
        <label for="gma-mobile">Mobile Number <span class="gma-required">*</span></label>
        <input type="tel" id="gma-mobile" name="mobile" required autocomplete="tel"
               placeholder="e.g. +61 412 345 678"
               value="<?php echo esc_attr( $profile['mobile'] ?? '' ); ?>">
        <p class="gma-field-desc">Include your country code, e.g. +61 for Australia.</p>
    </div>

    <h4 class="gma-section-heading">Your location</h4>
    <div class="gma-field-row">
        <div class="gma-field">
            <label for="gma-dest-city">City <span class="gma-required">*</span></label>
            <input type="text" id="gma-dest-city" name="dest_city" required
                   placeholder="e.g. Sydney"
                   value="<?php echo esc_attr( $profile['city'] ?? '' ); ?>">
            <p class="gma-field-desc">The city where you currently live and can help new arrivals.</p>
        </div>
        <div class="gma-field">
            <label for="gma-dest-country">Country <span class="gma-required">*</span></label>
            <input type="text" id="gma-dest-country" name="dest_country" required
                   placeholder="e.g. Australia"
                   value="<?php echo esc_attr( $profile['country'] ?? '' ); ?>">
        </div>
    </div>

    <h4 class="gma-section-heading">Current University</h4>
    <div class="gma-field" style="max-width:420px">
        <label for="gma-university">Which University are you currently studying in? <span class="gma-required">*</span></label>
        <input type="text" id="gma-university" name="university" required
               placeholder="e.g. University of Sydney — or NA"
               value="<?php echo esc_attr( $profile['university'] ?? '' ); ?>"
               oninput="gmaCourseToggle(this.value)">
        <p class="gma-field-desc">Enter your university name, or type <strong>NA</strong> if not applicable.</p>
    </div>
    <div class="gma-field" style="max-width:420px" id="gma-course-wrap"
         <?php echo ( empty( $profile['university'] ) || strtolower( $profile['university'] ?? '' ) === 'na' ) ? 'hidden' : ''; ?>>
        <label for="gma-course">Course / Programme <span class="gma-required">*</span></label>
        <input type="text" id="gma-course" name="course"
               placeholder="e.g. Bachelor of Commerce"
               value="<?php echo esc_attr( $profile['course'] ?? '' ); ?>">
    </div>

    <h4 class="gma-section-heading">Areas you can help with (optional)</h4>
    <?php
    $expertise_options  = GMA_Buddy::expertise_labels();
    $selected_expertise = $profile['expertise'] ?? [];
    ?>
    <div class="gma-field">
        <label class="gma-checkbox-label" style="margin-bottom:10px;color:#6b7280;font-size:13px">
            <input type="checkbox" id="gma-expertise-all"
                   style="width:16px;height:16px;accent-color:#2563eb;cursor:pointer;flex-shrink:0"
                   <?php echo count( $selected_expertise ) === count( $expertise_options ) ? 'checked' : ''; ?>>
            <span>Select all areas</span>
        </label>
        <div class="gma-checkbox-group" style="display:flex;flex-direction:column;gap:8px">
            <?php foreach ( $expertise_options as $val => $label ) : ?>
            <label class="gma-checkbox-label">
                <input type="checkbox" name="expertise[]" value="<?php echo esc_attr( $val ); ?>"
                       class="gma-expertise-cb"
                       <?php checked( in_array( $val, $selected_expertise, true ) ); ?>
                       style="width:18px;height:18px;accent-color:#2563eb;cursor:pointer;flex-shrink:0">
                <span><?php echo esc_html( $label ); ?></span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="gma-field">
        <label for="gma-bio">Short introduction (optional)</label>
        <textarea id="gma-bio" name="bio" rows="4"
                  placeholder="e.g. I moved to Sydney from Mumbai in 2019. Happy to help with housing, transport, bank accounts, and finding your feet."
                  ><?php echo esc_textarea( $profile['bio'] ?? '' ); ?></textarea>
    </div>

    <div class="gma-field gma-checkbox-field" style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:14px 16px">
        <label class="gma-checkbox-label">
            <input type="checkbox" name="ack_volunteer" value="1" required
                   style="width:20px;height:20px;accent-color:#16a34a;cursor:pointer;flex-shrink:0">
            <span>I acknowledge that I am <strong>volunteering freely</strong> to provide help and support to newcomers, that I can pause or withdraw at any time, and that I will <strong>not share information about newbies</strong> with anyone without their consent.</span>
        </label>
    </div>

    <div class="gma-field">
        <button type="submit" class="gma-btn gma-btn-primary">Become a Buddy</button>
    </div>
</form>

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
    var all = document.getElementById('gma-expertise-all');
    var cbs = document.querySelectorAll('.gma-expertise-cb');
    if (all) {
        all.addEventListener('change', function() {
            cbs.forEach(function(cb) { cb.checked = all.checked; });
        });
        cbs.forEach(function(cb) {
            cb.addEventListener('change', function() {
                all.checked = Array.from(cbs).every(function(c) { return c.checked; });
            });
        });
    }
    var uni = document.getElementById('gma-university');
    if (uni) gmaCourseToggle(uni.value);
});
</script>
