<?php

namespace Hexa\PluginCore\KnowledgeSources;

/**
 * Read a Google Doc that anyone with the link can view, as plain text and without an account.
 *
 * The request address is built from the document's ID alone and redirects are followed only within Google's own
 * document hosts, so a link can never make the website call any other address.
 */
final class GoogleDoc {
    /** The largest text accepted, in bytes. */
    public const MAX_BYTES = 2097152;
    private const PRIVATE_DOC = 'Google does not show this document to everyone. In Google Docs, press Share, set General access to "Anyone with the link", then try again.';
    private const REDIRECTS = 5;

    /** Take the document's ID from the link in its address bar or Share button, or return '' for any other address. */
    public static function id( string $link ): string {
        return preg_match( '~^https://docs\.google\.com/document/(?:u/\d+/)?d/([A-Za-z0-9_-]{20,120})(?:[/?#]|$)~D', trim( $link ), $match ) ? $match[1] : '';
    }

    /** The address a person opens the document at. */
    public static function link( string $id ): string {
        return 'https://docs.google.com/document/d/' . $id . '/edit';
    }

    /**
     * Read the document now.
     *
     * @return array{id:string,title:string,text:string}
     * @throws \DomainException With a plain reason when it cannot be read.
     */
    public static function read( string $link ): array {
        $id = self::id( $link );
        if ( '' === $id ) {
            throw new \DomainException( 'This is not the link of a Google Doc. It starts with https://docs.google.com/document/d/' );
        }
        $response = self::fetch( 'https://docs.google.com/document/d/' . $id . '/export?format=txt' );
        $text     = (string) wp_remote_retrieve_body( $response );
        if ( strlen( $text ) > self::MAX_BYTES ) {
            throw new \DomainException( 'The document is longer than ' . (int) ( self::MAX_BYTES / 1048576 ) . ' MB of text.' );
        }
        $text = TextFile::decode( $text );
        if ( '' === trim( $text ) ) {
            throw new \DomainException( 'The document has no text in it.' );
        }

        return [ 'id' => $id, 'title' => self::title( (string) wp_remote_retrieve_header( $response, 'content-disposition' ) ), 'text' => $text ];
    }

    /**
     * Follow Google's own redirects by hand and explain every other outcome in plain words.
     *
     * @return array<string,mixed>
     */
    private static function fetch( string $address ): array {
        for ( $step = 0; $step <= self::REDIRECTS; $step++ ) {
            $response = wp_remote_get( $address, [
                'timeout'             => 20,
                'redirection'         => 0,
                'reject_unsafe_urls'  => true,
                'limit_response_size' => self::MAX_BYTES + 1,
            ] );
            if ( is_wp_error( $response ) ) {
                throw new \DomainException( 'Google Docs did not answer. Try again in a minute.' );
            }
            $code = (int) wp_remote_retrieve_response_code( $response );
            if ( $code >= 300 && $code < 400 ) {
                $address = (string) wp_remote_retrieve_header( $response, 'location' );
                if ( ! self::allowed( $address ) ) {
                    // A document that is not shared sends its visitor to Google's sign-in page.
                    throw new \DomainException( self::PRIVATE_DOC );
                }
                continue;
            }
            if ( 401 === $code || 403 === $code ) {
                throw new \DomainException( self::PRIVATE_DOC . ' The document must also allow viewers to download it.' );
            }
            if ( 404 === $code || 410 === $code ) {
                throw new \DomainException( 'There is no Google Doc at this link. It may have been deleted.' );
            }
            if ( 200 !== $code ) {
                throw new \DomainException( 'Google Docs did not answer. Try again in a minute.' );
            }
            if ( 0 !== stripos( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'text/plain' ) ) {
                throw new \DomainException( self::PRIVATE_DOC );
            }
            return $response;
        }
        throw new \DomainException( 'Google Docs did not answer. Try again in a minute.' );
    }

    /** Google hands the text out from its document host or from a download host of its own. */
    private static function allowed( string $address ): bool {
        return 1 === preg_match( '~^https://(?:docs\.google\.com|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.googleusercontent\.com)/~D', $address );
    }

    /** The document's name travels as the name of the download. The starred form keeps every character. */
    private static function title( string $header ): string {
        if ( preg_match( "~filename\*=UTF-8''([^;]+)~i", $header, $match ) ) {
            $name = rawurldecode( trim( $match[1] ) );
        } elseif ( preg_match( '~filename="([^"]+)"~i', $header, $match ) ) {
            $name = $match[1];
        } else {
            return '';
        }

        return trim( (string) preg_replace( '~\.txt$~i', '', $name ) );
    }
}
