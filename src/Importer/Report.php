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
                if ( isset( $selected[ $id . ':' . $n ] ) ) {
                    $run['pending'][] = [ $id, $n ];
                    ++$part['total'];
                    $status = 'pending';
                } else {
                    $status = 'problems' === $row['status'] ? 'failed' : 'skipped';
                    ++$part['totals'][ $status ];
                }
                $part['rows'][ $n ] = [
                    'row' => $n, 'label' => $row['label'], 'status' => $status,
                    'publication' => $row['publication'], 'reason' => $row['reason'] ?: ( 'skipped' === $status
                        ? ( 'unchanged' === $row['status'] ? 'Unchanged' : 'Not selected' ) : '' ), 'changes' => [],
                ];
            }
            $run['sections'][ $id ] = $part;
        }
        return $run;
    }

    /** Hide pending items and return the full ledger only on reload or completion. */
    public static function view( array $run, bool $full = false ): array {
        $run['total'] = count( $run['pending'] );
        $run['current'] = $run['pending'][ $run['processed'] ][0] ?? null;
        unset( $run['pending'] );
        foreach ( $run['sections'] as &$part ) {
            if ( $full || $run['done'] ) {
                $part['rows'] = array_values( $part['rows'] );
            } else {
                unset( $part['rows'] );
            }
        }
        return $run;
    }
}
