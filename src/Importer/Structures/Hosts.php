<?php
/** Match people and compare profile data independently of episodes. */

namespace SMP\Podcast\Importer\Structures;

use SMP\Podcast\Importer\Fields;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Frontend\EpisodeData;

/** Use the configured podcast profile types, never an unrelated guest post type. */
final class Hosts extends Structure {
    /** Keep the required name field separate from the professional title. */
    public function definition(): array {
        return [ 'id' => 'guests', 'title' => 'Host columns', 'columns' => Fields::GUESTS ];
    }

    /** This source schema maps a single featured attachment. */
    public function imageFields(): array {
        return [ 'Image Featured' => '' ];
    }

    /** Apply contact rules only to profile records. */
    public function validate( array $row ): string {
        if ( '' !== ( $row['email'] ?? '' ) && ! filter_var( $row['email'], FILTER_VALIDATE_EMAIL ) ) {
            return 'Check the email address.';
        }
        $links = array_filter( $row, static fn( $field ) => str_starts_with( $field, 'url_' ), ARRAY_FILTER_USE_KEY );
        return parent::validate( $row ) ?: $this->validateLinks( $links );
    }

    /** Prefer stable profile identifiers when available. */
    public function identityKey( array $row ): string {
        foreach ( [ 'google_knowledge_graph_id', 'email', 'Slug' ] as $key ) {
            if ( ! empty( $row[ $key ] ) ) {
                return $key . ':' . $this->name( $row[ $key ] );
            }
        }
        return parent::identityKey( $row );
    }

    /** Translate profile fields into their WordPress destinations. */
    public function target( string $field ): string {
        return match ( $field ) {
            'Biography' => 'post:post_content',
            'Biography Short' => 'post:post_excerpt',
            'Title_custom_field' => 'meta:title',
            default => parent::target( $field ),
        };
    }

    /** Name this structure in the scan controls. */
    public function label(): string {
        return 'Guests';
    }

    /** Keep the job title independent from the exported display name. */
    public function aliases(): array {
        return [ 'name' => 'Title' ];
    }

    /** Use one canonical field for matching and writing. */
    public function heading(): string {
        return 'name';
    }

    /** Case and spacing do not distinguish people. Flag duplicate names for review. */
    public function keys( array $row ): array {
        $name = $this->name( $row['name'] ?? '' );
        return '' === $name ? [] : [ 'name:' . $name ];
    }

    /** Refuse an unavailable profile provider instead of labeling every row new. */
    protected function query(): array {
        $types = EpisodeData::guest_types();
        if ( ! $types ) {
            throw new AjaxFailure( 'Profile data is unavailable.' );
        }
        return [ 'post_type' => $types ];
    }

    /** Use the site's stored profile name without presentation filters. */
    protected function identity( \WP_Post $post ): array {
        return [ 'name' => $post->post_title ];
    }

    /** Compare profile text, role, contact fields and links only for registered columns. */
    protected function field( \WP_Post $post, string $column ): mixed {
        return match ( $column ) {
            'name' => $post->post_title,
            'Title_custom_field' => get_post_meta( $post->ID, 'title', true ),
            'Biography' => $post->post_content,
            'Biography Short' => $post->post_excerpt,
            default => get_post_meta( $post->ID, $column, true ),
        };
    }
}
