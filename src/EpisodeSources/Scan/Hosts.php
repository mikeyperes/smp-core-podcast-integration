<?php
/** Match people and compare profile data independently of episodes. */

namespace SMP\Podcast\EpisodeSources\Scan;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Frontend\EpisodeData;

/** Use the configured podcast profile types, never an unrelated guest post type. */
final class Hosts extends Structure {
    /** Name this structure in the scan controls. */
    public function label(): string {
        return 'Hosts / guests';
    }

    /** The exact name header remains required, even when Title is present. */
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
