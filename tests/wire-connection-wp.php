<?php
/**
 * Checks the connection to Hexa PR Wire inside WordPress: `wp eval-file tests/wire-connection-wp.php`.
 * Every web request is answered here, so nothing leaves the site; every setting is put back.
 */

use Hexa\PluginCore\CredentialVault\CredentialStore;
use SMP\Podcast\Config;
use SMP\Podcast\Integrations\WireConnection;
use SMP\Podcast\Settings\PressFeedSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
    echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
    $failures += $passed ? 0 : 1;
};
$sent = [];
$answer = [ 200, [ 'success' => true, 'state' => 'waiting', 'message' => 'Waiting.', 'notice_url' => '' ] ];
add_filter( 'pre_http_request', static function ( $unused, array $request, string $url ) use ( &$sent, &$answer ): array {
    $sent[] = [ $url, json_decode( (string) $request['body'], true ) ];

    return [ 'headers' => [], 'body' => (string) wp_json_encode( $answer[1] ), 'response' => [ 'code' => $answer[0], 'message' => '' ], 'cookies' => [], 'filename' => null ];
}, PHP_INT_MAX, 3 );

$store = new CredentialStore();
$options = [ PressFeedSettings::ENABLED, PressFeedSettings::NOTICE_URL, WireConnection::OPTION ];
$before = array_combine( $options, array_map( static fn( string $name ) => get_option( $name, null ), $options ) );
$key_before = $store->get( Config::SLUG, 'press_feed_key' );
$planned = wp_next_scheduled( WireConnection::CHECK );
try {
    delete_option( WireConnection::OPTION );
    update_option( PressFeedSettings::ENABLED, false, false );
    $check( ! WireConnection::ask( 'Nora Example', 'nora@example.com' )['success'] && [] === $sent, 'nothing is sent while the press feed is off' );
    $key = PressFeedSettings::new_key();
    update_option( PressFeedSettings::ENABLED, true, false );
    PressFeedSettings::save_notice_url( '' );
    $check( ! WireConnection::ask( 'Nora Example', 'not-an-email' )['success'] && [] === $sent, 'a wrong owner email is refused here' );
    WireConnection::ask( 'Nora Example', 'nora@example.com' );
    [ $url, $body ] = $sent[0];
    $check( str_starts_with( $url, 'https://hexaprwire.com/wp-json/' ) && $key === $body['feed_key'] && home_url( '/' ) === $body['site'] && 'nora@example.com' === $body['owner_email'], 'the request names this site, its feed and the owner' );
    $check( 'waiting' === WireConnection::saved()['state'] && wp_next_scheduled( WireConnection::CHECK ) > time() + 3000, 'it waits and looks again in an hour' );
    $answer[1] = [ 'success' => true, 'state' => 'connected', 'message' => 'Connected.', 'notice_url' => 'https://example.com/notice' ];
    ( new WireConnection() )->check();
    $check( 'connected' === WireConnection::saved()['state'] && 'https://example.com/notice' === PressFeedSettings::notice_url() && ! wp_next_scheduled( WireConnection::CHECK ), 'once connected the notice address is saved and it stops looking' );
    $answer = [ 500, [] ];
    $check( ! WireConnection::ask( 'Nora Example', 'nora@example.com' )['success'] && 'connected' === WireConnection::saved()['state'], 'a failed look does not undo the connection' );
} finally {
    foreach ( $before as $name => $value ) {
        null === $value ? delete_option( $name ) : update_option( $name, $value, false );
    }
    null === $key_before ? $store->delete( Config::SLUG, 'press_feed_key' ) : $store->store( Config::SLUG, 'press_feed_key', $key_before );
    wp_clear_scheduled_hook( WireConnection::CHECK );
    if ( $planned ) {
        wp_schedule_single_event( $planned, WireConnection::CHECK );
    }
}
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
