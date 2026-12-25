<?php
/** Match podcast episodes and compare their declared Google Sheet fields. */

namespace SMP\Podcast\EpisodeSources\Scan;

use SMP\Podcast\Content\EpisodeMetadata;
use SMP\Podcast\Frontend\EpisodeData;
use SMP\Podcast\Frontend\VideoSourceResolver;
use SMP\Podcast\Settings\PodcastSettings;

/** A stable video ID survives a title change. */
final class Episodes extends Structure {
    /** Name this structure in the scan controls. */
    public function label(): string {
        return 'Episodes';
    }

    /** Require the same title cell as the header check. */
    public function heading(): string {
        return 'title';
    }

    /** Prefer the exact, case-sensitive video ID. Never merge two different IDs by title. */
    public function keys( array $row ): array {
        $video = VideoSourceResolver::video_id( $row['urls_youtube'] ?? '' );
        $title = $this->name( $row['title'] ?? '' );
        $keys = $video ? [ 'video:' . $video ] : [];
        if ( '' !== $title ) {
            $keys[] = 'title:' . $title;
        }
        return $keys;
    }

    /** Respect the site's dedicated episode type or classified podcast posts. */
    protected function query(): array {
        return PodcastSettings::scoped_query_args();
    }

    /** Read the stored video field in the same formats supported by the player. */
    protected function identity( \WP_Post $post ): array {
        return [ 'title' => $post->post_title, 'urls_youtube' => $this->video( $post->ID ) ];
    }

    /** Keep the actual stored value for differences, including unsupported URLs. */
    private function video( int $id ): string {
        $raw = (string) get_post_meta( $id, 'urls_youtube', true );
        return '' !== $raw ? $raw : ( VideoSourceResolver::resolve( $id )['id'] ?? '' );
    }

    /** Compare related people by display name without treating sheet IDs as local IDs. */
    private function people( int $id, string $key ): string {
        $names = [];
        foreach ( EpisodeData::relationship_ids( $key, $id ) as $person ) {
            $names[] = get_post_field( 'post_title', $person, 'raw' );
        }
        if ( ! $names && 'profiles' === $key ) {
            return EpisodeData::guest_fallback_name( $id );
        }
        return implode( ', ', $names );
    }

    /** Map only declared columns to the plugin's post, relationship, season and media readers. */
    protected function field( \WP_Post $post, string $column ): mixed {
        $id = $post->ID;
        return match ( $column ) {
            'title' => $post->post_title,
            'Content' => $post->post_content,
            'guest' => $this->people( $id, 'profiles' ),
            'host' => $this->people( $id, 'hosts' ),
            'Audio File' => EpisodeData::audio_url( $id ),
            'Tags' => $this->terms( $id, 'post_tag' ),
            'urls_youtube' => $this->video( $id ),
            'episode_season' => EpisodeMetadata::season_number( $id ) ?: get_post_meta( $id, 'season', true ),
            'episode_summary', 'episode_number', 'episode_duration' => get_post_meta( $id, substr( $column, 8 ), true ),
            'Citations' => get_post_meta( $id, 'citations', true ),
            default => get_post_meta( $id, $column, true ),
        };
    }

    /** Equate watch links, short links and bare IDs for the same video. */
    protected function comparable( string $column, string $value ): string {
        if ( 'urls_youtube' === $column ) {
            return VideoSourceResolver::video_id( $value ) ?: trim( $value );
        }
        return parent::comparable( $column, $value );
    }
}
