<?php
/** Read the image declared by the watch page, YouTube Data API or public oEmbed response. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\ApiKeys\ApiKeyFields;
use SMP\Podcast\Settings\ImportSettings;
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
    public static function find( string $url, bool $preview = false ): array {
        $choice = self::lookup( [ $url ], $preview )[ self::page( $url ) ];
        if ( isset( $choice['warning'] ) ) {
            throw new AjaxFailure( $choice['warning'] );
        }
        return $choice;
    }

    /** Collect one answer per canonical video, including failures, in bounded groups. */
    public static function lookup( array $links, bool $preview = false ): array {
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
        // Solution: try the configured official service, then the public oEmbed endpoint.
        // Test: import-changes.php checks both providers and unavailable thumbnails.
        foreach ( array_chunk( $pages, 5, true ) as $batch ) {
            $fallback = [];
            foreach ( self::fetch( $batch ) as $page => $html ) {
                try {
                    $answers[ $page ] = self::picture( self::openGraph( $page, $html ), $preview );
                } catch ( \RuntimeException $error ) {
                    $official = self::official( $page, $preview );
                    if ( $official ) {
                        $answers[ $page ] = $official;
                        continue;
                    }
                    $answers[ $page ] = [ 'warning' => $error->getMessage() . ' No oEmbed thumbnail available.' ];
                    $fallback[ $page ] = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $page );
                }
            }
            foreach ( self::fetch( $fallback ) as $page => $body ) {
                $image = json_decode( $body, true )['thumbnail_url'] ?? '';
                if ( is_string( $image ) && wp_http_validate_url( $image ) ) {
                    try {
                        $answers[ $page ] = self::picture( [ 'page' => $page, 'url' => $image, 'provider' => 'YouTube oEmbed' ], $preview );
                    } catch ( \RuntimeException $error ) {
                        $answers[ $page ] = [ 'warning' => $error->getMessage() ];
                    }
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

    /** Keep the credential out of request URLs, redirects, source records and error messages. */
    private static function official( string $page, bool $preview ): array {
        $key = ApiKeyFields::value( ImportSettings::YOUTUBE_KEY );
        if ( '' === $key ) {
            return [];
        }
        $id = VideoSourceResolver::video_id( $page );
        $response = wp_safe_remote_get( 'https://www.googleapis.com/youtube/v3/videos?part=snippet&id=' . rawurlencode( $id ), [
            'headers' => [ 'X-Goog-Api-Key' => $key ], 'redirection' => 0, 'timeout' => 6, 'limit_response_size' => 262144,
        ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            return [];
        }
        $item = json_decode( wp_remote_retrieve_body( $response ), true )['items'][0] ?? [];
        return ( $item['id'] ?? '' ) === $id && is_array( $item['snippet']['thumbnails'] ?? null )
            ? self::largest( $page, $item['snippet']['thumbnails'], $preview ) : [];
    }

    /** Use the largest declared, downloadable thumbnail with no confirmed letterboxing. */
    public static function largest( string $page, array $images, bool $preview = false ): array {
        $area = static fn( $image ) => (int) ( $image['width'] ?? 0 ) * (int) ( $image['height'] ?? 0 );
        usort( $images, static fn( $a, $b ) => $area( $b ) <=> $area( $a ) );
        foreach ( $images as $image ) {
            if ( ! is_string( $image['url'] ?? null ) || ! wp_http_validate_url( $image['url'] ) ) {
                continue;
            }
            try {
                $answer = self::picture( [ 'page' => $page, 'url' => $image['url'], 'provider' => 'YouTube Data API' ], $preview );
                if ( $answer ) {
                    return $answer;
                }
            } catch ( \RuntimeException $error ) {
                // The next size can still be available when the largest was removed.
                continue;
            }
        }
        return [];
    }

    /** Only Test receives the bytes. Scans keep dimensions and a digest of the approved result. */
    private static function picture( array $choice, bool $preview ): array {
        $bytes = YouTubeThumbnail::prepare( Media::download( $choice['url'] ), 'YouTube Data API' === $choice['provider'] );
        if ( '' === $bytes ) {
            return [];
        }
        $type = Media::extension( $bytes );
        $info = getimagesizefromstring( $bytes );
        if ( $preview ) {
            $choice['preview'] = 'data:' . $info['mime'] . ';base64,' . base64_encode( $bytes );
        }
        return $choice + [ 'width' => $info[0], 'height' => $info[1], 'type' => $type, 'digest' => hash( 'sha256', $bytes ) ];
    }

    /** Preview the prepared file without creating an attachment or altering the import. */
    public static function inspect( string $link ): array {
        $result = self::find( $link, true );
        unset( $result['digest'] );
        return $result;
    }
}
