<?php

namespace SMP\Podcast\Integrations;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use SMP\Podcast\Settings\PodcastSettings;
use SMP\Podcast\Settings\PressFeedSettings;

/** Tells the saved notice address, with a signature, that an episode was published, so its press release can be written. */
final class PressNotice implements ModuleInterface {
    /** Set on an episode once its notice was accepted, so it is announced once. */
    public const SENT = '_smp_press_notice_sent';
    /** What the last try answered, for the settings screen. */
    public const LAST = 'smp_podcast_press_notice_last';
    public const RETRY = 'smp_podcast_press_notice_retry';
    /** Only a new episode is announced: importing or restoring an old one is not news. */
    private const NEW_FOR = 7 * DAY_IN_SECONDS;
    private const TRIES = 5;

    /** @var array<int,true> Episodes published in this request. */
    private array $published = [];

    /** Watches for a publish and sends once the request has saved the episode's fields. */
    public function register(): void {
        add_action( 'transition_post_status', [ $this, 'remember' ], 20, 3 );
        add_action( 'shutdown', [ $this, 'send_remembered' ] );
        add_action( self::RETRY, [ $this, 'send' ], 10, 2 );
    }

    /** Remembers an episode that has just gone live. */
    public function remember( string $new_status, string $old_status, \WP_Post $post ): void {
        if ( 'publish' === $new_status && 'publish' !== $old_status && PodcastSettings::content_type() === $post->post_type ) {
            $this->published[ (int) $post->ID ] = true;
        }
    }

    /** Sends the remembered episodes. */
    public function send_remembered(): void {
        $ids = array_keys( $this->published );
        $this->published = [];
        foreach ( $ids as $id ) {
            $this->send( $id );
        }
    }

    /**
     * Sends one episode's notice when it is due. A receiver that is down or not ready is tried again every 15 minutes,
     * five times in all; a refusal that will not change (wrong key, switched off) is not.
     */
    public function send( int $id, int $try = 1 ): void {
        $url = PressFeedSettings::notice_url();
        if ( '' === $url || ! PressFeedSettings::enabled() || '' === PressFeedSettings::key() || ! $this->is_due( $id ) ) {
            return;
        }
        $body = (string) wp_json_encode( [ 'event' => 'episode.published', 'episode_id' => (string) $id, 'site' => home_url( '/' ) ] );
        $time = (string) time();
        $answer = wp_remote_post( $url, [
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Hexa-Timestamp' => $time,
                // Signed over the time and the exact body with the feed's key, so neither can be changed or sent again later.
                'X-Hexa-Signature' => hash_hmac( 'sha256', $time . '.' . $body, PressFeedSettings::key() ),
            ],
            'body' => $body,
        ] );
        $code = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
        $reply = is_wp_error( $answer ) ? [] : (array) json_decode( (string) wp_remote_retrieve_body( $answer ), true );
        $accepted = $code >= 200 && $code < 300;
        if ( $accepted ) {
            update_post_meta( $id, self::SENT, gmdate( 'c' ) );
        } elseif ( $try < self::TRIES && ! in_array( $code, [ 403, 404, 409 ], true ) ) {
            wp_schedule_single_event( time() + 15 * MINUTE_IN_SECONDS, self::RETRY, [ $id, $try + 1 ] );
        }
        update_option( self::LAST, [
            'episode' => $id,
            'at' => gmdate( 'c' ),
            'accepted' => $accepted,
            'message' => is_wp_error( $answer ) ? $answer->get_error_message() : sanitize_text_field( (string) ( $reply['message'] ?? 'Answer ' . $code ) ),
        ], false );
    }

    /** Whether this is a live, new episode of the podcast that was not announced yet. */
    private function is_due( int $id ): bool {
        $post = get_post( $id );
        if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || get_post_meta( $id, self::SENT, true )
            || (int) get_post_time( 'U', true, $post ) < time() - self::NEW_FOR ) {
            return false;
        }

        return [] !== get_posts( PodcastSettings::scoped_query_args( [ 'p' => $id, 'post_type' => PodcastSettings::content_type(), 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 1 ] ) );
    }
}
