<?php
/** Expire per-user previews and run checkpoints without autoloading data. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Keep the latest report separate from subsequent read-only scans. */
final class RunStore {
    public const CLEANUP = 'smp_core_podcast_integration_expire_checkpoint';

    /** Only confirmed data must survive an object cache eviction. */
    private static function durable( string $part ): bool {
        return in_array( $part, [ 'run', 'last', 'receipt' ], true ) || str_starts_with( $part, 'items_' );
    }

    /** Expire only plugin-owned options, rechecking the deadline after any intervening progress. */
    public static function expire( string $key ): void {
        if ( ! preg_match( '/^smp_import_[a-f0-9]{64}$/D', $key ) ) {
            return;
        }
        $entry = get_option( $key, [] );
        if ( ! isset( $entry['expires'] ) ) {
            return;
        }
        if ( $entry['expires'] <= time() ) {
            delete_option( $key );
        } elseif ( ! wp_next_scheduled( self::CLEANUP, [ $key ] ) ) {
            wp_schedule_single_event( $entry['expires'], self::CLEANUP, [ $key ] );
        }
    }

    /** Bind private snapshots to this operator, source, data set and structure. */
    public function __construct( private string $scope ) {}

    /** Keep keys short enough for database-backed transients. */
    private function key( string $part ): string {
        return 'smp_import_' . hash( 'sha256', $this->scope . ':' . get_current_user_id() . ':' . $part );
    }

    /** Stop before further changes if a checkpoint cannot be recovered. */
    public function save( string $part, array $value, int $ttl = 900 ): void {
        $key = $this->key( $part );
        // Summary: persist the cursor, reviewed items, row receipts and last report outside the transient cache.
        // Issue: with an external object cache a purge can remove a confirmed import long before its deadline.
        // Solution: use non-autoloaded options with explicit deadlines, keeping previews short-lived.
        // Test: import-engine.php flushes the complete fixture cache between steps and after completion.
        if ( self::durable( $part ) ) {
            $entry = [ 'expires' => time() + $ttl, 'value' => $value ];
            if ( ! update_option( $key, $entry, false ) && get_option( $key ) != $entry ) {
                throw new AjaxFailure( 'Could not save the import checkpoint.' );
            }
            if ( ! wp_next_scheduled( self::CLEANUP, [ $key ] ) ) {
                wp_schedule_single_event( $entry['expires'], self::CLEANUP, [ $key ] );
            }
            delete_transient( $key );
            return;
        }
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
        $key = $this->key( $part );
        if ( self::durable( $part ) ) {
            $entry = get_option( $key, [] );
            if ( isset( $entry['expires'] ) ) {
                if ( $entry['expires'] <= time() ) {
                    $this->clear( $part );
                    return [];
                }
                return $entry['value'];
            }
        }
        // Existing in-flight transients are readable until their next successful checkpoint.
        return get_transient( $key ) ?: [];
    }

    /** Consume short-lived approvals and support cleanup of fixture state. */
    public function clear( string $part ): void {
        $key = $this->key( $part );
        if ( self::durable( $part ) ) {
            delete_option( $key );
            \Hexa\PluginCore\WpCronTasks\WpCronTask::unschedule_hook( self::CLEANUP, [ $key ] );
        }
        delete_transient( $key );
    }
}
