<?php
/** Describes the existing manual WP All Import workflow. */

namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Settings\PodcastSettings;

/** Keeps both spreadsheet fields in their original groups and storage locations. */
final class GoogleSheet implements EpisodeSource {
    public const ID = 'google-sheet';

    /** Supply the stored identifier for manual imports. */
    public function id(): string {
        return self::ID;
    }

    /** Identify the spreadsheet choice. */
    public function label(): string {
        return 'Google Sheet';
    }

    /** Explain who starts the import. */
    public function description(): string {
        return 'episodes are kept in a Google Sheet and copied into this site with the WP All Import plugin.';
    }

    /** Describe the manual import separately from its readiness checks. */
    public function settings_rows(): array {
        return [
            'What you do' => 'keep the sheet up to date, then run the import by hand in WP All Import. Nothing is copied automatically.',
            'Needs' => 'the episodes sheet link below, and the WP All Import plugin switched on.',
        ];
    }

    /** Detect either link before choosing a default, even before field registration. */
    public static function has_link(): bool {
        return self::linked( 'episode_google_sheet_posts' ) || self::linked( 'profiles_google_sheet_profiles' );
    }

    /** Use the legacy options prefix only when the current field has never been saved. */
    public static function link( string $name ): string {
        $url = get_option( PodcastSettings::OPTIONS_POST_ID . '_' . $name, null );
        if ( null === $url ) {
            $url = get_option( 'options_' . $name, '' );
        }
        return is_string( $url ) ? trim( $url ) : '';
    }

    /** Check for configuration without exposing spreadsheet URLs in discovery. */
    private static function linked( string $name ): bool {
        return '' !== self::link( $name );
    }

    /** An episode import needs its link and importer. Guest profiles are optional. */
    public function unavailable_reason(): ?string {
        $missing = [];
        if ( ! self::linked( 'episode_google_sheet_posts' ) ) {
            $missing[] = 'Add the episodes sheet link.';
        }
        if ( ! class_exists( 'PMXI_Plugin' ) ) {
            $missing[] = 'Switch on WP All Import.';
        }
        return $missing ? implode( ' ', $missing ) : null;
    }

    /** Show the note-only group and the two links together, leaving file uploads alone. */
    public function fields(): array {
        return [ 'field_import_settings_group', 'field_68490cabe88f', 'field_68490cabe879f' ];
    }

    /** WP All Import already owns the manual workflow and all of its hooks. */
    public function register_hooks(): void {}
}
