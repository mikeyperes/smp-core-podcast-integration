<?php
/** Verify the actual action registrations reject unauthorized requests before any read. */
use SMP\Podcast\Admin\OperationsController;

( static function (): void {
    $previous = $GLOBALS['test_actions_registered'];
    ( new OperationsController() )->register();
    foreach ( [ 'scan_sheet', 'import' ] as $suffix ) {
        $actions = $GLOBALS['test_actions_registered'][ 'wp_ajax_smp_core_podcast_integration_' . $suffix ];
        $callback = end( $actions )['callback'];
        $GLOBALS['test_current_user_can'] = false;
        import_rejects( $callback, 'Permission denied', $suffix . ' requires the dashboard capability' );
        $GLOBALS['test_current_user_can'] = true;
        $_POST['nonce'] = 'wrong';
        import_rejects( $callback, 'Security check failed', $suffix . ' rejects a bad security token' );
        unset( $_POST['nonce'] );
    }
    $GLOBALS['test_actions_registered'] = $previous;
} )();
