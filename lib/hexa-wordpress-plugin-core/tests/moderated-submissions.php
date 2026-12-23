<?php
/** Tests independent submissions, idempotent writes, moderation, and lock release. */

declare( strict_types=1 );

use Hexa\PluginCore\FrontendForms\SubmissionStore;

require_once dirname( __DIR__ ) . '/bootstrap.php';
hexa_plugin_core_register_package( 'test-moderation-store', dirname( __DIR__ ) );
HexaPluginCorePackageRegistry::resolve();

define( 'ARRAY_A', 'ARRAY_A' );

/** Models the isolated table and advisory lock operations used by the store. */
final class ModerationTestDatabase {
    public string $prefix = 'wp_';
    public int $insert_id = 0;
    public array $rows = [];
    public array $locks = [];

    /** Return prepared parameters as a recognizable fixture command. */
    public function prepare( string $sql, mixed ...$args ): array { return [ $sql, $args ]; }

    /** Track the error policy during the duplicate insert. */
    public function suppress_errors( bool $state ): bool { return false; }

    /** Emulate the unique collection and request identity index. */
    public function insert( string $table, array $row ): int|false {
        foreach ( $this->rows as $existing ) {
            if ( $row['request_hash'] === $existing['request_hash'] && $row['collection'] === $existing['collection'] ) {
                return false;
            }
        }
        $this->rows[ ++$this->insert_id ] = $row + [ 'id' => $this->insert_id, 'result' => null ];
        return 1;
    }

    /** Read one matching row by primary ID or the scoped idempotency key. */
    public function get_row( array $prepared, string $output ): ?array {
        [ $sql, [ $collection, $key ] ] = $prepared;
        foreach ( $this->rows as $row ) {
            if ( $row['collection'] === $collection && ( str_contains( $sql, 'request_hash =' ) ? $row['request_hash'] === $key : $row['id'] === $key ) ) {
                return $row;
            }
        }
        return null;
    }

    /** Model the exact predicate used to commit a pending record. */
    public function update( string $table, array $changes, array $where ): int {
        $id = $where['id'];
        $row = $this->rows[ $id ] ?? [];
        if ( $row['collection'] !== $where['collection'] || isset( $where['status'] ) && $row['status'] !== $where['status'] ) {
            return 0;
        }
        $this->rows[ $id ] = array_replace( $row, $changes );
        return 1;
    }

    /** Resolve and release one advisory lock by its scoped name. */
    public function get_var( array $prepared ): string {
        [ $sql, [ $name ] ] = $prepared;
        if ( str_contains( $sql, 'RELEASE_LOCK' ) ) {
            unset( $this->locks[ $name ] );
            return '1';
        }
        if ( isset( $this->locks[ $name ] ) ) {
            return '0';
        }
        $this->locks[ $name ] = true;
        return '1';
    }

    /** Return status-matched rows below the cursor in reverse order. */
    public function get_results( array $prepared, string $output ): array {
        [ $collection, $status, $before, $limit ] = $prepared[1];
        $rows = array_filter( array_reverse( $this->rows ), static fn( array $row ): bool => $collection === $row['collection'] && $status === $row['status'] && $row['id'] < $before );
        return array_slice( $rows, 0, $limit );
    }

    /** Restrict deletion to the matching collection and ID. */
    public function delete( string $table, array $where ): int {
        $id = $where['id'];
        if ( $where['collection'] !== ( $this->rows[ $id ]['collection'] ?? null ) ) {
            return 0;
        }
        unset( $this->rows[ $id ] );
        return 1;
    }
}

/** Encode only the test payload supplied by the store. */
function wp_json_encode( mixed $value ): string { return json_encode( $value, JSON_THROW_ON_ERROR ); }

/** Count each storage invariant and halt on failure. */
function check_moderation( bool $condition, string $name ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $name );
    }
    ++$GLOBALS['checks'];
}

$GLOBALS['checks'] = 0;
$wpdb = new ModerationTestDatabase();
$store = ( new SubmissionStore() )->moderated( 'fixture' );
$other = ( new SubmissionStore() )->moderated( 'other' );
$data = [ 'email' => 'case@example.test', 'description' => 'Test event' ];

check_moderation( [ 'id' => 1, 'created' => true ] === $store->add( 'event', 'unique-a', $data ), 'Create pending submission' );
check_moderation( [ 'id' => 1, 'created' => false ] === $store->add( 'event', 'unique-a', $data ), 'Exact request replay' );
check_moderation( [ 'id' => 2, 'created' => true ] === $store->add( 'event', 'unique-b', $data ), 'Repeat submitter allowed' );
check_moderation( [ 'id' => 3, 'created' => true ] === $other->add( 'event', 'unique-a', $data ), 'Independent collection' );
try {
    $store->add( 'event', 'unique-a', $data + [ 'new' => 'different' ] );
    throw new RuntimeException( 'Changed replay accepted' );
} catch ( InvalidArgumentException ) {
    check_moderation( true, 'Changed replay rejected' );
}
check_moderation( 'pending' === $store->find( 1 )['status'] && $data === $store->find( 1 )['payload'], 'Read decoded pending record' );
check_moderation( null === $other->find( 1 ), 'Cross-collection read rejected' );
check_moderation( [ 2, 1 ] === array_column( $store->list( 'pending' ), 'id' ), 'Pending view is ordered' );
check_moderation( [ 1 ] === array_column( $store->list( 'pending', 2, 1 ), 'id' ), 'Cursor excludes boundary' );
check_moderation( $store->locked( '1', static fn(): bool => $store->decide( 1, 'approved', [ 'queued_id' => 5 ] ) ), 'Atomic status transition' );
check_moderation( ! $store->decide( 1, 'denied', [] ), 'Final record cannot be overwritten' );
check_moderation( [ 'queued_id' => 5 ] === $store->find( 1 )['result'], 'Decision receipt decoded' );
check_moderation( $store->mark_sent( 1, true ) && isset( $store->find( 1 )['decision_sent_at'] ), 'Mail acceptance tracked independently' );
try {
    $store->locked( '1', static function (): void { throw new LogicException( 'Fixture failure' ); } );
    throw new RuntimeException( 'Callback did not run' );
} catch ( LogicException ) {
    check_moderation( [] === $wpdb->locks, 'Exception releases lock' );
}
check_moderation( ! $other->delete( 1 ) && $store->delete( 1 ) && null === $store->find( 1 ), 'Cleanup can delete only an exact collection record' );

echo 'PASS moderated submissions: ' . $GLOBALS['checks'] . " assertions\n";
