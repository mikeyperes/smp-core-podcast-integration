<?php
/** Exercise live selection, checkpoint replies and persisted result details. */
use SMP\Podcast\Admin\ScanPanel;
use SMP\Podcast\Importer\{Engine, RowResult, Writer};
use SMP\Podcast\Tests\FixtureSource;

( static function (): void {
    clear_import_fixtures();
    \SMP\Podcast\Settings\ImportSettings::save( 'draft' );
    $GLOBALS['fixture_metadata'][808]['sizes'] = [
        'medium' => [ 'width' => 300, 'height' => 225, 'file' => 'photo-medium.jpg' ],
        'card' => [ 'width' => 600, 'height' => 400, 'file' => 'photo-card.jpg' ],
    ];
    $url = 'https://example.test/source.jpg';
    $GLOBALS['import_media'] = [ 808 => $url ];
    update_post_meta( 808, '_source_url', $url );
    $GLOBALS['test_attachment_urls'][808] = home_url( 'uploads/photo.jpg' );
    $GLOBALS['import_terms'] = [ 'post_tag' => [ 1 => 'Travel' ] ];
    $GLOBALS['sheet_response'] = [ 'status' => 404 ];
    $GLOBALS['sheet_fetches'] = 0;
    $source = new FixtureSource( [
        'guests' => [
            'one' => [ 'name' => 'River', 'Title_custom_field' => 'Writer', 'Image Featured' => $url ],
            'bad' => [ 'name' => '', 'email' => 'broken' ],
        ],
        'episodes' => [
            'two' => [ 'title' => 'Interview', 'guest' => 'River', 'Tags' => 'Travel, News' ],
            'three' => [ 'title' => 'Photo missing', 'Image Featured' => 'https://example.test/gone.jpg' ],
        ],
    ], 'live rows', true );
    // Read the durable state from a different engine while the first writer holds its lock.
    $observed = null;
    $engine = new Engine( $source, null, static function ( ...$args ) use ( $source, &$observed ): array {
        $observed ??= ( new Engine( $source ) )->overview()['last'];
        return ( new Writer() )->write( ...$args );
    } );
    $scan = $engine->scan();
    check( [ 'guests:1', 'episodes:1', 'episodes:2' ] === $scan['selected']
        && $scan['sections']['guests']['rows'][1]['reason'] && ! $GLOBALS['import_posts'],
        'Default selection includes both sections and excludes problems before confirmation' );
    $ticket = $engine->review( $scan['token'], $scan['selected'] )['token'];
    $start = $engine->confirm( $ticket );
    $statuses = array_column( array_merge( ...array_values( array_column( $start['sections'], 'rows' ) ) ), 'status' );
    check( [ 'pending', 'failed', 'pending', 'pending' ] === $statuses && ! $GLOBALS['import_posts'],
        'Every pre-run row has a state and all selected rows are pending' );
    $step = $engine->step( $ticket );
    check( $observed['working'] && $observed['next'] === $start['next'] && ! $observed['processed'],
        'Second tab sees the active server step before it finishes' );
    $row = $step['finished']['row'];
    check( 'guests' === $step['finished']['section'] && 'created' === $row['status']
        && 'episodes' === $step['next']['section'] && 1 === $step['next']['row']['row']
        && 'pending' === $step['next']['row']['status'] && 0 === $step['sections']['guests']['totals']['pending'],
        'Step returns the finished row and next pending row across sections' );
    check( 91000 === $row['record']['id'] && get_edit_post_link( 91000 ) === $row['record']['edit']
        && get_preview_post_link( 91000 ) === $row['record']['url'] && $row['record']['preview'],
        'Saved record carries its site ID, edit address and preview address' );
    check( [ 'name' => 'River', 'Title_custom_field' => 'Writer', 'Image Featured' => wp_get_attachment_url( 808 ) ] === $row['fields'],
        'Every written field reports its verified site value' );
    $asset = $row['assets'][0];
    check( 808 === $asset['id'] && $asset['source'] === $url && $asset['url'] === wp_get_attachment_url( 808 )
        && $asset['edit'] === get_edit_post_link( 808 ) && $asset['thumbnail'] === wp_get_attachment_image_url( 808, 'thumbnail' )
        && 'reused' === $asset['status'], 'Reused media carries its ID, thumbnail, edit, file and source addresses' );
    check( $row['hasImages'] && $asset['display'] === wp_get_attachment_image_url( 808, 'medium' )
        && [ 'medium', 'card' ] === array_column( $asset['sizes'], 'name' )
        && [ 'name' => 'card', 'width' => 600, 'height' => 400, 'url' => wp_get_attachment_image_url( 808, 'card' ) ] === $asset['sizes'][1],
        'Created row has inline media and every generated size with its URL and dimensions' );
    $extra = new RowResult();
    $extra->asset( 'Cover', $url, 808, true );
    $extra->asset( 'Second file', $url, 808, false );
    check( [ 'added', 'reused' ] === array_column( $extra->assets, 'status' ) && $extra->assets[0]['source'] === $url
        && wp_get_attachment_url( 808 ) === $extra->assets[0]['url'], 'Additional assets retain separate added and reused outcomes' );
    $reload = ( new Engine( $source ) )->overview()['last'];
    check( $row === $reload['sections']['guests']['rows'][0] && ! $reload['working']
        && [ 'pending', 'pending' ] === array_column( $reload['sections']['episodes']['rows'], 'status' ),
        'Reload restores completed details and remaining pending rows' );
    $GLOBALS['interrupt_checkpoint'] = true;
    import_rejects( static fn() => $engine->step( $ticket ), 'Interrupted checkpoint', 'Interrupt after writing relationships and terms' );
    unset( $GLOBALS['interrupt_checkpoint'] );
    // Resume in a fresh request and retain both the new and earlier receipts.
    $resumed = ( new Engine( $source ) )->step( $ticket );
    $second = $resumed['finished']['row'];
    check( false === $second['hasImages'], 'A finished record with no image has an explicit empty state' );
    $paused = ( new Engine( $source ) )->overview()['last'];
    check( $paused['sections']['guests']['rows'][0] === $row && $paused['sections']['episodes']['rows'][0] === $second
        && 'pending' === $paused['sections']['episodes']['rows'][1]['status'] && ! $paused['working'],
        'Resumed checkpoint restores both completed receipts while another row remains pending' );
    check( 91000 === $second['people'][0]['id'] && get_preview_post_link( 91000 ) === $second['people'][0]['url']
        && 'River' === $second['fields']['guest'], 'Recovered linked people keep their site IDs and addresses' );
    check( [ 'Travel', 'News' ] === array_column( $second['terms'], 'name' )
        && [ false, true ] === array_column( $second['terms'], 'created' ), 'Recovered terms distinguish assigned and newly created terms' );
    $end = $engine->step( $ticket );
    $skipped = $end['finished']['row']['assets'][0];
    check( 'skipped' === $skipped['status'] && $skipped['reason'] && $end['finished']['row']['warning']
        && ! $end['next'], 'Skipped asset reports its reason and warning' );
    check( $end === ( new Engine( $source ) )->overview()['last'], 'Last import preserves all row details after reload' );
    // Each step must already contain exactly the full details retained by Last import.
    $last = ( new Engine( $source ) )->overview()['last'];
    foreach ( [ $step, $resumed, $end ] as $reply ) {
        $finished = $reply['finished'];
        $number = $finished['row']['row'];
        $saved = array_column( $last['sections'][ $finished['section'] ]['rows'], null, 'row' )[ $number ];
        check( $saved === $finished['row'] && isset( $saved['record']['id'], $saved['record']['edit'], $saved['record']['url'],
            $saved['fields'], $saved['assets'], $saved['people'], $saved['terms'], $saved['warning'], $saved['reason'] ),
            'Complete live receipt matches saved row ' . $finished['section'] . ':' . $number );
    }
    $failure = $last['sections']['guests']['rows'][1];
    check( 'failed' === $failure['status'] && $failure['reason'] && $failure === $start['sections']['guests']['rows'][1],
        'A rejected row retains its reason from confirmation through Last import' );
    $source->rows['guests']['one']['Title_custom_field'] = 'Editor';
    $source->rows['guests']['four'] = [ 'name' => 'Robin' ];
    unset( $source->rows['episodes']['three']['Image Featured'] );
    $scan = $engine->scan();
    check( [ 'guests:1', 'guests:3' ] === $scan['selected'] && 'changed' === $scan['sections']['guests']['rows'][0]['status'],
        'New and changed are checked while unchanged and problem rows are excluded' );
    $GLOBALS['import_posts'][91000]->post_status = 'publish';
    $restored = $engine->overview()['last']['sections']['guests']['rows'][0];
    check( ! $restored['record']['preview'] && get_permalink( 91000 ) === $restored['record']['url']
        && $restored['hasImages'] && $restored['assets'][0]['sizes'] === $asset['sizes'],
        'An earlier stored receipt gets current public links and generated images on read' );
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 'guests:1' ] )['token'];
    $engine->confirm( $ticket );
    $update = $engine->step( $ticket )['finished']['row'];
    check( 'updated' === $update['status'] && ! $update['record']['preview'] && get_permalink( 91000 ) === $update['record']['url']
        && [ 'Title_custom_field' => 'Editor' ] === $update['fields'], 'Updates report the public address and only fields actually changed' );
    check( $update['hasImages'] && 'unchanged' === $update['assets'][0]['status'] && 808 === $update['assets'][0]['id']
        && '' === $update['assets'][0]['source'] && $update['assets'][0]['sizes'] === $asset['sizes'],
        'Updated row reports unchanged images without attributing a fetch to this run' );
    $legacy = $update;
    unset( $legacy['hasImages'], $legacy['assets'] );
    $legacy['record']['url'] = get_preview_post_link( 91000 );
    $legacy['record']['preview'] = true;
    $legacy['status'] = 'skipped';
    $legacy['publication'] = 'draft';
    $history = new \SMP\Podcast\Importer\RunStore( 'history:' . serialize( array_keys( $last['sections'] ) ) );
    $last['sections']['guests']['rows'][0] = $legacy;
    $history->save( 'last', $last );
    $read = ( new Engine( $source ) )->overview()['last']['sections']['guests']['rows'][0];
    check( 'unchanged' === $read['assets'][0]['status'] && 'publish' === $read['publication']
        && ! $read['record']['preview'] && $last === $history->read( 'last' ),
        'Pre-upgrade skipped row is hydrated without rewriting its stored report' );
    // Model another save hook assigning a default while the explicit tags are saved.
    $assignDefault = static function ( int $id, array $terms, array $termIds, string $taxonomy ): void {
        if ( 'post_tag' === $taxonomy ) {
            wp_set_object_terms( $id, [ 1 ], 'category' );
        }
    };
    $GLOBALS['import_terms']['category'] = [ 1 => 'General' ];
    add_action( 'set_object_terms', $assignDefault, 20, 4 );
    $source->rows['episodes']['two']['Tags'] = 'Travel';
    $ticket = $engine->review( $engine->scan()['token'], [ 'episodes:1' ] )['token'];
    $engine->confirm( $ticket );
    $tagged = $engine->step( $ticket )['finished']['row'];
    remove_action( 'set_object_terms', $assignDefault, 20 );
    check( [ 'Travel', 'General' ] === array_column( $tagged['terms'], 'name' ),
        'Automatic term assignments appear once alongside explicitly assigned terms' );
    // Core prints shared assets once. Keep them out of the CLI test report.
    ob_start();
    try {
        $panel = ScanPanel::render( $source );
    } finally {
        ob_end_clean();
    }
    check( str_contains( $panel, 'data-smp-badge="pending"' ) && str_contains( $panel, 'Pending' )
        && str_contains( $panel, 'data-smp-badge="working"' ) && str_contains( $panel, 'Working' ),
        'Screen renders Core Pending and Working pills' );
    $script = file_get_contents( dirname( __DIR__ ) . '/assets/admin.js' );
    check( str_contains( $script, 'state.picked = new Set(state.scan.selected)' )
        && str_contains( $script, 'input.checked = selected.has(key)' )
        && str_contains( $script, "'Review import (' + selected.size" ),
        'Screen uses the server selection for checkboxes and the initial review count' );
    unset( $GLOBALS['test_post_meta_values'][808]['_source_url'], $GLOBALS['test_post_meta_rows'][808]['_source_url'] );
    unset( $GLOBALS['fixture_metadata'][808], $GLOBALS['test_options'][\SMP\Podcast\Settings\ImportSettings::OPTION] );
    unset( $GLOBALS['import_media'], $GLOBALS['test_attachment_urls'][808], $GLOBALS['import_terms'], $GLOBALS['import_assignments'] );
    clear_import_fixtures();
} )();
