<?php

namespace SMP\Podcast\Settings;

use Hexa\PluginCore\CredentialVault\CredentialStore;
use SMP\Podcast\Config;

/** The press feed's saved choices: its switch, its private key and the show details a press release falls back on. */
final class PressFeedSettings {
    public const ENABLED = 'smp_podcast_press_feed_enabled';
    public const SHOW = 'smp_podcast_press_show';
    public const NOTICE_URL = 'smp_podcast_press_notice_url';
    public const FEED = 'podcast-press';
    private const KEY_NAME = 'press_feed_key';

    /** The show details a press release may need and an episode does not carry, with the label of each. */
    public const SHOW_FIELDS = [
        'location' => 'Location (City, State)',
        'publication' => 'Publication name',
        'contact_name' => 'Press contact name',
        'contact_url' => 'Press contact link',
        'contact_email' => 'Public press email',
    ];

    /** Whether the press feed is switched on. It ships off, so an update adds no address to a site. */
    public static function enabled(): bool {
        return (bool) get_option( self::ENABLED, false );
    }

    /** Switches the feed on or off and gives it a key the first time it is switched on. */
    public static function set_enabled( bool $enabled ): void {
        update_option( self::ENABLED, $enabled, false );
        if ( $enabled && '' === self::key() ) {
            self::new_key();
        }
    }

    /** The feed's address on this site. */
    public static function url(): string {
        return get_feed_link( self::FEED );
    }

    /** The private key a reader must send, or empty when none was made yet. */
    public static function key(): string {
        return (string) ( ( new CredentialStore() )->get( Config::SLUG, self::KEY_NAME ) ?? '' );
    }

    /** The key with all but its last four characters hidden, for the settings screen. */
    public static function masked_key(): string {
        return '' === self::key() ? '' : ( new CredentialStore() )->get_masked( Config::SLUG, self::KEY_NAME );
    }

    /** Makes a new key, which ends the old one, and returns it so it can be shown once. */
    public static function new_key(): string {
        $key = wp_generate_password( 40, false, false );
        ( new CredentialStore() )->store( Config::SLUG, self::KEY_NAME, $key );

        return $key;
    }

    /** Where a notice is sent when an episode is published; empty sends none. */
    public static function notice_url(): string {
        return trim( (string) get_option( self::NOTICE_URL, '' ) );
    }

    /**
     * Saves where notices go. Only a full https address is taken.
     *
     * @return string The reason for a refusal, or empty when saved.
     */
    public static function save_notice_url( string $url ): string {
        $url = trim( $url );
        if ( '' !== $url && ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
            return 'The notice address must be a full https address.';
        }
        update_option( self::NOTICE_URL, esc_url_raw( $url ), false );

        return '';
    }

    /**
     * The saved show details, every field present.
     *
     * @return array<string,string>
     */
    public static function show(): array {
        $saved = (array) get_option( self::SHOW, [] );
        $show = [];
        foreach ( array_keys( self::SHOW_FIELDS ) as $field ) {
            $show[ $field ] = is_scalar( $saved[ $field ] ?? null ) ? trim( (string) $saved[ $field ] ) : '';
        }

        return $show;
    }

    /**
     * Saves the show details. A link or an email that is not one is refused by name, and nothing is saved.
     *
     * @param array<string,string> $input
     * @return string The reason for a refusal, or empty when saved.
     */
    public static function save_show( array $input ): string {
        $show = [];
        foreach ( array_keys( self::SHOW_FIELDS ) as $field ) {
            $show[ $field ] = sanitize_text_field( (string) ( $input[ $field ] ?? '' ) );
        }
        if ( '' !== $show['contact_url'] && ! wp_http_validate_url( $show['contact_url'] ) ) {
            return 'The press contact link must be a full web address.';
        }
        if ( '' !== $show['contact_email'] && ! is_email( $show['contact_email'] ) ) {
            return 'The public press email is not a valid email address.';
        }
        update_option( self::SHOW, $show, false );

        return '';
    }
}
