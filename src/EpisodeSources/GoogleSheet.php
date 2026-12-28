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

    /** Use only the saved episode result for discovery, without contacting Google during init. */
    public function unavailable_reason(): ?string {
        $link = self::link( 'episode_google_sheet_posts' );
        if ( '' === $link ) {
            return 'Add the episodes sheet link.';
        }
        $result = SheetHeaders::cached( 'episodes', $link );
        return $result ? $result['reason'] : 'Check the episodes sheet.';
    }

    /** Show both links with sharing steps, then the import files under Advanced. */
    public function fields(): array {
        return array_merge( array_keys( $this->column_maps() ), [ 'field_import_settings_episode', 'field_import_settings_profiles' ] );
    }

    /** Place each fixed list immediately after the link it describes. */
    public function column_maps(): array {
        $maps = [];
        foreach ( Catalog::all() as $structure ) {
            $info = $structure->definition();
            if ( isset( $info['field'], $info['option'] ) ) {
                $maps[ $info['field'] ] = $info + [ 'scanner' => get_class( $structure ) ];
            }
        }
        return $maps;
    }

    /** Only read a saved link that validates against the fixed export origin. */
    private function saved( Structure $structure ): string {
        $link = self::link( $structure->definition()['option'] ?? '' );
        if ( '' === $link ) {
            throw new AjaxFailure( 'Save a sheet link first.' );
        }
        SheetHeaders::export_url( $link, false );
        return $link;
    }

    /** Name the exact workbook and tab without sending user credentials to the provider. */
    public function describe( Structure $structure ): array {
        $link = $this->saved( $structure );
        $url = SheetHeaders::export_url( $link, false );
        $key = 'smp_podcast_title_' . md5( $url );
        $title = get_transient( $key );
        if ( ! $title ) {
            $response = wp_safe_remote_get( explode( '/export?', $url )[0] . '/edit', [
                'timeout' => 8, 'limit_response_size' => 262144,
            ] );
            if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response )
                || ! preg_match( '~<title[^>]*>(.*?) - Google Sheets</title>~is', wp_remote_retrieve_body( $response ), $match ) ) {
                throw new AjaxFailure( 'Cannot verify the sheet title. Check sharing and try again.' );
            }
            $title = html_entity_decode( $match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            set_transient( $key, $title, 300 );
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
