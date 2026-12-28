<?php
/** Exercise image response validation without external downloads. */
use SMP\Podcast\Importer\Media;

( static function (): void {
    $GLOBALS['sheet_fetches'] = 0;
    $url = 'https://example.test/image.png';
    $png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jdXcAAAAASUVORK5CYII=' );
    check( 'png' === Media::extension( $png ), 'Actual PNG file type accepted' );
    foreach ( [
        'missing' => [ 404, '', 'not found' ],
        'plain text' => [ 200, 'not an image', 'readable image' ],
        'redirect to page' => [ 200, '<html>Welcome</html>', 'readable image' ],
        'oversize' => [ 200, str_repeat( 'x', 8388609 ), '8 MB' ],
    ] as $case => [ $status, $body, $reason ] ) {
        $GLOBALS['sheet_response'] = [ 'status' => $status, 'body' => $body, 'content-type' => 'image/png' ];
        import_rejects( static fn() => Media::resolve( $url ), $reason, 'Media rejects ' . $case );
    }
    update_post_meta( 8091, '_thumbnail_id', 8092 );
    update_post_meta( 8092, '_source_url', $url );
    check( $url === Media::original( 8091 ), 'Existing local image compares by the original URL' );
    $before = $GLOBALS['sheet_fetches'];
    $type = new \SMP\Podcast\Importer\Structures\Episodes();
    check( [] === $type->differences( $type->values( 8091, [ 'Image Featured' ] ), [ 'Image Featured' => $url ] )
        && $before === $GLOBALS['sheet_fetches'], 'Re-scanning a fetched image does not request or attach it again' );
    unset( $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'] );
} )();
