<?php
/** Collect verified field and object details without retaining private importer snapshots. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;

/** Shared report format for each structure and its registered destination kinds. */
final class RowResult {
    public array $fields = [];
    public array $kept = [];
    public array $assets = [];
    public array $people = [];
    public array $terms = [];
    private array $reported = [];

    /** Use WordPress addresses for both published records and editor previews. */
    public static function record( int $id ): array {
        $preview = 'publish' !== get_post_status( $id );
        return [
            'id' => $id, 'edit' => (string) get_edit_post_link( $id, 'raw' ), 'preview' => $preview,
            'url' => (string) ( $preview ? get_preview_post_link( $id ) : get_permalink( $id ) ),
        ];
    }

    /** Report each actual attachment, including files added before a later assignment failed. */
    public function asset( string $field, string $source, int $id, bool $added, string $reason = '', int $before = 0, array $origin = [] ): void {
        $asset = [ 'field' => $field, 'source' => $source, 'reason' => $reason, 'status' => 'skipped' ];
        if ( $id ) {
            $asset['status'] = $added ? 'added' : 'reused';
            $asset += Media::dimensions( $id ) + [
                'id' => $id, 'edit' => (string) get_edit_post_link( $id, 'raw' ),
                'url' => (string) wp_get_attachment_url( $id ),
                'thumbnail' => (string) wp_get_attachment_image_url( $id, 'thumbnail', true ),
            ];
        }
        if ( isset( $origin['page'] ) ) {
            $asset['page'] = $origin['page'];
            $asset['provider'] = $origin['provider'] ?? 'og:image';
        }
        if ( $before ) {
            $asset['previous'] = [ 'id' => $before, 'url' => (string) wp_get_attachment_url( $before ) ];
        }
        $this->assets[] = $asset;
    }

    /** Read only the derivatives WordPress actually generated, including custom sizes. */
    private static function sizes( int $id ): array {
        $sizes = [];
        foreach ( wp_get_attachment_metadata( $id )['sizes'] ?? [] as $name => $size ) {
            if ( empty( $size['file'] ) || empty( $size['width'] ) || empty( $size['height'] ) ) {
                continue;
            }
            $sizes[] = [
                'name' => $name, 'width' => (int) $size['width'], 'height' => (int) $size['height'],
                'url' => (string) wp_get_attachment_image_url( $id, $name ),
            ];
        }
        return $sizes;
    }

    /** Join the record's current attachments to this row's original media actions. */
    private static function images( Structure $type, int $id, array $actions ): array {
        $images = $skipped = $written = [];
        foreach ( $actions as $action ) {
            if ( empty( $action['id'] ) || ! empty( $action['reason'] ) ) {
                $skipped[] = $action;
            } else {
                $written[ $action['field'] ][ $action['id'] ] = $action;
            }
        }
        foreach ( $type->imageFields() as $field => $key ) {
            $ids = '' === $key ? [ get_post_thumbnail_id( $id ) ] : (array) get_post_meta( $id, $key, true );
            foreach ( array_unique( array_map( 'intval', $ids ) ) as $media ) {
                if ( ! $media || ! wp_attachment_is_image( $media ) ) {
                    continue;
                }
                $action = $written[ $field ][ $media ] ?? [];
                $saved = get_post_meta( $id, '_smp_image_source_' . $key, true );
                $provider = ( $saved['id'] ?? 0 ) === $media ? ( $saved['provider'] ?? 'Site image' ) : 'Site image';
                $images[] = Media::dimensions( $media ) + [
                    'field' => $field, 'id' => $media, 'status' => $action['status'] ?? 'unchanged',
                    'source' => $action['source'] ?? '', 'reason' => '',
                    'edit' => (string) get_edit_post_link( $media, 'raw' ), 'url' => (string) wp_get_attachment_url( $media ),
                    'thumbnail' => (string) wp_get_attachment_image_url( $media, 'thumbnail' ),
                    'page' => $action['page'] ?? '', 'provider' => $action['provider'] ?? $provider,
                    'previous' => $action['previous'] ?? null,
                    'display' => (string) wp_get_attachment_image_url( $media, 'medium' ), 'sizes' => self::sizes( $media ),
                ];
            }
        }
        return [ 'assets' => array_merge( $images, $skipped ), 'hasImages' => (bool) $images ];
    }

    /** Refresh public links and images without mutating the stored receipt or replaying its write. */
    public static function display( Structure $type, array $row ): array {
        // Summary: resolve media independently of changed fields.
        // Issue: unchanged photos and newly published addresses were absent from earlier receipts.
        // Solution: join by field and attachment ID on read, keeping only the action from the receipt.
        // Test: import-live.php exercises historical rows, unchanged media and public links.
        $id = (int) ( $row['record']['id'] ?? $row['id'] ?? 0 );
        if ( ! $id || ! get_post( $id ) || 'pending' === $row['status'] ) {
            return $row;
        }
        $row['record'] = self::record( $id );
        $row['publication'] = get_post_status( $id );
        foreach ( $row['people'] ?? [] as $index => $person ) {
            if ( ! empty( $person['id'] ) && get_post( $person['id'] ) ) {
                $row['people'][ $index ] = self::record( $person['id'] ) + $person;
            }
        }
        return self::images( $type, $id, $row['assets'] ?? [] ) + $row;
    }

    /** Keep the relationship role even when two fields link to the same person. */
    public function person( string $field, int $id ): void {
        $this->people[] = self::record( $id ) + [ 'field' => $field, 'name' => get_post_field( 'post_title', $id, 'raw' ) ];
    }

    /** Capture assigned terms and distinguish those created in this transaction. */
    public function taxonomy( int $id, string $taxonomy, RowCache $cache ): void {
        if ( isset( $this->reported[ $taxonomy ] ) ) {
            return;
        }
        $this->reported[ $taxonomy ] = true;
        $terms = wp_get_object_terms( $id, $taxonomy );
        if ( is_wp_error( $terms ) ) {
            throw new \RuntimeException( 'Could not verify the assigned terms.' );
        }
        foreach ( $terms as $term ) {
            $this->terms[] = [
                'taxonomy' => $taxonomy, 'id' => (int) $term->term_id, 'name' => $term->name,
                'created' => $cache->wasCreated( $taxonomy, (int) $term->term_id ),
            ];
        }
    }

    /** Keep the same serializable result in the receipt, live reply and last report. */
    public function details( int $id ): array {
        return [ 'record' => self::record( $id ), 'kept' => $this->kept, 'fields' => $this->fields, 'assets' => $this->assets,
            'people' => $this->people, 'terms' => $this->terms ];
    }
}
