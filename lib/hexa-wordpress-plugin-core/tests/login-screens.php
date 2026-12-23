<?php

declare(strict_types=1);

// LoginScreens: theme normalization, the card markup contract and the WordPress login heading.

set_error_handler( static function ( int $severity, string $message, string $file, int $line ): bool {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );

/** Escape like WordPress for attributes. */
function esc_attr( mixed $value ): string { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/** Escape like WordPress for text. */
function esc_html( mixed $value ): string { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/** Escape a URL for display. */
function esc_url( mixed $value ): string { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/** Keep only the characters WordPress allows in a raw URL (drops quotes and tags). */
function esc_url_raw( mixed $value, array $protocols = [] ): string { return (string) preg_replace( '/[^a-z0-9\-~+_.?#=!&;,\/:%@$|*\'()\[\]\\\\]/i', '', (string) $value ); }
/** Return text untranslated. */
function __( string $text ): string { return $text; }
/** Return a fixed site name. */
function get_bloginfo( string $key ): string { return 'Example Site'; }
/** Return a fixed site icon. */
function get_site_icon_url( int $size ): string { return 'https://example.test/icon.png'; }
/** Read an in-memory option. */
function get_option( string $key, mixed $default ): mixed { return $GLOBALS['options'][ $key ] ?? $default; }
/** Write an in-memory option. */
function update_option( string $key, mixed $value, bool $autoload ): bool { $GLOBALS['options'][ $key ] = $value; return true; }
/** Build a home URL on a test domain. */
function home_url( string $path ): string { return 'https://example.test' . $path; }
/** Lowercase a key and drop unsafe characters. */
function sanitize_key( string $key ): string { return strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $key ) ); }
/** Return the value unchanged (no slashes in tests). */
function wp_unslash( mixed $value ): mixed { return $value; }

foreach ( [ 'LoginTheme', 'LoginStyles', 'LoginCard', 'WpLoginScreen' ] as $class ) {
    require dirname( __DIR__ ) . '/src/LoginScreens/' . $class . '.php';
}

use Hexa\PluginCore\LoginScreens\LoginCard;
use Hexa\PluginCore\LoginScreens\LoginTheme;
use Hexa\PluginCore\LoginScreens\WpLoginScreen;

$assertions = 0;
/** Count an assertion and stop at the first failure. */
$expect = static function ( bool $condition, string $message ) use ( &$assertions ): void {
    $assertions++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
};

// Defaults: invalid colors fall back, an empty logo falls back to the site icon.
$theme = LoginTheme::from( [ 'accent' => 'green', 'background' => '#ABC' ] );
$expect( [ 'logo' => '', 'accent' => '#4ade80', 'background' => '#abc' ] === $theme->to_array(), 'Colors are validated and lowercased.' );
$expect( str_contains( $theme->variables(), '--hx-login-logo:url("https://example.test/icon.png")' ), 'An empty logo uses the site icon.' );

// A hostile logo cannot close the CSS string or the style element.
$hostile = LoginTheme::from( [ 'logo' => 'https://x.test/a.png");}</style><script>' ] )->variables();
$expect( ! str_contains( $hostile, '</style' ) && 2 === substr_count( $hostile, '"' ), 'The logo URL keeps no quote or tag.' );

// Saving normalizes and the saved theme reads back.
LoginTheme::save( [ 'logo' => 'https://example.test/logo.webp', 'accent' => '#22C55E', 'background' => '' ] );
$saved = LoginTheme::saved()->to_array();
$expect( '#22c55e' === $saved['accent'] && '#070b08' === $saved['background'], 'The saved theme reads back normalized.' );

// The card: logo, title, one line, typed notices, form and footer, with its styles beside it.
$card = LoginCard::html( [
    'title' => 'Host sign-in', 'subtitle' => 'Manage your profile',
    'notices' => [ [ 'error', 'Wrong <password>' ], [ 'success', 'Signed out' ] ],
    'form' => '<form id="f"></form>', 'footer' => '<a href="#">Forgot?</a>',
] );
$expect( str_contains( $card, '<style id="hexa-login-card-css">' ), 'The card carries its stylesheet.' );
$expect( str_contains( $card, 'class="hx-login-logo" src="https://example.test/logo.webp"' ), 'The saved logo shows.' );
$expect( str_contains( $card, '<div class="hx-login-head"><div class="hx-login-title" role="heading" aria-level="2">Host sign-in</div><div class="hx-login-sub">Manage your profile</div></div>' ), 'Title and line render.' );
$expect( str_contains( $card, 'hx-login-notice hx-login-notice--error" role="alert"><p>Wrong &lt;password&gt;</p>' ), 'Errors are escaped and announced.' );
$expect( str_contains( $card, 'class="hx-login-notice" role="status"><p>Signed out</p>' ), 'Other notices are status boxes.' );
$expect( str_contains( $card, '<form id="f"></form><div class="hx-login-footer"><a href="#">Forgot?</a></div>' ), 'Form then footer.' );
$expect( ! str_contains( LoginCard::html( [ 'title' => 'x', 'styled' => false ] ), '<style' ), 'styled=false prints no plugin CSS.' );

// The WordPress login heading follows the action and stays above other messages.
$screen = new WpLoginScreen( LoginTheme::saved() );
$expect( str_starts_with( $screen->heading( '<p class="message">x</p>' ), '<div class="hx-login-head"><h2 class="hx-login-title">Sign in</h2><p class="hx-login-sub">Welcome back to Example Site</p></div><p class="message">x</p>' ), 'Sign-in heading precedes messages.' );
$_REQUEST['action'] = 'lostpassword';
$expect( '<div class="hx-login-head hx-login-head--guide"><h2 class="hx-login-title">Reset your password</h2></div>' === $screen->heading( '' ), 'Lost password has its own title.' );
$expect( str_contains( $screen->back_link(), '>Back to Example Site</a>' ), 'The back link names the site.' );

echo "login-screens: {$assertions} assertions passed\n";
