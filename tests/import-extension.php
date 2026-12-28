<?php
/** Prove an independent structure can own new storage and validation logic. */
use SMP\Podcast\Importer\Engine;
use SMP\Podcast\Tests\{FixtureSource, FixtureStructure};

require_once __DIR__ . '/support/FixtureStructure.php';

( static function (): void {
    clear_import_fixtures();
    $source = new FixtureSource( [ 'one' => [ 'name' => 'Rating', 'score' => '4.5' ] ] );
    $engine = new Engine( $source, new FixtureStructure() );
    foreach ( [ 'created' => '4.5', 'updated' => '3.2' ] as $status => $score ) {
        $source->rows['one']['score'] = $score;
        $scan = $engine->scan();
        $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
        $engine->confirm( $ticket );
        $result = $engine->step( $ticket );
        check( 1 === $result['totals'][ $status ] && (int) ( 10 * $score ) === get_post_meta( 91000, 'tenths', true ), 'Third structure custom destination ' . $status );
        check( 1 === $engine->scan()['totals']['unchanged'], 'Third structure round trip after ' . $status );
    }
    $source->rows['one']['score'] = 'bad';
    check( 'Invalid score' === $engine->scan()['rows'][0]['reason'], 'Third structure supplies validation without modifying the planner' );
    clear_import_fixtures();
} )();
