<?php
/** Bridge the interval between committing a row and persisting batch progress. */
namespace SMP\Podcast\Importer;

/** Keep a short-lived record of exactly which optional fields could not be saved. */
final class RowReceipt {
    /** Save warnings independently of the run checkpoint, scoped to one confirmed row. */
    public static function save( array $plan, int $id, array $warnings, array $details = [], string $status = '' ): void {
        if ( isset( $plan['attempt'] ) ) {
            ( new RunStore( $plan['attempt'] ) )->save( 'receipt', compact( 'id', 'warnings', 'details', 'status' ) + [ 'publication' => $plan['publication'] ], 86400 );
        }
    }

    /** Accept only the same source key, target and previously warned fields. */
    public static function recover( array $plan, array $now ): ?array {
        // Summary: distinguish a saved row with warnings from an unrelated concurrent edit.
        // Issue: an interruption before checkpointing reported a successful write as a conflict.
        // Solution: require the run-specific receipt and saved key before accepting residual changes.
        // Test: import-recovery.php interrupts the checkpoint after an image or person warning.
        $receipt = ( new RunStore( $plan['attempt'] ) )->read( 'receipt' );
        $id = $now['id'];
        if ( ! $receipt || ! $id || $id !== $receipt['id'] || $now['publication'] !== ( $receipt['publication'] ?? $plan['publication'] )
            || ! in_array( $now['status'], [ 'changed', 'unchanged' ], true )
            || ! in_array( $plan['key'], get_post_meta( $id, '_smp_import_key', false ), true ) ) {
            return null;
        }
        $differences = array_column( $now['changes'], 'field' );
        if ( array_diff( $differences, array_keys( $receipt['warnings'] ) ) ) {
            return null;
        }
        $warnings = array_intersect_key( $receipt['warnings'], array_flip( $differences ) );
        $status = ( $receipt['status'] ?? '' ) ?: ( $plan['id'] ? 'updated' : 'created' );
        return [ 'id' => $id, 'status' => $status, 'warning' => (bool) $warnings, 'reason' => implode( ' ', $warnings ) ] + ( $receipt['details'] ?? [] );
    }

    /** Remove the temporary receipt as soon as the corresponding checkpoint is durable. */
    public static function clear( array $plan ): void {
        if ( isset( $plan['attempt'] ) ) {
            ( new RunStore( $plan['attempt'] ) )->clear( 'receipt' );
        }
    }
}
