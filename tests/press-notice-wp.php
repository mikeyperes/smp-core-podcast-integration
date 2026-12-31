<?php
/**
 * Checks the publish notice inside WordPress: `wp eval-file tests/press-notice-wp.php`.
 * Every web request is answered here, so nothing leaves the site; no episode is changed. Settings are put back.
 */

use Hexa\PluginCore\CredentialVault\CredentialStore;
use SMP\Podcast\Config;
use SMP\Podcast\Integrations\PressNotice;
use SMP\Podcast\Settings\PodcastSettings;
use SMP\Podcast\Settings\PressFeedSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
    echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
    $failures += $passed ? 0 : 1;
};
$sent = [];
$status = 202;
/** Stands in for the receiver: keeps the request and gives the wanted answer. */
$receiver = static function ( $answer, array $request, string $url ) use ( &$sent, &$status ): array {
    $sent[] = $request + [ 'url' => $url ];

    return [ 'headers' => [], 'body' => '{"message":"ok"}', 'response' => [ 'code' => $status, 'message' => '' ], 'cookies' => [], 'filename' => null ];
};
/** The one episode under test counts as published today, without changing it. */
$fresh = static fn( $time, $format, $gmt ) => 'U' === $format ? time() : $time;

$store = new CredentialStore();
$options = [ PressFeedSettings::ENABLED, PressFeedSettings::NOTICE_URL, PressNotice::LAST ];
$before = array_combine( $options, array_map( static fn( string $name ) => get_option( $name, null ), $options ) );
$key_before = $store->get( Config::SLUG, 'press_feed_key' );
$episode = get_posts( PodcastSettings::scoped_query_args( [ 'post_type' => PodcastSettings::content_type(), 'post_status' => 'publish', 'posts_per_page' => 1 ] ) )[0];
$mark_before = get_post_meta( $episode->ID, PressNotice::SENT, true );
delete_post_meta( $episode->ID, PressNotice::SENT );
add_filter( 'pre_http_request', $receiver, PHP_INT_MAX, 3 );
$notice = new PressNotice();
try {
    $key = PressFeedSettings::new_key();
    update_option( PressFeedSettings::ENABLED, true, false );
    $check( '' !== PressFeedSettings::save_notice_url( 'http://example.com/x' ), 'an address without https is refused' );
    PressFeedSettings::save_notice_url( '' );
    add_filter( 'get_post_time', $fresh, 10, 3 );
    $notice->send( $episode->ID );
    $check( [] === $sent, 'no address, no notice' );
    PressFeedSettings::save_notice_url( 'https://example.com/notice' );
    remove_filter( 'get_post_time', $fresh, 10 );
    if ( (int) get_post_time( 'U', true, $episode ) < time() - 7 * DAY_IN_SECONDS ) {
        $notice->send( $episode->ID );
        $check( [] === $sent, 'an old episode is not announced' );
    }
    add_filter( 'get_post_time', $fresh, 10, 3 );
    $notice->remember( 'publish', 'publish', $episode );
    $notice->send_remembered();
    $check( [] === $sent, 'saving a live episode again is not a publish' );

    $status = 503;
    $notice->send( $episode->ID );
    $check( false !== wp_next_scheduled( PressNotice::RETRY, [ $episode->ID, 2 ] ) && ! get_post_meta( $episode->ID, PressNotice::SENT, true ), 'a receiver that is down is tried again' );
    wp_clear_scheduled_hook( PressNotice::RETRY, [ $episode->ID, 2 ] );
    $notice->send( $episode->ID, 5 );
    $check( false === wp_next_scheduled( PressNotice::RETRY, [ $episode->ID, 6 ] ), 'after five tries it stops' );
    $status = 403;
    $notice->send( $episode->ID );
    $check( false === wp_next_scheduled( PressNotice::RETRY, [ $episode->ID, 2 ] ), 'a refused key is not tried again' );

    $status = 202;
    $sent = [];
    $notice->remember( 'publish', 'future', $episode );
    $notice->send_remembered();
    $request = $sent[0] ?? [];
    $check( 1 === count( $sent ) && (string) $episode->ID === ( json_decode( $request['body'], true )['episode_id'] ?? '' ), 'a scheduled episode going live is announced' );
    $check( hash_equals( hash_hmac( 'sha256', $request['headers']['X-Hexa-Timestamp'] . '.' . $request['body'], $key ), $request['headers']['X-Hexa-Signature'] ), 'the notice is signed with the feed key' );
    $check( ! str_contains( (string) wp_json_encode( $request ), $key ), 'the key itself is not sent' );
    $notice->send( $episode->ID );
    $check( 1 === count( $sent ), 'an episode is announced once' );
} finally {
    remove_filter( 'pre_http_request', $receiver, PHP_INT_MAX );
    remove_filter( 'get_post_time', $fresh, 10 );
    foreach ( $before as $name => $value ) {
        null === $value ? delete_option( $name ) : update_option( $name, $value, false );
    }
    null === $key_before ? $store->delete( Config::SLUG, 'press_feed_key' ) : $store->store( Config::SLUG, 'press_feed_key', $key_before );
    '' === $mark_before ? delete_post_meta( $episode->ID, PressNotice::SENT ) : update_post_meta( $episode->ID, PressNotice::SENT, $mark_before );
}
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
