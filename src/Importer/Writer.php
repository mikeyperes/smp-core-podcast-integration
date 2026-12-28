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
        $image = $imageField = '';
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
                $imageField = $field;
                unset( $fields[ $field ] );
            } else {
                try {
                    $other[ $target ] = $structure->prepareField( $target, $value );
                } catch ( FieldWarning $error ) {
                    // Summary: keep the verified subset on a new record when one link fails.
                    // Issue: one missing target discarded all valid links in the same list.
                    // Solution: a draft has no prior values to protect, but updates keep the entire existing field.
                    // Test: import-combined.php checks mixed valid and missing links.
                    $warnings[ $field ] = $error->getMessage() . ( $id ? ' Existing links kept.' : '' );
                    if ( ! $id && $error->resolved ) {
                        $other[ $target ] = $error->resolved;
                    }
                    unset( $fields[ $field ] );
                }
            }
        }
        $changed = ! $id || $post || $other;
        $pending = $warnings;
        if ( $imageField ) {
            $pending[ $imageField ] = 'Image processing interrupted. Scan again to retry it.';
        }
        $saved = $this->persist( $structure, $plan, $type, $post, $other, $fields, $pending );
        if ( $image ) {
            try {
                $thumbnail = Media::resolve( $image );
                if ( $thumbnail !== (int) get_post_thumbnail_id( $saved ) && ! set_post_thumbnail( $saved, $thumbnail ) ) {
                    throw new RuntimeException( 'Could not set the featured image.' );
                }
                $changed = true;
            } catch ( Throwable $error ) {
                $warnings[ $imageField ] = 'Image skipped. ' . $error->getMessage();
            }
        }
        if ( $imageField && $warnings ) {
            RowReceipt::save( $plan, $saved, $warnings );
        }
        return [ 'id' => $saved, 'status' => $id ? ( $changed ? 'updated' : 'skipped' ) : 'created', 'reason' => implode( ' ', $warnings ) ];
    }

    /** Commit the post only after a readback through the same mapped fields. */
    private function persist( Structure $structure, array $plan, string $type, array $post, array $other, array $fields, array $pending ): int {
        global $wpdb;
        $id = $plan['id'];
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            throw new RuntimeException( 'Could not start a safe write.' );
        }
        $cache = new RowCache( $id, $type );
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
                FieldWriter::save( $structure, $id, $target, $value );
            }
            $remaining = $structure->differences( $structure->values( $id, array_keys( $fields ) ), $fields );
            if ( $remaining || get_post_status( $id ) !== $plan['publication'] ) {
                throw new RuntimeException( 'Could not verify ' . ( $remaining[0]['field'] ?? 'status' ) . '. Changes rolled back.' );
            }
            if ( $pending ) {
                RowReceipt::save( $plan, $id, $pending );
            }
            if ( false === $wpdb->query( 'COMMIT' ) ) {
                throw new RuntimeException( 'Could not confirm the write. Scan again.' );
            }
            return $id;
        } catch ( Throwable $error ) {
            $wpdb->query( 'ROLLBACK' );
            $cache->stop();
            $cache->rollback( $id, $type );
            RowReceipt::clear( $plan );
            throw $error;
        } finally {
            $cache->stop();
        }
    }
}
