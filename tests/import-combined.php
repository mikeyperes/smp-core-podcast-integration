<?php
/** Exercise cross-structure planning and writes with the real engine and an isolated source. */
use SMP\Podcast\Importer\Engine;
use SMP\Podcast\Frontend\EpisodeData;
use SMP\Podcast\Tests\{FixtureSource, FixtureStructure};

( static function (): void {
    clear_import_fixtures();
    $source = new FixtureSource( [
        'guests' => [ 'p' => [ 'name' => 'River' ] ],
        'episodes' => [ 'e' => [ 'title' => 'Interview', 'guest' => 'River', 'host' => 'River' ] ],
    ], 'combined', true );
    $engine = new Engine( $source );
    $first = $engine->scan( true );
    import_rejects( static fn() => $engine->review( $first['token'], [ 'guests:1' ] ), 'expired', 'An unfinished combined scan cannot be reviewed' );
    $scan = $engine->scan( true, $first['token'] );
    check( $scan['done'] && [ 'guests', 'episodes' ] === array_keys( $scan['sections'] )
        && ! $GLOBALS['import_posts'], 'One scan returns both sections in dependency order without writing' );
    $links = $scan['sections']['episodes']['rows'][0]['links'];
    check( [ 'guests:1', 'guests:1' ] === array_column( $links, 'requires' )
        && str_contains( $links[0]['label'], 'Will be created' ), 'Guest and host references both identify the same new person' );
    $review = $engine->review( $scan['token'], [ 'episodes:1' ] );
    check( [ 'River' ] === array_column( $review['sections']['guests']['rows'], 'label' )
        && 1 === count( $review['sections']['episodes']['rows'] ), 'Selecting one episode pulls its new guest into review exactly once' );
    $ticket = $review['token'];
    $source->rows['guests']['p']['name'] = 'Changed';
    import_rejects( static fn() => $engine->confirm( $ticket ), 'Source changed', 'A changed prerequisite invalidates the whole review' );
    $source->rows['guests']['p']['name'] = 'River';
    $engine->confirm( $ticket );
    $first = $engine->step( $ticket );
    check( 'episodes' === $first['current'] && 1 === $first['processed'] && 'River' === get_post( 91000 )->post_title,
        'Only the prerequisite draft exists at the section boundary' );
    $engine = new Engine( $source );
    check( 'episodes' === $engine->overview()['last']['current'], 'Interrupted combined import resumes at the next structure' );
    $result = $engine->step( $ticket );
    check( $result['done'] && 1 === $result['sections']['episodes']['totals']['created']
        && [ 91000 ] === EpisodeData::relationship_ids( 'profiles', 91001 )
        && [ 91000 ] === EpisodeData::relationship_ids( 'hosts', 91001 ),
        'Episode links the guest and host created in the same run', json_encode( $result['sections']['episodes']['rows'] ) );
    $repeat = $engine->scan();
    check( 1 === $repeat['sections']['guests']['totals']['unchanged'] && 1 === $repeat['sections']['episodes']['totals']['unchanged']
        && 2 === count( $GLOBALS['import_posts'] ), 'Repeat combined scan changes nothing' );
    check( $result === $engine->overview()['last'], 'Combined last import survives another scan' );
    $source->rows['episodes']['another'] = [ 'title' => 'Another', 'guest' => 'River | Absent' ];
    $preview = $engine->scan();
    $ticket = $engine->review( $preview['token'], [ 'episodes:2' ] )['token'];
    $engine->confirm( $ticket );
    $mixed = $engine->step( $ticket );
    check( [ 91000 ] === EpisodeData::relationship_ids( 'profiles', 91002 )
        && str_contains( $mixed['sections']['episodes']['rows'][1]['reason'], 'Absent' ),
        'New draft retains resolved links alongside a missing name' );
    unset( $source->rows['episodes']['another'], $source->rows['guests'] );
    $source->rows['episodes']['e']['host'] = 'Absent | Unknown';
    $partial = ( new Engine( $source ) )->scan()['sections'];
    check( 'No saved link.' === $partial['guests']['problem'] && 1 === $partial['episodes']['totals']['changed'],
        'Only the saved section is scanned when one link is missing' );
    $links = $partial['episodes']['rows'][0]['links'];
    check( 91000 === $links[0]['id'] && ! empty( $links[1]['warning'] ) && ! empty( $links[2]['warning'] )
        && str_contains( $links[1]['label'], 'Absent' ) && str_contains( $links[2]['label'], 'Unknown' ),
        'Site matches survive a missing sheet and every missing person is named' );
    clear_import_fixtures();
    $source->rows = [
        'guests' => [ 'p' => [ 'name' => 'Rollback' ] ],
        'episodes' => [ 'e' => [ 'title' => 'Still written', 'guest' => 'Rollback' ] ],
    ];
    $engine = new Engine( $source );
    $source->rows['episodes']['e']['host'] = 'Nobody Here';
    $scan = $engine->scan();
    $unmatched = $scan['sections']['episodes']['rows'][0]['links'][1];
    check( $unmatched['warning'] && str_contains( $unmatched['label'], 'Nobody Here' ),
        'A person absent from both site and saved sheet has a named warning' );
    unset( $source->rows['episodes']['e']['host'] );
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 'episodes:1' ] )['token'];
    $engine->confirm( $ticket );
    $GLOBALS['cache_cleared'] = [];
    $GLOBALS['test_add_post_meta_failures']['91000:_smp_import_key'] = 2;
    $failed = $engine->step( $ticket )['finished']['row'];
    check( 'failed' === $failed['status'] && $failed['reason']
        && $failed === ( new Engine( $source ) )->overview()['last']['sections']['guests']['rows'][0],
        'A failed step exposes its reason immediately and after reloading the checkpoint' );
    check( ! $GLOBALS['import_posts'] && ! get_post_meta( 91000, '_smp_import_key', false )
        && ! array_diff( [ 'posts:91000', 'post_meta:91000', 'relationships:podcast-guest:91000', 'post queries', 'term queries' ], $GLOBALS['cache_cleared'] ),
        'Rolled-back guest leaves no site record, metadata or cached match' );
    $result = $engine->step( $ticket );
    $row = $result['sections']['episodes']['rows'][0];
    check( 1 === $result['sections']['guests']['totals']['failed'] && 'created' === $row['status']
        && str_contains( $row['reason'], 'Missing profile for Rollback' ) && 1 === count( $GLOBALS['import_posts'] ),
        'Failed guest still allows the episode draft with a named missing link warning', json_encode( $row ) );
    clear_import_fixtures();
    $source->rows = [ 'left' => [], 'right' => [] ];
    foreach ( [ 'left' => 'right', 'right' => 'left' ] as $parent => $child ) {
        $types = [ new FixtureStructure( $child, [ 'name' => $parent ] ), new FixtureStructure( $parent ) ];
        $ordered = ( new Engine( $source, $types ) )->scan();
        check( [ $parent, $child ] === array_keys( $ordered['sections'] ), 'Fixture declaration orders ' . $parent . ' before ' . $child );
    }
    $types = [ new FixtureStructure( 'left', [ 'name' => 'right' ] ), new FixtureStructure( 'right', [ 'name' => 'left' ] ) ];
    import_rejects( static fn() => new Engine( $source, $types ), 'Circular', 'Circular structure declarations are refused before scanning' );
    clear_import_fixtures();
} )();
