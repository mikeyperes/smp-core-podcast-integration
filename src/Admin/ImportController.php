<?php
/** Expose the importer through the dashboard's existing Core request guards. */
namespace SMP\Podcast\Admin;

use Hexa\PluginCore\WpAdminAjax\{AjaxFailure, AjaxRequest};
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\Settings\ImportSettings;
use SMP\Podcast\Importer\{Engine, Source};

/** Accept only stored providers and server-issued scan, review and run tickets. */
final class ImportController {
    /** Resolve selected settings anew on every request, including a resumed batch. */
    private static function engine( AjaxRequest $request ): Engine {
        $id = Registry::selected();
        $source = Registry::all()[ $id ] ?? null;
        if ( ! $source instanceof Source || $id !== $request->text( 'provider', $id, 'post' ) ) {
            throw new AjaxFailure( 'Save the source first.' );
        }
        return new Engine( $source );
    }

    /** Preserve the scanner action for existing callers. */
    public static function scan( AjaxRequest $request ): array {
        return self::engine( $request )->scan( $request->bool( 'incremental', false, 'post' ), $request->text( 'ticket', '', 'post' ) );
    }

    /** Route preview and confirmation separately so a scan can never trigger a write. */
    public static function handle( AjaxRequest $request ): array {
        $engine = self::engine( $request );
        $ticket = $request->text( 'ticket', '', 'post' );
        return match ( $request->text( 'phase', '', 'post' ) ) {
            'image-mode' => ImportSettings::saveImage( $request->text( 'mode', '', 'post' ) ),
            'image-test' => \SMP\Podcast\Importer\VideoImage::inspect( $request->text( 'link', '', 'post' ) ),
            'publication' => ImportSettings::save( $request->text( 'publication', '', 'post' ) ),
            'overview' => $engine->overview( $request->bool( 'poll', false, 'post' ) ),
            'review' => $engine->review( $ticket, explode( ',', $request->text( 'rows', '', 'post' ) ) ),
            'confirm' => $engine->confirm( $ticket ),
            'step' => $engine->step( $ticket, $request->text( 'recovery', '', 'post' ) ),
            default => throw new AjaxFailure( 'Choose an import step.' ),
        };
    }
}
