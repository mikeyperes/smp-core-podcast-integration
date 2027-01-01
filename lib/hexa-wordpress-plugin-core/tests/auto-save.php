<?php

declare(strict_types=1);

set_error_handler( static function ( int $severity, string $message, string $file, int $line ): bool {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );

const DB_NAME = 'example';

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
/** Record which options were dropped from this request's copy. */
function wp_cache_delete( string $key, string $group ): bool {
    $GLOBALS['dropped'][] = $group . ':' . $key;
    return true;
}

/** Stand in for the database's named locks. */
final class LockDatabase {
    public string $prefix = 'wp_';
    public array $log = [];
    public bool $free = true;

    /** Fill in the placeholders. */
    public function prepare( string $query, mixed ...$values ): string {
        return vsprintf( $query, $values );
    }

    /** Give the lock only while it is free. */
    public function get_var( string $query ): string {
        $this->log[] = $query;
        return $this->free ? '1' : '0';
    }

    /** Record the release. */
    public function query( string $query ): void {
        $this->log[] = $query;
    }
}

$src = dirname( __DIR__ ) . '/src/';
foreach ( [ 'WpAdminAjax/AjaxFailure', 'WpAdminAjax/AjaxClient', 'WpAdminAjax/SaveLock', 'PublicComponents/Loader', 'WpAdminComponents/CoreUi', 'WpAdminComponents/AdminLoader', 'WpAdminComponents/AutoSave' ] as $class ) {
    require $src . $class . '.php';
}

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\SaveLock;
use Hexa\PluginCore\WpAdminComponents\AdminLoader;
use Hexa\PluginCore\WpAdminComponents\AutoSave;

ob_start();
AutoSave::render_assets();
AutoSave::render_assets();
$compact = AdminLoader::render( [ 'label' => 'Reading <b>', 'compact' => true, 'hidden' => true ] );
$plain   = AdminLoader::render( [ 'failed' => 'No answer' ] );
$assets  = (string) ob_get_clean();

// tests/auto-save.js runs these scripts.
if ( in_array( '--scripts', $argv ?? [], true ) ) {
    preg_match_all( '#<script>(.*?)</script>#s', $assets, $scripts );
    echo json_encode( array_values( array_filter( $scripts[1], static fn( string $script ): bool => (bool) preg_match( '/HexaWpCore(Ajax|Loader|AutoSave)=/', $script ) ) ) );
    exit;
}

$assertions = 0;
$expect = static function ( bool $condition, string $message ) use ( &$assertions ): void {
    $assertions++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
};

foreach ( [ 'Ajax', 'Loader', 'AutoSave' ] as $name ) {
    $expect( 1 === substr_count( $assets, "window.HexaWpCore{$name}=" ), "The {$name} script is printed once, with everything it needs." );
}
$expect( str_starts_with( $compact, '<div hidden class="hexa-loader hpc-loader is-compact"' ) && str_contains( $compact, 'Reading &lt;b&gt;</p>' ), 'A compact loader can wait out of sight, with escaped words.' );
$expect( str_contains( $plain, 'data-failed="No answer"' ) && str_contains( $plain, 'data-slow="This is taking longer' ) && str_contains( $plain, '>Try again</button>' ), 'The host replaces only the words it names.' );

$GLOBALS['wpdb']    = new LockDatabase();
$GLOBALS['dropped'] = [];
$result = SaveLock::run( 'settings', static fn(): string => 'outer ' . SaveLock::run( 'settings', static fn(): string => 'inner' ), [ 'my_option' ] );
$expect( 'outer inner' === $result && 2 === count( $GLOBALS['wpdb']->log ), 'A save inside a save uses the lock it already has.' );
$expect( str_contains( $GLOBALS['wpdb']->log[0], 'GET_LOCK' ) && str_contains( $GLOBALS['wpdb']->log[1], 'RELEASE_LOCK' ), 'The lock is taken first and given back last.' );
$expect( [ 'options:alloptions', 'options:notoptions', 'options:my_option' ] === $GLOBALS['dropped'], 'The options are read again once it is this save\'s turn.' );
try {
    SaveLock::run( 'settings', static fn() => throw new DomainException( 'refused' ) );
} catch ( DomainException ) {
    $expect( str_contains( end( $GLOBALS['wpdb']->log ), 'RELEASE_LOCK' ), 'A refused save gives the lock back.' );
}
$GLOBALS['wpdb']->free = false;
try {
    SaveLock::run( 'settings', static fn() => $expect( false, 'Work must not start without the lock.' ) );
    $expect( false, 'A busy lock must be reported.' );
} catch ( AjaxFailure $failure ) {
    $expect( 'busy' === $failure->payload()['code'] && 409 === $failure->status_code(), 'A save that waited too long says so and stores nothing.' );
}

echo "PASS: auto-save ({$assertions} assertions).\n";
