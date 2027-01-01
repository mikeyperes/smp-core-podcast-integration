<?php

namespace Hexa\PluginCore\PressReleaseSyndication;

/**
 * How a podcast site asks the wire to turn its new episodes into press releases, and what the wire answers.
 *
 * The podcast site sends its private press feed's address and key. The wire reads that feed with that key, which proves
 * the request came from the site itself. Sending the same request again changes nothing and answers how it stands.
 */
final class PodcastProtocol {
	public const ROUTE = '/podcasts/connect';
	public const PATH = 'wp-json/' . Protocol::REST_NAMESPACE . self::ROUTE;
	public const FEED_KEY_HEADER = 'X-Hexa-Feed-Key';
	public const FEED_NAMESPACE = 'https://hexawebsystems.com/ns/podcast-press/1.0';

	/** What the wire answers: not decided yet, accepted but not taken over yet, running, or refused. */
	public const STATES = [ 'waiting', 'approved', 'connected', 'declined' ];

	/** What a request holds, each field with the most characters it may have. */
	private const FIELDS = [ 'name' => 120, 'site' => 200, 'feed_url' => 500, 'feed_key' => 200, 'owner_name' => 120, 'owner_email' => 190 ];

	/**
	 * Checks a request on either side.
	 *
	 * @param array<string,mixed> $input
	 * @return array<string,string>|string The clean request, or the reason it cannot be used.
	 */
	public static function request( array $input ): array|string {
		$request = [];
		foreach ( self::FIELDS as $field => $most ) {
			$value = is_scalar( $input[ $field ] ?? null ) ? trim( (string) $input[ $field ] ) : '';
			if ( '' === $value || strlen( $value ) > $most ) {
				return 'The request needs the podcast\'s name, site, press feed and key, and its owner\'s name and email address.';
			}
			$request[ $field ] = 'feed_key' === $field ? $value : sanitize_text_field( $value );
		}
		$site = (array) wp_parse_url( $request['site'] );
		$feed = (array) wp_parse_url( $request['feed_url'] );
		foreach ( [ $site, $feed ] as $address ) {
			if ( 'https' !== ( $address['scheme'] ?? '' ) || empty( $address['host'] ) || isset( $address['user'] ) || isset( $address['pass'] ) || isset( $address['port'] ) ) {
				return 'The podcast\'s site and press feed must be full https addresses.';
			}
		}
		// One site can speak only for itself: a feed on another site would prove nothing about this one.
		if ( strtolower( $site['host'] ) !== strtolower( $feed['host'] ) ) {
			return 'The press feed must be on the podcast\'s own site.';
		}
		if ( ! is_email( $request['owner_email'] ) ) {
			return 'The owner\'s email address is not valid.';
		}
		$request['site'] = 'https://' . strtolower( $site['host'] ) . '/';
		$request['owner_email'] = strtolower( $request['owner_email'] );

		return $request;
	}

	/**
	 * Reads the podcast's press feed with the key it sent.
	 *
	 * @param array<string,string> $request A request that passed request().
	 * @return string Why the feed proves nothing, or empty when it is the site's own press feed.
	 */
	public static function prove( array $request ): string {
		$answer = wp_safe_remote_get( add_query_arg( 'limit', '1', $request['feed_url'] ), [
			'timeout' => 15,
			'redirection' => 0,
			'limit_response_size' => 1048576,
			'headers' => [ self::FEED_KEY_HEADER => $request['feed_key'], 'Accept' => 'application/rss+xml' ],
		] );
		if ( is_wp_error( $answer ) ) {
			return 'The podcast\'s press feed could not be reached.';
		}
		if ( 200 !== (int) wp_remote_retrieve_response_code( $answer ) || ! str_contains( (string) wp_remote_retrieve_body( $answer ), self::FEED_NAMESPACE ) ) {
			return 'The podcast\'s press feed did not open with that key.';
		}

		return '';
	}

	/** The wire's answer. @return array{success:bool,state:string,message:string,notice_url:string} */
	public static function answer( string $state, string $message, string $notice_url = '' ): array {
		return [ 'success' => true, 'state' => $state, 'message' => $message, 'notice_url' => $notice_url ];
	}

	/**
	 * Sends a request and reads the answer.
	 *
	 * @param array<string,mixed> $input
	 * @return array{success:bool,state:string,message:string,notice_url:string}
	 */
	public static function send( string $wire, array $input ): array {
		$failed = static fn ( string $message ): array => [ 'success' => false, 'state' => '', 'message' => $message, 'notice_url' => '' ];
		$request = self::request( $input );
		if ( is_string( $request ) ) {
			return $failed( $request );
		}
		if ( 'https' !== wp_parse_url( $wire, PHP_URL_SCHEME ) ) {
			return $failed( 'The press release site needs a full https address.' );
		}
		$answer = wp_safe_remote_post( trailingslashit( $wire ) . self::PATH, [
			'timeout' => 30,
			'redirection' => 0,
			'limit_response_size' => 65536,
			'headers' => [ 'Content-Type' => 'application/json', 'Accept' => 'application/json' ],
			'body' => (string) wp_json_encode( $request ),
		] );
		if ( is_wp_error( $answer ) ) {
			return $failed( 'The press release site could not be reached.' );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( ! is_array( $body ) || true !== ( $body['success'] ?? null ) || ! in_array( $body['state'] ?? '', self::STATES, true ) ) {
			return $failed( sanitize_text_field( (string) ( $body['message'] ?? '' ) ) ?: 'The press release site gave no usable answer.' );
		}
		$notice = esc_url_raw( (string) ( $body['notice_url'] ?? '' ), [ 'https' ] );

		return self::answer( $body['state'], sanitize_text_field( (string) ( $body['message'] ?? '' ) ), $notice );
	}
}
