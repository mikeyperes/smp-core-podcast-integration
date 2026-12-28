<?php
/** Test profile identity, biography and link changes independently of episodes. */

use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use SMP\Podcast\Importer\Structures\Hosts;
use SMP\Podcast\EpisodeSources\SheetRecords;
use SMP\Podcast\Importer\Planner;
use SMP\Podcast\Admin\ImportController;
use SMP\Podcast\EpisodeSources\SheetHeaders;

/** Keep profile fixtures local and never contact a live sheet. */
( static function (): void {
    $list = SheetHeaders::sheet( 'guests' );
    $structure = new $list['scanner']();
    check( $structure instanceof Hosts && 'Guests' === $structure->label(), 'Hosts use their own comparison' );
    $site = [
        1 => [ 'name' => 'Lee Smith', 'Biography' => 'Former', 'url_website' => 'https://old.example' ],
        2 => [ 'name' => 'Jo Park', 'Biography' => 'Writer', 'url_website' => 'https://same.example' ],
    ];
    $records = [
        1 => [ 'name', 'Biography', 'url_website' ],
        2 => [ 'Lee Smith', 'Editor', 'https://new.example' ],
        3 => [ 'Jo Park', 'Writer', 'https://same.example' ],
        4 => [ 'New guest', '', '' ],
        5 => [ '', 'No name', '' ],
    ];
    $values = static fn( $id ) => $site[ $id ];
    $report = Planner::compare( $structure, SheetRecords::map( $structure, $records ), 'fixture', $site, $values );
    check( [ 'new' => 1, 'changed' => 1, 'unchanged' => 1, 'problems' => 1 ] === $report['totals'], 'Valid name header enables all profile statuses' );
    check( [
        [ 'field' => 'Biography', 'site' => 'Former', 'source' => 'Editor' ],
        [ 'field' => 'url_website', 'site' => 'https://old.example', 'source' => 'https://new.example' ],
    ] === $report['rows'][0]['changes'], 'Profile changes preserve the two original values per field' );
    $names = [ 1 => [ 'name' ], 2 => [ 'LEE   smith' ] ];
    check( 1 === Planner::compare( $structure, SheetRecords::map( $structure, $names ), 'fixture', $site, $values )['totals']['changed'], 'Profile identity normalizes case and spacing without hiding spelling changes' );
    $site[3] = [ 'name' => 'Lee Smith' ];
    check( 1 === Planner::compare( $structure, SheetRecords::map( $structure, $names ), 'fixture', $site, $values )['totals']['problems'], 'Multiple site profiles with the same name are not guessed' );
    $GLOBALS['test_post_meta_values'][8302] = [ 'title' => 'Author', 'url_website' => 'example', 'host' => '1' ];
    check( [ 'Author', 'example', '1' ] === array_values( $structure->values( 8302, [ 'Title_custom_field', 'url_website', 'host' ] ) ), 'Host title, website and role read their own fields' );
    unset( $GLOBALS['test_post_meta_values'][8302] );
    $GLOBALS['test_options']['option_podcast_episode_source'] = 'google-sheet';
    $GLOBALS['test_options']['option_podcast_profiles_google_sheet_profiles'] = 'https://docs.google.com/spreadsheets/d/profiles/edit';
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'content-type' => 'text/csv', 'body' => "Title,Biography\nLee Smith,Editor\nJo Park,Writer\n" ];
    $GLOBALS['sheet_fetches'] = 0;
    $GLOBALS['sheet_cache'] = [];
    $before = [ $GLOBALS['test_options'], $GLOBALS['test_posts'], $GLOBALS['test_post_meta_values'] ];
    $report = Planner::compare( $structure, SheetRecords::map( $structure, SheetHeaders::rows( $GLOBALS['test_options']['option_podcast_profiles_google_sheet_profiles'] ) ), 'fixture', $site, $values );
    check( '' === $report['problem'], 'Title alone supplies the guest name' );
    check( [ 'new' => 0, 'changed' => 0, 'unchanged' => 1, 'problems' => 1 ] === $report['totals'], 'Title fallback distinguishes ambiguous and unchanged people' );
    check( 'Lee Smith' === $report['rows'][0]['label'] && [] === $report['rows'][0]['changes'], 'Title fallback labels ambiguous rows without guessing' );
    $both = SheetRecords::map( $structure, [ 1 => [ 'Title', 'name', 'Title_custom_field' ], 2 => [ 'Other', 'Primary', 'Director' ], 3 => [ 'Fallback', '', '' ] ] );
    check( [ 'name' => 'Primary', 'Title_custom_field' => 'Director' ] === $both->records[2]->values && '' === $both->records[3]->values['name'], 'Name wins over Title even when the name cell is blank' );
    check( 'Missing required column: name' === SheetRecords::map( $structure, [ [ 'Title_custom_field' ], [ 'Director' ] ] )->problem, 'Neither name nor Title refuses the guest sheet' );
    check( 1 === $GLOBALS['sheet_fetches'] && [] === $GLOBALS['sheet_cache'] && $before === [ $GLOBALS['test_options'], $GLOBALS['test_posts'], $GLOBALS['test_post_meta_values'] ], 'A scan writes no header cache, settings, posts or metadata' );
    $GLOBALS['sheet_response']['body'] = "Title,Title_custom_field\nName,Editor";
    $checked = SheetHeaders::check( new AjaxRequest( [ 'sheet' => 'guests', 'link' => $GLOBALS['test_options']['option_podcast_profiles_google_sheet_profiles'], 'refresh' => '1' ] ) );
    check( ! $checked['reason'] && ! in_array( 'name', $checked['missing'], true ), 'Header readiness accepts the same alternate name column as import' );
    $duplicates = [ 1 => [ 'name' ], 2 => [ 'Jo Park' ], 3 => [ '  JO   park ' ] ];
    check( 2 === Planner::compare( $structure, SheetRecords::map( $structure, $duplicates ), 'fixture', [], $values )['totals']['problems'], 'Duplicate profile spacing and case are normalized' );
    check( 'post:post_excerpt' === $structure->target( 'Biography Short' ) && 'meta:title' === $structure->target( 'Title_custom_field' ), 'Profile fields write to the same storage used by comparisons' );
    check( '' !== $structure->validate( [ 'url_website' => 'javascript:alert(1)' ] ), 'Unsafe profile link is refused' );
    check( '' !== $structure->validate( [ 'email' => 'broken' ] ), 'Invalid email is refused' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'], $GLOBALS['sheet_cache'] );
} )();
