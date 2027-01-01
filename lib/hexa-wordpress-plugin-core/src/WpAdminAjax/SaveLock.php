<?php

namespace Hexa\PluginCore\WpAdminAjax;

/**
 * Let saves of the same settings run one after another.
 *
 * WordPress reads a whole option, changes one part and writes it back. Two saves at the same moment would each start from the
 * old value, and the later write would undo the earlier one. Inside `run()` a save waits its turn and then reads what is stored now.
 */
final class SaveLock {
    /** The locks this request holds, so a save inside a save never waits for itself. */
    private static array $held = [];

    /**
     * Do the work alone. The lock ends with the work, and the database frees it by itself when the request dies.
     *
     * @param string              $name    What is being saved, the same word for every save of those settings.
     * @param callable():mixed    $work    Reads and writes the settings.
     * @param array<int,string>   $options The options it reads, so none comes from this request's older copy.
     * @param int                 $wait    How many seconds to wait for another save.
     */
    public static function run( string $name, callable $work, array $options = [], int $wait = 25 ): mixed {
        global $wpdb;
        if ( isset( self::$held[ $name ] ) ) {
            return $work();
        }
        // The database server can be shared, so the name also carries this website's own tables. It takes 64 characters at most.
        $lock = 'hexa_' . md5( DB_NAME . $wpdb->prefix . $name );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $lock, $wait ) ) ) {
            throw new AjaxFailure( 'Another change is still being saved. Try again in a moment.', 409, 'busy' );
        }
        self::$held[ $name ] = true;
        try {
            // This request may have read the options before it got its turn.
            foreach ( [ 'alloptions', 'notoptions', ...$options ] as $option ) {
                wp_cache_delete( $option, 'options' );
            }
            return $work();
        } finally {
            unset( self::$held[ $name ] );
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }
}
