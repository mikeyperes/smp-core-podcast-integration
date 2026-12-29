<?php
/** Simulate losing the batch checkpoint immediately after a successful write. */
use SMP\Podcast\Importer\{Engine, Writer};
use SMP\Podcast\Importer\Structures\{Episodes, Hosts};
use SMP\Podcast\Tests\FixtureSource;

( static function (): void {
    foreach ( [ 'image', 'person' ] as $case ) {
        clear_import_fixtures();
        $GLOBALS['sheet_fetches'] = 0;
        $GLOBALS['sheet_response'] = [ 'status' => 404 ];
        $type = 'image' === $case ? new Hosts() : new Episodes();
        $row = 'image' === $case ? [ 'name' => 'Person', 'Image Featured' => 'https://example.test/broken.png' ]
            : [ 'title' => 'Episode', 'guest' => 'Missing', 'urls_youtube' => 'abcdef12345' ];
        $source = new FixtureSource( [ 'one' => $row ] );
        $calls = 0;
        $writer = static function ( ...$args ) use ( &$calls ): array {
            ++$calls;
            return ( new Writer() )->write( ...$args );
        };
        $engine = new Engine( $source, $type, $writer );
        $scan = $engine->scan();
        $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
        $engine->confirm( $ticket );
        $GLOBALS['interrupt_checkpoint'] = true;
        import_rejects( static fn() => $engine->step( $ticket ), 'Interrupted checkpoint', 'Interrupt after saving with a ' . $case . ' warning' );
        unset( $GLOBALS['interrupt_checkpoint'] );
        $result = ( new Engine( $source, $type, $writer ) )->step( $ticket );
        check( 1 === $result['totals']['created'] && 0 === $result['totals']['failed'] && 1 === $calls
            && str_contains( $result['rows'][0]['reason'], 'image' === $case ? 'Image skipped' : 'Missing profile' ),
            'Resume reports saved ' . $case . ' warning without writing twice', json_encode( $result['rows'] ) );
    }
    clear_import_fixtures();
    // Simulate the separate expired source snapshot and the older report shape.
    $source = new FixtureSource( [ 'one' => [ 'name' => 'First' ], 'two' => [ 'name' => 'Second', 'Biography' => 'Reviewed' ] ] );
    \SMP\Podcast\Settings\ImportSettings::save( 'draft' );
    $engine = new Engine( $source, new Hosts() );
    $ticket = $engine->review( $engine->scan()['token'], [ 1, 2 ] )['token'];
    $engine->confirm( $ticket );
    $engine->step( $ticket );
    $store = ( new ReflectionProperty( $engine, 'store' ) )->getValue( $engine );
    $run = $store->read( 'run' );
    unset( $run['sections']['guests']['rows'][2]['id'] );
    $store->save( 'run', $run );
    $store->clear( 'items_' . $ticket );
    \SMP\Podcast\Settings\ImportSettings::save( 'publish' );
    $preview = $engine->overview()['last'];
    check( $preview['recovery'] && 'publish' === $preview['rows'][1]['publication'] && $run === $store->read( 'run' )
        && ! $store->read( 'items_' . $ticket ), 'Old checkpoint previews current values without changing the run' );
    $source->rows['two']['Biography'] = 'Changed';
    import_rejects( static fn() => $engine->step( $ticket, $preview['recovery'] ), 'Pending data changed', 'A changed source invalidates recovery before writing' );
    $source->rows['two']['name'] = 'Different';
    check( isset( $engine->overview()['last']['recoveryError'] ) && 1 === count( $GLOBALS['import_posts'] ), 'A replaced row cannot be recovered by its number alone' );
    $source->rows['two'] = [ 'name' => 'Second', 'Biography' => 'Reviewed' ];
    $done = $engine->step( $ticket, $preview['recovery'] );
    check( $done['done'] && 2 === count( $GLOBALS['import_posts'] ) && 'draft' === get_post_status( 91000 )
        && 'publish' === get_post_status( 91001 ), 'Only the pending record is published on recovered Resume' );
    \SMP\Podcast\Settings\ImportSettings::save( 'draft' );
    clear_import_fixtures();
} )();
