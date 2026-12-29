<?php
/** Accumulate the result of every row, including skipped and failed rows. */
namespace SMP\Podcast\Importer;

/** Present progress without returning private snapshots or unselected field data. */
final class Report {
    /** Keep row numbers local to each section and checkpoint one global ordered queue. */
    public static function start( array $sections, array $selected, string $token ): array {
        $run = [ 'token' => $token, 'sections' => [], 'pending' => [], 'done' => false, 'processed' => 0 ];
        foreach ( $sections as $id => $plan ) {
            $part = [ 'source' => $plan['source'], 'problem' => $plan['problem'], 'rows' => [],
                'totals' => [ 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0 ],
                'total' => 0, 'processed' => 0 ];
            foreach ( $plan['rows'] as $row ) {
                $n = $row['row'];
                if ( ! empty( $row['imageChoice']['link'] ) ) {
                    $run['testLink'] ??= $row['imageChoice']['link'];
                }
                if ( isset( $selected[ $id . ':' . $n ] ) ) {
                    $run['pending'][] = [ $id, $n ];
                    ++$part['total'];
                    $status = 'pending';
                } else {
                    $status = 'problems' === $row['status'] ? 'failed' : 'skipped';
                    ++$part['totals'][ $status ];
                }
                $part['rows'][ $n ] = [
                    'row' => $n, 'label' => $row['label'], 'status' => $status, 'id' => $row['id'] ?? 0,
                    'publication' => $row['publication'], 'reason' => $row['reason'] ?: ( 'skipped' === $status
                        ? ( 'unchanged' === $row['status'] ? 'Unchanged' : 'Not selected' ) : '' ), 'changes' => [],
                ] + ( isset( $row['imageChoice'] ) ? [ 'imageChoice' => $row['imageChoice'] ] : [] );
            }
            $run['sections'][ $id ] = $part;
        }
        return $run;
    }

    /** Identify a queue entry by section and row without disclosing the private snapshot. */
    private static function entry( array $run, int $position ): ?array {
        if ( ! isset( $run['pending'][ $position ] ) ) {
            return null;
        }
        [ $section, $number ] = $run['pending'][ $position ];
        return [ 'section' => $section, 'row' => $run['sections'][ $section ]['rows'][ $number ] ];
    }

    /** Send one authoritative delta per step, with complete rows at start, reload and completion. */
    public static function view( array $run, bool $full = false ): array {
        // Summary: expose the finished and next rows with each checkpoint.
        // Issue: the operator saw only a counter until the entire run finished.
        // Solution: derive both entries from the locked cursor, including at section boundaries.
        // Test: import-live.php verifies deltas and restored rows.
        $run['total'] = count( $run['pending'] );
        $run['finished'] = self::entry( $run, $run['processed'] - 1 );
        $run['next'] = self::entry( $run, $run['processed'] );
        $run['current'] = $run['next']['section'] ?? null;
        unset( $run['pending'] );
        foreach ( $run['sections'] as &$part ) {
            $part['totals']['pending'] = $part['total'] - $part['processed'];
            if ( $full || $run['done'] || ! $run['processed'] ) {
                $part['rows'] = array_values( $part['rows'] );
            } else {
                unset( $part['rows'] );
            }
        }
        return $run;
    }
}
