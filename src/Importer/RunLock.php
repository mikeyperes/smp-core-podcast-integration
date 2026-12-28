<?php
/** Serialize requests and reserve the site between batches of one run. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** The connection lock dies with PHP and an abandoned reservation expires automatically. */
final class RunLock {
    private const LEASE = 'smp_podcast_import_active';

    /** Protect the read, claim, write and checkpoint as one exclusive operation. */
    public static function execute( string $token, callable $operation ): array {
        global $wpdb;
        $name = 'smp_import_' . md5( $wpdb->prefix );
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) {
            throw new AjaxFailure( 'Another import is running.' );
        }
        try {
            $owner = get_transient( self::LEASE );
            if ( $owner && $token !== $owner ) {
                throw new AjaxFailure( 'Another import is running. Retry after it finishes.' );
            }
            $result = $operation();
            if ( $result['done'] ) {
                delete_transient( self::LEASE );
            } else {
                set_transient( self::LEASE, $token, 120 );
            }
            return $result;
        } finally {
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
        }
    }
}
