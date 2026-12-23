<?php
/** Resolves the site's episode source and provides its discovery data. */

namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Settings\PodcastSettings;

/** Keep selection and source identity consistent across the form, CLI and REST. */
final class Registry {
    public const FIELD = 'episode_source';
    public const OPTION = PodcastSettings::OPTIONS_POST_ID . '_' . self::FIELD;

    /** Collect built-ins and valid extensions once, keeping the first owner of each ID. */
    public static function all(): array {
        static $sources = null;
        if ( null === $sources ) {
            $sources = [];
            $extra = apply_filters( 'smp_core_podcast_integration_episode_sources', [] );
            foreach ( array_merge( [ new Website(), new GoogleSheet() ], (array) $extra ) as $source ) {
                if ( ! $source instanceof EpisodeSource ) {
                    continue;
                }
                $id = $source->id();
                if ( '' !== $id && sanitize_key( $id ) === $id && ! isset( $sources[ $id ] ) ) {
                    $sources[ $id ] = $source;
                }
            }
        }
        return $sources;
    }

    /** Preserve an explicit choice even if the providing plugin is temporarily disabled. */
    public static function selected(): string {
        $saved = get_option( self::OPTION, '' );
        if ( is_string( $saved ) && '' !== $saved ) {
            return $saved;
        }
        return GoogleSheet::has_link() ? GoogleSheet::ID : Website::ID;
    }

    /** Store the upgrade default once without overwriting a concurrent admin choice. */
    public static function start(): void {
        if ( false === get_option( self::OPTION ) ) {
            add_option( self::OPTION, self::selected() );
        }
        $source = self::all()[ self::selected() ] ?? null;
        if ( $source && null === $source->unavailable_reason() ) {
            $source->register_hooks();
        }
    }

    /** Share only source metadata, never field values or private links. */
    public static function report(): array {
        $rows = [];
        foreach ( self::all() as $source ) {
            $reason = $source->unavailable_reason();
            $rows[] = [
                'id' => $source->id(),
                'label' => $source->label(),
                'description' => $source->description(),
                'ready' => null === $reason,
                'reason' => $reason,
            ];
        }
        return [ 'selected' => self::selected(), 'sources' => $rows ];
    }
}
