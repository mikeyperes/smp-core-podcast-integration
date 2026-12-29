<?php
/** Exercise each mapped cell, image policy and media failure with controlled responses. */
use SMP\Podcast\Importer\{Engine, Media, Record, VideoImage};
use SMP\Podcast\Importer\Structures\{Episodes, Hosts};
use SMP\Podcast\Settings\ImportSettings;
use SMP\Podcast\Tests\{FixtureSource, FixtureStructure};

( static function (): void {
    clear_import_fixtures();
    $people = new Hosts();
    $episodes = new Episodes();
    foreach ( [ $episodes, $people ] as $type ) {
        foreach ( array_keys( $type->definition()['columns'] ) as $field ) {
            $a = [ $field => 'A' ];
            $b = [ $field => 'B' ];
            check( [ [ 'field' => $field, 'site' => 'A', 'source' => 'B' ] ] === $type->differences( $a, $b )
                && ! $type->differences( $a, $a ), $type->label() . ' changed and unchanged ' . $field );
        }
    }
    foreach ( [
        'surrounding whitespace' => [ 'Content', ' text ', 'text', false ],
        'internal whitespace' => [ 'Content', 'a b', 'a  b', true ],
        'line endings' => [ 'Content', "a\r\nb", "a\nb", false ],
        'capitalization' => [ 'Content', 'Title', 'title', true ],
        'ampersands' => [ 'Content', 'A & B', 'A &amp; B', false ],
        'other entities' => [ 'Content', '©', '&#169;', false ],
        'non-Latin' => [ 'Content', '東京', '京都', true ],
        'long text' => [ 'Content', str_repeat( 'a', 80000 ), str_repeat( 'a', 80000 ) . 'b', true ],
        'link' => [ 'urls_spotify', 'https://example.test/a', 'https://example.test/b', true ],
        'term added' => [ 'Tags', 'A', 'A, B', true ],
        'term removed' => [ 'Categories', 'A, B', 'B', true ],
        'term order' => [ 'Tags', 'A, B', 'B|A', false ],
        'person added' => [ 'host', 'A', 'A, B', true ],
        'person removed' => [ 'guest', 'A, B', 'B', true ],
        'people reordered' => [ 'guest', 'A, B', 'B, A', true ],
    ] as $case => [ $field, $a, $b, $expected ] ) {
        check( $expected === (bool) $episodes->differences( [ $field => $a ], [ $field => $b ] ), $case );
    }
    $url = 'https://example.test/image.png';
    $new = 'https://example.test/other.png';
    foreach ( [ 'different' => $new, 'case' => strtoupper( $url ), 'slash' => $url . '/',
        'query' => $url . '?v=2', 'scheme' => str_replace( 'https:', 'http:', $url ) ] as $case => $changed ) {
        foreach ( [ $people, $episodes, new FixtureStructure() ] as $type ) {
            $field = array_key_first( $type->imageFields() );
            check( $type->differences( [ $field => $url ], [ $field => $changed ] )
                && $type->differences( [ $field => '' ], [ $field => $changed ] ), $field . ' address ' . $case . ' and added' );
        }
    }
    $png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jdXcAAAAASUVORK5CYII=' );
    $page = 'https://www.youtube.com/watch?v=abcdefghijk';
    $GLOBALS['sheet_fetches'] = 0;
    $GLOBALS['image_http'] = [
        $page => [ 'status' => 200, 'body' => '<meta content="' . $url . '" property="og:image">' ],
        $url => [ 'status' => 200, 'body' => $png ],
    ];
    $found = VideoImage::inspect( $page );
    check( $url === $found['url'] && 1 === $found['width'] && 1 === $found['height'] && 'png' === $found['type']
        && ! $GLOBALS['import_posts'], 'Read-only page image shows dimensions and actual file type' );
    foreach ( [ 'missing' => $new, 'always' => $url, 'off' => $new ] as $mode => $expected ) {
        ImportSettings::saveImage( $mode );
        $row = new Record( 1, 'one', [ 'Image Featured' => $new, 'urls_youtube' => $page ] );
        $row->prepareImage( $episodes );
        check( $expected === $row->values['Image Featured'], 'Explicit image policy ' . $mode );
    }
    ImportSettings::saveImage( 'missing' );
    $row = new Record( 1, 'one', [ 'urls_youtube' => $page ] );
    $row->prepareImage( $episodes );
    check( $url === $row->values['Image Featured'] && $page === $row->imageChoice['page'], 'Missing image uses declared og:image' );
    $good = $GLOBALS['image_http'][ $page ];
    foreach ( [ 'not reachable' => [ 503, '' ], 'No og:image' => [ 200, '<title>Video</title>' ],
        'Consent' => [ 200, '<title>Before you continue to YouTube</title>' ],
        'sign-in' => [ 200, '<title>Sign in - Google Accounts</title>' ],
        'instead of the video' => [ 200, '<title> - YouTube</title><script>{"status":"LOGIN_REQUIRED"}</script>' ] ] as $why => [ $status, $body ] ) {
        $GLOBALS['image_http'][ $page ] = compact( 'status', 'body' );
        import_rejects( static fn() => VideoImage::inspect( $page ), $why, 'Video page ' . $why );
    }
    $GLOBALS['image_http'][ $page ] = $good;
    foreach ( [ 'non-image' => [ 'text', 'readable image' ], 'too large' => [ str_repeat( 'x', 8388609 ), '8 MB' ] ] as $case => [ $bytes, $why ] ) {
        $GLOBALS['image_http'][ $url ]['body'] = $bytes;
        import_rejects( static fn() => VideoImage::inspect( $page ), $why, 'Video image ' . $case );
    }
    unset( $GLOBALS['image_http'], $GLOBALS['test_options'][ ImportSettings::IMAGE_OPTION ] );
    $GLOBALS['import_media'] = [ 701 => $url, 702 => $new ];
    $GLOBALS['test_attachment_urls'] += $GLOBALS['import_media'];
    // Use an anonymous media stream for byte equality. The handle owns its cleanup.
    $file = tmpfile();
    fwrite( $file, $png );
    fflush( $file );
    $GLOBALS['original_image_path'][701] = stream_get_meta_data( $file )['uri'];
    $GLOBALS['sheet_response'] = [ 'status' => 200, 'body' => $png ];
    check( 701 === Media::resolve( $new . '?alias', $added, 701 ) && ! $added, 'Another URL for the same file reuses the original media ID' );
    fclose( $file );
    unset( $GLOBALS['original_image_path'][701] );
    $custom = new FixtureSource( [ 'image' => [ 'name' => 'Other field', 'score' => '1', 'Cover' => $url ] ] );
    $other = new Engine( $custom, new FixtureStructure() );
    foreach ( [ 701 => $url, 702 => $new ] as $media => $address ) {
        $custom->rows['image']['Cover'] = $address;
        $ticket = $other->review( $other->scan()['token'], [ 1 ] )['token'];
        $other->confirm( $ticket );
        $saved = $other->step( $ticket )['rows'][0];
        check( $media === $saved['assets'][0]['id'] && ! get_post_thumbnail_id( $saved['id'] )
            && 1 === $other->scan()['totals']['unchanged'], 'Mapped non-featured image settles ' . $media );
    }
    clear_import_fixtures();
    $GLOBALS['import_media'] = [ 701 => $url, 702 => $new ];
    $source = new FixtureSource( [ 'one' => [ 'name' => 'Photo test', 'Image Featured' => $url, 'Biography' => 'Before' ] ] );
    $engine = new Engine( $source, $people );
    // Drive scan, review, confirmation and writing through the real engine for each change.
    $apply = static function () use ( $engine ): array {
        $scan = $engine->scan();
        $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
        $engine->confirm( $ticket );
        return $engine->step( $ticket )['rows'][0];
    };
    $initial = $engine->scan();
    check( 'publish' === $engine->review( $initial['token'], [ 1 ] )['rows'][0]['publication'], 'Review shows Published before creation' );
    $created = $apply();
    $id = $created['record']['id'];
    check( 'publish' === get_post_status( $id ) && ! $created['record']['preview'], 'Published by default with a public address' );
    ImportSettings::save( 'draft' );
    $source->rows['one']['Image Featured'] = $new;
    $changed = $apply();
    check( 702 === get_post_thumbnail_id( $id ) && 701 === $changed['assets'][0]['previous']['id']
        && isset( $GLOBALS['import_media'][701] ) && 'publish' === get_post_status( $id )
        && 1 === $engine->scan()['totals']['unchanged'], 'Image change preserves old attachment and status, settles on rescan' );
    $source->rows['one']['Image Featured'] = $source->rows['one']['Biography'] = '';
    $kept = $apply();
    check( 2 === count( $kept['kept'] ) && 702 === get_post_thumbnail_id( $id ) && 'Before' === get_post( $id )->post_content
        && 1 === $engine->scan()['totals']['unchanged'], 'Removed image and emptied text are acknowledged once and kept' );
    foreach ( [ 'broken' => [ 404, '', 'not found' ], 'text' => [ 200, 'text', 'readable image' ],
        'HTML 200' => [ 200, '<html>Welcome</html>', 'readable image' ], 'oversize' => [ 200, str_repeat( 'x', 8388609 ), '8 MB' ] ] as $case => [ $status, $body, $reason ] ) {
        $source->rows['one']['Image Featured'] = $url . '?bad=' . rawurlencode( $case );
        $GLOBALS['sheet_response'] = compact( 'status', 'body' );
        $failed = $apply();
        check( str_contains( $failed['reason'], $reason ) && 702 === get_post_thumbnail_id( $id ) && $failed['hasImages'], 'Existing image retained on ' . $case );
    }
    unset( $GLOBALS['test_options'][ ImportSettings::OPTION ], $GLOBALS['import_media'], $GLOBALS['test_attachment_urls'][701], $GLOBALS['test_attachment_urls'][702] );
    clear_import_fixtures();
} )();
