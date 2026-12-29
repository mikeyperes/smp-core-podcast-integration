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
    $embed = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $page );
    $GLOBALS['image_http'][ $embed ] = [ 'status' => 404, 'body' => '' ];
    $GLOBALS['sheet_fetches'] = 0;
    $direct = VideoImage::lookup( [ $page, 'https://youtu.be/abcdefghijk' ] );
    check( 1 === $GLOBALS['sheet_fetches'] && 'og:image' === $direct[ $page ]['provider'],
        'Equivalent links share one watch request and a usable og:image skips oEmbed' );
    foreach ( [ 'not reachable' => [ 503, '' ], 'No og:image' => [ 200, '<title>Video</title>' ],
        'Consent' => [ 200, '<title>Before you continue to YouTube</title>' ],
        'sign-in' => [ 200, '<title>Sign in - Google Accounts</title>' ],
        'instead of the video' => [ 200, '<title> - YouTube</title><script>{"status":"LOGIN_REQUIRED"}</script>' ] ] as $why => [ $status, $body ] ) {
        $GLOBALS['image_http'][ $page ] = compact( 'status', 'body' );
        import_rejects( static fn() => VideoImage::inspect( $page ), $why, 'Video page ' . $why );
    }
    $GLOBALS['image_http'][ $embed ] = [ 'status' => 200, 'body' => json_encode( [ 'thumbnail_url' => $url ] ) ];
    foreach ( [ [ 403, '' ], [ 200, '<title>Video</title>' ], [ 200, 'LOGIN_REQUIRED' ] ] as [ $status, $body ] ) {
        $GLOBALS['image_http'][ $page ] = compact( 'status', 'body' );
        $fallback = VideoImage::inspect( $page );
        check( 'YouTube oEmbed' === $fallback['provider'] && $url === $fallback['url'] && 'png' === $fallback['type']
            && 1 === $fallback['width'] && 1 === $fallback['height'], 'Test verifies the oEmbed thumbnail after ' . $status . ' ' . $body );
    }
    $GLOBALS['image_http'][ $embed ]['body'] = '{"thumbnail_url":"invalid"}';
    import_rejects( static fn() => VideoImage::inspect( $page ), 'No oEmbed', 'Unusable oEmbed URLs fail without a guessed image' );
    $GLOBALS['image_http'][ $embed ]['body'] = json_encode( [ 'thumbnail_url' => $url ] );
    $GLOBALS['import_media'] = [ 701 => $url, 702 => $new ];
    $GLOBALS['test_attachment_urls'] += $GLOBALS['import_media'];
    $fixture = new FixtureSource( [ 'media' => [ 'title' => 'Test video', 'Image Featured' => '', 'urls_youtube' => $page ] ] );
    $video = new Engine( $fixture, $episodes );
    $GLOBALS['sheet_fetches'] = 0;
    $scan = $video->scan();
    check( 2 === $GLOBALS['sheet_fetches'] && 'YouTube oEmbed' === $scan['rows'][0]['imageChoice']['provider']
        && ! isset( $scan['answers'] ), 'Scan reports the selected provider and keeps its cache private' );
    $GLOBALS['image_http'][ $page ] = [ 'status' => 200, 'body' => '<meta property="og:image" content="' . $new . '">' ];
    $review = $video->review( $scan['token'], [ 1 ] );
    check( $scan['rows'][0]['imageChoice'] === $review['rows'][0]['imageChoice'], 'Review preserves the scanned thumbnail' );
    $video->confirm( $review['token'] );
    $created = $video->step( $review['token'] )['rows'][0];
    $saved = $created['id'];
    check( 2 === $GLOBALS['sheet_fetches'] && 701 === get_post_thumbnail_id( $saved )
        && 'YouTube oEmbed' === $created['assets'][0]['provider'] && $page === $created['assets'][0]['page'],
        'Confirm and execution use the reviewed image even if the watch page changed' );
    check( 'YouTube oEmbed' === $video->overview()['last']['rows'][0]['assets'][0]['provider'],
        'Last import remembers the image provider' );
    set_post_thumbnail( $saved, 702 );
    $GLOBALS['image_http'][ $page ] = $good;
    $again = $video->scan();
    check( 2 === $GLOBALS['sheet_fetches'] && 1 === $again['totals']['unchanged'] && empty( $again['selected'] )
        && $again['rows'][0]['imageChoice']['retained'] && 702 === get_post_thumbnail_id( $saved ),
        'A blank source and an editor photo in missing mode need no request or update' );
    ImportSettings::saveImage( 'always' );
    $force = $video->scan();
    check( 3 === $GLOBALS['sheet_fetches'] && 1 === $force['totals']['changed']
        && 'og:image' === $force['rows'][0]['imageChoice']['provider'], 'Always requests the video image for an existing photo' );
    $ticket = $video->review( $force['token'], [ 1 ] )['token'];
    $video->confirm( $ticket );
    $updated = $video->step( $ticket )['rows'][0];
    check( 701 === get_post_thumbnail_id( $saved ) && 'og:image' === $updated['assets'][0]['provider']
        && 3 === $GLOBALS['sheet_fetches'], 'Always replaces the photo with the reviewed Open Graph choice' );
    ImportSettings::saveImage( 'missing' );
    update_post_meta( $saved, '_thumbnail_id', 0 );
    $gap = $video->scan();
    check( 4 === $GLOBALS['sheet_fetches'] && 1 === $gap['totals']['changed'], 'Missing mode fills a genuine gap on an existing record' );
    $ticket = $video->review( $gap['token'], [ 1 ] )['token'];
    set_post_thumbnail( $saved, 702 );
    import_rejects( static fn() => $video->confirm( $ticket ), 'Site records changed',
        'An editor image added during review prevents a stale assignment' );
    ImportSettings::saveImage( 'always' );
    $fixture->rows['media']['title'] = '';
    check( 1 === $video->scan()['totals']['problems'] && 4 === $GLOBALS['sheet_fetches'], 'Invalid rows never request a video image' );
    ImportSettings::saveImage( 'missing' );
    $fixture->rows['media']['title'] = 'Test video';
    $fixture->rows['media']['Image Featured'] = $url;
    $explicit = $video->scan();
    $ticket = $video->review( $explicit['token'], [ 1 ] )['token'];
    $video->confirm( $ticket );
    $video->step( $ticket );
    $fixture->rows['media']['Image Featured'] = '';
    $removed = $video->scan();
    check( 4 === $GLOBALS['sheet_fetches'] && ! empty( $removed['rows'][0]['changes'][0]['keep'] )
        && 701 === get_post_thumbnail_id( $saved ), 'Removing an explicit image still reports the removal and keeps the photo' );
    $ticket = $video->review( $removed['token'], [ 1 ] )['token'];
    $video->confirm( $ticket );
    $video->step( $ticket );
    check( 1 === $video->scan()['totals']['unchanged'] && 4 === $GLOBALS['sheet_fetches'],
        'Acknowledging the removal settles the next scan without requesting a fallback' );
    $fixture->rows['media']['title'] = 'New title';
    update_post_meta( $saved, '_thumbnail_id', 0 );
    $GLOBALS['image_http'][ $page ] = $GLOBALS['image_http'][ $embed ] = [ 'status' => 404, 'body' => '' ];
    $unavailable = $video->scan();
    $GLOBALS['image_http'][ $page ] = $good;
    $ticket = $video->review( $unavailable['token'], [ 1 ] )['token'];
    $video->confirm( $ticket );
    $warning = $video->step( $ticket )['rows'][0];
    check( 6 === $GLOBALS['sheet_fetches'] && $warning['warning'] && ! get_post_thumbnail_id( $saved )
        && str_contains( $warning['reason'], 'No oEmbed' ), 'An unavailable result also survives confirmation without a new lookup' );
    clear_import_fixtures();
    $GLOBALS['sheet_fetches'] = 0;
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
