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
} )();
