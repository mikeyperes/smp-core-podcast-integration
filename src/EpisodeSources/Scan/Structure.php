<?php
/** Map one podcast sheet structure onto read-only WordPress records. */

namespace SMP\Podcast\EpisodeSources\Scan;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Keep row identity and field mapping independent for each structure. */
abstract class Structure {
    /** Label the structure in the selector and progress area. */
    abstract public function label(): string;

    /** Return the column used as a human-readable row label. */
    abstract public function heading(): string;

    /** Return the strongest matching key first, followed by safe fallback keys. */
    abstract public function keys( array $row ): array;

    /** Scope the search to this structure's content. */
    abstract protected function query(): array;

    /** Collect only the identity fields while indexing the site. */
    abstract protected function identity( \WP_Post $post ): array;

    /** Resolve one declared sheet column against a matched site record. */
    abstract protected function field( \WP_Post $post, string $column ): mixed;

    /** Normalize spacing and case for identity only, preserving the original values for display. */
    protected function name( string $value ): string {
        $value = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? $value );
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
    }

    /** Never include trashed posts, revisions or auto-drafts in matches. */
    public function records(): \Generator {
        $args = $this->query() + [
            'post_status' => [ 'publish', 'draft', 'private', 'pending', 'future' ],
            'posts_per_page' => 200, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
        ];
        $page = 1;
        do {
            $posts = get_posts( $args + [ 'paged' => $page++ ] );
            foreach ( $posts as $post ) {
                yield $post->ID => $this->identity( $post );
            }
        } while ( count( $posts ) === $args['posts_per_page'] );
    }

    /** Load details only for a unique match and only for columns present on this sheet. */
    public function values( int $id, array $columns ): array {
        $post = get_post( $id );
        if ( ! $post ) {
            throw new AjaxFailure( 'A record changed during the scan. Scan again.' );
        }
        $values = [];
        foreach ( $columns as $column ) {
            $value = match ( $column ) {
                'Slug' => $post->post_name,
                'Image Featured' => get_the_post_thumbnail_url( $id, 'full' ) ?: '',
                'Categories' => $this->terms( $id, 'category' ),
                default => $this->field( $post, $column ),
            };
            $values[ $column ] = is_array( $value ) ? wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : (string) $value;
        }
        return $values;
    }

    /** Read assigned term names without creating terms or relationships. */
    protected function terms( int $id, string $taxonomy ): string {
        $terms = wp_get_object_terms( $id, $taxonomy, [ 'fields' => 'names' ] );
        if ( is_wp_error( $terms ) ) {
            throw new AjaxFailure( 'Could not read site terms. Scan again.' );
        }
        return implode( ', ', $terms );
    }

    /** Ignore line-ending differences and the order of assigned taxonomy terms. */
    protected function comparable( string $column, string $value ): string {
        $value = trim( str_replace( [ "\r\n", "\r" ], "\n", $value ) );
        if ( in_array( $column, [ 'Categories', 'Tags' ], true ) ) {
            $names = array_map( 'trim', preg_split( '/[,|]/', $value ) );
            sort( $names, SORT_STRING );
            return implode( ', ', $names );
        }
        return $value;
    }

    /** Compare every mapped cell, including an explicit blank, and keep both original values. */
    public function differences( array $site, array $sheet ): array {
        $changes = [];
        foreach ( $sheet as $column => $value ) {
            $current = (string) ( $site[ $column ] ?? '' );
            if ( $this->comparable( $column, $current ) !== $this->comparable( $column, $value ) ) {
                $changes[] = [ 'field' => $column, 'site' => $current, 'sheet' => $value ];
            }
        }
        return $changes;
    }
}
