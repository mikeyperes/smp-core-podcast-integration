<?php

namespace SMP\Podcast\Frontend;

use SMP\Podcast\Fields\GuestPressFieldGroup;
use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\Fields\Field;
use SMP\Podcast\Content\EpisodeMetadata;
use SMP\Podcast\Settings\PodcastSettings;
use SMP\Podcast\Settings\PressFeedSettings;
use SMP\Podcast\Support\RewriteLifecycle;

/**
 * The private press feed: everything needed to write a press release about an episode (the episode, its guests and
 * hosts, and the show), for a reader that sends the feed's key. A person's email, phone and address are never in it.
 */
final class PressFeed implements ModuleInterface {
    public const NAMESPACE_URI = 'https://hexawebsystems.com/ns/podcast-press/1.0';
    public const KEY_HEADER = 'HTTP_X_HEXA_FEED_KEY';

    /** The profile links the feed carries, as feed name => profile field. */
    private const PERSON_LINKS = [
        'linkedin' => 'url_linkedin', 'instagram' => 'url_instagram', 'x' => 'url_x', 'facebook' => 'url_facebook',
        'youtube' => 'url_youtube', 'tiktok' => 'url_tiktok', 'wikipedia' => 'url_wikipedia', 'imdb' => 'url_imdb',
        'crunchbase' => 'url_crunchbase', 'amazon' => 'url_amazon', 'github' => 'url_github',
    ];

    /** Adds the feed while it is switched on, and renews the site's addresses when the switch changes. */
    public function register(): void {
        add_action( 'init', [ $this, 'maybe_register_feed' ], 9 );
        add_action( 'update_option_' . PressFeedSettings::ENABLED, [ RewriteLifecycle::class, 'schedule' ], 10, 0 );
        add_action( 'add_option_' . PressFeedSettings::ENABLED, [ RewriteLifecycle::class, 'schedule' ], 10, 0 );
    }

    /** Registers the feed's address only while the feed is switched on. */
    public function maybe_register_feed(): void {
        if ( PressFeedSettings::enabled() ) {
            add_feed( PressFeedSettings::FEED, [ $this, 'render' ] );
        }
    }

    /** Answers one request: refuses a wrong key, then prints the episodes asked for. Never cached. */
    public function render(): void {
        nocache_headers();
        do_action( 'litespeed_control_set_nocache', 'private podcast press feed' );
        $key = PressFeedSettings::key();
        $sent = is_string( $_SERVER[ self::KEY_HEADER ] ?? null ) ? trim( wp_unslash( $_SERVER[ self::KEY_HEADER ] ) ) : '';
        if ( '' === $key || ! hash_equals( $key, $sent ) ) {
            status_header( 403 );
            header( 'Content-Type: text/plain; charset=utf-8', true );
            echo 'This feed needs its key.';
            return;
        }

        $episodes = get_posts( $this->query_args() );
        status_header( 200 );
        header( 'Content-Type: application/rss+xml; charset=utf-8', true );
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:hexa="' . esc_attr( self::NAMESPACE_URI ) . '">' . "\n<channel>\n";
        echo $this->tag( 'title', get_bloginfo( 'name' ) ) . $this->tag( 'link', home_url( '/' ) ) . $this->tag( 'description', get_bloginfo( 'description' ) );
        echo $this->show();
        foreach ( $episodes as $episode ) {
            echo $this->item( $episode );
        }
        echo "</channel>\n</rss>\n";
    }

    /**
     * Which episodes a request gets: one by its ID, those matching its search words, or the newest.
     *
     * @return array<string,mixed>
     */
    private function query_args(): array {
        $args = [
            'post_type' => PodcastSettings::content_type(),
            'post_status' => 'publish',
            'posts_per_page' => max( 1, min( 100, absint( $_GET['limit'] ?? 20 ) ?: 20 ) ),
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true,
            'ignore_sticky_posts' => true,
        ];
        $episode = absint( $_GET['episode'] ?? 0 );
        if ( $episode ) {
            $args['p'] = $episode;
        }
        $search = is_string( $_GET['q'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
        if ( '' !== $search ) {
            $args['s'] = $search;
        }

        return PodcastSettings::scoped_query_args( $args );
    }

    /** The show: its name, links and the details saved for press releases. */
    private function show(): string {
        $logo = (int) get_option( 'site_icon', 0 );
        $out = $this->own( 'name', get_bloginfo( 'name' ) ) . $this->own( 'description', get_bloginfo( 'description' ) )
            . $this->own( 'url', home_url( '/' ) ) . $this->own( 'logo', $logo ? (string) wp_get_attachment_image_url( $logo, 'full' ) : '' );
        foreach ( PressFeedSettings::show() as $field => $value ) {
            $out .= $this->own( $field, $value );
        }
        foreach ( PodcastSettings::podcast_urls() as $service => $url ) {
            $out .= $this->link( (string) $service, $url );
        }

        return "<hexa:show>\n" . $out . "</hexa:show>\n";
    }

    /** One episode with its own fields, its guests and its hosts. */
    private function item( \WP_Post $episode ): string {
        $id = (int) $episode->ID;
        $summary = wp_strip_all_tags( (string) get_post_meta( $id, 'summary', true ) );
        $season = EpisodeMetadata::season_number( $id );
        $transcript = trim( wp_strip_all_tags( (string) get_post_meta( $id, 'transcript', true ) ) );
        $out = $this->tag( 'title', get_the_title( $episode ) ) . $this->tag( 'link', (string) get_permalink( $episode ) )
            . $this->tag( 'guid', (string) $id ) . $this->tag( 'pubDate', (string) get_post_time( 'D, d M Y H:i:s +0000', true, $episode ) )
            . $this->tag( 'description', $summary ?: get_the_excerpt( $episode ) )
            . $this->tag( 'content:encoded', (string) apply_filters( 'the_content', $episode->post_content ) )
            . $this->own( 'episode_id', (string) $id ) . $this->own( 'number', (string) get_post_meta( $id, 'number', true ) )
            . $this->own( 'season', $season ? (string) $season : '' ) . $this->own( 'duration', (string) get_post_meta( $id, 'duration', true ) )
            . $this->own( 'summary', $summary ) . $this->own( 'audio_url', EpisodeData::audio_url( $id ) )
            . $this->own( 'youtube_url', EpisodeData::video_url( $id ) ) . $this->own( 'image', (string) get_the_post_thumbnail_url( $id, 'full' ) );
        if ( '' !== $transcript ) {
            $out .= '<hexa:transcript language="' . esc_attr( (string) get_post_meta( $id, 'transcript_language', true ) ) . '">' . $this->text( $transcript ) . "</hexa:transcript>\n";
        }
        foreach ( [ 'category' => 'category', 'post_tag' => 'tag' ] as $taxonomy => $name ) {
            foreach ( (array) wp_get_post_terms( $id, $taxonomy, [ 'fields' => 'names' ] ) as $term ) {
                $out .= is_string( $term ) ? $this->own( $name, $term ) : '';
            }
        }
        foreach ( Field::available() ? (array) Field::get( 'urls', $id ) : [] as $service => $url ) {
            $out .= $this->link( (string) $service, $url );
        }
        foreach ( [ 'profiles' => 'guest', 'hosts' => 'host' ] as $relationship => $role ) {
            foreach ( EpisodeData::relationship_ids( $relationship, $id ) as $profile_id ) {
                $out .= $this->person( (int) $profile_id, $role );
            }
        }

        return "<item>\n" . $out . "</item>\n";
    }

    /** One guest or host from their profile. Private contact details are never read. */
    private function person( int $id, string $role ): string {
        $residence = (string) get_post_meta( $id, 'personal_current_residence_name', true );
        $name = get_the_title( $id );
        // Summary: gives a person's job title only when it is one.
        // Issue: most profiles repeat the person's name in their title field, so a release could call a guest
        //   "Jane Guest, Jane Guest".
        // Solution: the field named job title comes first, and a title equal to the name is left out.
        // Test: press-feed-wp.php, "a name is never given as a job title".
        $job = trim( (string) get_post_meta( $id, 'job_title', true ) ) ?: trim( (string) get_post_meta( $id, 'title', true ) );
        $job = 0 === strcasecmp( $job, trim( html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) ? '' : $job;
        $out = $this->own( 'name', $name ) . $this->own( 'job_title', $job )
            . $this->own( 'company', (string) get_post_meta( $id, GuestPressFieldGroup::COMPANY, true ) )
            . $this->own( 'company_url', esc_url_raw( (string) get_post_meta( $id, GuestPressFieldGroup::COMPANY_URL, true ) ) )
            . $this->own( 'website', (string) get_post_meta( $id, 'url_website', true ) ?: (string) get_post_meta( $id, 'url', true ) )
            . $this->own( 'profile_url', (string) get_permalink( $id ) )
            . $this->own( 'short_bio', wp_strip_all_tags( (string) get_post_meta( $id, 'biography_short', true ) ) )
            . $this->own( 'bio', wp_strip_all_tags( (string) get_post_meta( $id, 'biography', true ) ) )
            . $this->own( 'location', $residence ) . $this->own( 'photo', (string) get_the_post_thumbnail_url( $id, 'full' ) );
        foreach ( self::PERSON_LINKS as $name => $field ) {
            $out .= $this->link( $name, get_post_meta( $id, $field, true ) );
        }

        return '<hexa:person role="' . esc_attr( $role ) . '" id="' . esc_attr( (string) $id ) . "\">\n" . $out . "</hexa:person>\n";
    }

    /** One link element of the feed's own kind, left out when the value is not a web address. */
    private function link( string $type, mixed $url ): string {
        $url = is_scalar( $url ) ? esc_url_raw( trim( (string) $url ) ) : '';

        return '' === $url || '' === sanitize_key( $type ) ? '' : '<hexa:link type="' . esc_attr( sanitize_key( $type ) ) . '">' . $this->text( $url ) . "</hexa:link>\n";
    }

    /** One element of the feed's own kind, left out when empty. */
    private function own( string $name, string $value ): string {
        return $this->tag( 'hexa:' . $name, $value );
    }

    /** One element with its text, left out when empty. */
    private function tag( string $name, string $value ): string {
        $value = trim( $value );

        return '' === $value ? '' : '<' . $name . '>' . $this->text( $value ) . '</' . $name . ">\n";
    }

    /** Text made safe for the feed, whatever characters it holds. */
    private function text( string $value ): string {
        return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $value ) . ']]>';
    }
}
