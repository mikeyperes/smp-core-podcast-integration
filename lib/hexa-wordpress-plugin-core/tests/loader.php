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
/** Stand in for translation. */
function __( string $text ): string {
    return $text;
}

require dirname( __DIR__ ) . '/src/PublicComponents/Loader.php';

use Hexa\PluginCore\PublicComponents\Loader;

$assertions = 0;
$expect = static function ( bool $condition, string $message ) use ( &$assertions ): void {
    $assertions++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
};

$plain = Loader::html();
$expect( str_contains( $plain, 'data-hexa-loader="loading"' ) && str_contains( $plain, 'role="status">Loading</p>' ), 'It starts loading, with words screen readers announce.' );
$expect( ! str_contains( $plain, '<button' ) && ! str_contains( $plain, 'hexa-loader__mark' ) && ! str_contains( $plain, 'data-slow' ), 'Parts nobody asked for are left out.' );
$full = Loader::html( [ 'label' => 'Connecting <b>', 'slow' => 'Still "trying"', 'failed' => 'No answer', 'retry' => 'Try again', 'mark' => '<img src="a.png" alt="">', 'class' => 'x' ] );
$expect( str_contains( $full, 'Connecting &lt;b&gt;</p>' ) && str_contains( $full, 'data-slow="Still &quot;trying&quot;"' ) && str_contains( $full, 'data-failed="No answer"' ), 'Words are escaped and kept per state.' );
$expect( str_contains( $full, 'data-hexa-loader-retry hidden>Try again</button>' ), 'The button waits until it is needed.' );
$expect( str_contains( $full, '<span class="hexa-loader__mark"><img src="a.png" alt=""></span>' ) && str_contains( $full, 'class="hexa-loader x"' ), 'The host\'s mark and class are placed.' );
$css = Loader::css();
$expect( ! str_contains( $css, '<' ), 'The styles can sit inside any style element.' );
$still = strstr( $css, '@media (prefers-reduced-motion:no-preference)', true );
$expect( is_string( $still ) && ! str_contains( $still, 'animation' ), 'Nothing moves unless motion is welcome.' );

echo "PASS: loader ({$assertions} assertions).\n";
