<?php
/** Persist structure-declared fields using WordPress and Core storage. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;
use RuntimeException;

/** Write one field at a time and verify the result through the structure reader. */
final class FieldWriter {
    /** Resolve names as terms, including hierarchical categories. */
    private static function terms( int $id, string $taxonomy, string $value ): void {
        $ids = [];
        foreach ( array_filter( array_map( 'trim', preg_split( '/[,|]/', $value ) ), 'strlen' ) as $name ) {
            $term = term_exists( $name, $taxonomy ) ?: wp_insert_term( $name, $taxonomy );
            if ( is_wp_error( $term ) ) {
                throw new RuntimeException( 'Could not save term ' . $name . '.' );
            }
            $ids[] = (int) $term['term_id'];
        }
        if ( ! $ids || is_wp_error( wp_set_object_terms( $id, $ids, $taxonomy ) ) ) {
            throw new RuntimeException( 'Could not assign terms.' );
        }
    }

    /** Defer post columns to the single insert or update that owns the post. */
    public static function save( Structure $structure, int $id, string $target, mixed $value ): void {
        [ $kind, $key ] = explode( ':', $target, 2 );
        switch ( $kind ) {
            case 'meta':
                update_post_meta( $id, $key, wp_slash( $value ) );
                break;
            case 'terms':
                self::terms( $id, $key, $value );
                break;
            default:
                // Summary: dispatch nonstandard writes to the registered structure.
                // Issue: domain-specific destinations previously required engine changes.
                // Solution: delegate through the same extension point used by third-party structures.
                // Test: import-extension.php defines a new destination entirely in a fixture.
                $structure->writeField( $id, $kind, $key, $value );
        }
    }
}
