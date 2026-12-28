<?php
/** Track WordPress objects touched by a single transaction, including hook side effects. */
namespace SMP\Podcast\Importer;

/** Invalidate only the affected object keys and dependent query generations. */
final class RowCache {
    private bool $watching = true;
    private array $posts = [];
    private array $terms = [];
    private array $created = [];
    private array $assignments = [];
    private const HOOKS = [
        'clean_term_cache' => [ 'terms', 2 ],
        'create_term' => [ 'created', 3 ],
        'set_object_terms' => [ 'assigned', 4 ],
        'wp_insert_post' => [ 'post', 2 ],
        'added_post_meta' => [ 'metadata', 2 ],
        'updated_post_meta' => [ 'metadata', 2 ],
        'deleted_post_meta' => [ 'metadata', 2 ],
    ];

    /** Include the known target even if a write fails before WordPress fires any hooks. */
    public function __construct( int $id, string $type ) {
        if ( $id ) {
            $this->posts[ $id ] = $type;
        }
        foreach ( self::HOOKS as $hook => [ $method, $arguments ] ) {
            add_action( $hook, [ $this, $method ], 1, $arguments );
        }
    }

    /** Stop watching before cleanup, which itself emits cache hooks. */
    public function stop(): void {
        if ( ! $this->watching ) {
            return;
        }
        $this->watching = false;
        foreach ( self::HOOKS as $hook => [ $method ] ) {
            remove_action( $hook, [ $this, $method ], 1 );
        }
    }

    /** Capture created terms before further field handling can fail. */
    public function created( int $id, int $taxonomyId, string $taxonomy ): void {
        $this->created[ $taxonomy ][ $id ] = true;
        $this->terms( [ $id ], $taxonomy );
    }

    /** Distinguish insertions from ordinary term cache invalidations during this write. */
    public function wasCreated( string $taxonomy, int $id ): bool {
        return isset( $this->created[ $taxonomy ][ $id ] );
    }

    /** Track taxonomies touched by save hooks, including defaults absent from the input. */
    public function assigned( int $id, mixed $terms, array $termIds, string $taxonomy ): void {
        $this->assignments[ $id ][ $taxonomy ] = true;
    }

    /** Limit automatic assignments to the imported object, excluding other hook activity. */
    public function assignedTaxonomies( int $id ): array {
        return array_keys( $this->assignments[ $id ] ?? [] );
    }

    /** Include both removed and newly assigned terms whose counts changed. */
    public function terms( array $ids, string $taxonomy ): void {
        foreach ( $ids as $id ) {
            $this->terms[ $taxonomy ][ (int) $id ] = true;
        }
    }

    /** Include revisions and inserts that disappear from SQL on rollback. */
    public function post( int $id, \WP_Post $post ): void {
        $this->posts[ $id ] = $post->post_type;
    }

    /** Track any secondary post modified by a WordPress field hook. */
    public function metadata( mixed $metaId, int $id ): void {
        $this->posts[ $id ] ??= (string) get_post_type( $id );
    }

    /** Discard provisional values only after the database has been rolled back. */
    public function rollback( int $id, string $type ): void {
        // Summary: evict cached transaction data, including created term IDs and relationships.
        // Issue: database rollback alone left persistent caches serving values that no longer existed.
        // Solution: use recorded IDs instead of rediscovering rolled-back inserts from the database.
        // Test: import-rollback.php and the live draft rollback compare both WordPress and SQL reads.
        if ( $id ) {
            $this->posts[ $id ] = $type;
        }
        foreach ( $this->posts as $postId => $postType ) {
            wp_cache_delete( $postId, 'posts' );
            wp_cache_delete( $postId, 'post_meta' );
            wp_cache_delete( 'post_parent:' . $postId, 'posts' );
            if ( $postType ) {
                clean_object_term_cache( $postId, $postType );
            }
        }
        foreach ( $this->terms as $taxonomy => $ids ) {
            foreach ( array_keys( $ids ) as $termId ) {
                wp_cache_delete( $termId, 'term_meta' );
            }
            clean_term_cache( array_keys( $ids ), $taxonomy );
        }
        wp_cache_set_posts_last_changed();
        wp_cache_set_terms_last_changed();
    }
}
