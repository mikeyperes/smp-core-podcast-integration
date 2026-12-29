<?php
/** Match podcast episodes and compare their declared fields. */

namespace SMP\Podcast\Importer\Structures;

use Hexa\PluginCore\Fields\Field;
use SMP\Podcast\Content\ContentKind;
use SMP\Podcast\Integrations\PowerPressSync;
use RuntimeException;
use SMP\Podcast\Importer\{Fields, RowCache, RowResult};
use SMP\Podcast\Content\EpisodeMetadata;
use SMP\Podcast\Frontend\EpisodeData;
use SMP\Podcast\Frontend\VideoSourceResolver;
use SMP\Podcast\Settings\PodcastSettings;

/** A stable video ID survives a title change. */
final class Episodes extends Structure {
    /** Declare the neutral episode schema. */
    public function definition(): array {
        return [ 'id' => 'episodes', 'title' => 'Episode columns', 'columns' => Fields::EPISODES ];
    }

    /** This source schema maps a single featured attachment. */
    public function imageFields(): array {
        return [ 'Image Featured' => '' ];
    }

    /** Let the video page supply the featured attachment through the shared media path. */
    public function imagePage(): array {
        return [ 'field' => 'Image Featured', 'link' => 'urls_youtube', 'label' => 'YouTube featured image' ];
    }

    /** Both relationship fields point at the same registered profile structure. */
    public function references(): array {
        return [ 'guest' => 'guests', 'host' => 'guests' ];
    }

    /** Classify drafts so scoped queries find them on the next scan. */
    public function initialMeta(): array {
        return [ ContentKind::META_KEY => ContentKind::EPISODE ];
    }

    /** Prefer a stable video or audio identity to a mutable title. */
    public function identityKey( array $row ): string {
        $video = VideoSourceResolver::video_id( $row['urls_youtube'] ?? '' );
        return $video ? 'video:' . $video : ( ! empty( $row['Audio File'] ) ? 'audio:' . $row['Audio File'] : parent::identityKey( $row ) );
    }

    /** Resolve episode-specific storage, including Core relationships. */
    public function target( string $field ): string {
        return match ( $field ) {
            'Content' => 'post:post_content',
            'guest' => 'people:profiles',
            'host' => 'people:hosts',
            'Tags' => 'terms:post_tag',
            'Audio File' => 'audio:audio_url',
            'episode_season' => 'season:' . EpisodeMetadata::TAXONOMY,
            'episode_summary', 'episode_number', 'episode_duration' => 'meta:' . substr( $field, 8 ),
            'Citations' => 'meta:citations',
            default => parent::target( $field ),
        };
    }

    /** Check typed fields before the row can be selected. */
    public function validate( array $row ): string {
        if ( ! empty( $row['urls_youtube'] ) && ! VideoSourceResolver::video_id( $row['urls_youtube'] ) ) {
            return 'Check the YouTube link.';
        }
        if ( ! empty( $row['episode_season'] ) && ! preg_match( '/^[1-9]\d*$/D', $row['episode_season'] ) ) {
            return 'Check the season number.';
        }
        $links = array_filter( $row, static fn( $field ) => 'Audio File' === $field || str_starts_with( $field, 'urls_' ), ARRAY_FILTER_USE_KEY );
        if ( preg_match( '/^[\w-]{11}$/D', $links['urls_youtube'] ?? '' ) ) {
            unset( $links['urls_youtube'] );
        }
        return parent::validate( $row ) ?: $this->validateLinks( $links );
    }

    /** Resolve both relationship fields before making any changes. */
    public function prepareField( string $target, string $value ): mixed {
        return str_starts_with( $target, 'people:' ) ? People::resolve( $value ) : $value;
    }

    /** Resolve links and seasons from the same local storage used for verification. */
    public function reportField( RowResult $result, RowCache $cache, int $id, string $field, string $value ): void {
        parent::reportField( $result, $cache, $id, $field, $value );
        [ $kind, $key ] = explode( ':', $this->target( $field ), 2 );
        if ( 'people' === $kind ) {
            foreach ( EpisodeData::relationship_ids( $key, $id ) as $person ) {
                $result->person( $field, $person );
            }
        } elseif ( 'season' === $kind ) {
            $result->taxonomy( $id, $key, $cache );
        }
    }

    /** Persist only episode-specific destinations here. */
    public function writeField( int $id, string $kind, string $key, mixed $value ): void {
        switch ( $kind ) {
            case 'season':
                $term = EpisodeMetadata::ensure_season( (int) $value );
                if ( is_wp_error( wp_set_object_terms( $id, [ $term ], $key ) ) ) {
                    throw new RuntimeException( 'Could not assign the season.' );
                }
                break;
            case 'audio':
                if ( ! EpisodeData::valid_audio_url( $value ) ) {
                    throw new RuntimeException( 'Check the audio file link.' );
                }
                update_post_meta( $id, 'audio', wp_slash( $value ) );
                PowerPressSync::sync_audio( $id );
                break;
            case 'people':
                $rows = 'profiles' === $key ? array_map( static fn( $person ) => [ 'profile' => $person ], $value ) : $value;
                Field::update( $key, $rows, $id );
                break;
            default:
                parent::writeField( $id, $kind, $key, $value );
        }
    }

    /** Name this structure in the scan controls. */
    public function label(): string {
        return 'Episodes';
    }

    /** Require the same title cell as the field declaration. */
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

    /** Compare related people by display name without treating external IDs as local IDs. */
    private function people( int $id, string $key ): string {
        $names = [];
        foreach ( EpisodeData::relationship_ids( $key, $id ) as $person ) {
            $names[] = get_post_field( 'post_title', $person, 'raw' );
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
        if ( in_array( $column, [ 'guest', 'host' ], true ) ) {
            // Match the resolver's ordered unique people.
            return implode( ', ', array_unique( array_map( [ $this, 'name' ], $this->names( $value ) ) ) );
        }
        if ( 'urls_youtube' === $column ) {
            return VideoSourceResolver::video_id( $value ) ?: trim( $value );
        }
        return parent::comparable( $column, $value );
    }
}
