<?php
/** Connects the episode source registry to WordPress and Hexa WP Core. */

namespace SMP\Podcast\EpisodeSources;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\Fields\Hooks;
use SMP\Podcast\Config;

/** Register intake and read-only discovery alongside the existing podcast modules. */
final class SourceModule implements ModuleInterface {
    /** Let WordPress register the configured content type before checking readiness. */
    public function register(): void {
        add_action( \SMP\Podcast\Importer\RunStore::CLEANUP, [ \SMP\Podcast\Importer\RunStore::class, 'expire' ] );
        add_action( 'init', [ Registry::class, 'start' ], 30 );
        add_action( 'admin_init', [ \SMP\Podcast\Settings\ImportSettings::class, 'registerKey' ] );
        add_action( 'admin_init', [ SourceSettings::class, 'retire_maps' ] );
        add_action( 'rest_api_init', [ $this, 'routes' ] );
        Hooks::on( 'validate_value/key=' . SourceSettings::KEY, [ SourceSettings::class, 'validate' ], 10, 2 );
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            \WP_CLI::add_command( 'smp-podcast episode-sources', [ $this, 'lookup' ] );
        }
    }

    /** Expose the same report only to administrators who manage podcast settings. */
    public function routes(): void {
        register_rest_route( 'smp-podcast/v1', '/episode-sources', [
            'methods' => \WP_REST_Server::READABLE,
            'permission_callback' => static fn(): bool => current_user_can( Config::CAPABILITY ),
            'callback' => [ Registry::class, 'report' ],
        ] );
    }

    /** Print machine-readable inventory with no saved credentials or URLs. */
    public function lookup(): void {
        \WP_CLI::line( wp_json_encode( Registry::report(), JSON_UNESCAPED_SLASHES ) );
    }
}
