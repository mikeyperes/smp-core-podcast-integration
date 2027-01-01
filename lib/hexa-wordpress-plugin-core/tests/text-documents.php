<?php

declare(strict_types=1);

set_error_handler( static function ( int $severity, string $message, string $file, int $line ): bool {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );

/** Stand in for a failed WordPress request. */
class WP_Error {
}
/** Tell a failed request from an answer. */
function is_wp_error( mixed $value ): bool {
    return $value instanceof WP_Error;
}
/** Answer the next request from the prepared list and note its address. */
function wp_remote_get( string $address, array $args ): mixed {
    $GLOBALS['asked'][] = $address;
    if ( 0 !== $args['redirection'] ) {
        throw new RuntimeException( 'Redirects must be followed by hand.' );
    }
    return array_shift( $GLOBALS['answers'] );
}
/** Read the prepared answer's status. */
function wp_remote_retrieve_response_code( array $response ): int {
    return $response['code'];
}
/** Read one of the prepared answer's headers. */
function wp_remote_retrieve_header( array $response, string $name ): string {
    return $response['headers'][ $name ] ?? '';
}
/** Read the prepared answer's body. */
function wp_remote_retrieve_body( array $response ): string {
    return $response['body'] ?? '';
}

require dirname( __DIR__ ) . '/src/KnowledgeSources/TextFile.php';
require dirname( __DIR__ ) . '/src/KnowledgeSources/GoogleDoc.php';

use Hexa\PluginCore\KnowledgeSources\GoogleDoc;
use Hexa\PluginCore\KnowledgeSources\TextFile;

$assertions = 0;
$expect = static function ( bool $condition, string $message ) use ( &$assertions ): void {
    $assertions++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
};
/** Return the reason a call refuses with, or '' when it does not. */
$reason = static function ( callable $call ): string {
    try {
        $call();
        return '';
    } catch ( DomainException $refusal ) {
        return $refusal->getMessage();
    }
};

$path = (string) tempnam( sys_get_temp_dir(), 'txt' );
$file = static function ( string $bytes, string $name = 'Price list.txt', int $max = 2097152 ) use ( $path ): array {
    file_put_contents( $path, $bytes );
    return TextFile::read( $path, $name, $max );
};
$expect( [ 'title' => 'Price list', 'text' => "Café\r\n5 €" ] === $file( "Café\r\n5 €" ), 'UTF-8 is read as it is, under the file\'s own name.' );
$expect( 'Café' === $file( "\xEF\xBB\xBFCafé" )['text'], 'The UTF-8 mark is dropped.' );
$expect( 'Café' === $file( "\xFF\xFE" . mb_convert_encoding( 'Café', 'UTF-16LE', 'UTF-8' ) )['text'], 'Notepad\'s Unicode is converted.' );
$expect( 'Café “ok”' === $file( mb_convert_encoding( 'Café “ok”', 'Windows-1252', 'UTF-8' ) )['text'], 'The old Windows encoding is converted.' );
$expect( str_contains( $reason( static fn() => $file( "\x89PNG\0\0" ) ), 'not a plain text file' ), 'A picture named .txt is refused.' );
$expect( str_contains( $reason( static fn() => $file( 'x', 'list.pdf' ) ), 'Only .txt' ), 'Another kind of file is refused.' );
$expect( str_contains( $reason( static fn() => $file( " \n" ) ), 'no text' ), 'An empty file is refused.' );
$expect( str_contains( $reason( static fn() => $file( str_repeat( 'x', 1048577 ), 'a.txt', 1048576 ) ), 'larger than 1 MB' ), 'A file over the limit is refused.' );
$expect( str_contains( $reason( static fn() => TextFile::from_upload( [ 'error' => UPLOAD_ERR_OK, 'tmp_name' => $path, 'name' => 'a.txt' ], 10 ) ), 'did not arrive' ), 'A path that was not uploaded is never read.' );
unlink( $path );

$id   = str_repeat( 'aB3_-', 8 );
$link = "https://docs.google.com/document/d/{$id}/edit?tab=t.0#heading=h.1";
$expect( $id === GoogleDoc::id( $link ) && $id === GoogleDoc::id( " https://docs.google.com/document/u/0/d/{$id}" ), 'The ID is taken from a shared link.' );
foreach ( [ 'https://docs.google.com/spreadsheets/d/' . $id . '/edit', 'http://docs.google.com/document/d/' . $id, 'https://docs.google.com.evil.example/document/d/' . $id, 'https://example.com/', "https://docs.google.com/document/d/{$id}@evil.example/", 'https://docs.google.com/document/d/e/2PACX-short/pub' ] as $other ) {
    $expect( '' === GoogleDoc::id( $other ), 'Only a Google Doc link is accepted: ' . $other );
}
$GLOBALS['asked'] = [];
$expect( str_contains( $reason( static fn() => GoogleDoc::read( 'https://example.com/a.txt' ) ), 'not the link of a Google Doc' ) && [] === $GLOBALS['asked'], 'Another address is never requested.' );
$GLOBALS['answers'] = [
    [ 'code' => 307, 'headers' => [ 'location' => 'https://doc-00-aa-docstext.googleusercontent.com/export/x?format=txt' ] ],
    [ 'code' => 200, 'headers' => [ 'content-type' => 'text/plain; charset=utf-8', 'content-disposition' => "attachment; filename=\"Prix.txt\"; filename*=UTF-8''Prix%20%C3%A9t%C3%A9.txt" ], 'body' => "\xEF\xBB\xBFBonjour" ],
];
$expect( [ 'id' => $id, 'title' => 'Prix été', 'text' => 'Bonjour' ] === GoogleDoc::read( $link ), 'A public document is read with its name.' );
$expect( "https://docs.google.com/document/d/{$id}/export?format=txt" === $GLOBALS['asked'][0], 'The address is built from the ID alone.' );
$private = [
    'a sign-in page'     => [ 'code' => 302, 'headers' => [ 'location' => 'https://accounts.google.com/ServiceLogin?x' ] ],
    'a foreign redirect' => [ 'code' => 302, 'headers' => [ 'location' => 'https://evil.example/.googleusercontent.com/' ] ],
    'a refusal'          => [ 'code' => 401, 'headers' => [] ],
    'a web page'         => [ 'code' => 200, 'headers' => [ 'content-type' => 'text/html' ], 'body' => '<html>' ],
];
foreach ( $private as $case => $answer ) {
    $GLOBALS['answers'] = [ $answer ];
    $before = count( $GLOBALS['asked'] );
    $expect( str_contains( $reason( static fn() => GoogleDoc::read( $link ) ), 'does not show this document to everyone' ) && count( $GLOBALS['asked'] ) === $before + 1, "It says the document is not public after {$case}, and goes nowhere else." );
}
$GLOBALS['answers'] = [ [ 'code' => 404, 'headers' => [] ] ];
$expect( str_contains( $reason( static fn() => GoogleDoc::read( $link ) ), 'no Google Doc at this link' ), 'A missing document is named as such.' );
$GLOBALS['answers'] = [ new WP_Error() ];
$expect( str_contains( $reason( static fn() => GoogleDoc::read( $link ) ), 'did not answer' ), 'A failed request is not blamed on the document.' );
$GLOBALS['answers'] = [ [ 'code' => 200, 'headers' => [ 'content-type' => 'text/plain' ], 'body' => str_repeat( 'x', GoogleDoc::MAX_BYTES + 1 ) ] ];
$expect( str_contains( $reason( static fn() => GoogleDoc::read( $link ) ), 'longer than 2 MB' ), 'A cut-off document is refused, never stored in part.' );

echo "Text documents passed: {$assertions} assertions.\n";
