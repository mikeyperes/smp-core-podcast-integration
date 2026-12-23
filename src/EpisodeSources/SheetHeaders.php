<?php
/** Read the header of a public Google Sheet without importing or saving anything. */

namespace SMP\Podcast\EpisodeSources;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;

/** Limit the authenticated settings check to a Google CSV export of row one. */
final class SheetHeaders {
    /** Use the same field definition for cached and fresh comparisons. */
    private static function sheet( string $kind ): array {
        $lists = array_column( ( new GoogleSheet() )->column_maps(), null, 'id' );
        if ( ! isset( $lists[ $kind ] ) ) {
            throw new AjaxFailure( 'Choose a sheet.' );
        }
        return $lists[ $kind ];
    }

    /** Bind the saved result to both the selected tab and its current column rules. */
    private static function result_key( string $link, array $columns ): string {
        // Summary: reuse a check only while the same headers and required flags apply.
        // Issue: link-only results counted removed columns as missing for up to an hour.
        // Solution: include the declaration so edits invalidate only the affected sheet.
        // Test: a link-only result cannot report removed columns.
        return hash( 'sha256', serialize( [ $link, $columns ] ) );
    }

    /** Read a short-lived check without storing the URL or sheet data. */
    public static function cached( string $kind, string $link ): ?array {
        $entry = get_transient( 'smp_podcast_sheet_' . $kind );
        return is_array( $entry ) && ( $entry['key'] ?? '' ) === self::result_key( $link, self::sheet( $kind )['columns'] )
            ? $entry['result'] : null;
    }

    /** Reuse saved checks on load and keep checks of unsaved links entirely read-only. */
    public static function check( AjaxRequest $request ): array {
        $kind = $request->text( 'sheet', '', 'post' );
        $list = self::sheet( $kind );
        $link = trim( $request->text( 'link', '', 'post' ) );
        $url = self::export_url( $link );
        $saved = $link === GoogleSheet::link( $list['option'] );
        if ( $saved && ! $request->bool( 'refresh', false, 'post' ) ) {
            $cached = self::cached( $kind, $link );
            if ( $cached ) {
                return $cached;
            }
        }
        $cache_key = 'smp_podcast_sheet_' . $kind;
        if ( $saved ) {
            // A failed manual refresh must not leave the previous Ready badge in discovery.
            delete_transient( $cache_key );
        }
        $result = self::compare( $list['columns'], self::fetch( $url ) );
        if ( $saved && $link === GoogleSheet::link( $list['option'] ) ) {
            set_transient( $cache_key, [ 'key' => self::result_key( $link, $list['columns'] ), 'result' => $result ], HOUR_IN_SECONDS );
        }
        return $result;
    }

    /** Keep unviewable sheets distinct from a readable first row with no matching names. */
    public static function compare( array $columns, ?array $headers ): array {
        // Summary: use one comparison for both the column list and source readiness.
        // Issue: a saved link used to qualify without proof that the episode columns were present.
        // Solution: require anonymous CSV access first, then check the fixed, case-sensitive names.
        // Test: required headers determine readiness in tests/run.php.
        if ( null === $headers ) {
            return [ 'public' => false, 'reason' => 'Make the sheet public.' ];
        }
        $missing = array_diff_key( $columns, array_flip( $headers ) );
        return [
            'public' => true,
            'missing' => array_keys( $missing ),
            'reason' => array_filter( $missing ) ? 'Missing required columns.' : null,
        ];
    }

    /** Read only the first CSV record anonymously. Transport failures do not prove denial. */
    private static function fetch( string $url ): ?array {
        $limit = 65536;
        $response = wp_safe_remote_get( $url, [
            'timeout' => 12,
            'limit_response_size' => $limit,
            'headers' => [ 'Accept' => 'text/csv' ],
        ] );
        if ( is_wp_error( $response ) ) {
            throw new AjaxFailure( 'Could not reach Google. Check again.' );
        }
        $status = wp_remote_retrieve_response_code( $response );
        $type = strtolower( wp_remote_retrieve_header( $response, 'content-type' ) );
        if ( in_array( $status, [ 401, 403, 404, 410 ], true ) || ( 200 === $status && str_starts_with( $type, 'text/html' ) ) ) {
            return null;
        }
        if ( 200 !== $status || ! str_starts_with( $type, 'text/csv' ) ) {
            throw new AjaxFailure( 'Could not read the sheet. Check again.' );
        }
        $body = wp_remote_retrieve_body( $response );
        if ( strlen( $body ) >= $limit ) {
            throw new AjaxFailure( 'The sheet header is too large to check.' );
        }
        return self::parse( $body );
    }

    /** Build a fixed HTTPS destination using only a sheet ID and optional numeric tab ID. */
    public static function export_url( string $link ): string {
        $parts = wp_parse_url( trim( $link ) );
        if ( ! $parts || 'https' !== strtolower( $parts['scheme'] ?? '' )
            || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] )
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
        return array_values( $headers );
    }
}
