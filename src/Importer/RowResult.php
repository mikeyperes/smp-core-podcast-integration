<?php
/** Collect verified field and object details without retaining private importer snapshots. */
namespace SMP\Podcast\Importer;

/** Shared report format for each structure and its registered destination kinds. */
final class RowResult {
    public array $fields = [];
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
    public function asset( string $field, string $source, int $id, bool $added, string $reason = '' ): void {
        $asset = [ 'field' => $field, 'source' => $source, 'reason' => $reason, 'status' => 'skipped' ];
        if ( $id ) {
            $asset['status'] = $added ? 'added' : 'reused';
            $asset += [
                'id' => $id, 'edit' => (string) get_edit_post_link( $id, 'raw' ),
                'url' => (string) wp_get_attachment_url( $id ),
                'thumbnail' => (string) wp_get_attachment_image_url( $id, 'thumbnail', true ),
            ];
        }
        $this->assets[] = $asset;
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
        return [ 'record' => self::record( $id ), 'fields' => $this->fields, 'assets' => $this->assets,
            'people' => $this->people, 'terms' => $this->terms ];
    }
}
