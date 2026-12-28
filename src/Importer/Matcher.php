<?php
/** Resolve stable identities and reject ambiguous input before planning a write. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;

/** Index both sides once, including collisions between weak and strong matches. */
final class Matcher {
    /** Return one unique candidate or an explanation for every source row. */
    public static function resolve( Structure $structure, Dataset $data, iterable $site, string $scope ): array {
        $index = $primary = $states = $frequency = $primaryCounts = $matches = $used = [];
        foreach ( $site as $id => $values ) {
            $keys = $structure->keys( $values );
            $primary[ $id ] = $keys[0] ?? '';
            $states[ $id ] = $values['_status'] ?? 'draft';
            foreach ( array_merge( $values['_keys'] ?? [], $keys ) as $key ) {
                $index[ $key ][] = $id;
            }
        }
        foreach ( $data->records as $n => $record ) {
            $keys = $structure->keys( $record->values );
            $stable = 'source:' . hash( 'sha256', serialize( [ $scope, $structure->definition()['id'], $record->identity ] ) );
            $all = array_merge( [ $stable ], $keys );
            // Summary: count a fallback only when at least one row needs it.
            // Issue: different interviews with distinct strong IDs can share the same title.
            // Solution: track primary keys separately, without weakening duplicate ID checks.
            // Test: scan-episodes.php covers distinct videos, missing IDs and repeated IDs.
            foreach ( array_slice( $all, 0, 2 ) as $key ) {
                $primaryCounts[ $key ] = true;
            }
            foreach ( $all as $key ) {
                $frequency[ $key ] = 1 + ( $frequency[ $key ] ?? 0 );
            }
            $ids = [];
            foreach ( $all as $position => $key ) {
                $candidates = $index[ $key ] ?? [];
                // A weak title cannot join two different videos.
                if ( $position > 1 ) {
                    $candidates = array_values( array_filter( $candidates, static fn( $id ) => $primary[ $id ] === $key ) );
                }
                // Summary: keep stronger identities first but refuse conflicting matches.
                // Issue: an external ID and a reassigned video could name two different posts.
                // Solution: collect every eligible candidate before deciding whether the match is unique.
                // Test: scan-episodes.php covers an external key conflicting with another video.
                $ids = array_values( array_unique( array_merge( $ids, $candidates ) ) );
            }
            $id = 1 === count( $ids ) ? $ids[0] : 0;
            if ( $id ) {
                $used[ $id ] = 1 + ( $used[ $id ] ?? 0 );
            }
            $matches[ $n ] = [ 'id' => $id, 'key' => $stable, 'keys' => $all,
                'status' => $states[ $id ] ?? '', 'reason' => count( $ids ) > 1 ? 'Multiple site matches' : '' ];
        }
        foreach ( $matches as &$match ) {
            foreach ( $match['keys'] as $key ) {
                if ( $frequency[ $key ] > 1 && isset( $primaryCounts[ $key ] ) ) {
                    $match['reason'] = 'Duplicate source entry';
                    break;
                }
            }
            if ( ! $match['reason'] && ( $used[ $match['id'] ] ?? 0 ) > 1 ) {
                $match['reason'] = 'Multiple rows match this record';
            }
        }
        return $matches;
    }
}
