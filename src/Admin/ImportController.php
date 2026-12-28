<?php
/** Expose the importer through the dashboard's existing Core request guards. */
namespace SMP\Podcast\Admin;

use Hexa\PluginCore\WpAdminAjax\{AjaxFailure, AjaxRequest};
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\Importer\{Catalog, Engine, Source};

/** Accept only stored providers and server-issued scan, review and run tickets. */
final class ImportController {
    /** Resolve selected settings anew on every request, including a resumed batch. */
    private static function engine( AjaxRequest $request ): Engine {
        $id = Registry::selected();
        $source = Registry::all()[ $id ] ?? null;
        if ( ! $source instanceof Source || $id !== $request->text( 'provider', $id, 'post' ) ) {
            throw new AjaxFailure( 'Save the source first.' );
        }
        return new Engine( $source, Catalog::get( $request->text( 'sheet', '', 'post' ) ) );
    }

    /** Preserve the scanner action for existing callers. */
    public static function scan( AjaxRequest $request ): array {
        return self::engine( $request )->scan();
    }

    /** Route preview and confirmation separately so a scan can never trigger a write. */
    public static function handle( AjaxRequest $request ): array {
        $engine = self::engine( $request );
        $ticket = $request->text( 'ticket', '', 'post' );
        return match ( $request->text( 'phase', '', 'post' ) ) {
            'overview' => $engine->overview(),
            'review' => $engine->review( $ticket, self::selection( $request->text( 'rows', '', 'post' ) ) ),
            'confirm' => $engine->confirm( $ticket ),
            'step' => $engine->step( $ticket ),
            default => throw new AjaxFailure( 'Choose an import step.' ),
        };
    }

    /** Reject invalid positions instead of silently importing a different set. */
    private static function selection( string $numbers ): array {
        if ( ! preg_match( '/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $numbers ) ) {
            throw new AjaxFailure( 'Choose at least one row.' );
        }
        return array_map( 'intval', explode( ',', $numbers ) );
    }
}
