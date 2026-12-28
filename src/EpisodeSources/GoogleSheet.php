<?php
/** Read saved workbooks without exposing transport code to structures. */

namespace SMP\Podcast\EpisodeSources;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Importer\{Catalog, Dataset};
use SMP\Podcast\Importer\Structures\Structure;
use SMP\Podcast\Settings\PodcastSettings;

/** Keeps both spreadsheet fields in their original groups and storage locations. */
final class GoogleSheet implements MappedSource, ImportSource {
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

    /** Use any readable saved data set for discovery, without contacting Google during init. */
    public function unavailable_reason(): ?string {
        $reason = 'Add a sheet link.';
        foreach ( $this->column_maps() as $map ) {
            $link = self::link( $map['option'] );
            if ( '' === $link ) {
                continue;
            }
            $result = SheetHeaders::cached( $map['id'], $link );
            if ( $result && ! $result['reason'] ) {
                return null;
            }
            $reason = $result['reason'] ?? 'Check the saved sheet.';
        }
        return $reason;
    }

    /** Show both links with sharing steps, then the import files under Advanced. */
    public function fields(): array {
        return array_merge( array_keys( $this->column_maps() ), [ 'field_import_settings_episode', 'field_import_settings_profiles' ] );
    }

    /** Keep every workbook setting in the provider that owns it. */
    private function bindings(): array {
        // Summary: resolve saved workbook links by structure ID.
        // Issue: other sources inherited provider-specific settings from neutral definitions.
        // Solution: a provider filter owns link fields and settings independently of structures.
        // Test: import-source.php checks the entire importer tree for provider settings.
        return apply_filters( 'smp_core_podcast_integration_google_sheet_bindings', [
            'episodes' => [ 'field' => 'field_68490cabe88f', 'option' => 'episode_google_sheet_posts' ],
            'guests' => [ 'field' => 'field_68490cabe879f', 'option' => 'profiles_google_sheet_profiles' ],
        ] );
    }

    /** Place each fixed list immediately after the link it describes. */
    public function column_maps(): array {
        $maps = [];
        $bindings = $this->bindings();
        foreach ( Catalog::all() as $structure ) {
            $info = $structure->definition();
            $info += $bindings[ $info['id'] ] ?? [];
            if ( isset( $info['field'], $info['option'] ) ) {
                $maps[ $info['field'] ] = $info + [ 'scanner' => get_class( $structure ), 'aliases' => $structure->aliases() ];
            }
        }
        return $maps;
    }

    /** Only read a saved link that validates against the fixed export origin. */
    private function saved( Structure $structure ): string {
        $binding = $this->bindings()[ $structure->definition()['id'] ] ?? null;
        if ( ! $binding ) {
            throw new AjaxFailure( 'No sheet configured for this structure.' );
        }
        $link = self::link( $binding['option'] );
        if ( '' === $link ) {
            throw new AjaxFailure( 'Save a sheet link first.' );
        }
        SheetHeaders::export_url( $link, false );
        return $link;
    }

    /** Saved identity is independent of optional title discovery. */
    public function identity( Structure $structure ): string {
        return SheetHeaders::export_url( $this->saved( $structure ), false );
    }

    /** Name the exact workbook and tab without sending user credentials to the provider. */
    public function describe( Structure $structure ): array {
        $link = $this->saved( $structure );
        $url = SheetHeaders::export_url( $link, false );
        $key = 'smp_podcast_title_' . md5( $url );
        $title = get_transient( $key );
        if ( ! $title ) {
            // Summary: presentation metadata is optional.
            // Issue: quota or HTML changes could prevent a valid CSV import.
            // Solution: use the validated saved address when a short title request fails.
            // Test: import-google.php covers missing and changed titles across requests.
            $title = $link;
            try {
                $response = wp_safe_remote_get( explode( '/export?', $url )[0] . '/edit', [
                    'timeout' => 4, 'limit_response_size' => 262144,
                ] );
                if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response )
                    && preg_match( '~<title[^>]*>(.*?) - Google Sheets</title>~is', wp_remote_retrieve_body( $response ), $match )
                    && '' !== trim( $match[1] ) ) {
                    $title = html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                }
            } catch ( \Throwable $error ) {
                $title = $link;
            }
            set_transient( $key, $title, $title === $link ? 60 : 300 );
        }
        return [ 'title' => $title, 'link' => $link, 'identity' => $url ];
    }

    /** Translate only this structure's saved, fresh export. */
    public function read( Structure $structure ): Dataset {
        return SheetRecords::map( $structure, SheetHeaders::rows( $this->saved( $structure ) ) );
    }

    /** Imports run only after an explicit review and confirmation. */
    public function register_hooks(): void {}
}
