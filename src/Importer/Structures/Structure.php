<?php
/** Map one podcast structure onto read-only WordPress records. */

namespace SMP\Podcast\Importer\Structures;

use SMP\Podcast\Settings\ImportSettings;
use SMP\Podcast\Importer\{Media, RowCache, RowResult};
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Keep row identity and field mapping independent for each structure. */
abstract class Structure {
    /** Bind this structure to its registered schema and saved field, if any. */
    abstract public function definition(): array;

    /** Declare the target structure for each field containing named references. */
    public function references(): array {
        return [];
    }

    /** Accept fallback column names only when the primary heading is absent. */
    public function aliases(): array {
        return [];
    }

    /** Split a list of related records using the same rules for preview and writing. */
    public function names( string $value ): array {
        return array_values( array_filter( array_map( 'trim', preg_split( '/[,|]/', $value ) ), 'strlen' ) );
    }

    /** Identify a named reference using this structure's own display field. */
    public function referenceKey( string $name ): string {
        return $this->keys( [ $this->heading() => $name ] )[0] ?? '';
    }

    /** Map a declared field to post, taxonomy, metadata or structure-specific storage. */
    public function target( string $field ): string {
        if ( isset( $this->imageFields()[ $field ] ) ) {
            return 'image:' . $this->imageFields()[ $field ];
        }
        return match ( $field ) {
            $this->heading() => 'post:post_title',
            'Slug' => 'post:post_name',
            'Categories' => 'terms:category',
            default => 'meta:' . $field,
        };
    }

    /** Resolve a custom input before opening the database transaction. */
    public function prepareField( string $target, string $value ): mixed {
        return $value;
    }

    /** Each structure owns storage beyond the four generic destinations. */
    public function writeField( int $id, string $kind, string $key, mixed $value ): void {
        throw new \LogicException( 'This structure has no writer for ' . $kind . '.' );
    }

    /** Give each destination its verified readback and a shared place for related objects. */
    public function reportField( RowResult $result, RowCache $cache, int $id, string $field, string $value ): void {
        $result->fields[ $field ] = $value;
        [ $kind, $key ] = explode( ':', $this->target( $field ), 2 );
        if ( 'terms' === $kind ) {
            $result->taxonomy( $id, $key, $cache );
        }
    }

    /** Validate only the links designated by the owning structure. */
    protected function validateLinks( array $links ): string {
        foreach ( $links as $field => $value ) {
            if ( '' !== $value && ( ! filter_var( $value, FILTER_VALIDATE_URL )
                || ! in_array( strtolower( parse_url( $value, PHP_URL_SCHEME ) ), [ 'http', 'https' ], true ) ) ) {
                return 'Check the link in ' . $field . '.';
            }
        }
        return '';
    }

    /** Return the one configured destination for a new record. */
    public function postType(): string {
        $types = (array) $this->query()['post_type'];
        if ( 1 !== count( $types ) ) {
            throw new AjaxFailure( 'Choose a single destination type first.' );
        }
        return reset( $types );
    }

    /** Add required classification only when creating a record. */
    public function initialMeta(): array {
        return [];
    }

    /** Prefer a provider ID or a stable business key over mutable display text. */
    public function identityKey( array $row ): string {
        return $this->keys( $row )[0] ?? '';
    }

    /** Declare image columns and their attachment metadata keys, with an empty key for the featured image. */
    public function imageFields(): array {
        return [];
    }

    /** A structure may opt in to a page-derived image by naming its two columns. */
    public function imagePage(): array {
        return [];
    }

    /** Only new records take the current site choice. */
    public function status( array $row ): string {
        return ImportSettings::status();
    }

    /** Label the structure in the report and progress area. */
    abstract public function label(): string;

    /** Return the column used as a human-readable row label. */
    abstract public function heading(): string;

    /** Return the strongest matching key first, followed by safe fallback keys. */
    abstract public function keys( array $row ): array;

    /** Scope the search to this structure's content. */
    abstract protected function query(): array;

    /** Collect only the identity fields while indexing the site. */
    abstract protected function identity( \WP_Post $post ): array;

    /** Resolve one declared field against a matched site record. */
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
                yield $post->ID => $this->identity( $post ) + [
                    '_keys' => (array) get_post_meta( $post->ID, '_smp_import_key', false ),
                    '_status' => $post->post_status,
                ];
            }
        } while ( count( $posts ) === $args['posts_per_page'] );
    }

    /** Load details only for a unique match and only for fields present in this record. */
    public function values( int $id, array $columns ): array {
        $post = get_post( $id );
        if ( ! $post ) {
            throw new AjaxFailure( 'A record changed during the scan. Scan again.' );
        }
        $values = [];
        foreach ( $columns as $column ) {
            if ( isset( $this->imageFields()[ $column ] ) ) {
                $values[ $column ] = Media::original( $id, $this->imageFields()[ $column ] );
                continue;
            }
            $value = match ( $column ) {
                'Slug' => $post->post_name,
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

    /** Validate nonempty mapped input without discarding Unicode or long descriptions. */
    public function validate( array $row ): string {
        foreach ( $row as $field => $value ) {
            if ( '' === $value || isset( $this->imageFields()[ $field ] ) ) {
                continue;
            }
            if ( $field === $this->heading() && strlen( $value ) > 4096 ) {
                return 'Title or name is too long.';
            }
            if ( preg_match( '/(^|_)date$/i', $field ) && ( \DateTimeImmutable::createFromFormat( '!Y-m-d', $value ) ?: null )?->format( 'Y-m-d' ) !== $value ) {
                return 'Check the date in ' . $field . '.';
            }
            if ( ! isset( $this->definition()['columns'][ $field ] ) ) {
                return 'Unexpected field ' . $field . '.';
            }
        }
        return '';
    }

    /** Ignore line-ending differences and the order of assigned taxonomy terms. */
    protected function comparable( string $column, string $value ): string {
        $value = trim( str_replace( [ "\r\n", "\r" ], "\n", $value ) );
        if ( str_starts_with( $this->target( $column ), 'terms:' ) ) {
            $names = array_map( 'trim', preg_split( '/[,|]/', $value ) );
            $names = array_unique( array_filter( $names, 'strlen' ) );
            sort( $names, SORT_STRING );
            return implode( ', ', $names );
        }
        // Summary: compare the displayed characters for escaped post text.
        // Issue: entity escaping could mark identical text as changed on every scan.
        // Solution: decode post entities for comparison only and retain literal URL bytes.
        // Test: import-changes.php compares ampersands, numeric entities and case.
        return str_starts_with( $this->target( $column ), 'post:' )
            ? html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : $value;
    }

    /** Compare every mapped cell, skipping empty incoming values, and keep both original values. */
    public function differences( array $site, array $incoming ): array {
        $changes = [];
        foreach ( $incoming as $column => $value ) {
            // Summary: blank cells never erase an editor's work.
            // Issue: the dry run counted absent audio as an instruction to clear it.
            // Solution: omit empty input before comparison and use only these changes for updates.
            // Test: scan-episodes.php covers empty audio on a renamed episode.
            if ( '' === trim( $value ) ) {
                continue;
            }
            $current = (string) ( $site[ $column ] ?? '' );
            if ( $this->comparable( $column, $current ) !== $this->comparable( $column, $value ) ) {
                $changes[] = [ 'field' => $column, 'site' => $current, 'source' => $value ];
            }
        }
        return $changes;
    }
}
