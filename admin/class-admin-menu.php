<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy_Admin {

    public function __construct() {
        add_action( 'admin_menu',                          [ $this, 'register_menu'        ] );
        add_action( 'admin_enqueue_scripts',               [ $this, 'enqueue_assets'       ] );
        add_action( 'admin_post_gma_save_settings',        [ $this, 'save_settings'        ] );
        add_action( 'admin_post_gma_assign_buddy',         [ $this, 'admin_assign_buddy'   ] );
        add_action( 'admin_post_gma_release_match_admin',  [ $this, 'admin_release_match'  ] );
        add_action( 'admin_post_gma_export_csv',           [ $this, 'export_csv'           ] );
        add_action( 'admin_post_gma_toggle_debug',         [ $this, 'toggle_debug'         ] );
        add_action( 'admin_post_gma_fix_db',               [ $this, 'fix_db'               ] );
        add_action( 'admin_post_gma_remove_buddy',         [ $this, 'remove_buddy'         ] );
        add_action( 'admin_post_gma_remove_newbie',        [ $this, 'remove_newbie'        ] );
        add_action( 'admin_post_gma_unassign_match',       [ $this, 'unassign_match'       ] );
        add_action( 'admin_post_gma_clear_log',            [ $this, 'clear_log'            ] );
        add_action( 'admin_post_gma_test_email',           [ $this, 'test_email'           ] );
        add_action( 'admin_post_gma_archive_old',          [ $this, 'archive_old'          ] );
        add_action( 'admin_post_gma_create_pages',         [ $this, 'create_missing_pages' ] );
        add_action( 'admin_post_gma_debug_export',         [ $this, 'debug_export'         ] );
        add_action( 'admin_post_gma_save_without_buddy',   [ $this, 'save_without_buddy'   ] );
        add_action( 'admin_post_nopriv_gma_save_without_buddy', [ $this, 'save_without_buddy' ] );
        add_action( 'admin_post_gma_admin_withdraw',        [ $this, 'admin_withdraw'       ] );
        add_action( 'admin_post_gma_admin_break_match',     [ $this, 'admin_break_match'    ] );
        add_action( 'admin_post_gma_admin_place_request',   [ $this, 'admin_place_request'  ] );
        add_action( 'admin_post_gma_admin_pause_buddy',     [ $this, 'admin_pause_buddy'    ] );
        add_action( 'admin_post_gma_admin_resume_buddy',    [ $this, 'admin_resume_buddy'   ] );
        add_action( 'admin_post_gma_accept_from_status',   [ $this, 'accept_from_status'   ] );
        add_action( 'admin_post_gma_decline_from_status',  [ $this, 'decline_from_status'  ] );
    }

    public function register_menu(): void {
        add_menu_page(
            'GMA Buddy System',
            'GMA Buddies',
            'manage_options',
            'gma-buddies',
            [ $this, 'render_page' ],
            'dashicons-groups',
            30
        );
    }

    public function enqueue_assets( string $hook ): void {
        if ( false === strpos( $hook, 'gma-buddies' ) ) return;
        wp_enqueue_style(
            'gma-buddy-admin',
            GMA_BUDDY_URL . 'assets/css/gma-buddy-admin.css',
            [],
            GMA_BUDDY_VERSION
        );
    }

    public function render_page(): void {
        $tab  = sanitize_key( $_GET['tab'] ?? 'overview' );
        $tabs = [
            'overview'     => 'Overview',
            'newbies'      => 'Newbies',
            'buddies'      => 'Buddies',
            'matches'      => 'Matches',
            'transactions' => 'Transaction Log',
            'emaillog'     => 'Email Log',
            'debuglog'     => 'Debug Log',
            'settings'     => 'Settings',
        ];
        include GMA_BUDDY_DIR . 'admin/views/page-wrapper.php';
    }

    // ── Form handlers ─────────────────────────────────────────────────────────

    public function save_settings(): void {
        check_admin_referer( 'gma_save_settings' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $existing = GMA_Buddy_Notifications::get_settings();
        $updated  = array_merge( $existing, [
            'cc_emails'         => sanitize_text_field( wp_unslash( $_POST['cc_emails']         ?? '' ) ),
            'token_expiry_days' => max( 1, (int) ( $_POST['token_expiry_days'] ?? 7 ) ),
            'from_name'         => sanitize_text_field( wp_unslash( $_POST['from_name']         ?? '' ) ),
            'from_email'        => sanitize_email( $_POST['from_email'] ?? '' ),
        ] );

        // Keep-data switch is stored separately so uninstall.php can read it
        // without loading the full settings array.
        update_option( 'gma_buddy_keep_data', isset( $_POST['keep_data'] ) && $_POST['keep_data'] === '1' ? '1' : '0' );

        update_option( 'gma_buddy_settings', $updated );

        wp_safe_redirect( add_query_arg( [
            'page'  => 'gma-buddies',
            'tab'   => 'settings',
            'saved' => '1',
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function admin_assign_buddy(): void {
        check_admin_referer( 'gma_assign_buddy' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $request_id = (int) ( $_POST['request_id'] ?? 0 );
        $buddy_id   = (int) ( $_POST['buddy_id']   ?? 0 );

        $notice = 'error';
        if ( $request_id && $buddy_id ) {
            $result = GMA_Buddy_Request::propose_buddy( $request_id, $buddy_id, 'admin' );
            $notice = is_wp_error( $result ) ? 'error' : 'assigned';
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'newbies', 'notice' => $notice ] );
    }

    public function admin_release_match(): void {
        check_admin_referer( 'gma_release_match_admin' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $match_id = (int) ( $_POST['match_id'] ?? 0 );
        $reason   = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? 'Released by administrator.' ) );
        $notice   = 'error';

        if ( $match_id ) {
            $result = GMA_Buddy_Request::release( $match_id, get_current_user_id(), $reason );
            $notice = is_wp_error( $result ) ? 'error' : 'released';
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'matches', 'notice' => $notice ] );
    }

    public function export_csv(): void {
        check_admin_referer( 'gma_export_csv' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $type = sanitize_key( $_POST['export_type'] ?? 'newbies' );
        $date = gmdate( 'Y-m-d' );

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="gma-buddy-' . $type . '-' . $date . '.csv"' );
        header( 'Pragma: no-cache' );

        $out = fopen( 'php://output', 'w' );

        switch ( $type ) {
            case 'newbies':
                fputcsv( $out, [ 'ID', 'Name', 'Email', 'Destination City', 'Destination Country', 'Status', 'Created At' ] );
                foreach ( GMA_Buddy_Request::get_all_requests() as $r ) {
                    $u = get_user_by( 'ID', $r->newbie_id );
                    fputcsv( $out, [
                        $r->id,
                        $r->first_name ?? '',
                        $r->last_name  ?? '',
                        $r->email      ?? ( $u ? $u->user_email : '' ),
                        $r->mobile     ?? '',
                        $r->dest_city,
                        $r->dest_country,
                        $r->arrival_date ?? '',
                        isset( $r->is_married )   ? ( $r->is_married   ? 'Yes' : 'No' ) : '',
                        isset( $r->has_children )  ? ( $r->has_children ? 'Yes' : 'No' ) : '',
                        $r->university ?? '',
                        $r->course     ?? '',
                        $r->status,
                        $r->created_at,
                    ] );
                }
                break;

            case 'buddies':
                fputcsv( $out, [ 'User ID', 'First Name', 'Last Name', 'Email', 'Mobile', 'City', 'University', 'Course', 'Expertise', 'Registered At', 'Currently Matched' ] );
                foreach ( GMA_Buddy::get_all_buddies() as $b ) {
                    fputcsv( $out, [
                        $b['id'],
                        $b['first_name'],
                        $b['last_name'],
                        $b['email'],
                        $b['mobile'],
                        $b['city'],
                        $b['university'] ?? '',
                        $b['course']     ?? '',
                        $b['expertise'],
                        $b['started_at'],
                        $b['is_matched'] ? 'Yes' : 'No',
                    ] );
                }
                break;

            case 'matches':
                fputcsv( $out, [ 'Match ID', 'Newbie', 'Newbie Email', 'Buddy', 'Buddy Email', 'Matched At', 'Released At', 'Release Reason' ] );
                foreach ( GMA_Buddy_Request::get_all_matches() as $m ) {
                    $n = get_user_by( 'ID', $m->newbie_id );
                    $b = get_user_by( 'ID', $m->buddy_id  );
                    fputcsv( $out, [
                        $m->id,
                        $n ? $n->display_name : 'Unknown',
                        $n ? $n->user_email   : '',
                        $b ? $b->display_name : 'Unknown',
                        $b ? $b->user_email   : '',
                        $m->matched_at,
                        $m->released_at    ?? '—',
                        $m->release_reason ?? '',
                    ] );
                }
                break;

            case 'transactions':
                fputcsv( $out, [ 'Date/Time', 'Event', 'Newbie', 'Buddy', 'City', 'Request #', 'Match #' ] );
                $reqs  = GMA_Buddy_Request::get_all_requests();
                $mats  = GMA_Buddy_Request::get_all_matches();
                $rows  = [];
                foreach ( $reqs as $r ) {
                    $nwp  = get_user_by( 'ID', $r->newbie_id );
                    $nfull = trim( ( $r->first_name ?? '' ) . ' ' . ( $r->last_name ?? '' ) ) ?: ( $nwp ? $nwp->display_name : '' );
                    $rows[] = [ $r->created_at, 'Request submitted', $nfull, '', $r->dest_city, $r->id, '' ];
                }
                foreach ( $mats as $m ) {
                    $nwp  = get_user_by( 'ID', $m->newbie_id );
                    $bwp  = get_user_by( 'ID', $m->buddy_id );
                    $bp   = GMA_Buddy::get_profile( (int) $m->buddy_id );
                    $req  = GMA_Buddy_Request::get_request( $m->request_id );
                    $nfull = $req ? trim( ( $req->first_name ?? '' ) . ' ' . ( $req->last_name ?? '' ) ) : ( $nwp ? $nwp->display_name : '' );
                    $bfull = trim( ( $bp['first_name'] ?? '' ) . ' ' . ( $bp['last_name'] ?? '' ) ) ?: ( $bwp ? $bwp->display_name : '' );
                    $city  = $req ? $req->dest_city : '';
                    $rows[] = [ $m->matched_at, 'Match created', $nfull, $bfull, $city, $m->request_id, $m->id ];
                    if ( $m->released_at ) {
                        $rows[] = [ $m->released_at, 'Match released', $nfull, $bfull, $city, $m->request_id, $m->id ];
                    }
                }
                usort( $rows, fn( $a, $b ) => strcmp( $b[0], $a[0] ) );
                foreach ( $rows as $row ) { fputcsv( $out, $row ); }
                break;

            case 'emaillog':
                fputcsv( $out, [ 'Sent At', 'Type', 'To Name', 'To Email', 'Subject', 'Request #', 'Match #' ] );
                foreach ( GMA_Email_Log::get_rows( 5000 ) as $el ) {
                    fputcsv( $out, [
                        $el->sent_at,
                        GMA_Email_Log::type_label( $el->type ),
                        $el->to_name,
                        $el->to_email,
                        $el->subject,
                        $el->request_id ?? '',
                        $el->match_id   ?? '',
                    ] );
                }
                break;
        }

        fclose( $out );
        exit;
    }
    /**
     * Release a match from the active pairs table.
     * Sets request back to 'pending' — newbie returns to the unmatched queue.
     * Buddy remains registered and available.
     * Nothing is deleted.
     */
    public function unassign_match(): void {
        check_admin_referer( 'gma_unassign_match' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $match_id = (int) ( $_POST['match_id'] ?? 0 );
        if ( $match_id ) {
            // Send admin-specific break email to both parties before releasing.
            GMA_Buddy_Notifications::send_admin_break_match( $match_id );
            GMA_Buddy_Request::release(
                $match_id,
                get_current_user_id(),
                'Unassigned by admin — newbie returned to queue.',
                true,  // reopen_request: sets request back to 'pending'
                true   // suppress_notification: admin email above handles it
            );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'overview', 'notice' => 'match_unassigned' ] );
    }

    public function admin_withdraw(): void {
        check_admin_referer( 'gma_admin_withdraw' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $request_id = (int) ( $_POST['request_id'] ?? 0 );
        if ( $request_id ) {
            $request = GMA_Buddy_Request::get_request( $request_id );
            if ( $request && $request->status === 'awaiting_response' ) {
                // Email both parties, then reset request to pending.
                GMA_Buddy_Notifications::send_admin_withdraw_assignment( $request_id );
                global $wpdb;
                $wpdb->update(
                    $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE,
                    [ 'status' => 'pending', 'buddy_id' => null, 'token' => null, 'token_expires' => null, 'proposed_by' => null ],
                    [ 'id' => $request_id ],
                    [ '%s', null, null, null, null ],
                    [ '%d' ]
                );
                GMA_Logger::info( 'admin_withdraw', 'Admin withdrew awaiting_response assignment', [ 'request_id' => $request_id ] );
            }
        }

        $return_tab = isset( $_POST['gma_return_tab'] ) ? sanitize_key( $_POST['gma_return_tab'] ) : 'newbies';
        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => $return_tab, 'notice' => 'assignment_withdrawn' ] );
    }

    public function admin_break_match(): void {
        check_admin_referer( 'gma_admin_break_match' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $match_id = (int) ( $_POST['match_id'] ?? 0 );
        if ( $match_id ) {
            GMA_Logger::info( 'admin_break_match', 'Admin broke match', [
                'match_id' => $match_id, 'admin_id' => get_current_user_id(),
            ] );
            GMA_Buddy_Notifications::send_admin_break_match( $match_id );
            GMA_Buddy_Request::release(
                $match_id,
                get_current_user_id(),
                'Match ended by admin.',
                true,
                true
            );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'matches', 'notice' => 'match_broken' ] );
    }

    public function remove_buddy(): void {
        check_admin_referer( 'gma_remove_buddy' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $user_id = (int) ( $_POST['user_id'] ?? 0 );
        if ( $user_id ) {
            GMA_Logger::info( 'admin_remove_buddy', 'Admin removed buddy from system', [
                'target_user_id' => $user_id, 'admin_id' => get_current_user_id(),
            ] );
            GMA_Buddy::remove_from_buddy_system( $user_id );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'overview', 'notice' => 'buddy_removed' ] );
    }

    public function remove_newbie(): void {
        check_admin_referer( 'gma_remove_newbie' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $user_id = (int) ( $_POST['user_id'] ?? 0 );
        if ( $user_id ) {
            GMA_Logger::info( 'admin_remove_newbie', 'Admin removed newbie from system', [
                'target_user_id' => $user_id, 'admin_id' => get_current_user_id(),
            ] );
            GMA_Buddy::remove_newbie_from_buddy_system( $user_id );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'overview', 'notice' => 'newbie_removed' ] );
    }

    public function fix_db(): void {
        check_admin_referer( 'gma_fix_db' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        GMA_Logger::info( 'admin', 'Manual DB fix triggered by ' . wp_get_current_user()->user_login );

        // Clear stored version so maybe_upgrade() runs fully on this request.
        delete_option( 'gma_buddy_db_version' );
        GMA_Buddy_DB::maybe_upgrade();

        wp_safe_redirect( add_query_arg( [
            'page'       => 'gma-buddies',
            'tab'        => 'debuglog',
            'log_notice' => 'db_fixed',
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function toggle_debug(): void {
        check_admin_referer( 'gma_toggle_debug' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $val = sanitize_text_field( $_POST['debug_value'] ?? '0' );
        update_option( 'gma_buddy_debug', $val === '1' ? '1' : '0' );

        if ( $val === '1' ) {
            GMA_Logger::info( 'admin', 'Debug logging enabled by ' . wp_get_current_user()->user_login );
        }

        wp_safe_redirect( add_query_arg( [
            'page'        => 'gma-buddies',
            'tab'         => 'debuglog',
            'log_notice'  => $val === '1' ? 'enabled' : 'disabled',
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function clear_log(): void {
        check_admin_referer( 'gma_clear_log' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        GMA_Logger::clear();

        wp_safe_redirect( add_query_arg( [
            'page'       => 'gma-buddies',
            'tab'        => 'debuglog',
            'log_notice' => 'cleared',
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function admin_place_request(): void {
        check_admin_referer( 'gma_admin_place_request' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $newbie_id = (int) ( $_POST['newbie_id'] ?? 0 );
        $buddy_id  = (int) ( $_POST['buddy_id']  ?? 0 );
        $notice    = 'error';

        if ( $newbie_id && $buddy_id ) {
            $result = GMA_Buddy_Request::admin_place_request( $newbie_id, $buddy_id );
            if ( ! is_wp_error( $result ) ) {
                $notice = 'admin_request_placed';
            }
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'overview', 'notice' => $notice ] );
    }

    public function admin_pause_buddy(): void {
        check_admin_referer( 'gma_admin_pause_buddy' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $user_id = (int) ( $_POST['user_id'] ?? 0 );
        if ( $user_id && GMA_Buddy::is_buddy( $user_id ) ) {
            GMA_Buddy::pause( $user_id );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'buddies', 'notice' => 'buddy_paused_admin' ] );
    }

    public function admin_resume_buddy(): void {
        check_admin_referer( 'gma_admin_resume_buddy' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $user_id = (int) ( $_POST['user_id'] ?? 0 );
        if ( $user_id ) {
            GMA_Buddy::unpause( $user_id );
        }

        $this->redirect_after( [ 'page' => 'gma-buddies', 'tab' => 'buddies', 'notice' => 'buddy_resumed_admin' ] );
    }

        /**
     * Redirect after an admin action.
     * If the form contained a valid local gma_return_url, go there.
     * Otherwise fall back to the WP admin tab.
     */
    /**
     * Accept a pending buddy request or offer directly from the Status page.
     * The logged-in user must be the buddy on a pending request, or the newbie
     * on a pending offer — verified server-side, no token required.
     */
    public function accept_from_status(): void {
        check_admin_referer( 'gma_accept_from_status' );
        if ( ! is_user_logged_in() ) wp_die( 'Please log in.' );

        $request_id = (int) ( $_POST['request_id'] ?? 0 );
        $request    = GMA_Buddy_Request::get_request( $request_id );
        $user_id    = get_current_user_id();
        $status_url = add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() );

        if ( ! $request || $request->status !== 'awaiting_response' ) {
            wp_safe_redirect( add_query_arg( 'gma_status_notice', 'already_processed', $status_url ) );
            exit;
        }

        // Verify the logged-in user is the correct party.
        $is_buddy_accepting  = ( (int) $request->buddy_id === $user_id && $request->proposed_by !== 'buddy' );
        $is_newbie_accepting = ( (int) $request->newbie_id === $user_id && $request->proposed_by === 'buddy' );

        if ( ! $is_buddy_accepting && ! $is_newbie_accepting ) {
            wp_safe_redirect( add_query_arg( 'gma_status_notice', 'unauthorized', $status_url ) );
            exit;
        }

        $result = GMA_Buddy_Request::accept( $request->token );
        $notice = is_wp_error( $result ) ? 'error' : 'accepted';

        wp_safe_redirect( add_query_arg( 'gma_status_notice', $notice, $status_url ) );
        exit;
    }

    /**
     * Decline a pending buddy request or offer directly from the Status page.
     */
    public function decline_from_status(): void {
        check_admin_referer( 'gma_decline_from_status' );
        if ( ! is_user_logged_in() ) wp_die( 'Please log in.' );

        $request_id = (int) ( $_POST['request_id'] ?? 0 );
        $reason     = sanitize_textarea_field( wp_unslash( $_POST['decline_reason'] ?? '' ) );
        $request    = GMA_Buddy_Request::get_request( $request_id );
        $user_id    = get_current_user_id();
        $status_url = add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() );

        if ( ! $request || $request->status !== 'awaiting_response' ) {
            wp_safe_redirect( add_query_arg( 'gma_status_notice', 'already_processed', $status_url ) );
            exit;
        }

        $is_buddy_declining  = ( (int) $request->buddy_id === $user_id && $request->proposed_by !== 'buddy' );
        $is_newbie_declining = ( (int) $request->newbie_id === $user_id && $request->proposed_by === 'buddy' );

        if ( ! $is_buddy_declining && ! $is_newbie_declining ) {
            wp_safe_redirect( add_query_arg( 'gma_status_notice', 'unauthorized', $status_url ) );
            exit;
        }

        $result = GMA_Buddy_Request::reject( $request->token, $reason );
        $notice = is_wp_error( $result ) ? 'error' : 'declined';

        wp_safe_redirect( add_query_arg( 'gma_status_notice', $notice, $status_url ) );
        exit;
    }

    public function save_without_buddy(): void {
        check_admin_referer( 'gma_save_without_buddy' );
        if ( ! is_user_logged_in() ) wp_die( 'Please log in.' );

        $user_id = get_current_user_id();
        $wp_user = get_user_by( 'ID', $user_id );
        $fields  = [
            'first_name'   => get_user_meta( $user_id, 'first_name', true ) ?: explode( ' ', $wp_user->display_name )[0],
            'last_name'    => get_user_meta( $user_id, 'last_name',  true ) ?: ( explode( ' ', $wp_user->display_name )[1] ?? '' ),
            'email'        => $wp_user->user_email,
            'mobile'       => sanitize_text_field( wp_unslash( $_POST['mobile']       ?? '' ) ),
            'dest_city'    => sanitize_text_field( wp_unslash( $_POST['dest_city']    ?? '' ) ),
            'dest_country' => sanitize_text_field( wp_unslash( $_POST['dest_country'] ?? '' ) ),
            'arrival_date' => sanitize_text_field( wp_unslash( $_POST['arrival_date'] ?? '' ) ),
            'is_married'   => (int) ( $_POST['is_married']   ?? 0 ),
            'has_children' => (int) ( $_POST['has_children'] ?? 0 ),
            'university'   => sanitize_text_field( wp_unslash( $_POST['university']   ?? '' ) ),
            'course'       => sanitize_text_field( wp_unslash( $_POST['course']       ?? '' ) ),
            'description'  => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
        ];
        GMA_Buddy_Request::create( $user_id, $fields );
        GMA_Logger::info( 'save_without_buddy', 'Request saved without buddy selection', [ 'user_id' => $user_id ] );

        $request_url = get_permalink( get_option( 'gma_page_request' ) ) ?: home_url();
        wp_safe_redirect( add_query_arg( [ 'gma' => 'saved', 'v' => time() ], $request_url ) );
        exit;
    }

    public function create_missing_pages(): void {
        check_admin_referer( 'gma_create_pages' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );
        GMA_Buddy_DB::create_pages();
        wp_safe_redirect( add_query_arg( [
            'page'         => 'gma-buddies',
            'tab'          => 'overview',
            'pages_created'=> '1',
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function test_email(): void {
        check_admin_referer( 'gma_test_email' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        $admin_email = get_option( 'admin_email' );
        $newbie_to   = sanitize_email( $_POST['test_newbie_email'] ?? $admin_email );
        $buddy_to    = sanitize_email( $_POST['test_buddy_email']  ?? $admin_email );

        // Persist the test addresses so they don't need re-entering.
        update_option( 'gma_buddy_test_newbie_email', $newbie_to );
        update_option( 'gma_buddy_test_buddy_email',  $buddy_to );

        $results = GMA_Buddy_Notifications::send_test_email( $newbie_to, $buddy_to );
        $status  = ( $results['newbie'] && $results['buddy'] ) ? 'ok'
                 : ( $results['newbie'] ? 'buddy_fail'
                 : ( $results['buddy']  ? 'newbie_fail' : 'fail' ) );

        wp_safe_redirect( add_query_arg( [
            'page'       => 'gma-buddies',
            'tab'        => 'settings',
            'test_email' => $status,
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function archive_old(): void {
        check_admin_referer( 'gma_archive_old' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        global $wpdb;
        $tbl     = $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE;
        $cutoff  = gmdate( 'Y-m-d H:i:s', strtotime( '-180 days' ) );
        $count   = $wpdb->query( $wpdb->prepare(
            "UPDATE {$tbl} SET status = 'cancelled'
             WHERE status IN ('pending','rejected')
               AND created_at < %s",
            $cutoff
        ) );
        GMA_Logger::info( 'admin', 'Old requests archived', [ 'count' => (int) $count ] );

        wp_safe_redirect( add_query_arg( [
            'page'     => 'gma-buddies',
            'tab'      => 'settings',
            'archived' => (int) $count,
        ], admin_url( 'admin.php' ) ) );
        exit;
    }

    public function debug_export(): void {
        check_admin_referer( 'gma_debug_export' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized.' );

        global $wpdb;

        $to_csv = function( string $table ): string {
            global $wpdb;
            $rows = $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
            if ( empty( $rows ) ) return "No data
";
            $out = implode( ',', array_map( fn( $k ) => '"' . $k . '"', array_keys( $rows[0] ) ) ) . "
";
            foreach ( $rows as $row ) {
                $out .= implode( ',', array_map( fn( $v ) => '"' . str_replace( '"', '""', (string) $v ) . '"', $row ) ) . "
";
            }
            return $out;
        };

        $requests_csv  = $to_csv( $wpdb->prefix . GMA_Buddy_DB::REQUESTS_TABLE );
        $matches_csv   = $to_csv( $wpdb->prefix . GMA_Buddy_DB::MATCHES_TABLE );
        $email_csv     = $to_csv( $wpdb->prefix . GMA_Buddy_DB::EMAIL_LOG_TABLE );
        $tx_table      = $wpdb->prefix . 'gma_buddy_transactions';
        $tx_csv        = $wpdb->get_var( "SHOW TABLES LIKE '{$tx_table}'" ) ? $to_csv( $tx_table ) : "Table not found
";

        $buddy_keys = [ 'gma_is_buddy','gma_buddy_is_paused','gma_buddy_started_at',
            'gma_buddy_first_name','gma_buddy_last_name','gma_buddy_email','gma_buddy_mobile',
            'gma_buddy_city','gma_buddy_country','gma_buddy_university','gma_buddy_course',
            'gma_buddy_expertise','gma_buddy_bio' ];
        $in  = implode( ',', array_fill( 0, count( $buddy_keys ), '%s' ) );
        $meta_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT u.ID as user_id, u.display_name, u.user_email, u.user_registered, m.meta_key, m.meta_value
             FROM {$wpdb->users} u INNER JOIN {$wpdb->usermeta} m ON u.ID = m.user_id
             WHERE m.meta_key IN ({$in}) ORDER BY u.ID, m.meta_key", ...$buddy_keys ), ARRAY_A );
        $profiles_csv = empty( $meta_rows ) ? "No buddy profiles
"
            : '"user_id","display_name","user_email","user_registered","meta_key","meta_value"' . "
"
              . implode( '', array_map( fn( $r ) =>
                  '"' . implode( '","', array_map( fn( $v ) => str_replace( '"', '""', (string) $v ), $r ) ) . '"' . "
",
                  $meta_rows ) );

        $opt_rows = $wpdb->get_results(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'gma_%' ORDER BY option_name", ARRAY_A );
        $options_csv = '"option_name","option_value"' . "
"
            . implode( '', array_map( fn( $r ) =>
                '"' . $r['option_name'] . '","' . str_replace( '"', '""', $r['option_value'] ) . '"' . "
", $opt_rows ) );

        $uids = $wpdb->get_col(
            "SELECT DISTINCT newbie_id FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE
            . " UNION SELECT DISTINCT buddy_id FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE . " WHERE buddy_id IS NOT NULL"
            . " UNION SELECT DISTINCT newbie_id FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE
            . " UNION SELECT DISTINCT buddy_id  FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE
        );
        $involved_csv = '"user_id","display_name","user_email","user_registered"' . "
";
        foreach ( array_unique( array_filter( $uids ) ) as $uid ) {
            $u = get_userdata( (int) $uid );
            if ( $u ) {
                $involved_csv .= '"' . $uid . '","'
                    . str_replace( '"', '""', $u->display_name ) . '","'
                    . str_replace( '"', '""', $u->user_email )   . '","'
                    . $u->user_registered . '"' . "
";
            }
        }

        $debug_log  = GMA_Logger::get_contents( 'all' ) ?: "(Debug logging is disabled or log is empty)
";
        $settings   = GMA_Buddy_Notifications::get_settings();
        $req_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . GMA_Buddy_DB::REQUESTS_TABLE );
        $mat_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}" . GMA_Buddy_DB::MATCHES_TABLE );
        $bud_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key='gma_is_buddy' AND meta_value='1'" );

        $summary = implode( "
", [
            'GMA Buddy System — Debug Export',
            'Generated:       ' . current_time( 'Y-m-d H:i:s' ),
            'Plugin version:  ' . GMA_BUDDY_VERSION,
            'WordPress:       ' . get_bloginfo( 'version' ),
            'PHP:             ' . PHP_VERSION,
            'Site URL:        ' . get_site_url(),
            '',
            '--- Counts ---',
            'Active buddies:  ' . $bud_count,
            'Total requests:  ' . $req_count,
            'Total matches:   ' . $mat_count,
            '',
            '--- Settings ---',
            'From name:       ' . $settings['from_name'],
            'From email:      ' . $settings['from_email'],
            'Admin notif:     ' . $settings['cc_emails'],
            'Token expiry:    ' . $settings['token_expiry_days'] . ' days',
            'Debug enabled:   ' . ( GMA_Logger::is_enabled() ? 'Yes' : 'No' ),
            '',
            '--- Active Plugins ---',
            '  ' . implode( "
  ", get_option( 'active_plugins', [] ) ),
        ] );

        $upload_dir = wp_upload_dir();
        $tmp_dir    = trailingslashit( $upload_dir['basedir'] ) . 'gma-buddy/tmp-export/';
        wp_mkdir_p( $tmp_dir );

        $files = [
            'requests.csv'       => $requests_csv,
            'matches.csv'        => $matches_csv,
            'email_log.csv'      => $email_csv,
            'transactions.csv'   => $tx_csv,
            'buddy_profiles.csv' => $profiles_csv,
            'gma_options.csv'    => $options_csv,
            'involved_users.csv' => $involved_csv,
            'debug.log'          => $debug_log,
            'system_summary.txt' => $summary,
        ];

        foreach ( $files as $name => $data ) {
            file_put_contents( $tmp_dir . $name, $data );
        }

        $zip_path = $upload_dir['basedir'] . '/gma-buddy/gma-debug-' . date( 'Ymd-His' ) . '.zip';
        $zip = new ZipArchive();
        if ( $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) === true ) {
            foreach ( array_keys( $files ) as $name ) {
                $zip->addFile( $tmp_dir . $name, $name );
            }
            $zip->close();
        }

        foreach ( array_keys( $files ) as $name ) {
            @unlink( $tmp_dir . $name );
        }

        GMA_Logger::info( 'debug_export', 'Debug package exported by ' . wp_get_current_user()->user_login );

        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="' . basename( $zip_path ) . '"' );
        header( 'Content-Length: ' . filesize( $zip_path ) );
        header( 'Pragma: no-cache' );
        readfile( $zip_path );
        @unlink( $zip_path );
        exit;
    }

    private function redirect_after( array $admin_args ): void {
        $return = sanitize_url( wp_unslash( $_POST['gma_return_url'] ?? '' ) );
        if ( $return && wp_validate_redirect( $return, '' ) ) {
            wp_safe_redirect( $return );
        } else {
            wp_safe_redirect( add_query_arg( $admin_args, admin_url( 'admin.php' ) ) );
        }
        exit;
    }
}