<?php
/** Keeps signed action tokens in the WordPress site's options table as non-autoloaded hashes. */

declare( strict_types=1 );

namespace Hexa\PluginCore\SignedActions;

final class WpTokenStore implements TokenStore {
    private const PREFIX = 'hexa_signed_action_';

    /** Insert a unique token hash and clear a bounded batch of expired hashes. */
    public function add( string $hash, int $expires ): bool {
        global $wpdb;

        $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) <= %d LIMIT 100",
            $wpdb->esc_like( self::PREFIX ) . '%',
            time()
        ) );

        return 1 === $wpdb->insert( $wpdb->options, [
            'option_name'  => self::PREFIX . $hash,
            'option_value' => (string) $expires,
            'autoload'     => 'no',
        ] );
    }

    /** Read current storage directly so other requests cannot leave stale token state in cache. */
    public function has( string $hash, int $expires ): bool {
        global $wpdb;

        return (string) $expires === $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            self::PREFIX . $hash
        ) );
    }

    /** Delete the matching hash only while it is still valid, allowing one concurrent winner. */
    public function claim( string $hash, int $expires, int $now ): bool {
        global $wpdb;

        return 1 === $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s AND CAST(option_value AS UNSIGNED) > %d",
            self::PREFIX . $hash,
            (string) $expires,
            $now
        ) );
    }
}
