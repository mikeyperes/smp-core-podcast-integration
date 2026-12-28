<?php
/** Translate the exact header row into neutral records, using declared aliases. */
namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Importer\{Dataset, Record};
use SMP\Podcast\Importer\Structures\Structure;

/** Keep the source's column and row-number rules outside the importer. */
final class SheetRecords {
    /** Reject missing or repeated headings before scanning any site records. */
    public static function map( Structure $structure, iterable $rows ): Dataset {
        $columns = $structure->definition()['columns'];
        $result = new Dataset( [] );
        $headers = null;
        foreach ( $rows as $number => $cells ) {
            if ( null === $headers ) {
                $headers = SheetHeaders::canonical( $cells, $structure->aliases() );
                $mapped = array_intersect( $headers, array_keys( $columns ) );
                $missing = array_diff( array_keys( array_filter( $columns ) ), $headers );
                $duplicates = array_keys( array_filter( array_count_values( $mapped ), static fn( $n ) => $n > 1 ) );
                $result->problem = $missing ? 'Missing required column: ' . implode( ', ', $missing )
                    : ( $duplicates ? 'Duplicate column: ' . implode( ', ', $duplicates ) : '' );
                $id = array_search( 'ID', $headers, true );
                continue;
            }
            if ( ! array_filter( $cells, 'strlen' ) ) {
                continue;
            }
            $row = [];
            foreach ( $mapped as $position => $field ) {
                $row[ $field ] = trim( $cells[ $position ] ?? '' );
            }
            $external = false === $id ? '' : trim( $cells[ $id ] ?? '' );
            $result->records[ $number ] = new Record(
                $number, '' !== $external ? 'id:' . $external : $structure->identityKey( $row ), $row,
                count( $cells ) === count( $headers ) ? '' : 'Wrong number of columns.',
                ( $headers[0] ?? '' ) . ': ' . ( $cells[0] ?? '' )
            );
        }
        if ( null === $headers ) {
            $result->problem = 'No header row found.';
        }
        return $result;
    }
}
