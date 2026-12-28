<?php
/** Render the same one-column import workflow for every registered source. */
namespace SMP\Podcast\Admin;

use Hexa\PluginCore\WpAdminComponents\{CoreUi, DynamicButton, TaskRunner};
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\Importer\Source;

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
            'attrs' => [ 'data-smp-import' => $key ], 'disabled' => in_array( $key, [ 'scan', 'review' ], true ),
        ] );
    }

    /** Provide accessible labels and templates without embedding private source data. */
    public static function render( Source $source ): string {
        $badges = '';
        foreach ( [ 'new' => 'success', 'changed' => 'warning', 'unchanged' => 'neutral', 'problems' => 'danger',
            'created' => 'success', 'updated' => 'success', 'skipped' => 'neutral', 'failed' => 'danger', 'pending' => 'warning', 'working' => 'info' ] as $state => $tone ) {
            $badges .= '<template data-smp-badge="' . $state . '">' . CoreUi::pill( 'problems' === $state ? 'Problem' : ucfirst( $state ), $tone ) . '</template>';
        }
        $id = Registry::selected() === $source->id() ? 'smp-sync-import' : 'smp-sync-import-' . $source->id();
        $body = '<section id="' . esc_attr( $id ) . '" class="smp-scan hpc-runner-app" data-smp-scan data-saved-source="'
            . esc_attr( Registry::selected() ) . '" aria-label="Sync / Import">'
            . '<div class="smp-scan-provider">' . esc_html( $source->label() ) . '</div>'
            . '<div data-smp-attribution></div>'
            // Summary: share one position for all actions and progress above the list.
            // Issue: replacing a long selection left the next step far from the pressed control.
            // Solution: keep Core controls in one stable region across every phase.
            // Test: import-screen.php checks the control order.
            . '<div class="smp-import-stage">'
            . '<div data-smp-actions="pick" hidden>' . self::button( 'review', 'Review import (0)' ) . '</div>'
            . '<div data-smp-actions="review" hidden>' . self::button( 'confirm', 'Confirm import' ) . self::button( 'back', 'Back' ) . '</div>'
            . '<div data-smp-actions="resume" hidden>' . self::button( 'resume', 'Resume import' ) . '</div>'
            . '<div data-smp-actions="scan">' . self::button( 'scan', 'Scan' ) . '</div>'
            . '<div role="status" aria-atomic="true" data-smp-scan-status hidden></div>'
            . TaskRunner::progress( [ 'title' => 'Reading source…', 'stop' => true ] )
            . '</div><div data-smp-rows hidden></div>'
            . '<div data-smp-history hidden></div>'
            . '<template data-smp-section>' . CoreUi::detail_card( [ 'open' => true, 'meta_html' => '<span data-smp-counts></span>' ] ) . '</template>'
            . '<template data-smp-fold>' . CoreUi::inline_details( '', '' ) . '</template>'
            . '<template data-smp-external>' . CoreUi::external_link( '', '', 'smp-sheet-link' ) . '</template>'
            . '<template data-smp-toolbar><div class="smp-scan-tools">' . self::button( 'new', 'Select new' )
            . self::button( 'changed', 'Select changed' ) . self::button( 'clear', 'Clear' ) . '</div></template>'
            . $badges . '</section>';
        return CoreUi::card( [ 'title' => 'Sync / Import', 'body_html' => $body ] );
    }
}
