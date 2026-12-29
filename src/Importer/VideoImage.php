<?php
/** Read the declared Open Graph image from a validated video page. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Frontend\VideoSourceResolver;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Fetch the actual page rather than constructing an assumed thumbnail address. */
final class VideoImage {
    /** Only a recognized video ID can select the page requested by the server. */
    public static function find( string $url ): array {
        $id = VideoSourceResolver::video_id( $url );
        if ( ! $id ) {
            throw new AjaxFailure( 'Enter a YouTube video link.' );
        }
        $page = 'https://www.youtube.com/watch?v=' . $id;
        $response = wp_safe_remote_get( $page, [ 'timeout' => 6, 'redirection' => 3, 'limit_response_size' => 2097152 ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            throw new AjaxFailure( 'Video page not reachable.' );
        }
        $html = wp_remote_retrieve_body( $response );
        if ( preg_match( '~<title[^>]*>[^<]*(?:before you continue|sign in|consent)|<form[^>]+action=["\x27]https://(?:consent\.|accounts\.google\.)~i', $html ) ) {
            throw new AjaxFailure( 'Consent or sign-in page returned instead of the video.' );
        }
        $document = new \DOMDocument();
        if ( '' !== $html && @$document->loadHTML( $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
            foreach ( $document->getElementsByTagName( 'meta' ) as $tag ) {
                $image = trim( $tag->getAttribute( 'content' ) );
                if ( 'og:image' === strtolower( $tag->getAttribute( 'property' ) ) && wp_http_validate_url( $image ) ) {
                    return [ 'page' => $page, 'url' => $image ];
                }
            }
        }
        // Summary: recognize a restricted watch response even when its HTML title looks normal.
        // Issue: sign-in challenges returned 200 with no metadata and a generic title.
        // Solution: check the player status after looking for usable metadata.
        // Test: import-changes.php covers a restricted watch page.
        if ( str_contains( $html, 'LOGIN_REQUIRED' ) || str_contains( $html, 'confirm you’re not a bot' ) ) {
            throw new AjaxFailure( 'Consent or sign-in page returned instead of the video.' );
        }
        throw new AjaxFailure( 'No og:image found on the video page.' );
    }

    /** Inspect the bounded response in memory, with no attachment, option or run writes. */
    public static function inspect( string $link ): array {
        $found = self::find( $link );
        try {
            $bytes = Media::download( $found['url'] );
            $type = Media::extension( $bytes );
            [ $width, $height ] = getimagesizefromstring( $bytes );
            return $found + compact( 'width', 'height', 'type' );
        } catch ( \RuntimeException $error ) {
            throw new AjaxFailure( $error->getMessage() );
        }
    }
}
