<?php
defined( 'ABSPATH' ) || exit;
$settings = GMA_Buddy_Notifications::get_settings();
?>

<?php if ( isset( $_GET['saved'] ) ) : ?>
<div class="notice notice-success is-dismissible"><p>&#10003; Settings saved.</p></div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gma-settings-form">
    <?php wp_nonce_field( 'gma_save_settings' ); ?>
    <input type="hidden" name="action" value="gma_save_settings">

    <table class="form-table" role="presentation">

        <tr>
            <th scope="row"><label for="cc_emails">Notified Admin Email IDs</label></th>
            <td>
                <input type="text" id="cc_emails" name="cc_emails"
                       value="<?php echo esc_attr( $settings['cc_emails'] ); ?>"
                       class="regular-text">
                <p class="description">
                    Comma-separated list of admin email addresses &mdash; no spaces needed around the comma.
                    Each address will receive a dedicated notification email for every transaction
                    in the buddy system (requests, matches, withdrawals, etc.),
                    separate from the emails sent to newbies and buddies.
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row"><label for="from_name">From Name</label></th>
            <td>
                <input type="text" id="from_name" name="from_name"
                       value="<?php echo esc_attr( $settings['from_name'] ); ?>"
                       class="regular-text">
                <p class="description">The "From" name shown in outgoing emails.</p>
            </td>
        </tr>

        <tr>
            <th scope="row"><label for="from_email">From / Reply-To Email</label></th>
            <td>
                <input type="email" id="from_email" name="from_email"
                       value="<?php echo esc_attr( $settings['from_email'] ); ?>"
                       class="regular-text">
                <p class="description">
                    All outgoing emails are sent <strong>from</strong> this address and the
                    <strong>Reply-To</strong> header is set to the same address, so replies
                    from buddies and newbies land here.<br>
                    Default: <code>support@globalmentoringacademy.com</code><br>
                    Make sure this address is authorised by your mail server (SPF / DKIM records).
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row"><label for="token_expiry_days">Accept/Reject Link Expiry (days)</label></th>
            <td>
                <input type="number" id="token_expiry_days" name="token_expiry_days"
                       value="<?php echo esc_attr( $settings['token_expiry_days'] ); ?>"
                       min="1" max="30" class="small-text">
                <p class="description">
                    How many days a buddy has to accept or decline a request before the link expires.
                    Default: 7 days.
                </p>
            </td>
        </tr>

        <tr>
            <th scope="row">Data on Plugin Deletion</th>
            <td>
                <?php $keep = get_option( 'gma_buddy_keep_data', '1' ); ?>
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer">
                    <input type="hidden"   name="keep_data" value="0">
                    <input type="checkbox" name="keep_data" value="1"
                           <?php checked( '1', $keep ); ?>
                           style="width:18px;height:18px;accent-color:#2563eb;cursor:pointer">
                    <span>Keep all data if this plugin is deleted</span>
                </label>
                <p class="description" style="margin-top:8px">
                    <?php if ( $keep === '1' ) : ?>
                        <span style="color:#166534;font-weight:600">&#10003; Data is protected.</span>
                        If you delete this plugin, all database tables, request records, match history,
                        and email logs will be left untouched. You can reinstall and pick up exactly where you left off.
                    <?php else : ?>
                        <span style="color:#dc2626;font-weight:600">&#9888; Deletion will wipe data.</span>
                        If you delete this plugin, the custom database tables
                        (<code>wp_gma_buddy_requests</code>, <code>wp_gma_buddy_matches</code>,
                        <code>wp_gma_email_log</code>) and all plugin pages will be permanently deleted.
                        Buddy profile data in <code>wp_usermeta</code> will still be kept.
                    <?php endif; ?>
                </p>
            </td>
        </tr>

    </table>

    <h2>Front-end page URLs</h2>
    <p>
        The plugin created the following pages automatically on activation.
        You can move or rename them in the WordPress Pages editor &mdash; the shortcodes inside them power the functionality.
    </p>
    <?php
    $plugin_pages = [
        'gma_page_become'         => 'Become a Buddy',
        'gma_page_stop'           => 'Stop Buddying',
        'gma_page_request'        => 'Request a Buddy',
        'gma_page_response'       => 'Buddy Request Response (email links point here)',
    ];
    ?>
    <table class="form-table" role="presentation">
        <?php foreach ( $plugin_pages as $key => $label ) :
            $pid = get_option( $key );
            $url = $pid ? get_permalink( (int) $pid ) : '';
            $edit_url = $pid ? get_edit_post_link( (int) $pid ) : '';
        ?>
        <tr>
            <th scope="row"><?php echo esc_html( $label ); ?></th>
            <td>
                <?php if ( $url ) : ?>
                    <a href="<?php echo esc_url( $url ); ?>" target="_blank"><?php echo esc_url( $url ); ?></a>
                    &nbsp;
                    <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit Page</a>
                <?php else : ?>
                    <em style="color:#c62828">Not found &mdash; you may need to deactivate &amp; reactivate the plugin.</em>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>

    <?php submit_button( 'Save Settings' ); ?>

</form><!-- end gma-settings-form -->

<hr style="margin:32px 0 24px">

<h2>Test Emails</h2>
<p class="description" style="margin-bottom:12px">
    Sends two simulated real emails &mdash; one to the <strong>newbie address</strong> (simulating a "you have a buddy" notification)
    and one to the <strong>buddy address</strong> (simulating a "buddy request" notification).
    Both can be the same address. Results appear in the Debug Log tab.
</p>
<?php
$admin_email = get_option( 'admin_email' );
$test_newbie = get_option( 'gma_buddy_test_newbie_email', $admin_email );
$test_buddy  = get_option( 'gma_buddy_test_buddy_email',  $admin_email );
$test_result = sanitize_key( $_GET['test_email'] ?? '' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'gma_test_email' ); ?>
    <input type="hidden" name="action" value="gma_test_email">
    <table style="border-collapse:collapse">
        <tr>
            <td style="padding:4px 10px 4px 0;white-space:nowrap"><label>Test newbie address</label></td>
            <td><input type="email" name="test_newbie_email" value="<?php echo esc_attr( $test_newbie ); ?>" class="regular-text"></td>
        </tr>
        <tr>
            <td style="padding:4px 10px 4px 0;white-space:nowrap"><label>Test buddy address</label></td>
            <td><input type="email" name="test_buddy_email" value="<?php echo esc_attr( $test_buddy ); ?>" class="regular-text"></td>
        </tr>
    </table>
    <button type="submit" class="button" style="margin-top:8px">Send Test Emails</button>
    <?php if ( $test_result === 'ok' ) : ?>
        <div class="notice notice-success inline" style="margin-top:8px"><p>&#10003; Both test emails sent &mdash; check the inboxes.</p></div>
    <?php elseif ( $test_result === 'newbie_fail' ) : ?>
        <div class="notice notice-error inline" style="margin-top:8px"><p>&#10007; Newbie test email failed. Buddy email OK. Check SMTP configuration.</p></div>
    <?php elseif ( $test_result === 'buddy_fail' ) : ?>
        <div class="notice notice-error inline" style="margin-top:8px"><p>&#10007; Buddy test email failed. Newbie email OK. Check SMTP configuration.</p></div>
    <?php elseif ( $test_result === 'fail' ) : ?>
        <div class="notice notice-error inline" style="margin-top:8px"><p>&#10007; Both test emails failed. Check your mail/SMTP configuration and the Debug Log.</p></div>
    <?php endif; ?>
</form>

<hr style="margin:32px 0 24px">

<h2>Archive Old Requests</h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
      onsubmit="return confirm('Archive pending/rejected requests older than 180 days? This cannot be undone.');">
    <?php wp_nonce_field( 'gma_archive_old' ); ?>
    <input type="hidden" name="action" value="gma_archive_old">
    <button type="submit" class="button">Archive requests older than 180 days</button>
    <p class="description">Sets old pending or rejected requests to <code>cancelled</code> to keep the dashboard clean. History is preserved.</p>
    <?php if ( sanitize_key( $_GET['archived'] ?? '' ) !== '' ) : ?>
        <div class="notice notice-success inline" style="margin-top:8px"><p>&#10003; <?php echo esc_html( (int) $_GET['archived'] ); ?> request(s) archived.</p></div>
    <?php endif; ?>
</form>

<hr style="margin:32px 0 24px">

<h2 style="margin-bottom:6px">Debug Package</h2>
<p style="color:#6b7280;margin-top:0;margin-bottom:16px;max-width:640px">
    Downloads a ZIP file containing the current state of the buddy system &mdash; all request, match, email log,
    transaction, and buddy profile data, plus the debug log and a system summary.
    Upload this ZIP to your support contact when reporting an issue.
</p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <?php wp_nonce_field( 'gma_debug_export' ); ?>
    <input type="hidden" name="action" value="gma_debug_export">
    <button type="submit" class="button button-secondary" style="font-size:13px">
        &#11015; Download Debug Package
    </button>
    <span style="margin-left:10px;color:#6b7280;font-size:12px">
        Includes: requests, matches, email log, transactions, buddy profiles, options, debug log, system summary
    </span>
</form>
