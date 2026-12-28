<?php
/** Expire per-user previews and run checkpoints without autoloading data. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Keep the latest report separate from subsequent read-only scans. */
final class RunStore {
    /** Bind private snapshots to this operator, source, data set and structure. */
    public function __construct( private string $scope ) {}

    /** Keep keys short enough for database-backed transients. */
    private function key( string $part ): string {
        return 'smp_import_' . hash( 'sha256', $this->scope . ':' . get_current_user_id() . ':' . $part );
    }

    /** Stop before further changes if a checkpoint cannot be recovered. */
    public function save( string $part, array $value, int $ttl = 900 ): void {
        $key = $this->key( $part );
        if ( ! set_transient( $key, $value, $ttl ) && get_transient( $key ) != $value ) {
            throw new AjaxFailure( 'Could not save progress. Scan again.' );
        }
    }

    /** Resolve an issued ticket without trusting row data from a browser. */
    public function requireTicket( string $part, string $token ): array {
        $state = $this->read( $part );
        if ( ! $state || ! $token || ! hash_equals( $state['token'], $token ) ) {
            throw new AjaxFailure( 'Scan or review expired. Scan again.' );
        }
        return $state;
    }

    /** Load an optional report or preview. */
    public function read( string $part ): array {
        return get_transient( $this->key( $part ) ) ?: [];
    }

    /** Consume short-lived approvals and support cleanup of fixture state. */
    public function clear( string $part ): void {
        delete_transient( $this->key( $part ) );
    }
}
