<?php
/** Read the header of a public Google Sheet without importing or saving anything. */

namespace SMP\Podcast\EpisodeSources;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;

/** Limit the authenticated settings check to a Google CSV export of row one. */
final class SheetHeaders {
    /** Fetch only the public header and reject login screens and incomplete responses. */
    public static function check( AjaxRequest $request ): array {
        $url = self::export_url( $request->text( 'link', '', 'post' ) );
        $limit = 65536;
        $response = wp_safe_remote_get( $url, [
            'timeout' => 12,
            'limit_response_size' => $limit,
            'headers' => [ 'Accept' => 'text/csv' ],
        ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response )
            || ! str_starts_with( strtolower( wp_remote_retrieve_header( $response, 'content-type' ) ), 'text/csv' ) ) {
            throw new AjaxFailure( 'Could not read the sheet. Check the link and its public sharing settings.' );
        }
        $body = wp_remote_retrieve_body( $response );
        if ( strlen( $body ) >= $limit ) {
            throw new AjaxFailure( 'The sheet header is too large to check.' );
        }
        return [ 'headers' => self::parse( $body ) ];
    }

    /** Build a fixed HTTPS destination using only a sheet ID and optional numeric tab ID. */
    public static function export_url( string $link ): string {
        $parts = wp_parse_url( trim( $link ) );
        if ( ! $parts || 'https' !== strtolower( $parts['scheme'] ?? '' )
            || 'docs.google.com' !== strtolower( $parts['host'] ?? '' )
            || ! preg_match( '~^/spreadsheets/(?:u/[0-9]+/)?d/([A-Za-z0-9_-]+)(?:/|$)~', $parts['path'] ?? '', $match ) ) {
            throw new AjaxFailure( 'Enter a Google Sheets link.' );
        }
        $url = 'https://docs.google.com/spreadsheets/d/' . $match[1] . '/export?format=csv&range=1:1';
        $params = ( $parts['fragment'] ?? '' ) . '&' . ( $parts['query'] ?? '' );
        if ( preg_match( '/(?:^|&)gid=([^&]*)/', $params, $tab ) ) {
            if ( ! preg_match( '/^[0-9]+$/D', $tab[1] ) ) {
                throw new AjaxFailure( 'Check the sheet tab in the link.' );
            }
            $url .= '&gid=' . $tab[1];
        }
        return $url;
    }

    /** Read one CSV record, including quoted commas and line breaks, even if the server sends more. */
    public static function parse( string $csv ): array {
        $stream = fopen( 'php://memory', 'r+' );
        fwrite( $stream, str_starts_with( $csv, "\xEF\xBB\xBF" ) ? substr( $csv, 3 ) : $csv );
        rewind( $stream );
        $row = fgetcsv( $stream, 0, ',', '"', '' );
        fclose( $stream );
        $headers = array_filter( array_map( 'trim', $row ?: [] ), 'strlen' );
        if ( ! $headers ) {
            throw new AjaxFailure( 'No column headers were found in the first row.' );
        }
        return array_values( $headers );
    }
}
