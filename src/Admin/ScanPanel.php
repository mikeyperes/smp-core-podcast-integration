<?php
/** Render the same one-column import workflow for every registered source. */
namespace SMP\Podcast\Admin;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton, TaskRunner};
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\Importer\{Catalog, Source};

/** The panel is independent of the surrounding settings form's save action. */
final class ScanPanel {
    /** Render a Core control that can never submit the settings form. */
    private static function button( string $key, string $label ): string {
        return DynamicButton::render( [
            'label' => $label, 'working_label' => 'Working…', 'render_assets' => false,
            // Summary: distinguish bulk helpers from the primary workflow action.
            // Issue: every control previously had equal visual weight.
            // Solution: use Core's secondary class for selection helpers and navigation.
            'class' => in_array( $key, [ 'new', 'changed', 'clear', 'back' ], true ) ? 'hpc-button secondary' : 'hpc-button',
            'attrs' => [ 'data-smp-import' => $key ], 'disabled' => 'scan' === $key,
        ] );
    }

    /** Provide accessible labels and templates without embedding private source data. */
    public static function render( Source $source ): string {
        $options = $badges = '';
        foreach ( Catalog::all() as $id => $structure ) {
            $options .= '<option value="' . esc_attr( $id ) . '">' . esc_html( $structure->label() ) . '</option>';
        }
        foreach ( [ 'new' => 'success', 'changed' => 'warning', 'unchanged' => 'neutral', 'problems' => 'danger',
            'created' => 'success', 'updated' => 'success', 'skipped' => 'neutral', 'failed' => 'danger', 'pending' => 'warning' ] as $state => $tone ) {
            $badges .= '<template data-smp-badge="' . $state . '">' . CoreUi::pill( 'problems' === $state ? 'Problem' : ucfirst( $state ), $tone ) . '</template>';
        }
        $id = Registry::selected() === $source->id() ? 'smp-sync-import' : 'smp-sync-import-' . $source->id();
        $body = '<section id="' . esc_attr( $id ) . '" class="smp-scan hpc-runner-app" data-smp-scan data-saved-source="'
            . esc_attr( Registry::selected() ) . '" aria-label="Sync / Import">'
            . '<label><span class="hexa-field-label">Structure</span><select data-smp-structure>' . $options . '</select></label>'
            . '<div class="smp-scan-heading" data-smp-attribution></div>'
            . '<div data-smp-actions="scan">' . self::button( 'scan', 'Scan' ) . '</div>'
            . '<div role="status" aria-atomic="true" data-smp-scan-status></div>'
            . TaskRunner::progress( [ 'title' => 'Reading source…', 'stop' => true ] )
            . '<div data-smp-totals hidden></div>'
            . '<div data-smp-actions="pick" hidden>' . self::button( 'new', 'Select all new' )
            . self::button( 'changed', 'Select all changed' ) . self::button( 'clear', 'Clear selection' ) . '</div>'
            . '<div data-smp-rows hidden></div>'
            . '<div data-smp-actions="pick" hidden>' . self::button( 'review', 'Review selection' ) . '</div>'
            . '<div data-smp-actions="review" hidden>' . self::button( 'confirm', 'Confirm import' ) . self::button( 'back', 'Back to selection' ) . '</div>'
            . '<div data-smp-actions="resume" hidden>' . self::button( 'resume', 'Resume import' ) . '</div>'
            . '<div data-smp-history hidden></div>' . $badges . '</section>';
        return CoreUi::card( [ 'title' => 'Sync / Import', 'body_html' => $body ] );
    }
}
