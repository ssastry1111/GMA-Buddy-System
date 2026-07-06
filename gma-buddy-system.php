<?php
/**
 * Plugin Name: GMA Buddy System
 * Plugin URI:  https://globalmentoringacademy.com
 * Description: Connects new arrivals (newbies) with experienced community members (buddies) in their destination city.
 * Version:     2.4.25
 * Author:      Global Mentoring Academy
 * Text Domain: gma-buddy
 * License:     GPL-2.0+
 */

defined( 'ABSPATH' ) || exit;

define( 'GMA_BUDDY_VERSION',  '2.4.25' );
define( 'GMA_BUDDY_DIR',      plugin_dir_path( __FILE__ ) );
define( 'GMA_BUDDY_URL',      plugin_dir_url( __FILE__ ) );
define( 'GMA_BUDDY_BASENAME', plugin_basename( __FILE__ ) );

// ── Load classes ──────────────────────────────────────────────────────────────
foreach ( [
    'includes/class-db.php',
    'includes/class-email-log.php',
    'includes/class-logger.php',
    'includes/class-buddy.php',
    'includes/class-request.php',
    'includes/class-notifications.php',
    'public/class-shortcodes.php',
] as $file ) {
    require_once GMA_BUDDY_DIR . $file;
}

if ( is_admin() ) {
    require_once GMA_BUDDY_DIR . 'admin/class-admin-menu.php';
    new GMA_Buddy_Admin();
}

// ── Lifecycle hooks ───────────────────────────────────────────────────────────
register_activation_hook(   __FILE__, [ 'GMA_Buddy_DB', 'create_tables' ] );
register_activation_hook(   __FILE__, [ 'GMA_Buddy_DB', 'maybe_upgrade'  ] );
register_activation_hook(   __FILE__, [ 'GMA_Buddy_DB', 'create_pages'   ] );
register_deactivation_hook( __FILE__, [ 'GMA_Buddy_DB', 'on_deactivation' ] );

// ── WP Cron ───────────────────────────────────────────────────────────────────
add_action( 'gma_buddy_hourly', [ 'GMA_Buddy_Request', 'process_expired_tokens' ] );
register_activation_hook(   __FILE__, 'gma_buddy_schedule_cron' );
register_deactivation_hook( __FILE__, 'gma_buddy_clear_cron' );
function gma_buddy_schedule_cron(): void {
    if ( ! wp_next_scheduled( 'gma_buddy_hourly' ) ) {
        wp_schedule_event( time(), 'hourly', 'gma_buddy_hourly' );
    }
}
function gma_buddy_clear_cron(): void {
    wp_clear_scheduled_hook( 'gma_buddy_hourly' );
}

// Run DB upgrades on every request until version matches (handles live upgrades).
// DB/option renames are safe at plugins_loaded; page content updates need init.
add_action( 'plugins_loaded', [ 'GMA_Buddy_DB', 'maybe_upgrade'       ] );
add_action( 'init',           [ 'GMA_Buddy_DB', 'maybe_migrate_pages'  ], 1 );

// 301 redirects from legacy page slugs to current page URLs.
// Handles bookmarks, old emails, and search engine links that still
// point to the old slugs after the pages were renamed.
add_action( 'template_redirect', function () {
    $legacy_slugs = [
        'register-as-a-buddy' => get_option( 'gma_page_become' ),
        'release-a-buddy'     => get_option( 'gma_page_stop' ),
    ];
    $request_path = trim( parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
    foreach ( $legacy_slugs as $old_slug => $page_id ) {
        if ( $request_path === $old_slug && $page_id ) {
            wp_redirect( get_permalink( (int) $page_id ), 301 );
            exit;
        }
    }
} );

// ── Boot shortcodes ───────────────────────────────────────────────────────────
add_action( 'init', [ 'GMA_Buddy_Shortcodes', 'register' ] );

// ── Front-end assets ──────────────────────────────────────────────────────────
add_action( 'wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'gma-buddy',
        GMA_BUDDY_URL . 'assets/css/gma-buddy.css',
        [],
        GMA_BUDDY_VERSION
    );
} );
