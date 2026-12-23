<?php
/** Persistence contract for the hashes of issued action links. */

declare( strict_types=1 );

namespace Hexa\PluginCore\SignedActions;

interface TokenStore {
    /** Retain an issued token's hash until it is claimed or expires. */
    public function add( string $hash, int $expires ): bool;

    /** Check whether an issued token's hash remains unclaimed. */
    public function has( string $hash, int $expires ): bool;

    /** Remove exactly one active hash in an atomic operation. */
    public function claim( string $hash, int $expires, int $now ): bool;
}
