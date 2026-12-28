<?php
/** Accumulate the result of every row, including skipped and failed rows. */
namespace SMP\Podcast\Importer;

/** Present progress without returning private snapshots or unselected field data. */
final class Report {
    /** Initialize the ledger in source order with the operator's exact selection. */
    public static function start( array $plan, array $selected, array $description, string $token ): array {
        $run = [ 'token' => $token, 'source' => $description, 'rows' => [], 'pending' => [], 'done' => false,
            'totals' => [ 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0 ], 'processed' => 0 ];
        foreach ( $plan['rows'] as $row ) {
            $n = $row['row'];
            if ( isset( $selected[ $n ] ) ) {
                $run['pending'][] = $n;
                $status = 'pending';
            } else {
                $status = 'problems' === $row['status'] ? 'failed' : 'skipped';
                ++$run['totals'][ $status ];
            }
            $run['rows'][ $n ] = [
                'row' => $n, 'label' => $row['label'], 'status' => $status,
                'publication' => $row['publication'], 'reason' => $row['reason'] ?: ( 'skipped' === $status
                    ? ( 'unchanged' === $row['status'] ? 'Unchanged' : 'Not selected' ) : '' ), 'changes' => [],
            ];
        }
        return $run;
    }

    /** Limit intermediate replies to progress, returning the whole report on completion or reload. */
    public static function view( array $run, bool $full = false ): array {
        if ( ! $run ) {
            return [];
        }
        $run['total'] = count( $run['pending'] );
        unset( $run['pending'] );
        if ( $full || $run['done'] ) {
            $run['rows'] = array_values( $run['rows'] );
        } else {
            unset( $run['rows'] );
        }
        return $run;
    }
}
