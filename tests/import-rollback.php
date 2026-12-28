<?php
/** Verify the transaction tracks created terms, revisions and relationship caches. */
use SMP\Podcast\Importer\RowCache;

( static function (): void {
    $GLOBALS['cache_cleared'] = [];
    $cache = new RowCache( 81, 'episode' );
    do_action( 'create_term', 91, 91, 'category' );
    do_action( 'clean_term_cache', [ 92 ], 'post_tag' );
    do_action( 'create_term', 93, 93, 'podcast_season' );
    $cache->post( 82, new WP_Post( [ 'ID' => 82, 'post_type' => 'revision' ] ) );
    $cache->stop();
    do_action( 'create_term', 94, 94, 'category' );
    $cache->rollback( 81, 'episode' );
    foreach ( [ 'posts:81', 'post_meta:81', 'posts:82', 'post_meta:82', 'relationships:episode:81',
        'category:91', 'post_tag:92', 'podcast_season:93', 'term_meta:93', 'post queries', 'term queries' ] as $key ) {
        check( in_array( $key, $GLOBALS['cache_cleared'], true ), 'Rollback invalidates ' . $key );
    }
    check( ! in_array( 'category:94', $GLOBALS['cache_cleared'], true ), 'Rollback tracking stops at the row boundary' );
} )();
