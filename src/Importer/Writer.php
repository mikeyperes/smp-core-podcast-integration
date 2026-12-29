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
        $kept = array_column( array_filter( $plan['changes'] ?? [], static fn( $change ) => ! empty( $change['keep'] ) ), 'field' );
        $fields = array_diff_key( $fields, array_flip( $kept ) );
        $post = $other = $warnings = [];
        $images = $partial = [];
        $report = new RowResult();
        if ( isset( $record->imageChoice['warning'] ) ) {
            $warnings[ $record->imageChoice['field'] ] = $record->imageChoice['warning'];
        }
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
                $images[ $field ] = $value;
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
                        $partial[] = $field;
                    }
                    unset( $fields[ $field ] );
                }
            }
        }
        $changed = ! $id || $post || $other || $kept;
        $report->kept = $kept;
        $saved = $this->persist(
            $structure, $plan, $type, $post, $other, $fields, $warnings, $partial, $report, $images, $record->values
        );
        foreach ( $images as $field => $url ) {
            $origin = $field === ( $record->imageChoice['field'] ?? '' ) ? $record->imageChoice : [];
            $thumbnail = $before = 0;
            $added = false;
            try {
                $key = $structure->imageFields()[ $field ];
                $before = Media::assigned( $saved, $key );
                $thumbnail = Media::resolve( $url, $added, $before, $origin );
                Media::assign( $saved, $key, $thumbnail, $url, $origin );
                $changed = true;
                $report->fields[ $field ] = (string) wp_get_attachment_url( $thumbnail );
            } catch ( Throwable $error ) {
                $warnings[ $field ] = 'Image skipped. ' . $error->getMessage();
            }
            $report->asset( $field, $url, $thumbnail, $added, $warnings[ $field ] ?? '', $before, $origin );
        }
        $status = $id ? ( $changed ? 'updated' : 'skipped' ) : 'created';
        $details = $report->details( $saved );
        if ( $images ) {
            RowReceipt::save( $plan, $saved, $warnings, $details, $status );
        }
        return [ 'id' => $saved, 'status' => $status, 'warning' => (bool) $warnings, 'reason' => implode( ' ', $warnings ) ] + $details;
    }

    /** Commit the post only after a readback through the same mapped fields. */
    private function persist(
        Structure $structure, array $plan, string $type, array $post, array $other, array $fields,
        array $pending, array $partial, RowResult $report, array $images, array $incoming
    ): int {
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
            // Only retain field names. Absent columns do not acknowledge a removal.
            $marker = '_smp_import_fields_' . $plan['key'];
            $known = get_post_meta( $id, $marker, true ) ?: [];
            // A video-derived value never counts as a source cell that was later emptied.
            if ( isset( $plan['imageChoice']['page'] ) ) {
                $incoming[ $plan['imageChoice']['field'] ] = '';
            }
            $supplied = array_keys( array_filter( $incoming, static fn( $v ) => '' !== trim( $v ) ) );
            update_post_meta( $id, $marker, array_values( array_unique( array_merge( array_diff( $known, array_keys( $incoming ) ), $supplied ) ) ) );
            foreach ( $other as $target => $value ) {
                FieldWriter::save( $structure, $id, $target, $value );
            }
            // Summary: report saved values, including the valid subset of optional references.
            // Issue: the previous result discarded the verified values and all relationship IDs.
            // Solution: reuse the transactional readback and let each field owner describe its objects.
            // Test: import-live.php checks the values and related objects after recovery.
            $values = $structure->values( $id, array_merge( array_keys( $fields ), $partial ) );
            $remaining = $structure->differences( $values, $fields );
            if ( $remaining || get_post_status( $id ) !== $plan['publication'] ) {
                throw new RuntimeException( 'Could not verify ' . ( $remaining[0]['field'] ?? 'status' ) . '. Changes rolled back.' );
            }
            foreach ( $values as $field => $value ) {
                $structure->reportField( $report, $cache, $id, $field, $value );
            }
            // Summary: include implicit classifications in the same row result.
            // Issue: a save hook can assign defaults without a corresponding source column.
            // Solution: read the row's touched taxonomies once after all field writes.
            // Test: import-live.php covers automatic assignments alongside explicit tags.
            foreach ( $cache->assignedTaxonomies( $id ) as $taxonomy ) {
                $report->taxonomy( $id, $taxonomy, $cache );
            }
            $details = $report->details( $id );
            foreach ( $images as $field => $source ) {
                $pending[ $field ] = 'Image processing interrupted. Scan again to retry it.';
                $details['assets'][] = [ 'field' => $field, 'source' => $source, 'status' => 'skipped', 'reason' => $pending[ $field ] ];
            }
            RowReceipt::save( $plan, $id, $pending, $details );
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
