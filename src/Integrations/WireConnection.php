<?php

namespace SMP\Podcast\Integrations;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\PressReleaseSyndication\PodcastProtocol;
use SMP\Podcast\Settings\PressFeedSettings;

/** This podcast's connection to Hexa PR Wire: asks to join, remembers the answer and looks again until it is final. */
final class WireConnection implements ModuleInterface {
    public const OPTION = 'smp_podcast_press_wire';
    public const CHECK = 'smp_podcast_press_wire_check';
    /** The press release site; `smp_podcast_press_wire_url` changes it. */
    private const WIRE = 'https://hexaprwire.com/';

    /** Listens for the next look. */
    public function register(): void {
        add_action( self::CHECK, [ $this, 'check' ] );
    }

    /** What is known: the owner, the last state and message, and when. @return array{owner_name:string,owner_email:string,state:string,message:string,at:string} */
    public static function saved(): array {
        $saved = array_filter( (array) get_option( self::OPTION, [] ), 'is_string' );

        return array_replace( array_fill_keys( [ 'owner_name', 'owner_email', 'state', 'message', 'at' ], '' ), $saved );
    }

    /**
     * Sends the request, or asks how it stands, and keeps the answer. An accepted podcast gets its notice address.
     *
     * @return array{success:bool,state:string,message:string,notice_url:string}
     */
    public static function ask( string $owner_name, string $owner_email ): array {
        if ( ! PressFeedSettings::enabled() || '' === PressFeedSettings::key() ) {
            return [ 'success' => false, 'state' => '', 'message' => 'Switch the press feed on and save it first: Hexa PR Wire reads the episodes there.', 'notice_url' => '' ];
        }
        $answer = PodcastProtocol::send( (string) apply_filters( 'smp_podcast_press_wire_url', self::WIRE ), [
            'name' => PressFeedSettings::show()['publication'] ?: html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            'site' => home_url( '/' ),
            'feed_url' => PressFeedSettings::url(),
            'feed_key' => PressFeedSettings::key(),
            'owner_name' => $owner_name,
            'owner_email' => $owner_email,
        ] );
        $before = self::saved();
        update_option( self::OPTION, [
            'owner_name' => sanitize_text_field( $owner_name ),
            'owner_email' => sanitize_email( $owner_email ),
            // A failed look does not undo an answer that was given.
            'state' => $answer['success'] ? $answer['state'] : $before['state'],
            'message' => $answer['message'],
            'at' => gmdate( 'c' ),
        ], false );
        if ( '' !== $answer['notice_url'] ) {
            PressFeedSettings::save_notice_url( $answer['notice_url'] );
        }
        self::plan();

        return $answer;
    }

    /** Looks again with what was sent before. */
    public function check(): void {
        $saved = self::saved();
        if ( '' !== $saved['owner_email'] ) {
            self::ask( $saved['owner_name'], $saved['owner_email'] );
        }
    }

    /** Plans the next look: hourly while it waits, every 10 minutes once approved, none after a final answer. */
    private static function plan(): void {
        wp_clear_scheduled_hook( self::CHECK );
        $wait = [ 'waiting' => HOUR_IN_SECONDS, 'approved' => 10 * MINUTE_IN_SECONDS ][ self::saved()['state'] ] ?? 0;
        if ( $wait ) {
            wp_schedule_single_event( time() + $wait, self::CHECK );
        }
    }
}
