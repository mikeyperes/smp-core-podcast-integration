<?php
/** Apply one confirmed row, rolling back database failures before continuing. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;
use RuntimeException;
use Throwable;

/** Isolate a single post and its related metadata, terms and relationships. */
final class Writer {
    /** Write only the approved changes and keep optional media failures visible. */
    public function write( Structure $structure, Record $record, array $plan ): array {
        $id = $plan['id'];
        $type = $structure->postType();
        $cap = get_post_type_object( $type )->cap;
        if ( $id ? ! current_user_can( 'edit_post', $id ) : ! current_user_can( $cap->create_posts ) ) {
            throw new RuntimeException( 'You cannot edit this record.' );
        }
        if ( ! $id && 'draft' !== $plan['publication'] && ! current_user_can( $cap->publish_posts ) ) {
            throw new RuntimeException( 'You cannot publish this record.' );
        }
        $fields = array_intersect_key( $record->values, $structure->definition()['columns'] );
        $fields = $id ? array_intersect_key( $fields, array_flip( array_column( $plan['changes'], 'field' ) ) )
            : array_filter( $fields, static fn( $v ) => '' !== trim( $v ) );
        $post = $other = $warnings = [];
        $image = '';
        foreach ( $fields as $field => $value ) {
            $target = $structure->target( $field );
            [ $kind, $name ] = explode( ':', $target, 2 );
            if ( 'post' === $kind ) {
                if ( 'post_status' !== $name ) {
                    // Summary: preserve literal punctuation when saving plain text.
                    // Issue: KSES encoded a bare ampersand and a correct draft failed its content readback.
                    // Solution: filter HTML when markup is present, leaving plain text byte-for-byte intact.
                    // Test: import-engine.php verifies a literal ampersand through a second scan.
                    $post[ $name ] = str_contains( $value, '<' ) ? wp_kses_post( $value ) : $value;
                }
            } elseif ( 'image' === $kind ) {
                $image = $value;
                unset( $fields[ $field ] );
            } elseif ( 'people' === $kind ) {
                try {
                    $other[ $target ] = People::resolve( $value );
                } catch ( Throwable $error ) {
                    $warnings[] = $error->getMessage();
                    unset( $fields[ $field ] );
                }
            } else {
                $other[ $target ] = $value;
            }
        }
        $changed = ! $id || $post || $other;
        $saved = $this->persist( $structure, $plan, $type, $post, $other, $fields );
        if ( $image ) {
            try {
                $thumbnail = Media::resolve( $image );
                if ( $thumbnail !== (int) get_post_thumbnail_id( $saved ) && ! set_post_thumbnail( $saved, $thumbnail ) ) {
                    throw new RuntimeException( 'Could not set the featured image.' );
                }
                $changed = true;
            } catch ( Throwable $error ) {
                $warnings[] = 'Image skipped. ' . $error->getMessage();
            }
        }
        return [ 'id' => $saved, 'status' => $id ? ( $changed ? 'updated' : 'skipped' ) : 'created', 'reason' => implode( ' ', $warnings ) ];
    }

    /** Commit the post only after a readback through the same mapped fields. */
    private function persist( Structure $structure, array $plan, string $type, array $post, array $other, array $fields ): int {
        global $wpdb;
        $id = $plan['id'];
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            throw new RuntimeException( 'Could not start a safe write.' );
        }
        try {
            if ( ! $id ) {
                $post += [ 'post_type' => $type, 'post_status' => $plan['publication'],
                    'meta_input' => $structure->initialMeta() + [ '_smp_import_key' => $plan['key'] ] ];
                $result = wp_insert_post( wp_slash( $post ), true );
            } elseif ( $post ) {
                $result = wp_update_post( wp_slash( [ 'ID' => $id ] + $post ), true );
            } else {
                $result = $id;
            }
            if ( ! $result || is_wp_error( $result ) ) {
                throw new RuntimeException( 'Could not save the record.' );
            }
            $id = (int) $result;
            if ( ! in_array( $plan['key'], get_post_meta( $id, '_smp_import_key', false ), true )
                && ! add_post_meta( $id, '_smp_import_key', $plan['key'] ) ) {
                throw new RuntimeException( 'Could not store the source identity.' );
            }
            foreach ( $other as $target => $value ) {
                FieldWriter::save( $id, $target, $value );
            }
            $remaining = $structure->differences( $structure->values( $id, array_keys( $fields ) ), $fields );
            if ( $remaining || get_post_status( $id ) !== $plan['publication'] ) {
                throw new RuntimeException( 'Could not verify ' . ( $remaining[0]['field'] ?? 'status' ) . '. Changes rolled back.' );
            }
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'Could not confirm the write. Scan again.' );
            }
            return $id;
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            if ( $id ) {
                clean_post_cache( $id );
                wp_cache_delete( $id, 'post_meta' );
            }
            throw $error;
        }
    }
}
