<?php
/** Exercise the real JPEG pipeline with controlled video frames and HTTP responses. */
use SMP\Podcast\Importer\{Media, VideoImage, YouTubeThumbnail};

( static function (): void {
    /** Generate a JPEG with independently adjustable edges, including one non-black stripe. */
    $frame = static function ( int $top, int $bottom, int $color = 0x6090bd, bool $stripe = false ): string {
        $image = imagecreatetruecolor( 480, 360 );
        imagefilledrectangle( $image, 0, $top, 479, 359 - $bottom, $color );
        if ( $stripe ) {
            imagefilledrectangle( $image, 475, 0, 479, 359, 0xffdd00 );
        }
        ob_start();
        imagejpeg( $image, null, 94 );
        return ob_get_clean();
    };
    $bars = $frame( 45, 45 );
    $clean = YouTubeThumbnail::prepare( $bars );
    check( [ 480, 270 ] === array_slice( getimagesizefromstring( $clean ), 0, 2 ), 'Matching bars produce a 480 by 270 JPEG' );
    foreach ( [ 'dark' => $frame( 0, 0, 0x050505 ), 'unequal' => $frame( 45, 43 ), 'unframed' => $frame( 0, 0 ),
        'stripe' => $frame( 45, 45, 0x6090bd, true ), 'one edge' => $frame( 45, 0 ), 'already clean' => $clean ] as $case => $bytes ) {
        check( $bytes === YouTubeThumbnail::prepare( $bytes ), 'Do not crop ' . $case );
    }
    // The saved oEmbed JPEGs cover bright edges, dark fades and true 3:2 artwork.
    $samples = glob( __DIR__ . '/fixtures/youtube/*.jpg' );
    check( 15 === count( $samples ), 'All original YouTube regression samples are available' );
    foreach ( $samples as $sample ) {
        $video = basename( $sample, '.jpg' );
        $expected = 'Re2d_b6KH0s' === $video ? 320 : 270;
        $original = file_get_contents( $sample );
        $result = YouTubeThumbnail::prepare( $original );
        check( [ 480, $expected ] === array_slice( getimagesizefromstring( $result ), 0, 2 )
            && '' === YouTubeThumbnail::prepare( $original, true )
            && $result === YouTubeThumbnail::prepare( $result, true ), 'YouTube sample ' . $video . ' 480 × ' . $expected . ' and API rejection' );
    }
    $bordered = imagecreatefromstring( YouTubeThumbnail::prepare( $frame( 56, 56 ) ) );
    check( 270 === imagesy( $bordered ) && 0 === ( imagecolorat( $bordered, 100, 0 ) & 0xf8f8f8 )
        && 0 !== ( imagecolorat( $bordered, 100, 16 ) & 0xf8f8f8 ), 'Keep the real black border inside the widescreen frame' );
    $noise = imagecreatetruecolor( 480, 360 );
    for ( $y = 0; $y < 360; ++$y ) {
        for ( $x = 0; $x < 480; ++$x ) {
            $shade = 3 + ( $x * 7 + $y * 11 ) % 17;
            imagesetpixel( $noise, $x, $y, $shade * 0x010101 );
        }
    }
    ob_start();
    imagejpeg( $noise, null, 95 );
    $dark = ob_get_clean();
    check( $dark === YouTubeThumbnail::prepare( $dark ), 'Dark camera noise is not digital black' );
    check( $frame( 20, 40 ) === YouTubeThumbnail::prepare( $frame( 20, 40 ) ), 'Unequal margins keep the whole picture' );
    $page = 'https://www.youtube.com/watch?v=abcdefghijk';
    $image = 'https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg';
    $wide = 'https://i.ytimg.com/vi/abcdefghijk/mqdefault.jpg';
    $embed = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $page );
    $GLOBALS['image_http'] = [
        $page => [ 'status' => 403, 'body' => '' ],
        $embed => [ 'status' => 200, 'body' => json_encode( [ 'thumbnail_url' => $image ] ) ],
        $image => [ 'status' => 200, 'body' => $bars ],
        $wide => [ 'status' => 200, 'body' => $clean ],
    ];
    $test = VideoImage::inspect( $page );
    check( $clean === base64_decode( explode( ',', $test['preview'] )[1] ) && 270 === $test['height'], 'Test sends the exact prepared image' );
    $selection = VideoImage::find( $page );
    check( ! isset( $selection['preview'] ) && hash( 'sha256', $clean ) === $selection['digest'], 'Scan retains only metadata for the prepared image' );
    $api = VideoImage::largest( $page, [ [ 'url' => $wide, 'width' => 320, 'height' => 180 ],
        [ 'url' => $image, 'width' => 480, 'height' => 360 ] ] );
    check( $wide === $api['url'] && 'YouTube Data API' === $api['provider'], 'Official lookup skips a larger padded thumbnail' );
    $file = tmpfile();
    fwrite( $file, $clean );
    fflush( $file );
    $GLOBALS['import_media'][705] = $wide;
    $GLOBALS['test_attachment_urls'][705] = $wide;
    $GLOBALS['original_image_path'][705] = stream_get_meta_data( $file )['uri'];
    check( 705 === Media::resolve( $image, $added, 705, $selection ) && ! $added, 'Identical cropped bytes reuse the assigned file' );
    Media::assign( 706, '', 705, $image, $selection );
    check( $image === Media::original( 706 ) && 705 === Media::resolve( $wide, $added ) && ! $added, 'Preserve the original address and reuse the library URL' );
    $GLOBALS['fixture_metadata'][705] = [ 'width' => 480, 'height' => 270 ];
    $GLOBALS['import_media'][705] = $GLOBALS['test_attachment_urls'][705] = $image;
    \SMP\Podcast\Settings\ImportSettings::saveImage( 'always' );
    \SMP\Podcast\Settings\ImportSettings::save( 'draft' );
    $fixture = new \SMP\Podcast\Tests\FixtureSource( [ 'sample' => [
        'title' => 'TEST draft thumbnail', 'urls_youtube' => $page, 'Image Featured' => '',
    ] ] );
    $engine = new \SMP\Podcast\Importer\Engine( $fixture, new \SMP\Podcast\Importer\Structures\Episodes() );
    $scan = $engine->scan();
    $ticket = $engine->review( $scan['token'], [ 1 ] )['token'];
    $engine->confirm( $ticket );
    $saved = $engine->step( $ticket )['rows'][0];
    check( 705 === get_post_thumbnail_id( $saved['id'] ) && 270 === $saved['assets'][0]['height']
        && 'YouTube oEmbed' === $saved['assets'][0]['provider'], 'Cropped source is reused and reported at its stored size' );
    $again = $engine->scan();
    check( 1 === $again['totals']['unchanged'] && 270 === $again['rows'][0]['imageChoice']['height']
        && ! isset( $again['rows'][0]['imageChoice']['digest'] ), 'A second scan of the same cropped thumbnail is unchanged' );
    unset( $GLOBALS['fixture_metadata'][705], $GLOBALS['import_media'][705] );
    fclose( $file );
    unset( $GLOBALS['image_http'], $GLOBALS['original_image_path'][705], $GLOBALS['test_attachment_urls'][705] );
    clear_import_fixtures();
} )();
