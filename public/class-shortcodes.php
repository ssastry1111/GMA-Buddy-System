<?php
defined( 'ABSPATH' ) || exit;

class GMA_Buddy_Shortcodes {

    public static function register(): void {
        add_shortcode( 'gma_buddy_become',         [ __CLASS__, 'render_become'         ] );
        add_shortcode( 'gma_buddy_stop',           [ __CLASS__, 'render_stop'           ] );
        add_shortcode( 'gma_buddy_request',        [ __CLASS__, 'render_request'        ] );
        add_shortcode( 'gma_buddy_response',       [ __CLASS__, 'render_response'       ] );
        add_shortcode( 'gma_buddy_offer_response', [ __CLASS__, 'render_offer_response' ] );
        add_shortcode( 'gma_buddy_admin_panel',    [ __CLASS__, 'render_admin_panel'    ] );
        add_shortcode( 'gma_buddy_status',         [ __CLASS__, 'render_status'         ] );
        add_shortcode( 'gma_buddy_guide',          [ __CLASS__, 'render_guide'          ] );

        // Pause/unpause handled via admin_post to keep forms simple.
        add_action( 'admin_post_gma_buddy_pause',        [ __CLASS__, 'handle_pause' ] );
        add_action( 'admin_post_nopriv_gma_buddy_pause', [ __CLASS__, 'handle_pause' ] );

        // Process request form POSTs before output (PRG pattern).
        add_action( 'template_redirect', [ __CLASS__, 'process_request_post' ] );
    }

    /**
     * Processes the step-1 search form POST via template_redirect — before any
     * output — then redirects back (PRG pattern). Results stored in a transient.
     */
    public static function process_request_post(): void {
        if (
            ! is_user_logged_in() ||
            ! isset( $_POST['gma_search_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['gma_search_nonce'] ) ),
                'gma_buddy_search'
            )
        ) {
            return;
        }

        $user_id = get_current_user_id();

        // Server-side guards — defence-in-depth matching the UI guards in render_request().
        $active_match_guard = GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
        if ( $active_match_guard ) {
            wp_safe_redirect( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() ) );
            exit;
        }
        $open_request_guard = GMA_Buddy_Request::get_open_request_for_newbie( $user_id );
        if ( $open_request_guard && $open_request_guard->status === 'awaiting_response' ) {
            wp_safe_redirect( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() ) );
            exit;
        }

        $fields  = self::inject_wp_user_fields( self::extract_request_fields(), $user_id );

        $req_errors = [];
        if ( empty( $fields['mobile'] ) )       $req_errors[] = 'Mobile number is required.';
        if ( empty( $fields['dest_city'] ) )    $req_errors[] = 'Destination city is required.';
        if ( empty( $fields['dest_country'] ) ) $req_errors[] = 'Destination country is required.';
        if ( empty( $fields['university'] ) )   $req_errors[] = 'University / institution is required (enter NA if not applicable).';
        if ( empty( $_POST['ack_newbie'] ) )    $req_errors[] = 'Please tick the acknowledgement checkbox.';

        if ( ! empty( $req_errors ) ) {
            $err_html = self::alert(
                'Please fix the following before submitting:<ul style="margin:.4em 0 0 1.2em">' .
                implode( '', array_map( fn( $e ) => '<li>' . esc_html( $e ) . '</li>', $req_errors ) ) .
                '</ul>',
                'warning'
            );
            set_transient( 'gma_req_msg_'    . $user_id, $err_html, 5 * MINUTE_IN_SECONDS );
            set_transient( 'gma_req_fields_' . $user_id, $fields,   5 * MINUTE_IN_SECONDS );
            $base_url = strtok( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' );
            wp_safe_redirect( add_query_arg( [ 'gma' => 'valerr', 'v' => time() ], $base_url ) );
            exit;
        }

        GMA_Logger::info( 'form_post', 'Request form submitted', [
            'user_id'    => $user_id,
            'city'       => $fields['dest_city'],
            'country'    => $fields['dest_country'],
            'university' => $fields['university'],
        ] );

        $buddies = GMA_Buddy::get_available_buddies( $fields['dest_city'], $fields['dest_country'] );
        GMA_Logger::info( 'buddy_search', 'Available buddies found', [ 'count' => count( $buddies ), 'city' => $fields['dest_city'] ] );

        if ( ! empty( $buddies ) ) {
            set_transient( 'gma_req_buddies_' . $user_id, [
                'buddies' => $buddies,
                'fields'  => $fields,
            ], 5 * MINUTE_IN_SECONDS );
            $base_url     = strtok( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' );
            $redirect_url = add_query_arg( [ 'gma' => 'pick', 'v' => time() ], $base_url );
        } else {
            $base_url   = strtok( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' );
            $request_id = GMA_Buddy_Request::create( $user_id, $fields );

            if ( $request_id ) {
                GMA_Logger::info( 'form_post', 'Request saved (no buddies available)', [ 'request_id' => $request_id ] );
                GMA_Buddy_Notifications::send_new_newbie_in_city( $request_id );
                $redirect_url = add_query_arg( [ 'gma' => 'saved', 'v' => time() ], $base_url );
            } else {
                global $wpdb;
                GMA_Logger::error( 'form_post', 'Request save FAILED', [
                    'user_id'  => $user_id,
                    'city'     => $fields['dest_city'],
                    'db_error' => $wpdb->last_error,
                ] );
                $redirect_url = add_query_arg( [ 'gma' => 'error', 'v' => time() ], $base_url );
            }
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    // ── [gma_buddy_become] ────────────────────────────────────────────────────

    public static function render_become(): string {
        if ( ! is_user_logged_in() ) {
            return self::alert( 'Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to become a buddy.', 'warning' );
        }
        nocache_headers();

        $user_id = get_current_user_id();
        $profile = GMA_Buddy::get_profile( $user_id );
        $message = '';

        if (
            isset( $_POST['gma_become_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_become_nonce'] ) ), 'gma_buddy_become' )
        ) {
            $posted = [
                'mobile'        => sanitize_text_field( wp_unslash( $_POST['mobile']       ?? '' ) ),
                'city'          => sanitize_text_field( wp_unslash( $_POST['dest_city']    ?? '' ) ),
                'country'       => sanitize_text_field( wp_unslash( $_POST['dest_country'] ?? '' ) ),
                'university'    => sanitize_text_field( wp_unslash( $_POST['university']   ?? '' ) ),
                'course'        => sanitize_text_field( wp_unslash( $_POST['course']       ?? '' ) ),
                'expertise'     => array_map( 'sanitize_key', (array) ( $_POST['expertise'] ?? [] ) ),
                'bio'           => sanitize_textarea_field( wp_unslash( $_POST['bio']      ?? '' ) ),
                'is_buddy'      => $profile['is_buddy']  ?? false,
                'is_paused'     => $profile['is_paused'] ?? false,
                'started_at'    => $profile['started_at'] ?? '',
            ];

            $errors = [];
            if ( empty( $posted['mobile'] ) )    $errors[] = 'Mobile number is required.';
            if ( empty( $posted['city'] ) )       $errors[] = 'City is required.';
            if ( empty( $posted['country'] ) )    $errors[] = 'Country is required.';
            if ( empty( $posted['university'] ) ) $errors[] = 'University / institution is required (enter NA if not applicable).';
            if ( empty( $_POST['ack_volunteer'] ) ) $errors[] = 'Please tick the acknowledgement checkbox.';

            if ( ! empty( $errors ) ) {
                $message = self::alert(
                    'Please fix the following before submitting:<ul style="margin:.4em 0 0 1.2em">' .
                    implode( '', array_map( fn( $e ) => '<li>' . esc_html( $e ) . '</li>', $errors ) ) .
                    '</ul>',
                    'warning'
                );
                $profile = array_merge( $profile, $posted );
            } else {
                $reg_data = self::inject_wp_user_fields( [
                    'mobile'      => $posted['mobile'],
                    'dest_city'   => $posted['city'],
                    'dest_country'=> $posted['country'],
                    'university'  => $posted['university'],
                    'course'      => $posted['course'],
                    'expertise'   => $posted['expertise'],
                    'bio'         => $posted['bio'],
                ], $user_id );
                $result = GMA_Buddy::become( $user_id, $reg_data );

                if ( is_wp_error( $result ) ) {
                    GMA_Logger::error( 'become', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => $user_id ] );
                    $message = self::alert( esc_html( $result->get_error_message() ), 'error' );
                    $profile = array_merge( $profile, $posted );
                } else {
                    $profile = GMA_Buddy::get_profile( $user_id );
                    // Check if there are newbies in the buddy's city to offer to.
                    $city_newbies = ! empty( $profile['city'] )
                        ? GMA_Buddy_Request::get_unmatched_newbies_for_buddy_city( $profile['city'] )
                        : [];
                    if ( ! empty( $city_newbies ) ) {
                        set_transient( 'gma_become_newbies_' . $user_id, $city_newbies, 5 * MINUTE_IN_SECONDS );
                        $redir = add_query_arg( [ 'gma_become' => 'newbies_pick', 'v' => time() ], get_permalink() );
                        wp_safe_redirect( $redir );
                        exit;
                    }
                    $message = self::alert( 'You are now a buddy! Thank you for helping new arrivals. We will notify you when a newbie in your city needs help.', 'success' );
                }
            }
        }

        // ── Handle multi-select newbie offer from Become a Buddy page ───────────
        if (
            isset( $_POST['gma_become_offer_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_become_offer_nonce'] ) ), 'gma_become_offer' )
        ) {
            if ( ! GMA_Buddy::is_buddy( $user_id ) ) {
                $message .= self::alert( 'You must be an active buddy to make offers.', 'error' );
            } else {
                $request_ids   = array_map( 'intval', (array) ( $_POST['request_ids'] ?? [] ) );
                $slots_avail   = max( 0, 3 - GMA_Buddy_Request::get_effective_slots_used( $user_id ) );
                $request_ids   = array_slice( $request_ids, 0, $slots_avail );
                $offer_success = 0;
                $offer_errors  = [];
                foreach ( $request_ids as $rid ) {
                    $res = GMA_Buddy_Request::propose_buddy( $rid, $user_id, 'buddy' );
                    if ( is_wp_error( $res ) ) {
                        $offer_errors[] = $res->get_error_message();
                    } else {
                        GMA_Buddy_Notifications::send_buddy_offer( $rid, $res );
                        $offer_success++;
                    }
                }
                if ( $offer_success > 0 ) {
                    $message .= self::alert(
                        'Your offer' . ( $offer_success > 1 ? 's have' : ' has' ) . ' been sent to '
                        . esc_html( (string) $offer_success ) . ' newbi' . ( $offer_success > 1 ? 'es' : 'e' ) . '. '
                        . 'They will see it on their Status page and receive an email. '
                        . '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink() ) ) . '">Refresh to see updated status</a>.',
                        'success'
                    );
                    $profile = GMA_Buddy::get_profile( $user_id ); // re-fetch
                }
                foreach ( $offer_errors as $oe ) {
                    $message .= self::alert( esc_html( $oe ), 'error' );
                }
            }
        }

        // ── Compute state for view ────────────────────────────────────────────
        $profile   = GMA_Buddy::get_profile( $user_id );
        $is_buddy  = $profile['is_buddy']  ?? false;
        $is_paused = $profile['is_paused'] ?? false;

        $active_matches_buddy   = $is_buddy ? GMA_Buddy_Request::get_active_matches_for_buddy( $user_id ) : [];
        $effective_slots_used   = $is_buddy ? GMA_Buddy_Request::get_effective_slots_used( $user_id ) : 0;
        $slots_available        = max( 0, 3 - $effective_slots_used );
        $pending_incoming       = $is_buddy ? GMA_Buddy_Request::get_all_pending_requests_for_buddy( $user_id ) : [];
        $pending_outgoing       = $is_buddy ? GMA_Buddy_Request::get_all_pending_offers_by_buddy( $user_id ) : [];

        // ── Handle ?gma=newbies_pick — show newbie card grid ─────────────────
        $gma_become_param = sanitize_key( $_GET['gma_become'] ?? '' );
        if ( $gma_become_param === 'newbies_pick' && $is_buddy && ! $is_paused && $slots_available > 0 ) {
            $stored_newbies = get_transient( 'gma_become_newbies_' . $user_id );
            if ( $stored_newbies ) {
                delete_transient( 'gma_become_newbies_' . $user_id );
                // Get incoming and outgoing newbie_ids to grey out
                $incoming_newbie_ids = array_map( fn( $r ) => (int) $r->newbie_id, $pending_incoming );
                $outgoing_newbie_ids = array_map( fn( $r ) => (int) $r->newbie_id, $pending_outgoing );
                $become_newbies      = $stored_newbies;
                ob_start();
                include GMA_BUDDY_DIR . 'public/views/become-newbies.php';
                return $message . ob_get_clean();
            }
            $message .= self::alert( 'Your session timed out. Please try the search again.', 'warning' );
        }

        // ── Handle search trigger (POST from read-only profile page) ──────────
        if (
            isset( $_POST['gma_become_search_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_become_search_nonce'] ) ), 'gma_become_search' )
        ) {
            if ( $is_buddy && ! $is_paused && $slots_available > 0 && ! empty( $profile['city'] ) ) {
                $all_city_newbies = GMA_Buddy_Request::get_unmatched_newbies_for_buddy_city( $profile['city'] );
                set_transient( 'gma_become_newbies_' . $user_id, $all_city_newbies, 5 * MINUTE_IN_SECONDS );
                wp_safe_redirect( add_query_arg( [ 'gma_become' => 'newbies_pick', 'v' => time() ], get_permalink() ) );
                exit;
            }
        }

        ob_start();
        include GMA_BUDDY_DIR . 'public/views/become.php';
        return $message . ob_get_clean();
    }

    // ── [gma_buddy_stop] — merged Stop Buddying + Release Buddy page ──────────

    public static function render_stop(): string {
        if ( ! is_user_logged_in() ) {
            return self::alert( 'Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to manage your buddy status.', 'warning' );
        }
        nocache_headers();

        $user_id  = get_current_user_id();
        $message  = '';
        $is_buddy = GMA_Buddy::is_buddy( $user_id );

        // ── Handle Stop Buddying (buddy stopping) ─────────────────────────────
        if (
            isset( $_POST['gma_stop_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_stop_nonce'] ) ), 'gma_stop_buddying' )
        ) {
            if ( ! $is_buddy ) {
                $message .= self::alert( 'You are not currently an active buddy.', 'error' );
            } else {
                $result = GMA_Buddy::stop_buddying( $user_id );
                if ( is_wp_error( $result ) ) {
                    GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                    $message .= self::alert( esc_html( $result->get_error_message() ), 'error' );
                } else {
                    $become_url = esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_become' ) ) ) );
                    $message .= self::alert(
                        'You have stopped buddying. Any matched newbies have been notified and returned to the waiting list. '
                        . 'Thank you for the time and support you gave — it makes a real difference. '
                        . '<a href="' . $become_url . '">Become a buddy again any time.</a>',
                        'success'
                    );
                    // Re-fetch so the page re-renders correctly for any remaining newbie role.
                    $is_buddy = false;
                }
            }
        }

        // ── Handle Release Buddy (newbie releasing) ───────────────────────────
        if (
            isset( $_POST['gma_release_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_release_nonce'] ) ), 'gma_buddy_release' )
        ) {
            $match        = GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
            $open_request = GMA_Buddy_Request::get_open_request_for_newbie( $user_id );
            $confirm_release = ! empty( $_POST['confirm_release'] );
            $delete_request  = ! empty( $_POST['delete_request'] );

            if ( $match ) {
                if ( ! $confirm_release ) {
                    $message .= self::alert( 'Please tick the release checkbox to confirm.', 'warning' );
                } else {
                    $result = GMA_Buddy_Request::release(
                        $match->id,
                        $user_id,
                        'Released by newbie via the GMA Buddy System.'
                    );
                    if ( is_wp_error( $result ) ) {
                        GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                        $message .= self::alert( esc_html( $result->get_error_message() ), 'error' );
                    } else {
                        $rating = (int) ( $_POST['rating'] ?? 0 );
                        if ( $rating >= 1 && $rating <= 5 ) {
                            GMA_Buddy_Request::rate_match(
                                $match->id,
                                $rating,
                                sanitize_textarea_field( wp_unslash( $_POST['rating_note'] ?? '' ) )
                            );
                        }
                        $released_buddy_profile = GMA_Buddy::get_profile( (int) $match->buddy_id );
                        $released_buddy_wp      = get_user_by( 'ID', $match->buddy_id );
                        $released_buddy_full    = GMA_Buddy_Notifications::full_name_from_profile( $released_buddy_profile, $released_buddy_wp );
                        $status_fresh  = esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) );
                        $request_fresh = esc_url( add_query_arg( [ 'gma' => 'fresh', 'v' => time() ], get_permalink( get_option( 'gma_page_request' ) ) ) );
                        $message .= self::alert(
                            '<strong>' . esc_html( $released_buddy_full ) . '</strong> has been released and notified by email. Thank you for using the GMA Buddy System. '
                            . '<a href="' . $status_fresh . '">View your Status page</a> or <a href="' . $request_fresh . '">request a new buddy</a>.',
                            'success'
                        );
                        // Re-fetch match so the page re-renders correctly for any remaining buddy role.
                        $match = null;
                    }
                }
            } elseif ( $open_request ) {
                if ( ! $delete_request ) {
                    $message .= self::alert( 'Please tick the checkbox to confirm you want to withdraw your request.', 'warning' );
                } else {
                    $result = GMA_Buddy_Request::cancel_request( $open_request->id, $user_id );
                    if ( is_wp_error( $result ) ) {
                        GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                        $message .= self::alert( esc_html( $result->get_error_message() ), 'error' );
                    } else {
                        $request_fresh_url = esc_url( add_query_arg( [ 'gma' => 'fresh', 'v' => time() ], get_permalink( get_option( 'gma_page_request' ) ) ) );
                        $message .= self::alert(
                            'Your buddy request has been withdrawn. '
                            . 'You can <a href="' . $request_fresh_url . '">submit a new request</a> at any time.',
                            'success'
                        );
                        // Re-fetch so page re-renders correctly for any remaining buddy role.
                        $open_request = null;
                    }
                }
            }
        }

        // ── Gather state for view (always re-fetch after any action above) ────
        $is_buddy     = GMA_Buddy::is_buddy( $user_id );
        $match        = $match        ?? GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
        $open_request = $open_request ?? GMA_Buddy_Request::get_open_request_for_newbie( $user_id );
        $profile      = GMA_Buddy::get_profile( $user_id );
        $is_paused    = $profile['is_paused'] ?? false;
        $active_matches_buddy = $is_buddy
            ? GMA_Buddy_Request::get_active_matches_for_buddy( $user_id )
            : [];

        // Count pending incoming requests and outgoing offers for the warning in Section A.
        $pending_incoming_count = $is_buddy
            ? count( GMA_Buddy_Request::get_all_pending_requests_for_buddy( $user_id ) ) : 0;
        $pending_outgoing_count = $is_buddy
            ? count( GMA_Buddy_Request::get_all_pending_offers_by_buddy( $user_id ) ) : 0;

        $has_newbie_action = $match || $open_request;
        $has_buddy_action  = $is_buddy;

        if ( ! $has_newbie_action && ! $has_buddy_action ) {
            return $message . self::alert(
                'You have nothing to manage here — you are not an active buddy and have no active buddy request. '
                . '<a href="' . esc_url( get_permalink( get_option( 'gma_page_become' ) ) ) . '">Become a buddy</a> or '
                . '<a href="' . esc_url( get_permalink( get_option( 'gma_page_request' ) ) ) . '">request a buddy</a>.',
                'info'
            );
        }

        // Prepare buddy display info for release section.
        $buddy_profile = $match ? GMA_Buddy::get_profile( (int) $match->buddy_id ) : [];
        $buddy_wp      = $match ? get_user_by( 'ID', $match->buddy_id ) : null;
        $buddy_full    = $match ? GMA_Buddy_Notifications::full_name_from_profile( $buddy_profile, $buddy_wp ) : '';
        $stop_message  = $message; // pass accumulated messages to view

        ob_start();
        $message = $stop_message; // ensure view has accumulated messages
        include GMA_BUDDY_DIR . 'public/views/stop.php';
        return $message . ob_get_clean();
    }

    // ── [gma_buddy_request] ───────────────────────────────────────────────────

    private static function extract_request_fields(): array {
        return [
            'mobile'       => sanitize_text_field(    wp_unslash( $_POST['mobile']       ?? '' ) ),
            'dest_city'    => sanitize_text_field(    wp_unslash( $_POST['dest_city']    ?? '' ) ),
            'dest_country' => sanitize_text_field(    wp_unslash( $_POST['dest_country'] ?? '' ) ),
            'arrival_date' => sanitize_text_field(    wp_unslash( $_POST['arrival_date'] ?? '' ) ),
            'is_married'   => (int) ( $_POST['is_married']   ?? 0 ),
            'has_children' => (int) ( $_POST['has_children'] ?? 0 ),
            'university'   => sanitize_text_field(    wp_unslash( $_POST['university']   ?? '' ) ),
            'course'       => sanitize_text_field(    wp_unslash( $_POST['course']       ?? '' ) ),
            'description'  => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
        ];
    }

    private static function inject_wp_user_fields( array $fields, int $user_id ): array {
        $wp_user = get_user_by( 'ID', $user_id );
        $first   = (string) get_user_meta( $user_id, 'first_name', true );
        $last    = (string) get_user_meta( $user_id, 'last_name',  true );
        if ( ! $first && ! $last ) {
            $parts = explode( ' ', $wp_user->display_name, 2 );
            $first = $parts[0] ?? '';
            $last  = $parts[1] ?? '';
        }
        $fields['first_name'] = $first;
        $fields['last_name']  = $last;
        $fields['email']      = $wp_user->user_email;
        return $fields;
    }

    public static function render_request(): string {
        if ( ! is_user_logged_in() ) {
            return self::alert( 'Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to request a buddy.', 'warning' );
        }
        nocache_headers();

        $user_id = get_current_user_id();
        $message = '';

        // ── State guards: block the form when action is not appropriate ─────────
        $active_match = GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
        if ( $active_match ) {
            $bprofile_req = GMA_Buddy::get_profile( (int) $active_match->buddy_id );
            $bwp_req      = get_user_by( 'ID', $active_match->buddy_id );
            $bfull_req    = GMA_Buddy_Notifications::full_name_from_profile( $bprofile_req, $bwp_req );
            $status_link = esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) );
            $stop_link   = esc_url( get_permalink( get_option( 'gma_page_stop' ) ) );
            return self::alert(
                '<strong>You already have an active buddy: ' . esc_html( $bfull_req ) . '.</strong> '
                . 'This page is for finding a new buddy — you do not need it right now. '
                . 'View your buddy contact details on your <a href="' . $status_link . '">My Buddy Status</a> page. '
                . 'To release this buddy and find a new one, go to <a href="' . $stop_link . '">Stop Buddying</a>.',
                'info'
            );
        }

        $open_request = GMA_Buddy_Request::get_open_request_for_newbie( $user_id );

        // ── Case 3: Awaiting response — show details as list, no search ───────
        if ( $open_request && $open_request->status === 'awaiting_response' ) {
            $chosen_req    = get_user_by( 'ID', $open_request->buddy_id );
            $cprofile_req  = GMA_Buddy::get_profile( (int) $open_request->buddy_id );
            $chosen_full   = GMA_Buddy_Notifications::full_name_from_profile( $cprofile_req, $chosen_req );
            $stop_url_aw   = esc_url( get_permalink( get_option( 'gma_page_stop' ) ) );
            $status_url_aw = esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) );
            return '<div class="gma-buddy-form-wrap">'
                . self::alert( '<strong>Your request is with ' . esc_html( $chosen_full ) . '</strong> — waiting for their response. You cannot search for new buddies until they respond.', 'info' )
                . '<h4 style="margin-top:20px;margin-bottom:8px">Your saved request details</h4>'
                . self::request_details_list( $open_request )
                . '<p style="margin-top:16px;font-size:13px;color:#374151">'
                . 'You can also use this form to update your details — but you have to go to '
                . '<a href="' . $stop_url_aw . '">Stop Buddying</a> and withdraw your request first.</p>'
                . '<div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap">'
                . '<a href="' . $status_url_aw . '" class="gma-btn gma-btn-secondary" style="font-size:13px;padding:8px 16px">My Buddy Status</a>'
                . '<a href="' . $stop_url_aw . '" class="gma-btn gma-btn-secondary" style="font-size:13px;padding:8px 16px">Stop Buddying</a>'
                . '</div></div>';
        }

        // ── Step 2 POST ───────────────────────────────────────────────────────
        if (
            isset( $_POST['gma_pick_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_pick_nonce'] ) ), 'gma_buddy_pick' )
        ) {
            $fields   = self::inject_wp_user_fields( self::extract_request_fields(), $user_id );
            $buddy_id = (int) ( $_POST['buddy_id'] ?? 0 );

            if ( ! $buddy_id ) {
                $message = self::alert( 'Please select a buddy to continue.', 'warning' );
                $buddies = GMA_Buddy::get_available_buddies( $fields['dest_city'], $fields['dest_country'] );
                // Hide save-without-buddy if a pending (no-buddy) request already exists.
                $show_save_without_buddy = ! ( $open_request && $open_request->status === 'pending' );
                ob_start();
                include GMA_BUDDY_DIR . 'public/views/request-step2.php';
                return $message . ob_get_clean();
            }

            $request_id = GMA_Buddy_Request::create( $user_id, $fields );
            if ( ! $request_id ) {
                global $wpdb;
                $db_err = $wpdb->last_error ? ' (DB: ' . esc_html( $wpdb->last_error ) . ')' : '';
                return self::alert( 'Something went wrong saving your request. Please try again.' . $db_err, 'error' );
            }

            $result = GMA_Buddy_Request::propose_buddy( $request_id, $buddy_id, 'newbie' );
            if ( is_wp_error( $result ) ) {
                GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                return self::alert( esc_html( $result->get_error_message() ), 'error' );
            }

            $buddy = get_user_by( 'ID', $buddy_id );
            return self::alert(
                'Your request has been sent to <strong>' . esc_html( $buddy->display_name ) . '</strong>! ' .
                'You will receive an email once they respond. ' .
                '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) ) . '">View your Status page</a>.',
                'success'
            );
        }

        // ── Step 1 GET ────────────────────────────────────────────────────────
        $gma_param = sanitize_key( $_GET['gma'] ?? '' );

        $ack_msg = get_transient( 'gma_req_msg_' . $user_id );
        if ( $ack_msg ) {
            delete_transient( 'gma_req_msg_' . $user_id );
            $message .= $ack_msg;
        }

        if ( $gma_param === 'valerr' ) {
            $val_fields = get_transient( 'gma_req_fields_' . $user_id );
            if ( $val_fields ) {
                delete_transient( 'gma_req_fields_' . $user_id );
                $override_fields = $val_fields;
            }
        } elseif ( $gma_param === 'saved' ) {
            $message .= self::alert(
                '<strong>No matching buddies are available in your destination city right now.</strong> '
                . 'Your request has been saved — the GMA team will assist and you will be notified when a buddy becomes available. '
                . 'Return to this page at any time to search again, or check your '
                . '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) ) . '">My Buddy Status</a> page for updates.',
                'info'
            );
        } elseif ( $gma_param === 'error' ) {
            $message .= self::alert( 'Something went wrong saving your request. Please try again, or contact the GMA team.', 'error' );
        }

        // ── Show step 2 BEFORE checking pending state ─────────────────────────
        // A pending newbie may have just submitted the hidden search form;
        // the ?gma=pick transient holds their results and must be shown immediately.
        if ( $gma_param === 'pick' ) {
            $stored = get_transient( 'gma_req_buddies_' . $user_id );
            if ( $stored ) {
                delete_transient( 'gma_req_buddies_' . $user_id );
                $buddies = $stored['buddies'];
                $fields  = $stored['fields'];
                // Suppress save-without-buddy if the newbie already has a pending request.
                $show_save_without_buddy = ! ( $open_request && $open_request->status === 'pending' );
                ob_start();
                include GMA_BUDDY_DIR . 'public/views/request-step2.php';
                return $message . ob_get_clean();
            }
            $message .= self::alert( 'Your session timed out. Please search again.', 'warning' );
        }

        // ── Case 2: Pending — show saved details as list + hidden search form ─
        if ( $open_request && $open_request->status === 'pending' ) {
            $req         = $open_request;
            $stop_url_pn = esc_url( get_permalink( get_option( 'gma_page_stop' ) ) );
            $arrival_val = $req->arrival_date ? date( 'Y-m-d', strtotime( $req->arrival_date ) ) : '';

            $out  = '<div class="gma-buddy-form-wrap">';
            $out .= self::alert( '<strong>You have a pending request for ' . esc_html( $req->dest_city ) . ' with no buddy selected yet.</strong>', 'info' );
            $out .= '<h4 style="margin-top:20px;margin-bottom:8px">Your saved request details</h4>';
            $out .= self::request_details_list( $req );
            // Hidden-field form: posts through process_request_post() using saved data.
            // ack_newbie=1 because the newbie already acknowledged on first submission.
            $out .= '<form method="post" class="gma-form" style="margin-top:18px" novalidate>';
            $out .= wp_nonce_field( 'gma_buddy_search', 'gma_search_nonce', true, false );
            foreach ( [
                'mobile'       => $req->mobile       ?? '',
                'dest_city'    => $req->dest_city,
                'dest_country' => $req->dest_country  ?? '',
                'arrival_date' => $arrival_val,
                'is_married'   => (int) ( $req->is_married   ?? 0 ),
                'has_children' => (int) ( $req->has_children ?? 0 ),
                'university'   => $req->university   ?? '',
                'course'       => $req->course       ?? '',
                'description'  => $req->description  ?? '',
            ] as $fn => $fv ) {
                $out .= '<input type="hidden" name="' . esc_attr( $fn ) . '" value="' . esc_attr( $fv ) . '">';
            }
            $out .= '<input type="hidden" name="ack_newbie" value="1">';
            $out .= '<button type="submit" class="gma-btn gma-btn-primary">Find available buddies in '
                  . esc_html( $req->dest_city ) . ' &#8594;</button>';
            $out .= '</form>';
            $out .= '<p style="margin-top:16px;font-size:13px;color:#374151">'
                  . 'You can also use this form to update your details — but you have to go to '
                  . '<a href="' . $stop_url_pn . '">Stop Buddying</a> and withdraw your request first.</p>';
            $out .= '</div>';
            return $message . $out;
        }

        // ── Case 1: Fresh / rejected / cancelled — show editable form ─────────
        $buddies     = null;
        $last_req    = GMA_Buddy_Request::get_last_request_for_newbie( $user_id );
        $can_prefill = ( $last_req && ! empty( $last_req->dest_city ) );

        if ( $can_prefill ) {
            $fields = [
                'mobile'       => $last_req->mobile       ?? '',
                'dest_city'    => $last_req->dest_city    ?? '',
                'dest_country' => $last_req->dest_country ?? '',
                'arrival_date' => $last_req->arrival_date ? date( 'Y-m-d', strtotime( $last_req->arrival_date ) ) : '',
                'is_married'   => (int) ( $last_req->is_married   ?? 0 ),
                'has_children' => (int) ( $last_req->has_children ?? 0 ),
                'university'   => $last_req->university   ?? '',
                'course'       => $last_req->course       ?? '',
                'description'  => $last_req->description  ?? '',
            ];
            if ( $last_req->status === 'rejected' ) {
                $stop_link_rej = esc_url( get_permalink( get_option( 'gma_page_stop' ) ) );
                $message .= self::alert(
                    '<strong>Your chosen buddy was unable to accept your request.</strong> '
                    . 'Your details are pre-filled below — update anything if needed and submit to find another available buddy. '
                    . 'You can also use this form to update your details — but you have to go to '
                    . '<a href="' . $stop_link_rej . '">Stop Buddying</a> and withdraw your request first.',
                    'warning'
                );
            } else {
                // Cancelled or released — no active request, so no Stop Buddying note needed.
                $message .= self::alert( 'Your previous details have been filled in for convenience. Update anything that has changed and submit.', 'info' );
            }
        } else {
            $fields = [
                'mobile' => '', 'dest_city' => '', 'dest_country' => '', 'arrival_date' => '',
                'is_married' => 0, 'has_children' => 0, 'university' => '', 'course' => '', 'description' => '',
            ];
        }

        if ( ! empty( $override_fields ) ) {
            $fields = $override_fields;
        }

        $wp_user = get_user_by( 'ID', $user_id );
        ob_start();
        include GMA_BUDDY_DIR . 'public/views/request-step1.php';
        return $message . ob_get_clean();
    }

    // ── [gma_buddy_response] — accept / reject links from buddy email ─────────

    public static function render_response(): string {
        if (
            isset( $_POST['gma_reject_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_reject_nonce'] ) ), 'gma_buddy_reject' )
        ) {
            $token  = sanitize_text_field( wp_unslash( $_POST['token']  ?? '' ) );
            $reason = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
            $result = GMA_Buddy_Request::reject( $token, $reason );
            if ( is_wp_error( $result ) ) {
                GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                return self::alert( esc_html( $result->get_error_message() ), 'error' );
            }
            return self::alert( 'You have declined the buddy request. The requester has been notified. Thank you for your prompt response.', 'success' );
        }

        $action = sanitize_text_field( $_GET['gma_action'] ?? '' );
        $token  = sanitize_text_field( $_GET['token']      ?? '' );

        if ( ! $action || ! $token ) {
            return self::alert( 'Invalid or missing link. If you followed a link from an email, it may have expired. Please contact the GMA team.', 'error' );
        }

        if ( $action === 'accept' ) {
            $result = GMA_Buddy_Request::accept( $token );
            if ( is_wp_error( $result ) ) {
                GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                return self::alert( esc_html( $result->get_error_message() ), 'error' );
            }
            return self::alert(
                '&#127881; You have accepted the buddy request! Both you and the requester have been sent each other\'s contact details by email. Thank you! ' .
                '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) ) . '">View your updated Status page</a>.',
                'success'
            );
        }

        if ( $action === 'reject' ) {
            ob_start();
            include GMA_BUDDY_DIR . 'public/views/buddy-response.php';
            return ob_get_clean();
        }

        return self::alert( 'Unknown action.', 'error' );
    }

    // ── [gma_buddy_offer_response] — newbie accepts/declines a buddy's offer ──

    public static function render_offer_response(): string {
        if (
            isset( $_POST['gma_offer_reject_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_offer_reject_nonce'] ) ), 'gma_offer_reject' )
        ) {
            $token  = sanitize_text_field( wp_unslash( $_POST['token']  ?? '' ) );
            $reason = sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) );
            $result = GMA_Buddy_Request::reject( $token, $reason );
            if ( is_wp_error( $result ) ) {
                GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                return self::alert( esc_html( $result->get_error_message() ), 'error' );
            }
            return self::alert( 'You have declined the offer. The buddy has been notified. Thank you for responding promptly.', 'success' );
        }

        $action = sanitize_text_field( $_GET['gma_action'] ?? '' );
        $token  = sanitize_text_field( $_GET['token']      ?? '' );

        if ( ! $action || ! $token ) {
            return self::alert( 'Invalid or missing link. Please contact the GMA team if you need help.', 'error' );
        }

        if ( $action === 'accept' ) {
            $result = GMA_Buddy_Request::accept( $token );
            if ( is_wp_error( $result ) ) {
                GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                return self::alert( esc_html( $result->get_error_message() ), 'error' );
            }
            return self::alert(
                '&#127881; You have accepted the buddy offer! You and your new buddy have both been sent each other\'s contact details by email. Welcome to your new city! ' .
                '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ) ) . '">View your updated Status page</a>.',
                'success'
            );
        }

        if ( $action === 'reject' ) {
            ob_start();
            ?>
            <div class="gma-buddy-form-wrap">
                <h3>Decline Buddy Offer</h3>
                <p>A brief reason helps us improve our matching. It will be shared with the buddy.</p>
                <form method="post" class="gma-form">
                    <?php wp_nonce_field( 'gma_offer_reject', 'gma_offer_reject_nonce' ); ?>
                    <input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
                    <div class="gma-field">
                        <label for="gma-offer-reason">Reason (optional)</label>
                        <textarea id="gma-offer-reason" name="reason" rows="3"
                                  placeholder="e.g. I have already found someone to help me, thank you."></textarea>
                    </div>
                    <div class="gma-field">
                        <button type="submit" class="gma-btn gma-btn-danger">Confirm — decline this offer</button>
                    </div>
                </form>
            </div>
            <?php
            return ob_get_clean();
        }

        return self::alert( 'Unknown action.', 'error' );
    }

    // ── [gma_buddy_admin_panel] ───────────────────────────────────────────────

    public static function render_admin_panel(): string {
        if ( ! current_user_can( 'manage_options' ) ) {
            return self::alert( 'You do not have permission to view this panel.', 'error' );
        }

        wp_enqueue_style( 'wp-admin' );
        wp_enqueue_style( 'gma-buddy-admin', GMA_BUDDY_URL . 'assets/css/gma-buddy-admin.css', [], GMA_BUDDY_VERSION );

        $panel_url = get_permalink();
        $tab       = sanitize_key( $_GET['gma_panel_tab'] ?? 'overview' );
        $tabs      = [
            'overview' => 'Overview',
            'newbies'  => 'Newbies',
            'buddies'  => 'Buddies',
            'matches'  => 'Matches',
        ];

        $gma_panel_return_url = add_query_arg( 'gma_panel_tab', $tab, $panel_url );

        ob_start();
        ?>
        <div class="wrap gma-admin-wrap" style="margin:0">

            <?php
            $notice = sanitize_key( $_GET['notice'] ?? '' );
            $notice_map = [
                'buddy_removed'        => '&#10003; Buddy removed from the buddy system.',
                'newbie_removed'       => '&#10003; Newbie removed from the buddy system.',
                'match_unassigned'     => '&#10003; Match released. Newbie is back in the queue.',
                'assigned'             => '&#10003; Buddy assigned. Confirmation email sent.',
                'released'             => '&#10003; Match released.',
                'admin_request_placed' => '&#10003; Buddy request placed. Assignment email sent to buddy.',
                'buddy_paused_admin'   => '&#10003; Buddy paused. Matched newbies notified.',
                'buddy_resumed_admin'  => '&#10003; Buddy availability resumed.',
                'assignment_withdrawn' => '&#10003; Assignment withdrawn. Both parties notified.',
                'match_broken'         => '&#10003; Match broken. Both parties notified.',
                'error'                => '&#10007; Something went wrong. Please try again.',
            ];
            if ( isset( $notice_map[ $notice ] ) ) :
            ?>
            <div class="notice notice-<?php echo $notice === 'error' ? 'error' : 'success'; ?> is-dismissible">
                <p><?php echo esc_html( $notice_map[ $notice ] ); ?></p>
            </div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper gma-tabs" style="margin-bottom:0">
                <?php foreach ( $tabs as $slug => $label ) :
                    $tab_url = add_query_arg( 'gma_panel_tab', $slug, $panel_url );
                ?>
                    <a href="<?php echo esc_url( $tab_url ); ?>"
                       class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html( $label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="gma-tab-content">
                <?php
                $view = GMA_BUDDY_DIR . "admin/views/tab-{$tab}.php";
                if ( file_exists( $view ) ) {
                    include $view;
                }
                ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ── Pause / Unpause handler ───────────────────────────────────────────────

    public static function handle_pause(): void {
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url( get_permalink( get_option( 'gma_page_status' ) ) ) );
            exit;
        }
        if ( ! isset( $_POST['gma_pause_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_pause_nonce'] ) ), 'gma_buddy_pause' ) ) {
            wp_die( 'Security check failed.' );
        }

        $user_id = get_current_user_id();
        $action  = sanitize_key( $_POST['pause_action'] ?? '' );

        if ( $action === 'pause' ) {
            GMA_Buddy::pause( $user_id );
        } elseif ( $action === 'unpause' ) {
            GMA_Buddy::unpause( $user_id );
        }

        $status_url = add_query_arg( 'v', time(), get_permalink( get_option( 'gma_page_status' ) ) ?: home_url() );
        wp_safe_redirect( $status_url );
        exit;
    }

    // ── [gma_buddy_status] ────────────────────────────────────────────────────

    public static function render_status(): string {
        if ( ! is_user_logged_in() ) {
            return self::alert( 'Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to view your buddy status.', 'warning' );
        }
        nocache_headers();

        $user_id = get_current_user_id();
        $out     = '';

        // Handle buddy offering to a newbie from the status page.
        if (
            isset( $_POST['gma_buddy_offer_nonce'] ) &&
            wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gma_buddy_offer_nonce'] ) ), 'gma_buddy_offer' )
        ) {
            if ( ! GMA_Buddy::is_buddy( $user_id ) ) {
                return self::alert( 'You must be an active buddy to make an offer.', 'error' );
            }
            $request_id = (int) ( $_POST['request_id'] ?? 0 );
            if ( ! $request_id ) {
                $out .= self::alert( 'Please select a newbie to offer your help to.', 'warning' );
            } else {
                $result = GMA_Buddy_Request::propose_buddy( $request_id, $user_id, 'buddy' );
                if ( is_wp_error( $result ) ) {
                    GMA_Logger::error( 'wp_error', $result->get_error_message(), [ 'code' => $result->get_error_code(), 'user_id' => get_current_user_id() ] );
                    $out .= self::alert( esc_html( $result->get_error_message() ), 'error' );
                } else {
                    $out .= self::alert(
                        'Your offer has been sent! The newbie will see it on their Status page and receive an email notification. You will be notified once they respond. ' .
                        '<a href="' . esc_url( add_query_arg( 'v', time(), get_permalink() ) ) . '">Refresh this page</a> to see the updated status.',
                        'success'
                    );
                }
            }
        }

        $is_buddy             = GMA_Buddy::is_buddy( $user_id );
        $profile              = GMA_Buddy::get_profile( $user_id );
        $is_paused            = $profile['is_paused'] ?? false;
        $active_matches_buddy = $is_buddy ? GMA_Buddy_Request::get_active_matches_for_buddy( $user_id ) : [];
        $match_count          = count( $active_matches_buddy );
        $active_match_newbie  = GMA_Buddy_Request::get_active_match_for_newbie( $user_id );
        $open_request         = GMA_Buddy_Request::get_open_request_for_newbie( $user_id );

        $pending_requests_for_buddy = $is_buddy ? GMA_Buddy_Request::get_all_pending_requests_for_buddy( $user_id ) : [];
        $pending_offer_for_newbie = GMA_Buddy_Request::get_pending_offer_for_newbie( $user_id );

        $status_notice = sanitize_key( $_GET['gma_status_notice'] ?? '' );

        $has_buddy_role  = $is_buddy;
        $has_newbie_role = ( $active_match_newbie || $open_request || $pending_offer_for_newbie );

        $newbies_for_buddy  = [];
        $offered_request_id = 0;
        if ( $is_buddy && ! $is_paused && GMA_Buddy::get_active_match_count_for_buddy( $user_id ) < 3 ) {
            if ( ! empty( $profile['city'] ) ) {
                $newbies_for_buddy = GMA_Buddy_Request::get_unmatched_newbies_for_buddy_city( $profile['city'] );
            }
            $open_offer = GMA_Buddy_Request::get_open_offer_for_buddy( $user_id );
            if ( $open_offer ) {
                $offered_request_id = (int) $open_offer->id;
                if ( ! empty( $newbies_for_buddy ) ) {
                    $already_in_list = array_filter( $newbies_for_buddy, fn( $n ) => (int) $n['newbie_id'] === (int) $open_offer->newbie_id );
                    if ( empty( $already_in_list ) ) {
                        $offered_nwp = get_user_by( 'ID', $open_offer->newbie_id );
                        $newbies_for_buddy[] = [
                            'request_id'   => (int) $open_offer->id,
                            'newbie_id'    => (int) $open_offer->newbie_id,
                            'name'         => trim( ( $open_offer->first_name ?? '' ) . ' ' . ( $open_offer->last_name ?? '' ) )
                                            ?: ( $offered_nwp ? $offered_nwp->display_name : 'Unknown' ),
                            'dest_city'    => $open_offer->dest_city,
                            'dest_country' => $open_offer->dest_country ?? '',
                            'arrival_date' => $open_offer->arrival_date,
                            'university'   => $open_offer->university ?? '',
                            'course'       => $open_offer->course ?? '',
                            'description'  => $open_offer->description ?? '',
                            'status'       => $open_offer->status,
                        ];
                    }
                }
            }
        }

        $has_newbie_role = ( $active_match_newbie || $open_request || $pending_offer_for_newbie );

        if ( ! $has_buddy_role && ! $has_newbie_role ) {
            return self::alert(
                'You are not currently an active buddy and have no active buddy request. ' .
                '<a href="' . esc_url( get_permalink( get_option( 'gma_page_become' ) ) ) . '">Become a buddy</a> or ' .
                '<a href="' . esc_url( get_permalink( get_option( 'gma_page_request' ) ) ) . '">request a buddy</a>.',
                'info'
            );
        }

        $active_match_initiated_by = '';
        if ( $active_match_newbie ) {
            $active_match_initiated_by = $active_match_newbie->initiated_by ?? '';
        }

        ob_start();
        include GMA_BUDDY_DIR . 'public/views/status.php';
        $out .= ob_get_clean();

        return $out;
    }

    // ── [gma_buddy_guide] ─────────────────────────────────────────────────────

    public static function render_guide(): string {
        ob_start();
        include GMA_BUDDY_DIR . 'public/views/guide.php';
        return ob_get_clean();
    }

    // ── Shared helper ─────────────────────────────────────────────────────────

    public static function alert( string $message, string $type = 'info' ): string {
        $icons = [
            'success' => '&#10003;',
            'error'   => '&#10007;',
            'warning' => '&#9888;',
            'info'    => '&#8505;',
        ];
        $icon = $icons[ $type ] ?? $icons['info'];
        return sprintf(
            '<div class="gma-alert gma-alert-%s" role="alert">%s %s</div>',
            esc_attr( $type ),
            $icon,
            wp_kses_post( $message )
        );
    }


    /**
     * Render a read-only HTML table of a newbie's saved request details.
     * Used by render_request() for the pending and awaiting_response display states.
     */
    private static function request_details_list( object $req ): string {
        $rows = '';
        $city = esc_html( $req->dest_city . ( ! empty( $req->dest_country ) ? ', ' . $req->dest_country : '' ) );
        $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;white-space:nowrap">Destination</td>'
               . '<td style="padding:4px 0"><strong>' . $city . '</strong></td></tr>';
        if ( ! empty( $req->arrival_date ) ) {
            $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Arrival</td>'
                   . '<td style="padding:4px 0">' . esc_html( date_i18n( 'j F Y', strtotime( $req->arrival_date ) ) ) . '</td></tr>';
        }
        if ( ! empty( $req->mobile ) ) {
            $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Mobile</td>'
                   . '<td style="padding:4px 0">' . esc_html( $req->mobile ) . '</td></tr>';
        }
        $married  = isset( $req->is_married )   ? ( $req->is_married   ? 'Married' : 'Single' ) : '';
        $children = isset( $req->has_children ) ? ( $req->has_children ? 'Has children' : 'No children' ) : '';
        $family   = implode( ', ', array_filter( [ $married, $children ] ) );
        if ( $family ) {
            $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Family</td>'
                   . '<td style="padding:4px 0">' . esc_html( $family ) . '</td></tr>';
        }
        if ( ! empty( $req->university ) && strtolower( $req->university ) !== 'na' ) {
            $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">University</td>'
                   . '<td style="padding:4px 0">' . esc_html( $req->university ) . '</td></tr>';
            if ( ! empty( $req->course ) ) {
                $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151">Course</td>'
                       . '<td style="padding:4px 0">' . esc_html( $req->course ) . '</td></tr>';
            }
        }
        if ( ! empty( $req->description ) ) {
            $rows .= '<tr><td style="padding:4px 12px 4px 0;font-weight:700;color:#374151;vertical-align:top">Your note</td>'
                   . '<td style="padding:4px 0"><em>' . esc_html( $req->description ) . '</em></td></tr>';
        }
        return '<table style="font-size:14px;border-collapse:collapse;width:100%;max-width:520px">'
             . '<tbody>' . $rows . '</tbody></table>';
    }
}
