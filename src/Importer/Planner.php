<?php
/** Apply the same classification and field comparison to preview and execution. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;

/** Produce a complete, deterministic plan without changing the site. */
final class Planner {
    /** Supply fixture readers for isolated tests, or read only this structure in WordPress. */
    public static function compare(
        Structure $structure, Dataset $data, string $scope, ?iterable $site = null, ?callable $values = null,
        ?array &$answers = null, bool $replay = false
    ): array {
        $values ??= [ $structure, 'values' ];
        $matches = $data->problem || ! $data->records ? [] : Matcher::resolve( $structure, $data, $site ?? $structure->records(), $scope );
        $totals = [ 'new' => 0, 'changed' => 0, 'unchanged' => 0, 'problems' => 0 ];
        $rows = $reasons = $requests = [];
        foreach ( $data->records as $n => $record ) {
            $match = $matches[ $n ] ?? [];
            $id = $match['id'] ?? 0;
            $label = $record->values[ $structure->heading() ] ?? '';
            $reason = $data->problem ?: $record->error;
            if ( ! $reason ) {
                $reason = '' === trim( $label ) || '' === $record->identity ? 'Missing ' . $structure->heading()
                    : ( $match['reason'] ?: $structure->validate( $record->values ) );
            }
            $reasons[ $n ] = $reason;
            if ( ! $reason && null !== $answers ) {
                $link = $record->imageRequest( $structure, $id );
                if ( $link ) {
                    $requests[ $n ] = VideoImage::page( $link );
                }
            }
        }
        // Summary: keep a single answer per video throughout a scan.
        // Issue: a later watch response could invalidate a previously reviewed import.
        // Solution: deduplicate eligible requests and replay the saved answers during confirmation.
        // Test: import-changes.php changes the remote answer after scan and counts requests.
        if ( $requests && ! $replay ) {
            $answers += VideoImage::lookup( array_diff( array_unique( $requests ), array_keys( $answers ) ) );
        }
        foreach ( $data->records as $n => $record ) {
            $match = $matches[ $n ] ?? [];
            $id = $match['id'] ?? 0;
            $label = $record->values[ $structure->heading() ] ?? '';
            $reason = $reasons[ $n ];
            if ( isset( $requests[ $n ] ) ) {
                $record->applyImage( $answers[ $requests[ $n ] ] ?? [ 'warning' => 'Image selection changed. Scan again.' ] );
            }
            // Keep the verification digest on the private record, outside the browser response.
            $choice = $record->imageChoice;
            unset( $choice['digest'] );
            $changes = [];
            $state = $reason ? 'problems' : 'new';
            if ( ! $reason && $id ) {
                $current = $values( $id, array_keys( $record->values ) );
                $changes = $structure->differences( $current, $record->values );
                // Summary: distinguish removed values from unused optional columns.
                // Issue: ignoring every blank hid source removals.
                // Solution: acknowledge a previously supplied cell once and keep editorial data.
                // Test: import-changes.php empties image and text cells and scans again.
                $known = get_post_meta( $id, '_smp_import_fields_' . $match['key'], true ) ?: [];
                foreach ( $record->values as $field => $value ) {
                    if ( '' === trim( $value ) && in_array( $field, $known, true ) && '' !== (string) ( $current[ $field ] ?? '' ) ) {
                        $changes[] = [ 'field' => $field, 'site' => $current[ $field ], 'source' => '', 'keep' => true ];
                    }
                }
                $state = $changes ? 'changed' : 'unchanged';
            }
            ++$totals[ $state ];
            $rows[] = [
                'row' => $n, 'label' => $label ?: $record->context, 'status' => $state,
                'reason' => $reason, 'changes' => $changes, 'id' => $id, 'key' => $match['key'] ?? '',
                'publication' => $id ? $match['status'] : $structure->status( $record->values ),
            ] + ( $choice ? [ 'imageChoice' => $choice ] : [] );
        }
        return [ 'totals' => $totals, 'rows' => $rows, 'problem' => $data->problem ];
    }
}
