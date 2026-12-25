<?php
/** Render the read-only Sync / Import section inside the Google Sheet settings. */

namespace SMP\Podcast\Admin;

use Hexa\PluginCore\WpAdminComponents\CoreUi;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use Hexa\PluginCore\WpAdminComponents\TaskRunner;
use SMP\Podcast\EpisodeSources\GoogleSheet;
use SMP\Podcast\EpisodeSources\Registry;

/** Reuse the settings form's source selection without posting a new setting. */
final class ScanPanel {
    /** Keep every structure's label and saved link tied to its column declaration. */
    public static function render( GoogleSheet $source ): string {
        $options = '';
        foreach ( $source->column_maps() as $list ) {
            $scanner = new $list['scanner']();
            $options .= '<option value="' . esc_attr( $list['id'] ) . '">' . esc_html( $scanner->label() ) . '</option>';
        }
        $button = DynamicButton::render( [
            'label' => 'Scan sheet', 'working_label' => 'Scanning…',
            'attrs' => [ 'data-smp-run-scan' => true ], 'disabled' => true, 'render_assets' => false,
        ] );
        $badges = '';
        foreach ( [ 'new' => 'success', 'changed' => 'warning', 'unchanged' => 'neutral', 'problems' => 'danger' ] as $state => $tone ) {
            $label = 'problems' === $state ? 'Problem' : ucfirst( $state );
            $badges .= '<template data-smp-badge="' . $state . '">' . CoreUi::pill( $label, $tone ) . '</template>';
        }
        $body = '<section id="smp-sync-import" class="smp-scan hpc-runner-app" data-smp-scan data-saved-source="'
            . esc_attr( Registry::selected() ) . '" aria-label="Sync / Import">'
            . '<div class="smp-scan-heading"><strong>' . esc_html( $source->label() ) . '</strong>'
            . CoreUi::pill( 'Dry run only', 'neutral' ) . '</div>'
            . '<label><span class="hexa-field-label">Structure</span><select data-smp-structure>' . $options . '</select></label>'
            . '<div>' . $button . '</div>'
            . '<div role="status" aria-atomic="true" data-smp-scan-status></div>'
            . TaskRunner::progress( [ 'title' => 'Reading sheet…' ] )
            . '<div data-smp-totals hidden></div><div data-smp-rows hidden></div>' . $badges . '</section>';
        return CoreUi::card( [ 'title' => 'Sync / Import', 'body_html' => $body ] );
    }
}
