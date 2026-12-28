<?php
/** Verify optional display metadata cannot stop valid data or rename a confirmed run. */
use SMP\Podcast\Importer\Engine;
use SMP\Podcast\Importer\Structures\Hosts;
use SMP\Podcast\EpisodeSources\{GoogleSheet, SheetHeaders};

( static function (): void {
    clear_import_fixtures();
    $link = 'https://docs.google.com/spreadsheets/d/fixture-people/edit?gid=2';
    $GLOBALS['test_options']['option_podcast_profiles_google_sheet_profiles'] = $link;
    $GLOBALS['title_response'] = new WP_Error();
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'content-type' => 'text/csv', 'body' => "name\nAlpha\nBeta\n" ];
    $GLOBALS['sheet_fetches'] = $GLOBALS['title_requests'] = 0;
    $source = new GoogleSheet();
    $type = new Hosts();
    $engine = new Engine( $source, $type );
    $scan = $engine->scan();
    check( 2 === $scan['totals']['new'] && $link === $scan['source']['title'], 'Failed title request falls back to exact workbook URL' );
    $key = 'smp_podcast_title_' . md5( SheetHeaders::export_url( $link, false ) );
    delete_transient( $key );
    $GLOBALS['title_response'] = [ 'status' => 200, 'body' => '<title>Original - Google Sheets</title>' ];
    $scan = $engine->scan();
    $GLOBALS['title_response'] = [ 'status' => 200, 'body' => '<title>Renamed - Google Sheets</title>' ];
    delete_transient( $key );
    $review = ( new Engine( $source, $type ) )->review( $scan['token'], [ 2, 3 ] );
    $ticket = $review['token'];
    $run = ( new Engine( $source, $type ) )->confirm( $ticket );
    check( 'Original' === $review['source']['title'] && 'Original' === $run['source']['title'], 'Review and confirmation retain the scanned title' );
    $first = ( new Engine( $source, $type ) )->step( $ticket );
    $GLOBALS['title_response'] = [ 'status' => 429 ];
    check( $link === $source->describe( $type )['title'], 'Mid-run title rate limit has a usable fallback' );
    delete_transient( $key );
    $calls = $GLOBALS['title_requests'];
    $done = ( new Engine( $source, $type ) )->step( $ticket );
    check( ! $first['done'] && 2 === $done['totals']['created'] && 'Original' === $done['source']['title']
        && $calls === $GLOBALS['title_requests'], 'No title fetch in resumed requests after cache expiry' );
    unset( $GLOBALS['title_response'], $GLOBALS['title_requests'] );
    clear_import_fixtures();
} )();
