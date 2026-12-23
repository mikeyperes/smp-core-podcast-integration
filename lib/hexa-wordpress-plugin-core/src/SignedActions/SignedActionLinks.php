<?php
/** Issues and validates site-scoped, record-bound, single-use action links. */

declare( strict_types=1 );

namespace Hexa\PluginCore\SignedActions;

use Closure;
use Hexa\PluginCore\ApiKeys\HmacSignature;
use InvalidArgumentException;
use RuntimeException;

final class SignedActionLinks {
    public const LIFETIME = 7 * 24 * 60 * 60;

    private Closure $clock;

    /** Bind the signer to one site and one host-defined action scope. */
    public function __construct(
        private string $scope,
        private string $site,
        private string $key,
        private TokenStore $store,
        ?Closure $clock = null
    ) {
        if ( ! self::is_key( $scope ) || '' === $site || '' === $key ) {
            throw new InvalidArgumentException( 'A valid scope, site, and signing key are required.' );
        }
        $this->clock = $clock ?? static fn(): int => time();
    }

    /** Issue an unpredictable token and persist just its hash and expiry. */
    public function issue( string $record, string $action ): string {
        if ( ! self::is_record( $record ) || ! self::is_key( $action ) ) {
            throw new InvalidArgumentException( 'A valid record and action are required.' );
        }

        $expires = ( $this->clock )() + self::LIFETIME;
        $nonce   = bin2hex( random_bytes( 24 ) );
        $body    = rtrim( strtr( base64_encode( json_encode( [ $record, $action, $expires, $nonce ], JSON_THROW_ON_ERROR ) ), '+/', '-_' ), '=' );
        $token   = $body . '.' . $this->sign( $body, $expires, $nonce );

        if ( ! $this->store->add( hash( 'sha256', $token ), $expires ) ) {
            throw new RuntimeException( 'The confirmation link could not be saved.' );
        }

        return $token;
    }

    /** Inspect a token without consuming it, or atomically claim it before executing an action. */
    public function verify( string $token, bool $consume = false ): array {
        if ( strlen( $token ) > 600 || ! preg_match( '/\A([A-Za-z0-9_-]+)\.([a-f0-9]{64})\z/D', $token, $parts ) ) {
            return [ 'status' => 'invalid' ];
        }

        $decoded = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
        $claims  = false === $decoded ? null : json_decode( $decoded, true, 5 );
        if ( ! is_array( $claims ) || array_keys( $claims ) !== [ 0, 1, 2, 3 ] ) {
            return [ 'status' => 'invalid' ];
        }

        [ $record, $action, $expires, $nonce ] = $claims;
        if ( ! is_string( $record ) || ! self::is_record( $record )
            || ! is_string( $action ) || ! self::is_key( $action )
            || ! is_int( $expires ) || ! is_string( $nonce ) || ! preg_match( '/\A[a-f0-9]{48}\z/D', $nonce )
            || ! hash_equals( $this->sign( $parts[1], $expires, $nonce ), $parts[2] ) ) {
            return [ 'status' => 'invalid' ];
        }

        $now = ( $this->clock )();
        if ( $expires <= $now ) {
            return [ 'status' => 'expired' ];
        }

        $hash      = hash( 'sha256', $token );
        $available = $consume
            ? $this->store->claim( $hash, $expires, $now )
            : $this->store->has( $hash, $expires );

        return $available
            ? [ 'status' => 'valid', 'record' => $record, 'action' => $action ]
            : [ 'status' => 'used' ];
    }

    /** Bind the same token bytes to the site, scope, intended method, and expiry. */
    private function sign( string $body, int $expires, string $nonce ): string {
        return HmacSignature::sign( 'POST', '/hexa/signed-actions/' . $this->scope, (string) $expires, $nonce, $this->site, $body, $this->key );
    }

    /** Accept stable identifiers suitable for hook names and configured actions. */
    private static function is_key( string $value ): bool {
        return 1 === preg_match( '/\A[a-z][a-z0-9_-]{0,79}\z/D', $value );
    }

    /** Keep record identities opaque while rejecting empty or ambiguous values. */
    private static function is_record( string $value ): bool {
        return 1 === preg_match( '/\A[A-Za-z0-9][A-Za-z0-9_.:-]{0,159}\z/D', $value );
    }
}
