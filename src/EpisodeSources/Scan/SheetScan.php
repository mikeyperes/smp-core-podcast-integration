<?php
/** Build a request-local comparison of one saved podcast sheet and the site. */

namespace SMP\Podcast\EpisodeSources\Scan;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use SMP\Podcast\EpisodeSources\GoogleSheet;
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\EpisodeSources\SheetHeaders;

/** Coordinate the read-only scan without invoking the import or settings-save paths. */
final class SheetScan {
    /** The Core action checks capability and nonce. Only server-saved links are eligible. */
    public static function run( AjaxRequest $request ): array {
        if ( GoogleSheet::ID !== Registry::selected() ) {
            throw new AjaxFailure( 'Save Google Sheet as the source first.' );
        }
        $list = SheetHeaders::sheet( $request->text( 'sheet', '', 'post' ) );
        $link = GoogleSheet::link( $list['option'] );
        if ( '' === $link ) {
            throw new AjaxFailure( 'Save a sheet link first.' );
        }
        $structure = new $list['scanner']();
        $report = self::compare( $structure, $list['columns'], SheetHeaders::rows( $link ), $structure->records(), [ $structure, 'values' ] );
        if ( GoogleSheet::ID !== Registry::selected() || $link !== GoogleSheet::link( $list['option'] ) ) {
            throw new AjaxFailure( 'Source changed. Scan again.' );
        }
        return $report;
    }

    /** Keep source row numbers intact and reject ambiguous or missing columns before reading posts. */
    private static function read( array $columns, iterable $records ): array {
        $rows = [];
        $problem = '';
        $headers = null;
        foreach ( $records as $number => $cells ) {
            if ( null === $headers ) {
                $first = $cells[0] ?? '';
                $headers = array_intersect( $cells, array_keys( $columns ) );
                $check = SheetHeaders::compare( $columns, $cells );
                $missing = array_intersect( array_keys( array_filter( $columns ) ), $check['missing'] );
                $duplicates = array_keys( array_filter( array_count_values( $headers ), static fn( $count ) => $count > 1 ) );
                if ( $missing ) {
                    $problem = 'Missing required column: ' . implode( ', ', $missing );
                } elseif ( $duplicates ) {
                    $problem = 'Duplicate column: ' . implode( ', ', $duplicates );
                }
                continue;
            }
            if ( ! array_filter( $cells, 'strlen' ) ) {
                continue;
            }
            // Show the first source cell as context only. Never alias a missing header.
            if ( '' !== $problem ) {
                $rows[ $number ] = [ 'context' => '' !== $first && '' !== ( $cells[0] ?? '' ) ? $first . ': ' . $cells[0] : '' ];
                continue;
            }
            $row = [];
            foreach ( $headers as $position => $column ) {
                $row[ $column ] = $cells[ $position ] ?? '';
            }
            $rows[ $number ] = $row;
        }
        return [ $problem, $rows ];
    }

    /** Index the site's identifiers once, without fetching unrelated fields. */
    private static function matches( Structure $structure, array $rows, iterable $site ): array {
        $index = $primary = $frequency = $matches = $used = [];
        foreach ( $site as $id => $identity ) {
            $identifiers = $structure->keys( $identity );
            foreach ( $identifiers as $key ) {
                $index[ $key ][] = $id;
                $primary[ $id ] = $identifiers[0];
            }
        }
        foreach ( $rows as $number => $row ) {
            $identifiers = $structure->keys( $row );
            $strongest = $identifiers[0] ?? '';
            $frequency[ $strongest ] = 1 + ( $frequency[ $strongest ] ?? 0 );
            $matches[ $number ] = [ $strongest, [] ];
            // A fallback is safe only when at least one side lacks the stronger key.
            foreach ( $identifiers as $key ) {
                $ids = $index[ $key ] ?? [];
                if ( $key !== $strongest ) {
                    $ids = array_values( array_filter( $ids, static fn( $id ) => $primary[ $id ] === $key ) );
                }
                if ( $ids ) {
                    $matches[ $number ][1] = $ids;
                    if ( 1 === count( $ids ) ) {
                        $used[ $ids[0] ] = 1 + ( $used[ $ids[0] ] ?? 0 );
                    }
                    break;
                }
            }
        }
        return [ $matches, $frequency, $used ];
    }

    /** Only unique matches need a lookup of the remaining fields. */
    public static function compare( Structure $structure, array $columns, iterable $records, iterable $site, callable $values ): array {
        [ $problem, $rows ] = self::read( $columns, $records );
        $totals = [ 'new' => 0, 'changed' => 0, 'unchanged' => 0, 'problems' => 0 ];
        $results = [];
        $matches = [];
        if ( '' === $problem && $rows ) {
            [ $matches, $frequency, $used ] = self::matches( $structure, $rows, $site );
        }
        foreach ( $rows as $number => $row ) {
            $label = $row[ $structure->heading() ] ?? $row['context'] ?? '';
            [ $key, $ids ] = $matches[ $number ] ?? [ '', [] ];
            $reason = match ( true ) {
                '' !== $problem => $problem,
                '' === $label || '' === $key => 'Missing ' . $structure->heading(),
                $frequency[ $key ] > 1 => 'Duplicate sheet entry',
                count( $ids ) > 1 => 'Multiple site matches',
                $ids && $used[ $ids[0] ] > 1 => 'Multiple rows match this record',
                default => '',
            };
            $changes = [];
            $state = $reason ? 'problems' : 'new';
            if ( ! $reason && $ids ) {
                $changes = $structure->differences( $values( $ids[0], array_keys( $row ) ), $row );
                $state = $changes ? 'changed' : 'unchanged';
            }
            ++$totals[ $state ];
            $results[] = [ 'row' => $number, 'label' => $label, 'status' => $state, 'reason' => $reason, 'changes' => $changes ];
        }
        return [ 'totals' => $totals, 'rows' => $results, 'problem' => $problem ];
    }
}
