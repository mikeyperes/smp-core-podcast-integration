<?php
/**
 * Checks the press feed inside WordPress: `wp eval-file tests/press-feed-wp.php`.
 * It answers through the feed's own code with a key made for the test, and puts the site's key back afterwards.
 */

use Hexa\PluginCore\CredentialVault\CredentialStore;
use SMP\Podcast\Config;
use SMP\Podcast\Frontend\PressFeed;
use SMP\Podcast\Settings\PodcastSettings;
use SMP\Podcast\Settings\PressFeedSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
    echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
    $failures += $passed ? 0 : 1;
};
/** Asks the feed the way a reader does and returns what it printed. */
$ask = static function ( string $key, array $query = [] ): string {
    $_SERVER[ PressFeed::KEY_HEADER ] = $key;
    $_GET = $query;
    ob_start();
    ( new PressFeed() )->render();

    return (string) ob_get_clean();
};

$store = new CredentialStore();
$before = $store->get( Config::SLUG, 'press_feed_key' );
$key = PressFeedSettings::new_key();
try {
    $check( str_contains( $ask( '' ), 'needs its key' ) && str_contains( $ask( 'wrong-' . $key ), 'needs its key' ), 'a request without the right key gets no episode' );
    $check( ! PressFeedSettings::enabled() || str_contains( PressFeedSettings::url(), PressFeedSettings::FEED ), 'the feed address names the press feed' );

    $xml = simplexml_load_string( $ask( $key, [ 'limit' => '3' ] ) );
    $check( $xml instanceof SimpleXMLElement, 'the answer with the key is valid XML' );
    $items = $xml instanceof SimpleXMLElement ? $xml->channel->item : [];
    $published = (int) ( new WP_Query( PodcastSettings::scoped_query_args( [ 'post_type' => PodcastSettings::content_type(), 'post_status' => 'publish', 'posts_per_page' => 3, 'fields' => 'ids' ] ) ) )->post_count;
    $check( count( $items ) === $published, 'limit gives that many of the newest episodes (' . count( $items ) . ' of ' . $published . ')' );
    $check( $xml instanceof SimpleXMLElement && isset( $xml->channel->children( PressFeed::NAMESPACE_URI )->show->children( PressFeed::NAMESPACE_URI )->name ), 'the show is named' );

    $people = 0;
    $private = 0;
    foreach ( $items as $item ) {
        $own = $item->children( PressFeed::NAMESPACE_URI );
        $check( '' !== (string) $own->episode_id && (string) $own->episode_id === (string) $item->guid && '' !== (string) $item->pubDate, 'episode ' . $own->episode_id . ' has its ID and date' );
        foreach ( $own->person as $person ) {
            $people++;
            $id = (int) $person->attributes()['id'];
            $email = trim( (string) get_post_meta( $id, 'email', true ) );
            $private += ( '' !== $email && str_contains( $person->asXML(), $email ) ) || isset( $person->children( PressFeed::NAMESPACE_URI )->email ) ? 1 : 0;
            $given = $person->children( PressFeed::NAMESPACE_URI );
            $check( 0 !== strcasecmp( (string) $given->job_title, (string) $given->name ), 'person ' . $id . ': a name is never given as a job title' );
            $check( in_array( (string) $person->attributes()['role'], [ 'guest', 'host' ], true ) && '' !== (string) $person->children( PressFeed::NAMESPACE_URI )->name, 'person ' . $id . ' has a role and a name' );
        }
    }
    $check( 0 === $private, 'no private email in ' . $people . ' people' );

    $first = count( $items ) ? (string) $items[0]->guid : '';
    if ( '' !== $first ) {
        $one = simplexml_load_string( $ask( $key, [ 'episode' => $first ] ) );
        $check( $one instanceof SimpleXMLElement && 1 === count( $one->channel->item ) && (string) $one->channel->item[0]->guid === $first, 'one episode is given by its ID' );
    }
} finally {
    // The site's own key comes back, or none when it had none.
    null === $before ? $store->delete( Config::SLUG, 'press_feed_key' ) : $store->store( Config::SLUG, 'press_feed_key', $before );
    unset( $_SERVER[ PressFeed::KEY_HEADER ] );
    $_GET = [];
}
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
