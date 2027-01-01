<?php

declare(strict_types=1);

set_error_handler( static function ( int $severity, string $message, string $file, int $line ): bool {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );

/** Stand in for WordPress' attribute escaping. */
function esc_attr( mixed $value ): string {
    return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}
/** Stand in for WordPress' text escaping. */
function esc_html( mixed $value ): string {
    return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}
/** Stand in for WordPress' class name cleaning. */
function sanitize_html_class( mixed $value ): string {
    return (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $value );
}
/** Stand in for WordPress' JSON writer. */
function wp_json_encode( mixed $value ): string {
    return (string) json_encode( $value );
}

$root = dirname( __DIR__ ) . '/src/WpAdminComponents/';
require dirname( __DIR__ ) . '/src/WpAdminAjax/AjaxClient.php';
foreach ( [ 'CoreUi', 'DynamicButton', 'TaskRunner', 'LiveChecklist', 'FileDrop' ] as $class ) {
    require $root . $class . '.php';
}

use Hexa\PluginCore\WpAdminComponents\FileDrop;
use Hexa\PluginCore\WpAdminComponents\LiveChecklist;

$assertions = 0;
$expect = static function ( bool $condition, string $message ) use ( &$assertions ): void {
    $assertions++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
};

ob_start();
$html = LiveChecklist::render( [
    'label'  => 'Website',
    'words'  => [ 'done' => 'Added' ],
    'groups' => [
        [ 'label' => 'Pages', 'items' => [ [ 'id' => 'page:1', 'title' => 'A <b>', 'state' => 'done', 'note' => 'Read' ], [ 'id' => 'page:2', 'title' => 'B', 'state' => 'odd' ] ] ],
        [ 'label' => 'Places', 'note' => 'Nothing to read.', 'items' => [] ],
    ],
] );
$drop = FileDrop::render( [ 'id' => 'files', 'label' => 'Drop here', 'extensions' => [ 'txt' ], 'max_bytes' => 10, 'multiple' => true ] );
LiveChecklist::render( [ 'groups' => [] ] );
$assets = (string) ob_get_clean();

$expect( str_contains( $html, 'data-id="page:1" data-state="done"' ) && str_contains( $html, 'A &lt;b&gt;' ) && str_contains( $html, 'checklist-state">Added<' ), 'An item shows its escaped name and the host\'s word for its state.' );
$expect( str_contains( $html, 'data-id="page:2" data-state="pending"' ), 'An unknown state counts as waiting, never as done.' );
$expect( str_contains( $html, 'Nothing to read.' ) && 1 === substr_count( $html, '<ul>' ), 'A group without items says why.' );
$expect( str_contains( $html, 'data-hpc-runner-progress' ) && 5 === substr_count( $html, 'data-hpc-checklist-show=' ), 'It has TaskRunner\'s bar and one filter per state.' );
$expect( 1 === substr_count( $assets, 'window.HexaWpCoreLiveChecklist=' ) && 1 === substr_count( $assets, 'window.HexaWpCoreFileDrop=' ), 'The scripts are printed once.' );
$expect( str_contains( $drop, 'accept=".txt" multiple' ) && str_contains( $drop, 'data-max="10"' ) && str_contains( $drop, '<label for="files"' ), 'The file area limits kind and size and has a labeled button.' );

echo "Live checklist passed: {$assertions} assertions.\n";
