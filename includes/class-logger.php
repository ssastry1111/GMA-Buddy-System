<?php
defined( 'ABSPATH' ) || exit;

/**
 * GMA Buddy System — Debug Logger
 *
 * Writes to: wp-content/uploads/gma-buddy/debug.log
 * The file is outside the plugin directory so it survives plugin updates.
 * An .htaccess in the same folder blocks direct web access.
 *
 * Workflow for debugging:
 *  1. Go to GMA Buddies → Debug Log → enable logging + click Clear Log.
 *  2. Reproduce the problem (e.g. submit a form as the customer).
 *  3. Come back to GMA Buddies → Debug Log.
 *  4. Click Select All → copy → paste into support ticket or email.
 *  Everything shown is from after the clear, so all of it is relevant.
 */
class GMA_Logger {

    // ── Path helpers ──────────────────────────────────────────────────────────

    public static function log_path(): string {
        $upload_dir = wp_upload_dir();
        return trailingslashit( $upload_dir['basedir'] ) . 'gma-buddy/debug.log';
    }

    private static function log_dir(): string {
        return dirname( self::log_path() );
    }

    // ── State ─────────────────────────────────────────────────────────────────

    public static function is_enabled(): bool {
        return get_option( 'gma_buddy_debug', '0' ) === '1';
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * @param string $level    INFO | WARN | ERROR
     * @param string $context  Short tag, e.g. 'db_insert', 'nonce', 'upgrade'
     * @param string $message  Human-readable detail
     * @param array  $data     Optional key→value pairs shown as JSON
     */
    public static function log(
        string $level,
        string $context,
        string $message,
        array  $data = []
    ): void {
        if ( ! self::is_enabled() ) return;

        self::ensure_dir();

        $ts      = current_time( 'Y-m-d H:i:s' );
        $user_id = is_user_logged_in() ? get_current_user_id() : 0;
        $suffix  = $data ? ' ' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) : '';
        $entry   = sprintf(
            "[%s] %-5s [user:%d] [%s] %s%s\n",
            $ts, strtoupper( $level ), $user_id, $context, $message, $suffix
        );

        // Rotate if over 500 KB to prevent unbounded growth.
        $path = self::log_path();
        if ( file_exists( $path ) && filesize( $path ) > 512000 ) {
            rename( $path, $path . '.bak' );
        }

        file_put_contents( $path, $entry, FILE_APPEND | LOCK_EX );
    }

    // Convenience wrappers.
    public static function info(  string $ctx, string $msg, array $d = [] ): void { self::log( 'INFO',  $ctx, $msg, $d ); }
    public static function warn(  string $ctx, string $msg, array $d = [] ): void { self::log( 'WARN',  $ctx, $msg, $d ); }
    public static function error( string $ctx, string $msg, array $d = [] ): void { self::log( 'ERROR', $ctx, $msg, $d ); }

    // ── Read ──────────────────────────────────────────────────────────────────

    /**
     * Return the entire log as a string, optionally filtered by level.
     * 'all' | 'warn' (WARN+ERROR) | 'error'
     */
    public static function get_contents( string $filter = 'all' ): string {
        $path = self::log_path();
        if ( ! file_exists( $path ) ) {
            return '';
        }

        $raw = file_get_contents( $path );
        if ( $filter === 'all' ) {
            return $raw;
        }

        $levels = $filter === 'error' ? [ 'ERROR' ] : [ 'WARN', 'ERROR' ];
        $lines  = explode( "\n", $raw );
        $keep   = array_filter( $lines, function ( $line ) use ( $levels ) {
            foreach ( $levels as $lvl ) {
                if ( strpos( $line, '] ' . $lvl . ' ' ) !== false ) return true;
            }
            return false;
        } );

        return implode( "\n", $keep );
    }

    public static function get_size(): string {
        $path = self::log_path();
        if ( ! file_exists( $path ) ) return '0 B';
        $bytes = filesize( $path );
        if ( $bytes < 1024 )        return $bytes . ' B';
        if ( $bytes < 1024 * 1024 ) return round( $bytes / 1024, 1 ) . ' KB';
        return round( $bytes / ( 1024 * 1024 ), 2 ) . ' MB';
    }

    public static function get_line_count(): int {
        $path = self::log_path();
        if ( ! file_exists( $path ) ) return 0;
        return substr_count( file_get_contents( $path ), "\n" );
    }

    // ── Clear ─────────────────────────────────────────────────────────────────

    public static function clear(): void {
        $path = self::log_path();
        if ( file_exists( $path ) ) {
            file_put_contents( $path, '' );
        }
        self::info( 'log', 'Log cleared by ' . ( is_user_logged_in() ? wp_get_current_user()->user_login : 'system' ) );
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private static function ensure_dir(): void {
        $dir = self::log_dir();
        if ( is_dir( $dir ) ) return;
        wp_mkdir_p( $dir );
        // Block direct browser access.
        file_put_contents( $dir . '/.htaccess', "Deny from all\nOptions -Indexes\n" );
        file_put_contents( $dir . '/index.php', "<?php // Silence is golden\n" );
    }
}
