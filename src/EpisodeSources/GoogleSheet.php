<?php
/** Describes the existing manual WP All Import workflow. */

namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Settings\PodcastSettings;

/** Keeps both spreadsheet fields in their original groups and storage locations. */
final class GoogleSheet implements MappedSource {
    public const ID = 'google-sheet';

    /** Supply the stored identifier for manual imports. */
    public function id(): string {
        return self::ID;
    }

    /** Identify the spreadsheet choice. */
    public function label(): string {
        return 'Google Sheet';
    }

    /** Describe the spreadsheet workflow on the source card. */
    public function description(): string {
        return 'Import from a Google Sheet';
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

    /** Name the next missing step. Guest profiles are optional. */
    public function unavailable_reason(): ?string {
        if ( ! self::linked( 'episode_google_sheet_posts' ) ) {
            return 'Add the episodes sheet link.';
        }
        return class_exists( 'PMXI_Plugin' ) ? null : 'Turn on WP All Import.';
    }

    /** Show both links with the sharing note, then the import files under Advanced. */
    public function fields(): array {
        return [ 'field_68490cabe88f', 'field_68490cabe879f', 'field_import_settings_message', 'field_import_settings_episode', 'field_import_settings_profiles' ];
    }

    /** Place each editable map immediately after the link it describes. */
    public function column_maps(): array {
        return [
            'field_68490cabe88f' => [ 'id' => 'episodes', 'title' => 'Episode columns', 'columns' => SheetColumns::EPISODES ],
            'field_68490cabe879f' => [ 'id' => 'guests', 'title' => 'Guest columns', 'columns' => SheetColumns::GUESTS ],
        ];
    }

    /** WP All Import already owns the manual workflow and all of its hooks. */
    public function register_hooks(): void {}
}
