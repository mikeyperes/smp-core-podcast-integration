<?php
/** Test profile identity, biography and link changes independently of episodes. */

use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use SMP\Podcast\EpisodeSources\Scan\Hosts;
use SMP\Podcast\EpisodeSources\Scan\SheetScan;
use SMP\Podcast\EpisodeSources\SheetHeaders;

/** Keep profile fixtures local and never contact a live sheet. */
( static function (): void {
    $list = SheetHeaders::sheet( 'guests' );
    $structure = new $list['scanner']();
    check( $structure instanceof Hosts && 'Hosts / guests' === $structure->label(), 'Hosts use their own comparison' );
    $site = [
        1 => [ 'name' => 'Lee Smith', 'Biography' => 'Former', 'url_website' => 'old' ],
        2 => [ 'name' => 'Jo Park', 'Biography' => 'Writer', 'url_website' => 'same' ],
    ];
    $records = [
        1 => [ 'name', 'Biography', 'url_website' ],
        2 => [ 'Lee Smith', 'Editor', 'new' ],
        3 => [ 'Jo Park', 'Writer', 'same' ],
        4 => [ 'New guest', '', '' ],
        5 => [ '', 'No name', '' ],
    ];
    $values = static fn( $id ) => $site[ $id ];
    $report = SheetScan::compare( $structure, $list['columns'], $records, $site, $values );
    check( [ 'new' => 1, 'changed' => 1, 'unchanged' => 1, 'problems' => 1 ] === $report['totals'], 'Valid name header enables all profile statuses' );
    check( [
        [ 'field' => 'Biography', 'site' => 'Former', 'sheet' => 'Editor' ],
        [ 'field' => 'url_website', 'site' => 'old', 'sheet' => 'new' ],
    ] === $report['rows'][0]['changes'], 'Profile changes preserve the two original values per field' );
    $names = [ 1 => [ 'name' ], 2 => [ 'LEE   smith' ] ];
    check( 1 === SheetScan::compare( $structure, $list['columns'], $names, $site, $values )['totals']['changed'], 'Profile identity normalizes case and spacing without hiding spelling changes' );
    $site[3] = [ 'name' => 'Lee Smith' ];
    check( 1 === SheetScan::compare( $structure, $list['columns'], $names, $site, $values )['totals']['problems'], 'Multiple site profiles with the same name are not guessed' );
    $GLOBALS['test_post_meta_values'][8302] = [ 'title' => 'Author', 'url_website' => 'example', 'host' => '1' ];
    check( [ 'Author', 'example', '1' ] === array_values( $structure->values( 8302, [ 'Title_custom_field', 'url_website', 'host' ] ) ), 'Host title, website and role read their own fields' );
    unset( $GLOBALS['test_post_meta_values'][8302] );
    $GLOBALS['test_options']['option_podcast_episode_source'] = 'google-sheet';
    $GLOBALS['test_options']['option_podcast_profiles_google_sheet_profiles'] = 'https://docs.google.com/spreadsheets/d/profiles/edit';
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'content-type' => 'text/csv', 'body' => "Title,Biography\nLee Smith,Editor\nJo Park,Writer\n" ];
    $GLOBALS['sheet_fetches'] = 0;
    $GLOBALS['sheet_cache'] = [];
    $before = [ $GLOBALS['test_options'], $GLOBALS['test_posts'], $GLOBALS['test_post_meta_values'] ];
    $report = SheetScan::run( new AjaxRequest( [ 'sheet' => 'guests' ] ) );
    check( 'Missing required column: name' === $report['problem'], 'Title cannot replace the exact required name header' );
    check( [ 'new' => 0, 'changed' => 0, 'unchanged' => 0, 'problems' => 2 ] === $report['totals'], 'Blocked profiles never appear new or unchanged' );
    check( 'Title: Lee Smith' === $report['rows'][0]['label'] && [] === $report['rows'][0]['changes'], 'Blocked rows show source context without matching on Title' );
    check( 1 === $GLOBALS['sheet_fetches'] && [] === $GLOBALS['sheet_cache'] && $before === [ $GLOBALS['test_options'], $GLOBALS['test_posts'], $GLOBALS['test_post_meta_values'] ], 'A scan writes no header cache, settings, posts or metadata' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'], $GLOBALS['sheet_cache'] );
} )();
