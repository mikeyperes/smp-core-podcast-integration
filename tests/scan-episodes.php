<?php
/** Exercise the episode dry run with local CSV and site fixtures only. */

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use SMP\Podcast\EpisodeSources\Scan\Episodes;
use SMP\Podcast\EpisodeSources\Scan\SheetScan;
use SMP\Podcast\EpisodeSources\SheetHeaders;

/** Isolate scan fixtures from the rest of the plugin's test runner. */
( static function (): void {
    $list = SheetHeaders::sheet( 'episodes' );
    $structure = new $list['scanner']();
    check( $structure instanceof Episodes && 'Episodes' === $structure->label(), 'Episodes uses its own comparison' );
    $site = [
        1 => [ 'title' => 'Old name', 'urls_youtube' => 'aBcDeF12345', 'Audio File' => 'before.mp3', 'Content' => "Hello,\nworld" ],
        2 => [ 'title' => 'Same', 'urls_youtube' => 'ZZZZZZZZZZZ', 'Audio File' => '' ],
    ];
    $link = 'https://docs.google.com/spreadsheets/d/example/edit#gid=17';
    // Read through the same CSV stream used by the administrator action.
    $scan = static function ( string $csv ) use ( $list, $structure, $site, $link ): array {
        $GLOBALS['sheet_response'] = [ 'status' => 200, 'content-type' => 'text/csv', 'body' => $csv ];
        return SheetScan::compare( $structure, $list['columns'], SheetHeaders::rows( $link ), $site, static fn( $id ) => $site[ $id ] );
    };
    $GLOBALS['sheet_fetches'] = 0;
    $header = "title,,urls_youtube,Audio File,Content\n";
    $report = $scan( "\xEF\xBB\xBF" . $header . "Renamed,,https://youtu.be/aBcDeF12345,,\"Hello,\nworld\"\n\nSame,,ZZZZZZZZZZZ,,\nNew,,12345678901,,\n,,12345678902,,\n" );
    check( [ 'new' => 1, 'changed' => 1, 'unchanged' => 1, 'problems' => 1 ] === $report['totals'], 'Episode totals classify each data row exactly once' );
    check( [ 2, 4, 5, 6 ] === array_column( $report['rows'], 'row' ), 'Quoted line breaks and empty rows preserve spreadsheet numbering' );
    check( [
        [ 'field' => 'title', 'site' => 'Old name', 'sheet' => 'Renamed' ],
        [ 'field' => 'Audio File', 'site' => 'before.mp3', 'sheet' => '' ],
    ] === $report['rows'][0]['changes'], 'YouTube ID matches a renamed interview and shows both sides including blanks' );
    check( 'Missing title' === $report['rows'][3]['reason'], 'Missing episode identity is a problem' );
    check( 1 === $scan( "title,Audio File\nSame,\n" )['totals']['unchanged'], 'Absent optional columns are ignored and a unique title can match' );
    check( 1 === $scan( $header . "Same,,abcdefghijk,,\n" )['totals']['new'], 'Conflicting video IDs never match on title alone' );
    check( 2 === $scan( $header . "One,,aBcDeF12345,,\nTwo,,aBcDeF12345,,\n" )['totals']['problems'], 'Repeated sheet videos are ambiguous' );
    check( 2 === $scan( $header . "Same,,,,\nOther,,ZZZZZZZZZZZ,,\n" )['totals']['problems'], 'A title match and video match cannot silently target one episode' );
    check( 'Missing required column: Audio File' === $scan( "title\nOne\n" )['problem'], 'Episode scan checks its own required headers' );
    check( 'Duplicate column: title' === $scan( "title,title,Audio File\nOne,Two,\n" )['problem'], 'Duplicate mapped headers block comparison' );
    check( [] === $scan( $header )['rows'] && [] === $scan( '' )['rows'], 'Empty and header-only sheets return no records' );
    check( 'https://docs.google.com/spreadsheets/d/example/export?format=csv&gid=17' === SheetHeaders::export_url( $link, false ), 'Full export retains the saved tab' );
    $GLOBALS['test_post_meta_values'][8301] = [ 'number' => '8', 'summary' => 'Summary', 'duration' => '05:10', 'urls_spotify' => 'link' ];
    check( [ '8', 'Summary', '05:10', 'link' ] === array_values( $structure->values( 8301, [ 'episode_number', 'episode_summary', 'episode_duration', 'urls_spotify' ] ) ), 'Episode fields use stored podcast keys' );
    unset( $GLOBALS['test_post_meta_values'][8301] );
    $GLOBALS['test_options']['option_podcast_episode_source'] = 'google-sheet';
    $GLOBALS['test_options']['option_podcast_episode_google_sheet_posts'] = $link;
    $GLOBALS['sheet_response'] = [ 'status' => 403 ];
    $request = new AjaxRequest( [ 'sheet' => 'episodes' ] );
    $blocked = false;
    try {
        SheetScan::run( $request );
    } catch ( AjaxFailure $error ) {
        $blocked = str_contains( $error->getMessage(), 'not readable' );
    }
    check( $blocked, 'Unreadable sheets never enter matching' );
    $GLOBALS['test_options']['option_podcast_episode_source'] = 'website';
    $before = $GLOBALS['sheet_fetches'];
    try {
        SheetScan::run( $request );
    } catch ( AjaxFailure $error ) {
        // The saved source is checked before contacting Google.
    }
    check( $before === $GLOBALS['sheet_fetches'], 'A different saved source prevents a sheet request' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'] );
} )();
