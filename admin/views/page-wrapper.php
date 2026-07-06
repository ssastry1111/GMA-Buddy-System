<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap gma-admin-wrap">
    <h1>
        <span class="dashicons dashicons-groups"></span>
        GMA Buddy System
    </h1>

    <?php if ( isset( $_GET['notice'] ) ) : ?>
        <?php $n = sanitize_key( $_GET['notice'] ); ?>
        <?php if ( $n === 'assigned' ) : ?>
            <div class="notice notice-success is-dismissible"><p>&#10003; Buddy assigned successfully. An email has been sent to the buddy for confirmation.</p></div>
        <?php elseif ( $n === 'released' ) : ?>
            <div class="notice notice-success is-dismissible"><p>&#10003; Match released. Both parties have been notified by email.</p></div>
        <?php elseif ( $n === 'error' ) : ?>
            <div class="notice notice-error is-dismissible"><p>&#10007; Something went wrong. Please try again.</p></div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ( isset( $_GET['saved'] ) && $_GET['saved'] === '1' ) : ?>
        <div class="notice notice-success is-dismissible"><p>&#10003; Settings saved.</p></div>
    <?php endif; ?>

    <nav class="nav-tab-wrapper gma-tabs">
        <?php foreach ( $tabs as $slug => $label ) : ?>
            <a href="<?php echo esc_url( add_query_arg( [ 'page' => 'gma-buddies', 'tab' => $slug ], admin_url( 'admin.php' ) ) ); ?>"
               class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html( $label ); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="gma-tab-content">
        <?php
        $view_file = GMA_BUDDY_DIR . "admin/views/tab-{$tab}.php";
        if ( file_exists( $view_file ) ) {
            include $view_file;
        } else {
            echo '<p>Tab not found.</p>';
        }
        ?>
    </div>
</div>
