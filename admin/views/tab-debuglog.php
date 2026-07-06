<?php
defined( 'ABSPATH' ) || exit;

$enabled    = GMA_Logger::is_enabled();
$log_text   = GMA_Logger::get_contents( 'all' );
$line_count = GMA_Logger::get_line_count();
$log_size   = GMA_Logger::get_size();
$notice     = sanitize_key( $_GET['log_notice'] ?? '' );
?>

<div style="max-width:900px">

<?php if ( $notice === 'cleared' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Log cleared. Ready to reproduce your issue.</p></div>
<?php elseif ( $notice === 'enabled' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Debug logging enabled.</p></div>
<?php elseif ( $notice === 'disabled' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Debug logging disabled.</p></div>
<?php elseif ( $notice === 'db_fixed' ) : ?>
    <div class="notice notice-success is-dismissible"><p>&#10003; Database upgrade ran. Check the log below for results — look for <code>[upgrade]</code> entries.</p></div>
<?php endif; ?>

<!-- ── Fix Database — only shown when columns are actually missing ────── -->
<?php
global $wpdb;
$tbl          = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;
$existing     = $wpdb->get_col( "SHOW COLUMNS FROM {$tbl}", 0 ) ?: [];
$need_cols    = [ 'first_name', 'last_name', 'email', 'mobile', 'arrival_date',
                  'is_married', 'has_children', 'university', 'course' ];
$missing_cols = array_diff( $need_cols, $existing );
?>
<?php if ( ! empty( $missing_cols ) ) : ?>
<div style="background:#fef9c3;border:1px solid #fde047;border-radius:6px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:16px;flex-wrap:wrap">
    <div>
        <strong>&#9888; Missing database columns detected:</strong>
        <code style="margin-left:6px"><?php echo esc_html( implode( ', ', $missing_cols ) ); ?></code><br>
        <span style="font-size:13px;color:#713f12;margin-top:4px;display:block">
            This will cause errors when newbies submit requests. Click Fix Database to add them now.
        </span>
    </div>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="flex-shrink:0">
        <?php wp_nonce_field( 'gma_fix_db' ); ?>
        <input type="hidden" name="action" value="gma_fix_db">
        <button type="submit" class="button button-primary">&#128295; Fix Database Now</button>
    </form>
</div>
<?php endif; ?>

<!-- ── Enable / Disable ──────────────────────────────────────────────── -->
<table class="form-table" role="presentation" style="margin-bottom:0">
    <tr>
        <th scope="row">Debug Logging</th>
        <td>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                <?php wp_nonce_field( 'gma_toggle_debug' ); ?>
                <input type="hidden" name="action"      value="gma_toggle_debug">
                <input type="hidden" name="debug_value" value="<?php echo $enabled ? '0' : '1'; ?>">
                <button type="submit" class="button <?php echo $enabled ? 'button-primary' : ''; ?>">
                    <?php echo $enabled ? '&#9646;&#9646; Disable logging' : '&#9654; Enable logging'; ?>
                </button>
            </form>
            <span style="margin-left:12px;color:<?php echo $enabled ? '#166534' : '#6b7280'; ?>;font-weight:600">
                <?php echo $enabled ? '● Logging is ON' : '○ Logging is OFF'; ?>
            </span>
        </td>
    </tr>
</table>

<!-- ── How to use this ───────────────────────────────────────────────── -->
<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:6px;padding:14px 18px;margin:20px 0">
    <strong>How to capture a bug in 3 steps:</strong>
    <ol style="margin:8px 0 0 18px">
        <li>Enable logging above (if not already on), then click <strong>Clear Log</strong> below.</li>
        <li>In another tab, log in as the affected user and reproduce the problem.</li>
        <li>Come back here, choose a filter if needed, click <strong>Select All</strong>, and copy-paste into your support ticket or email.</li>
    </ol>
    <p style="margin:8px 0 0;color:#1e40af;font-size:13px">
        &#9432; Everything shown is from <em>after</em> the last clear — so all of it is relevant to your issue. No guessing about which lines matter.
    </p>
</div>

<!-- ── Controls ─────────────────────────────────────────────────────── -->
<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
          onsubmit="return confirm('This will permanently delete all current log entries. Continue?');">
        <?php wp_nonce_field( 'gma_clear_log' ); ?>
        <input type="hidden" name="action" value="gma_clear_log">
        <button type="submit" class="button">&#128465; Clear Log</button>
    </form>

    <div style="display:flex;align-items:center;gap:8px">
        <label for="gma-log-filter" style="font-weight:600;font-size:13px">Show:</label>
        <select id="gma-log-filter" onchange="gmaFilterLog(this.value)" class="gma-log-select">
            <option value="all">All entries</option>
            <option value="warn">Warnings &amp; Errors only</option>
            <option value="error">Errors only</option>
        </select>
    </div>

    <button type="button" class="button" onclick="gmaSelectAll()">&#9635; Select All</button>

    <span style="margin-left:auto;font-size:13px;color:#6b7280">
        <?php if ( $line_count > 0 ) : ?>
            <?php echo esc_html( number_format( $line_count ) ); ?> lines
            &nbsp;·&nbsp;
            <?php echo esc_html( $log_size ); ?>
            &nbsp;·&nbsp; last updated <?php echo esc_html( file_exists( GMA_Logger::log_path() ) ? human_time_diff( filemtime( GMA_Logger::log_path() ), time() ) . ' ago' : 'never' ); ?>
        <?php else : ?>
            Log is empty
        <?php endif; ?>
    </span>
</div>

<!-- ── Log textarea ─────────────────────────────────────────────────── -->
<?php if ( ! $enabled && $line_count === 0 ) : ?>
    <p style="color:#6b7280"><em>Enable logging above, then reproduce your issue. Entries will appear here.</em></p>
<?php else : ?>
<textarea id="gma-log-output" readonly
    style="width:100%;height:480px;font-family:monospace;font-size:12px;line-height:1.5;
           background:#0f172a;color:#e2e8f0;padding:14px;border:none;border-radius:6px;
           resize:vertical;box-sizing:border-box;white-space:pre"
    spellcheck="false"><?php echo esc_textarea( $log_text ?: '(no entries yet)' ); ?></textarea>

<p style="font-size:12px;color:#9ca3af;margin:6px 0 0">
    Tip: The textarea is fully selectable. Use <kbd>Ctrl+A</kbd> / <kbd>Cmd+A</kbd> inside it to select all, or click the Select All button above.
</p>
<?php endif; ?>

</div><!-- /max-width wrapper -->

<script>
// All log lines, split for client-side filtering (avoids a page reload).
var gmaAllLines = <?php echo wp_json_encode( $log_text ? explode( "\n", rtrim( $log_text ) ) : [] ); ?>;

function gmaFilterLog( filter ) {
    var ta = document.getElementById('gma-log-output');
    if ( ! ta ) return;
    if ( filter === 'all' ) {
        ta.value = gmaAllLines.join("\n");
        return;
    }
    var filtered = gmaAllLines.filter(function(line) {
        if ( filter === 'error' ) return line.indexOf('] ERROR ') !== -1;
        if ( filter === 'warn'  ) return line.indexOf('] ERROR ') !== -1 || line.indexOf('] WARN  ') !== -1;
        return true;
    });
    ta.value = filtered.length ? filtered.join("\n") : '(no entries match this filter)';
}

function gmaSelectAll() {
    var ta = document.getElementById('gma-log-output');
    if ( ! ta ) return;
    ta.focus();
    ta.select();
    // Modern clipboard API fallback.
    try { document.execCommand('copy'); } catch(e) {}
}

// Scroll to bottom on load so the most recent entries are visible.
document.addEventListener('DOMContentLoaded', function() {
    var ta = document.getElementById('gma-log-output');
    if ( ta ) ta.scrollTop = ta.scrollHeight;
});
</script>
