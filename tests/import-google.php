<?php
/** Exercise the transport and mapping independently of the engine. */
use SMP\Podcast\EpisodeSources\{GoogleSheet, SheetHeaders, SheetRecords};
use SMP\Podcast\Importer\Structures\Episodes;

( static function (): void {
    $link = 'https://docs.google.com/spreadsheets/d/example/edit?gid=7';
    $GLOBALS['test_options']['option_podcast_episode_google_sheet_posts'] = $link;
    $GLOBALS['sheet_fetches'] = 0;
    $source = new GoogleSheet();
    $type = new Episodes();
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'body' => '<title>Talks &amp; Ideas - Google Sheets</title>' ];
    $description = $source->describe( $type );
    check( 'Talks & Ideas' === $description['title'] && $link === $description['link'], 'Workbook title and exact saved tab link are preserved' );
    foreach ( [
        'unreachable' => [ [ 'status' => 503, 'content-type' => 'text/plain' ], 'Could not read' ],
        'timeout' => [ new WP_Error(), 'timeout' ],
        'private' => [ [ 'status' => 403, 'content-type' => 'text/html' ], 'not readable' ],
        'sign-in HTML' => [ [ 'status' => 200, 'content-type' => 'text/html' ], 'not readable' ],
        'HTML disguised as CSV' => [ [ 'status' => 200, 'content-type' => 'text/csv', 'body' => '<html>Sign in' ], 'not readable' ],
        'oversize' => [ [ 'status' => 200, 'content-type' => 'text/csv', 'body' => str_repeat( 'a', 4194304 ) ], 'too large' ],
    ] as $case => [ $response, $reason ] ) {
        $GLOBALS['sheet_response'] = $response;
        import_rejects( static fn() => $source->read( $type ), $reason, 'Source rejected: ' . $case );
    }
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'content-type' => 'text/csv', 'body' => "ID,title,Audio File\n17, Test ,\n" ];
    $row = $source->read( $type )->records[2];
    check( 'id:17' === $row->identity && 'Test' === $row->values['title'] && ! isset( $row->values['ID'] ), 'External ID is stable and never used as a site post ID' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'] );
} )();
