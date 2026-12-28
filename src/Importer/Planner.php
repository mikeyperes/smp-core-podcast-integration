<?php
/** Apply the same classification and field comparison to preview and execution. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;

/** Produce a complete, deterministic plan without changing the site. */
final class Planner {
    /** Supply fixture readers for isolated tests, or read only this structure in WordPress. */
    public static function compare( Structure $structure, Dataset $data, string $scope, ?iterable $site = null, ?callable $values = null ): array {
        $values ??= [ $structure, 'values' ];
        $matches = $data->problem || ! $data->records ? [] : Matcher::resolve( $structure, $data, $site ?? $structure->records(), $scope );
        $totals = [ 'new' => 0, 'changed' => 0, 'unchanged' => 0, 'problems' => 0 ];
        $rows = [];
        foreach ( $data->records as $n => $record ) {
            $match = $matches[ $n ] ?? [];
            $id = $match['id'] ?? 0;
            $label = $record->values[ $structure->heading() ] ?? '';
            $reason = $data->problem ?: $record->error;
            if ( ! $reason ) {
                $reason = '' === trim( $label ) || '' === $record->identity ? 'Missing ' . $structure->heading()
                    : ( $match['reason'] ?: $structure->validate( $record->values ) );
            }
            $changes = [];
            $state = $reason ? 'problems' : 'new';
            if ( ! $reason && $id ) {
                $changes = $structure->differences( $values( $id, array_keys( $record->values ) ), $record->values );
                $state = $changes ? 'changed' : 'unchanged';
            }
            ++$totals[ $state ];
            $rows[] = [
                'row' => $n, 'label' => $label ?: $record->context, 'status' => $state,
                'reason' => $reason, 'changes' => $changes, 'id' => $id, 'key' => $match['key'] ?? '',
                'publication' => $id ? $match['status'] : $structure->status( $record->values ),
            ];
        }
        return [ 'totals' => $totals, 'rows' => $rows, 'problem' => $data->problem ];
    }
}
