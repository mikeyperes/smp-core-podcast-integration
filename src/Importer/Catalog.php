<?php
/** Register structures independently of transport and screen code. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\{Episodes, Hosts, Structure};
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Declare the available podcast structures once. */
final class Catalog {
    /** Extensions add a keyed Structure without changing a provider. */
    public static function all(): array {
        return apply_filters( 'smp_core_podcast_integration_import_structures', [
            'episodes' => new Episodes(), 'guests' => new Hosts(),
        ] );
    }

    /** Fail closed on a forged or retired structure. */
    public static function get( string $id ): Structure {
        return self::all()[ $id ] ?? throw new AjaxFailure( 'Choose a structure.' );
    }
}
