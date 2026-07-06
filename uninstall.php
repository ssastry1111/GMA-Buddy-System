<?php
/**
 * Uninstall handler.
 *
 * Only drops custom tables and plugin options when the admin has explicitly
 * set "Keep all data on deletion" to OFF in GMA Buddies → Settings.
 * Default is ON — data is kept unless you consciously switch it off.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$keep_data = get_option( 'gma_buddy_keep_data', '1' );

if ( $keep_data === '1' ) {
    // Safe mode: leave everything untouched.
    // Tables, usermeta, options, and pages all remain in the database.
    return;
}

// Deletion mode: remove custom tables and plugin-created pages/options.
// wp_usermeta rows (gma_is_buddy, gma_buddy_city, etc.) are still left
// intact — they live in a core WP table and may be useful for a reinstall.
require_once plugin_dir_path( __FILE__ ) . 'includes/class-db.php';
GMA_Buddy_DB::drop_tables();
