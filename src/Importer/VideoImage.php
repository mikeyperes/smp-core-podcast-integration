<?php
/** Read the image declared by the watch page or its public oEmbed response. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Frontend\VideoSourceResolver;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Fetch the actual page rather than constructing an assumed thumbnail address. */
final class VideoImage {
    /** Resolve only recognized videos against the fixed watch host. */
    public static function page( string $link ): string {
        $id = VideoSourceResolver::video_id( $link );
        return $id ? 'https://www.youtube.com/watch?v=' . $id : '';
    }

    /** Use the same lookup for a single Test and an older pending row. */
    public static function find( string $url ): array {
        $choice = self::lookup( [ $url ] )[ self::page( $url ) ];
        if ( isset( $choice['warning'] ) ) {
            throw new AjaxFailure( $choice['warning'] );
        }
        return $choice;
    }

    /** Collect one answer per canonical video, including failures, in bounded groups. */
    public static function lookup( array $links ): array {
        $pages = $answers = [];
        foreach ( $links as $link ) {
            $page = self::page( $link );
            if ( $page ) {
                $pages[ $page ] = $page;
            } else {
                $answers[''] = [ 'warning' => 'Enter a YouTube video link.' ];
            }
        }
        // Summary: use a provider-declared image even when the watch page is restricted.
        // Issue: a sign-in response has no usable Open Graph data.
        // Solution: ask the public oEmbed endpoint only after the page fails.
        // Test: import-changes.php checks both providers and unavailable thumbnails.
        foreach ( array_chunk( $pages, 5, true ) as $batch ) {
            $fallback = [];
            foreach ( self::fetch( $batch ) as $page => $html ) {
                try {
                    $answers[ $page ] = self::openGraph( $page, $html );
                } catch ( AjaxFailure $error ) {
                    $answers[ $page ] = [ 'warning' => $error->getMessage() . ' No oEmbed thumbnail available.' ];
                    $fallback[ $page ] = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $page );
                }
            }
            foreach ( self::fetch( $fallback ) as $page => $body ) {
                $image = json_decode( $body, true )['thumbnail_url'] ?? '';
                if ( is_string( $image ) && wp_http_validate_url( $image ) ) {
                    $answers[ $page ] = [ 'page' => $page, 'url' => $image, 'provider' => 'YouTube oEmbed' ];
                }
            }
        }
        return $answers;
    }

    /** Use WordPress Requests for fixed-host batches and the standard HTTP API for single or restricted requests. */
    private static function fetch( array $urls ): array {
        $args = [ 'method' => 'GET', 'timeout' => 6, 'redirection' => 0, 'limit_response_size' => 2097152,
            'headers' => [], 'reject_unsafe_urls' => true, 'sslverify' => true, 'blocking' => true ];
        $bodies = array_fill_keys( array_keys( $urls ), '' );
        $parallel = count( $urls ) > 1 && class_exists( \WpOrg\Requests\Requests::class )
            && ! defined( 'WP_PROXY_HOST' ) && ! ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL );
        $requests = [];
        foreach ( $urls as $page => $url ) {
            $response = $parallel ? apply_filters( 'pre_http_request', false, $args, $url ) : wp_safe_remote_get( $url, $args );
            if ( false === $response ) {
                $requests[ $page ] = [ 'url' => $url ];
            } elseif ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
                $bodies[ $page ] = wp_remote_retrieve_body( $response );
            }
        }
        if ( $requests ) {
            try {
                $responses = \WpOrg\Requests\Requests::request_multiple( $requests, [
                    'timeout' => $args['timeout'], 'connect_timeout' => $args['timeout'], 'follow_redirects' => false,
                    'max_bytes' => $args['limit_response_size'], 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
                    'useragent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
                ] );
                foreach ( $responses as $page => $response ) {
                    if ( 200 === ( $response->status_code ?? 0 ) ) {
                        $bodies[ $page ] = $response->body;
                    }
                }
            } catch ( \WpOrg\Requests\Exception $error ) {
                // A transport failure leaves this optional batch eligible for the same fallback.
                return $bodies;
            }
        }
        return $bodies;
    }

    /** Read the declared image and preserve a useful diagnostic if both providers fail. */
    private static function openGraph( string $page, string $html ): array {
        if ( '' === $html ) {
            throw new AjaxFailure( 'Video page not reachable.' );
        }
        if ( preg_match( '~<title[^>]*>[^<]*(?:before you continue|sign in|consent)|<form[^>]+action=["\x27]https://(?:consent\.|accounts\.google\.)~i', $html ) ) {
            throw new AjaxFailure( 'Consent or sign-in page returned instead of the video.' );
        }
        $document = new \DOMDocument();
        if ( '' !== $html && @$document->loadHTML( $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
            foreach ( $document->getElementsByTagName( 'meta' ) as $tag ) {
                $image = trim( $tag->getAttribute( 'content' ) );
                if ( 'og:image' === strtolower( $tag->getAttribute( 'property' ) ) && wp_http_validate_url( $image ) ) {
                    return [ 'page' => $page, 'url' => $image, 'provider' => 'og:image' ];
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
