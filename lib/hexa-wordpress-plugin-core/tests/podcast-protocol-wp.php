<?php
/** Checks the podcast connection's request, proof and answer inside WordPress, with every web request answered here: `wp eval-file tests/podcast-protocol-wp.php`. */

require_once dirname( __DIR__ ) . '/src/PressReleaseSyndication/Protocol.php';
require_once dirname( __DIR__ ) . '/src/PressReleaseSyndication/PodcastProtocol.php';

use Hexa\PluginCore\PressReleaseSyndication\PodcastProtocol as P;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
$good = [ 'name' => 'The Example Show', 'site' => 'https://Show.example.com', 'feed_url' => 'https://show.example.com/feed/podcast-press/', 'feed_key' => str_repeat( 'k', 40 ), 'owner_name' => 'Jane Example', 'owner_email' => 'Jane@Example.com' ];
$clean = P::request( $good );
$check( is_array( $clean ) && 'https://show.example.com/' === $clean['site'] && 'jane@example.com' === $clean['owner_email'], 'a full request is taken and tidied' );
foreach ( [ 'no name' => [ 'name' => '' ], 'plain http' => [ 'site' => 'http://show.example.com' ], 'a feed on another site' => [ 'feed_url' => 'https://other.example.com/feed/' ], 'a wrong email' => [ 'owner_email' => 'jane' ], 'an address with a port' => [ 'feed_url' => 'https://show.example.com:8443/feed/' ] ] as $what => $change ) {
	$check( is_string( P::request( $change + $good ) ), $what . ' is refused' );
}
$reply = [ 200, '' ];
$asked = [];
add_filter( 'pre_http_request', static function ( $answer, array $request, string $url ) use ( &$reply, &$asked ) {
	$asked[] = [ $url, $request ];

	return [ 'headers' => [], 'body' => $reply[1], 'response' => [ 'code' => $reply[0], 'message' => '' ], 'cookies' => [], 'filename' => null ];
}, PHP_INT_MAX, 3 );
$reply = [ 200, '<rss xmlns:hexa="' . P::FEED_NAMESPACE . '"></rss>' ];
$check( '' === P::prove( $clean ) && $good['feed_key'] === $asked[0][1]['headers'][ P::FEED_KEY_HEADER ], 'the site\'s own press feed, opened with its key, is proof' );
$reply = [ 403, 'This feed needs its key.' ];
$check( '' !== P::prove( $clean ), 'a feed that refuses the key is no proof' );
$reply = [ 200, '<html>A page</html>' ];
$check( '' !== P::prove( $clean ), 'a page that is no press feed is no proof' );
$reply = [ 200, (string) wp_json_encode( P::answer( 'waiting', 'Waiting for approval.' ) ) ];
$check( 'waiting' === P::send( 'https://wire.example.com', $good )['state'] && str_starts_with( end( $asked )[0], 'https://wire.example.com/wp-json/hprwc/v1/podcasts/connect' ), 'a request is sent to the wire and its answer read' );
$reply = [ 422, '{"success":false,"message":"Not this one."}' ];
$check( 'Not this one.' === P::send( 'https://wire.example.com', $good )['message'], 'a refusal keeps its reason' );
$reply = [ 200, '{"success":true,"state":"anything"}' ];
$check( ! P::send( 'https://wire.example.com', $good )['success'], 'an unknown state is no answer' );
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
