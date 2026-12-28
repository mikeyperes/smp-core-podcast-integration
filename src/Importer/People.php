<?php
/** Resolve named people against the profile provider, never foreign numeric IDs. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Hosts;
use RuntimeException;

/** Require one match per person before replacing any relationship. */
final class People {
    /** Return ordered, unique profile IDs or a recoverable row warning. */
    public static function resolve( string $names, ?iterable $profiles = null ): array {
        $hosts = new Hosts();
        $index = [];
        foreach ( $profiles ?? $hosts->records() as $id => $row ) {
            foreach ( $hosts->keys( $row ) as $key ) {
                $index[ $key ][] = $id;
            }
        }
        $ids = [];
        foreach ( preg_split( '/[,|]/', $names ) as $name ) {
            $key = $hosts->keys( [ 'name' => $name ] )[0] ?? '';
            $matches = $index[ $key ] ?? [];
            if ( 1 !== count( $matches ) ) {
                throw new RuntimeException( ( $matches ? 'Multiple profiles for ' : 'Missing profile for ' ) . trim( $name ) . '. Existing links kept.' );
            }
            $ids[] = $matches[0];
        }
        return array_values( array_unique( $ids ) );
    }
}
