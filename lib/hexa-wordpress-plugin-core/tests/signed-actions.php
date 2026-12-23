<?php
/** Exercises signed token integrity, storage, HTTP method enforcement, and one-time use. */

declare( strict_types=1 );

use Hexa\PluginCore\SignedActions\SignedActionLinks;
use Hexa\PluginCore\SignedActions\SignedActionPage;
use Hexa\PluginCore\SignedActions\WpTokenStore;

require_once dirname( __DIR__ ) . '/bootstrap.php';
hexa_plugin_core_register_package( 'test-signed-actions', dirname( __DIR__ ) );
HexaPluginCorePackageRegistry::resolve();

/** Test double for the WordPress option table's unique key and conditional delete. */
final class SignedActionTestDatabase {
    public string $options = 'wp_options';
    public array $rows = [];

    /** Capture SQL parameters without emulating WordPress escaping. */
    public function prepare( string $sql, mixed ...$args ): array {
        return [ $sql, $args ];
    }

    /** Return the matching option value as WordPress does. */
    public function get_var( array $prepared ): ?string {
        return $this->rows[ $prepared[1][0] ]['option_value'] ?? null;
    }

    /** Insert a row only once for each option name. */
    public function insert( string $table, array $row ): int {
        $name = $row['option_name'];
        if ( isset( $this->rows[ $name ] ) ) {
            return 0;
        }
        $this->rows[ $name ] = $row;
        return 1;
    }

    /** Exercise exact-token deletion and the expired-hash cleanup branch. */
    public function query( array $prepared ): int {
        [ $sql, $args ] = $prepared;
        if ( str_contains( $sql, 'LIKE' ) ) {
            foreach ( $this->rows as $name => $row ) {
                if ( str_starts_with( $name, 'hexa_signed_action_' ) && (int) $row['option_value'] <= $args[1] ) {
                    unset( $this->rows[ $name ] );
                }
            }
            return 0;
        }

        [ $name, $expires, $now ] = $args;
        if ( ( $this->rows[ $name ]['option_value'] ?? null ) !== $expires || (int) $expires <= $now ) {
            return 0;
        }
        unset( $this->rows[ $name ] );

        return 1;
    }

    /** Return the option prefix used by this fixture. */
    public function esc_like( string $pattern ): string {
        return addcslashes( $pattern, '_%\\' );
    }
}

/** Record both public route registrations. */
function add_action( string $name, callable $callback ): void { $GLOBALS['hooks'][ $name ] = $callback; }

/** Return the fixture's public WordPress origin. */
function home_url( string $path ): string { return 'https://example.test' . $path; }

/** Represent the query arguments of a generated action link. */
function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }

/** Supply a deterministic locale in the confirmation HTML. */
function get_bloginfo( string $key ): string { return 'en-US'; }

/** Keep translations deterministic for the fixture. */
function __( string $value, string $domain ): string { return $value; }

/** Escape strings as WordPress would in text. */
function esc_html( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES ); }

/** Escape strings as WordPress would in an attribute. */
function esc_attr( string $value ): string { return esc_html( $value ); }

/** Escape a known fixture URL. */
function esc_url( string $value ): string { return esc_attr( $value ); }

/** Fail immediately on an incorrect invariant and count assertions. */
function check( bool $condition, string $label ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $label );
    }
    ++$GLOBALS['assertions'];
}

$GLOBALS['assertions'] = 0;
$GLOBALS['hooks'] = [];
$wpdb = new SignedActionTestDatabase();
$store = new WpTokenStore();
$now = time();
$clock = static function () use ( &$now ): int { return $now; };
$site = 'https://example.test/';
$key = 'signed-actions-fixture-key';
$links = new SignedActionLinks( 'test_review', $site, $key, $store, $clock );
$recorded = [];
$page = new SignedActionPage( 'test_review', [ 'approve' => 'Approve', 'deny' => 'Deny' ], static function ( $id, $action ) use ( &$recorded ): bool {
    $recorded[] = [ $id, $action ];
    return true;
}, $links );
$page->register();
check( isset( $hooks['parse_request'] ), 'Signed confirmations register a public front-end handler' );
check( isset( $hooks['admin_post_test_review'], $hooks['admin_post_nopriv_test_review'] ), 'Both WordPress route hooks' );

$approve = $links->issue( '128', 'approve' );
$second = $links->issue( '128', 'approve' );
$deny = $links->issue( '129', 'deny' );
$rows = $wpdb->rows;
$option = 'hexa_signed_action_' . hash( 'sha256', $approve );
check( $approve !== $second && $approve !== $deny, 'Independent nonce per issuance' );
check( isset( $rows[ $option ] ) && ! str_contains( json_encode( $rows ), $approve ), 'Only token hash stored' );
check( (int) $rows[ $option ]['option_value'] - $now === 604800, 'Exactly seven days' );
check( 'no' === $rows[ $option ]['autoload'], 'Does not autoload token options' );
check( ! $store->add( hash( 'sha256', $approve ), $now + 604800 ), 'Hash insertion is unique' );

$bad = substr( $approve, 0, -1 ) . ( str_ends_with( $approve, '0' ) ? '1' : '0' );
check( 400 === $page->response( 'POST', $bad )['status'], 'Modified signature rejected' );
check( 400 === $page->response( 'GET', 'invalid' )['status'], 'Malformed token rejected' );
check( 405 === $page->response( 'HEAD', $approve )['status'], 'HEAD cannot act' );
check( 'invalid' === ( new SignedActionLinks( 'other_review', $site, $key, $store, $clock ) )->verify( $approve )['status'], 'Scope binding' );
check( 'invalid' === ( new SignedActionLinks( 'test_review', 'https://other.test/', $key, $store, $clock ) )->verify( $approve )['status'], 'Site binding' );

$get = $page->response( 'GET', $approve );
check( 200 === $get['status'] && 1 === substr_count( $get['html'], '<button' ) && str_contains( $get['html'], '>Approve<' ), 'GET shows one explicit confirmation' );
check( [] === $recorded && $wpdb->rows === $rows, 'Scanner GET neither acts nor consumes' );
check( 200 === $page->response( 'POST', $approve )['status'], 'Approve POST works' );
check( [ [ '128', 'approve' ] ] === $recorded, 'Signed record and action applied exactly' );
check( 410 === $page->response( 'POST', $approve )['status'], 'Repeat POST rejected' );
check( 410 === $page->response( 'GET', $approve )['status'], 'Repeat GET shows plain used response' );
check( str_contains( $page->response( 'GET', $approve )['html'], 'already been used' ), 'Used message is clear' );
check( 200 === $page->response( 'POST', $deny )['status'] && [ '129', 'deny' ] === $recorded[1], 'Deny uses its own record and action' );

$now += 604800;
check( 410 === $page->response( 'POST', $second )['status'], 'Exact expiry boundary enforced' );
check( str_contains( $page->response( 'GET', $second )['html'], 'has expired' ), 'Expired message is clear' );
check( 2 === count( $recorded ), 'Invalid and expired links never call the host' );

$url = $page->url( '130', 'approve' );
parse_str( parse_url( $url, PHP_URL_QUERY ), $items );
check( '/hexa-confirm-action/' === parse_url( $url, PHP_URL_PATH ), 'Generated email URL uses the public path' );
check( 'test_review' === $items['action'] && '130' === $links->verify( $items['token'] )['record'], 'Generated WordPress URL identifies the route and record' );

$failurePage = new SignedActionPage( 'test_review', [ 'approve' => 'Approve' ], static fn(): bool => false, $links, 'https://example.test/wp-admin/admin.php?page=review' );
$failedToken = $links->issue( '131', 'approve' );
$failure = $failurePage->response( 'POST', $failedToken );
check( 409 === $failure['status'] && str_contains( $failure['html'], 'link has been used' ), 'Failed action explains consumption' );
check( str_contains( $failure['html'], 'admin.php?page=review' ), 'Failed action points to the dashboard' );
check( 410 === $failurePage->response( 'POST', $failedToken )['status'], 'Failed callback cannot run again with the same link' );

echo 'PASS signed actions: ' . $GLOBALS['assertions'] . " assertions\n";
