<?php defined( 'ABSPATH' ) || exit;
// Variables available: $token (from GET), $action = 'reject'
$token   = sanitize_text_field( $_GET['token'] ?? '' );
$request = GMA_Buddy_Request::get_request_by_token( $token );

if ( ! $request ) : ?>
    <div class="gma-buddy-form-wrap">
        <?php echo GMA_Buddy_Shortcodes::alert(
            'This link is invalid or has expired. If you were trying to respond to a buddy request, please contact the GMA team.',
            'error'
        ); ?>
    </div>
<?php return; endif;

$newbie = get_user_by( 'ID', $request->newbie_id );
?>
<div class="gma-buddy-form-wrap">

    <h3>Decline Buddy Request</h3>

    <p>
        You are about to decline the buddy request from
        <strong><?php echo esc_html( $newbie ? $newbie->display_name : 'a GMA member' ); ?></strong>
        for <strong><?php echo esc_html( $request->dest_city . ', ' . $request->dest_country ); ?></strong>.
    </p>

    <p>A brief reason helps the GMA team improve the matching process, and will be shared with the requester so they can find another buddy.</p>

    <form method="post" class="gma-form">
        <?php wp_nonce_field( 'gma_buddy_reject', 'gma_reject_nonce' ); ?>
        <input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">

        <div class="gma-field">
            <label for="gma-reject-reason">Reason for declining (optional)</label>
            <textarea id="gma-reject-reason" name="reason" rows="4"
                      placeholder="e.g. I am travelling for the next few months and cannot commit to being a buddy right now."></textarea>
        </div>

        <div class="gma-field gma-field-actions">
            <button type="submit" class="gma-btn gma-btn-danger">Confirm — decline this request</button>
        </div>
    </form>
</div>
