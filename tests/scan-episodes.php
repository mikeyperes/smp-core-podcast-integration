<?php
/** Exercise the episode dry run with local CSV and site fixtures only. */

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use SMP\Podcast\Importer\Structures\Episodes;
use SMP\Podcast\EpisodeSources\SheetRecords;
use SMP\Podcast\Importer\Planner;
use SMP\Podcast\Admin\ImportController;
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
        return Planner::compare( $structure, SheetRecords::map( $structure, SheetHeaders::rows( $link ) ), 'fixture', $site, static fn( $id ) => $site[ $id ] );
    };
    $GLOBALS['sheet_fetches'] = 0;
    $header = "title,,urls_youtube,Audio File,Content\n";
    $report = $scan( "\xEF\xBB\xBF" . $header . "Renamed,,https://youtu.be/aBcDeF12345,,\"Hello,\nworld\"\n\nSame,,ZZZZZZZZZZZ,,\nNew,,12345678901,,\n,,12345678902,,\n" );
    check( [ 'new' => 1, 'changed' => 1, 'unchanged' => 1, 'problems' => 1 ] === $report['totals'], 'Episode totals classify each data row exactly once' );
    check( [ 2, 4, 5, 6 ] === array_column( $report['rows'], 'row' ), 'Quoted line breaks and empty rows preserve spreadsheet numbering' );
    check( [
        [ 'field' => 'title', 'site' => 'Old name', 'source' => 'Renamed' ],
    ] === $report['rows'][0]['changes'], 'YouTube ID matches a renamed interview and ignores a blank audio cell' );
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
        ImportController::scan( $request );
    } catch ( AjaxFailure $error ) {
        $blocked = str_contains( $error->getMessage(), 'sharing' );
    }
    check( $blocked, 'Unreadable sheets never enter matching' );
    $GLOBALS['test_options']['option_podcast_episode_source'] = 'website';
    $before = $GLOBALS['sheet_fetches'];
    try {
        ImportController::scan( $request );
    } catch ( AjaxFailure $error ) {
        // The saved source is checked before contacting Google.
    }
    check( $before === $GLOBALS['sheet_fetches'], 'A different saved source prevents a sheet request' );
    check( 2 === $scan( $header . "Twin,,abcdefghijk,,\ntwin,,zzzzzzzzzzz,,\n" )['totals']['new'], 'Different video IDs allow two interviews with the same title' );
    check( 2 === $scan( $header . "Twin,,,,\ntwin,,,,\n" )['totals']['problems'], 'Title-only duplicates are refused' );
    check( 2 === $scan( $header . "Twin,,abcdefghijk,,\ntwin,,,,\n" )['totals']['problems'], 'Ambiguous mixed strong and weak identities are refused' );
    check( 1 === $scan( "title,Audio File\nOne,not-a-link\n" )['totals']['problems'], 'Invalid audio links are not imported' );
    check( 1 === $scan( "title,Audio File\nOne,extra,another\n" )['totals']['problems'], 'Wrong column count is reported' );
    check( [] === $structure->differences( [ 'Content' => 'Keep', 'Slug' => 'keep' ], [ 'Content' => ' ', 'Slug' => '' ] ), 'Empty source text and slugs keep site values' );
    check( 1 === $scan( "title,Audio File\n  東京の対話  ,\n" )['totals']['new'], 'Unicode titles survive stray spaces' );
    check( '' !== $structure->validate( [ 'release_date' => '2026-02-31' ] ), 'Impossible date fails validation without introducing a new mapped column' );
    check( '' === $structure->validate( [ 'Content' => str_repeat( '文', 100000 ) ] ), 'Long episode descriptions stay intact' );
    check( '' !== $structure->validate( [ 'title' => str_repeat( 'a', 5000 ) ] ), 'Excessive identity text is rejected' );
    check( 'people:profiles' === $structure->target( 'guest' ) && 'people:hosts' === $structure->target( 'host' ), 'Host and guest relationships have distinct destinations' );
    check( [ 8 ] === \SMP\Podcast\Importer\Structures\People::resolve( '  JO  Park ', [ 8 => [ 'name' => 'Jo Park' ] ] ), 'Unique profile references resolve to site IDs' );
    import_rejects( static fn() => \SMP\Podcast\Importer\Structures\People::resolve( 'No Guest', [] ), 'Missing profile', 'Unknown people never create a profile' );
    import_rejects( static fn() => \SMP\Podcast\Importer\Structures\People::resolve( 'A', [ [ 'name' => 'a' ], [ 'name' => 'A' ] ] ), 'Multiple profiles', 'Ambiguous people cannot overwrite links' );
    $data = SheetRecords::map( $structure, [ 1 => [ 'ID', 'title', 'urls_youtube', 'Audio File' ], 2 => [ '12', 'Other', 'ZZZZZZZZZZZ', '' ] ] );
    $key = Planner::compare( $structure, $data, 'fixture', [], static fn() => [] )['rows'][0]['key'];
    $site[1]['_keys'] = [ $key ];
    check( 'Multiple site matches' === Planner::compare( $structure, $data, 'fixture', $site, static fn() => [] )['rows'][0]['reason'], 'A stable key and conflicting site video never merge two records' );
    check( 'audio:https://example.test/a.mp3' === $structure->identityKey( [ 'title' => 'Rename', 'Audio File' => 'https://example.test/a.mp3' ] ), 'Audio identity survives a renamed episode without video' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'] );
} )();
