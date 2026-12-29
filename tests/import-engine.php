<?php
/** Exercise the complete workflow and production writer against an isolated site. */
use SMP\Podcast\Importer\{Engine, RunLock};
use SMP\Podcast\Importer\Structures\{Episodes, Hosts};
use SMP\Podcast\Tests\FixtureSource;
use SMP\Podcast\Settings\ImportSettings;

( static function (): void {
    check( 'publish' === ImportSettings::status(), 'New records default to Published' );
    import_rejects( static fn() => ImportSettings::save( 'private' ), 'Choose Published', 'Unsupported creation status refused' );
    ImportSettings::save( 'draft' );
    $GLOBALS['import_posts'] = [];
    $GLOBALS['sheet_cache'] = [];
    $GLOBALS['sheet_fetches'] = 0;
    $GLOBALS['sheet_response'] = [ 'status' => 404 ];
    $source = new FixtureSource( [
        'first' => [ 'name' => 'Alpha', 'Title_custom_field' => 'Editor' ],
        'second' => [ 'name' => 'Beta', 'Image Featured' => 'https://example.test/missing.png' ],
    ] );
    $engine = new Engine( $source, new Hosts() );
    import_rejects( static fn() => $engine->confirm( 'no-scan' ), 'Scan', 'Cannot import without a reviewed scan' );
    $scan = $engine->scan();
    check( 2 === $scan['totals']['new'] && ! $GLOBALS['import_posts'], 'Clean scan does not write any records' );
    import_rejects( static fn() => $engine->review( $scan['token'], [] ), 'Choose', 'Empty selection refused' );
    import_rejects( static fn() => $engine->review( $scan['token'], [ 3 ] ), 'Choose', 'Forged selection refused' );
    $review = $engine->review( $scan['token'], [ 1 ] );
    check( [ 'Alpha' ] === array_column( $review['rows'], 'label' ) && 'draft' === $review['rows'][0]['publication'], 'Review names only selected drafts' );
    $source->rows['first']['name'] = 'Changed';
    import_rejects( static fn() => $engine->confirm( $review['token'] ), 'Source changed', 'Stale source refused before creating posts' );
    $source->rows['first']['name'] = 'Alpha';
    $review = $engine->review( $scan['token'], [ 1, 2 ] );
    $ticket = $review['token'];
    $GLOBALS['import_operator'] = 2;
    import_rejects( static fn() => $engine->confirm( $ticket ), 'expired', 'Review belongs to one user' );
    unset( $GLOBALS['import_operator'] );
    $GLOBALS['wpdb']->locked = true;
    import_rejects( static fn() => $engine->confirm( $ticket ), 'Another import', 'Concurrent request blocked at the database lock' );
    $GLOBALS['wpdb']->locked = false;
    $engine->confirm( $ticket );
    import_rejects( static fn() => RunLock::execute( 'second', static fn() => [ 'done' => true ] ), 'Another import', 'Overlapping run blocked between batches' );
    $first = $engine->step( $ticket );
    check( ! $first['done'] && 1 === $first['processed'] && 1 === count( $GLOBALS['import_posts'] ), 'First request writes one draft and checkpoints' );
    check( 'draft' === get_post_status( 91000 ) && $first['finished']['row']['record']['preview'], 'Draft creates an unpublished record' );
    ImportSettings::save( 'publish' );
    wp_cache_flush();
    $GLOBALS['test_options'] = unserialize( serialize( $GLOBALS['test_options'] ) );
    $engine = new Engine( $source, new Hosts() );
    $resumed = $engine->overview()['last'];
    check( $resumed['rows'][0]['status'] === 'created' && $resumed['rows'][1]['status'] === 'pending'
        && ! isset( $resumed['recoveryError'] ) && ! isset( $resumed['recovery'] ) && $resumed['token'] === $ticket,
        'Full cache flush preserves completed and pending rows and the same Resume ticket' );
    check( 'publish' === $engine->overview()['last']['rows'][1]['publication'], 'Paused new row reflects the current choice' );
    check( 1 === $engine->overview()['last']['processed'], 'Interrupted state survives a new request' );
    $result = $engine->step( $ticket );
    check( 'publish' === get_post_status( 91001 ) && ! $result['rows'][1]['record']['preview']
        && get_permalink( 91001 ) === $result['rows'][1]['record']['url'] && 'draft' === get_post_status( 91000 ),
        'Resume publishes only remaining creations without a new scan' );
    ImportSettings::save( 'draft' );
    check( $result['done'] && 2 === $result['totals']['created'] && 2 === count( $GLOBALS['import_posts'] ), 'Resume completes remaining records only' );
    check( str_contains( $result['rows'][1]['reason'], 'Image skipped' ) && 'Beta' === get_post( 91001 )->post_title, 'Invalid image leaves the other fields written and reports the warning' );
    wp_cache_flush();
    $store = ( new ReflectionProperty( $engine, 'store' ) )->getValue( $engine );
    check( ! $store->read( 'items_' . $ticket ), 'The completed import releases its private pending items' );
    check( $engine->overview()['last'] === $result && $engine->step( $ticket ) === $result, 'Last report survives reload and duplicate completion' );
    import_rejects( static fn() => $engine->confirm( $ticket ), 'expired', 'Confirmation cannot be replayed' );
    unset( $source->rows['second']['Image Featured'] );
    $same = $engine->scan();
    check( 2 === $same['totals']['unchanged'] && ! $same['totals']['new'] && ! $same['totals']['changed'], 'Second identical complete data writes nothing' );
    $GLOBALS['import_posts'][91000]->post_title = 'Edited on site';
    $GLOBALS['import_posts'][91000]->post_status = 'publish';
    $source->rows = [ 'first' => [ 'name' => 'Edited in source', 'Title_custom_field' => '' ] ];
    $scan = $engine->scan();
    check( 91000 === $scan['rows'][0]['id'] && 'publish' === $scan['rows'][0]['publication'], 'Stable source identity survives both title edits and preserves published status' );
    $review = $engine->review( $scan['token'], [ 1 ] );
    $engine->confirm( $review['token'] );
    $update = $engine->step( $review['token'] );
    check( 1 === $update['totals']['updated'] && [ 'ID', 'post_title' ] === array_keys( $GLOBALS['import_last_update'] ), 'Only differing post columns are submitted' );
    check( 'Editor' === get_post_meta( 91000, 'title', true ) && 'publish' === get_post_status( 91000 ), 'Empty values and publication status are preserved' );
    check( 'Beta' === get_post( 91001 )->post_title && 2 === count( $GLOBALS['import_posts'] ), 'Absent records are neither deleted nor unpublished' );
    $source->rows = [ 'third' => [ 'name' => 'Failing' ], 'fourth' => [ 'name' => 'Next' ] ];
    $GLOBALS['test_add_post_meta_failures']['91002:_smp_import_key'] = 2;
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1, 2 ] )['token'];
    $engine->confirm( $ticket );
    $engine->step( $ticket );
    $done = $engine->step( $ticket );
    check( 1 === $done['totals']['failed'] && 1 === $done['totals']['created'] && 'Next' === get_post( 91002 )->post_title, 'Partial write rolled back and following row succeeds' );
    check( str_contains( $done['rows'][0]['reason'], 'identity' ), 'Failed row records its reason' );
    $source->rows = [ 'episode' => [ 'title' => 'Podcast', 'urls_youtube' => 'abcdefghijk', 'episode_summary' => 'Text' ] ];
    $engine = new Engine( $source, new Episodes() );
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    $engine->confirm( $ticket );
    $result = $engine->step( $ticket );
    check( 1 === $result['totals']['created'] && 'Text' === get_post_meta( 91003, 'summary', true ), 'Episode structure imports through the same engine and writer' );
    check( 1 === $engine->scan()['totals']['unchanged'], 'Second identical episode run has no changes' );
    $source->rows['episode']['episode_summary'] = 'Revised';
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    $engine->confirm( $ticket );
    check( 1 === $engine->step( $ticket )['totals']['updated'] && 'Revised' === get_post_meta( 91003, 'summary', true ), 'Changed metadata is updated independently of post fields' );
    $GLOBALS['import_encode_entities'] = true;
    $source->rows['episode']['Content'] = "Gold & Silver.\n\nPlain text.";
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    $engine->confirm( $ticket );
    check( 1 === $engine->step( $ticket )['totals']['updated'] && 1 === $engine->scan()['totals']['unchanged'], 'Literal ampersands survive content writes and readback' );
    unset( $GLOBALS['import_encode_entities'] );
    $source->rows['episode']['Content'] = 'Newer';
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    get_post( 91003 )->post_content = 'Concurrent edit';
    import_rejects( static fn() => $engine->confirm( $ticket ), 'Site records changed', 'Concurrent edits invalidate the original review' );
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    $engine->confirm( $ticket );
    get_post( 91003 )->post_content = 'After confirmation';
    check( 1 === $engine->step( $ticket )['totals']['failed'] && 'After confirmation' === get_post( 91003 )->post_content, 'A later edit between batches is preserved' );
    $source->rows = [];
    $empty = $engine->scan();
    check( [] === $empty['rows'] && 4 === count( $GLOBALS['import_posts'] ), 'Empty source leaves existing records intact' );
    wp_cache_flush();
    foreach ( $GLOBALS['test_options'] as $key => $state ) {
        if ( str_starts_with( $key, 'smp_import_' ) ) {
            $GLOBALS['test_options'][ $key ]['expires'] = time() - 1;
            \SMP\Podcast\Importer\RunStore::expire( $key );
            check( ! isset( $GLOBALS['test_options'][ $key ] ), 'Plugin expiry removes abandoned state' );
        }
    }
    import_rejects( static fn() => $engine->step( $ticket ), 'expired', 'Aged-out checkpoints cannot authorize writes' );
    foreach ( array_keys( $GLOBALS['import_posts'] ) as $id ) {
        unset( $GLOBALS['test_posts'][ $id ], $GLOBALS['test_post_meta_rows'][ $id ], $GLOBALS['test_post_meta_values'][ $id ] );
    }
    unset( $GLOBALS['import_posts'], $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'], $GLOBALS['sheet_cache'] );
} )();
