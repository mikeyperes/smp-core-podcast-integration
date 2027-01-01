<?php
/** Offer the page script of the password rules under one WordPress handle. */
declare(strict_types=1);

namespace Hexa\PluginCore\StrongPassword;

/** A plugin names the handle as a dependency, so nothing loads on a screen that does not ask for it. */
final class PasswordScript {
    public const HANDLE = 'hexa-core-strong-password';

    /**
     * Register once and return the handle. Both files are printed in the page, like Core's other scripts, so they
     * always come from the Core copy that is running.
     */
    public static function register(): string {
        if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
            wp_register_script( self::HANDLE, false, [], null, true );
            foreach ( [ 'library/strong-password.js', 'password-list.js' ] as $file ) {
                wp_add_inline_script( self::HANDLE, (string) file_get_contents( __DIR__ . '/' . $file ) );
            }
        }
        return self::HANDLE;
    }
}
