<?php
/** Persist structure-declared fields using WordPress and Core storage. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\Fields\Field;
use SMP\Podcast\Content\EpisodeMetadata;
use SMP\Podcast\Frontend\EpisodeData;
use SMP\Podcast\Integrations\PowerPressSync;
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
    public static function save( int $id, string $target, mixed $value ): void {
        [ $kind, $key ] = explode( ':', $target, 2 );
        switch ( $kind ) {
            case 'meta':
                update_post_meta( $id, $key, wp_slash( $value ) );
                break;
            case 'terms':
                self::terms( $id, $key, $value );
                break;
            case 'season':
                $term = EpisodeMetadata::ensure_season( (int) $value );
                if ( is_wp_error( wp_set_object_terms( $id, [ $term ], $key ) ) ) {
                    throw new RuntimeException( 'Could not assign the season.' );
                }
                break;
            case 'audio':
                if ( ! EpisodeData::valid_audio_url( $value ) ) {
                    throw new RuntimeException( 'Check the audio file link.' );
                }
                update_post_meta( $id, 'audio', wp_slash( $value ) );
                PowerPressSync::sync_audio( $id );
                break;
            case 'people':
                $rows = 'profiles' === $key ? array_map( static fn( $person ) => [ 'profile' => $person ], $value ) : $value;
                Field::update( $key, $rows, $id );
                break;
            default:
                throw new RuntimeException( 'Unknown field destination.' );
        }
    }
}
