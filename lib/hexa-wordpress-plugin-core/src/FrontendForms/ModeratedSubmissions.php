<?php
/** Persists repeatable form submissions and their moderation results by collection. */

declare( strict_types=1 );

namespace Hexa\PluginCore\FrontendForms;

use Closure;
use InvalidArgumentException;
use RuntimeException;

final class ModeratedSubmissions {
    private const STATUSES = [ 'pending', 'approved', 'denied' ];

    /** Bind all reads and writes to one host-defined collection. */
    public function __construct( private string $collection ) {
        SubmissionStore::collection( $collection );
    }

    /** Install an independent table without changing the newsletter store's email uniqueness rule. */
    public function install(): bool {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table   = $this->table();
        $collate = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            collection varchar(80) NOT NULL,
            type varchar(40) NOT NULL,
            request_hash char(64) NOT NULL,
            status varchar(12) NOT NULL DEFAULT 'pending',
            payload longtext NOT NULL,
            result longtext NULL,
            created_at datetime NOT NULL,
            review_sent_at datetime NULL,
            decision_sent_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY collection_request (collection,request_hash),
            KEY collection_status_id (collection,status,id)
        ) ENGINE=InnoDB $collate;" );

        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    }

    /** Save every distinct request, reusing a receipt only when its content is identical. */
    public function add( string $type, string $request_id, array $payload ): array {
        global $wpdb;
        if ( '' === $request_id || ! preg_match( '/\A[a-z][a-z0-9_]{0,39}\z/D', $type ) ) {
            throw new InvalidArgumentException( 'A submission type and request ID are required.' );
        }

        $encoded = wp_json_encode( $payload );
        if ( ! is_string( $encoded ) || strlen( $encoded ) > 100000 ) {
            throw new InvalidArgumentException( 'Invalid submission data.' );
        }
        $hash = hash( 'sha256', $request_id );
        $table = $this->table();
        $prior = $wpdb->suppress_errors( true );
        try {
            $created = $wpdb->insert( $table, [
                'collection' => $this->collection,
                'type' => $type,
                'request_hash' => $hash,
                'status' => 'pending',
                'payload' => $encoded,
                'created_at' => gmdate( 'Y-m-d H:i:s' ),
            ] );
        } finally {
            $wpdb->suppress_errors( $prior );
        }
        if ( 1 === $created ) {
            return [ 'id' => (int) $wpdb->insert_id, 'created' => true ];
        }

        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id,type,payload FROM $table WHERE collection = %s AND request_hash = %s LIMIT 1",
            $this->collection,
            $hash
        ), ARRAY_A );
        if ( ! is_array( $existing ) ) {
            throw new RuntimeException( 'The submission could not be saved.' );
        }
        if ( $existing['type'] !== $type || $existing['payload'] !== $encoded ) {
            throw new InvalidArgumentException( 'This submission request has already been recorded with different data.' );
        }

        return [ 'id' => (int) $existing['id'], 'created' => false ];
    }

    /** Read a single record from the current collection. */
    public function find( int $id ): ?array {
        global $wpdb;

        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$this->table()} WHERE collection = %s AND id = %d LIMIT 1",
            $this->collection,
            $id
        ), ARRAY_A );
        return is_array( $row ) ? $this->decode( $row ) : null;
    }

    /** Page through a status in descending order without offset drift. */
    public function list( string $status, int $before = PHP_INT_MAX, int $limit = 50 ): array {
        global $wpdb;
        $this->require_status( $status );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$this->table()} WHERE collection = %s AND status = %s AND id < %d ORDER BY id DESC LIMIT %d",
            $this->collection,
            $status,
            $before,
            max( 1, min( 100, $limit ) )
        ), ARRAY_A );
        return array_map( [ $this, 'decode' ], (array) $rows );
    }

    /** Apply a decision only while the exact record is still pending. */
    public function decide( int $id, string $status, array $result ): bool {
        global $wpdb;
        $this->require_status( $status );
        $encoded = wp_json_encode( $result );
        if ( 'pending' === $status || ! is_string( $encoded ) ) {
            return false;
        }
        return 1 === $wpdb->update(
            $this->table(),
            [ 'status' => $status, 'result' => $encoded ],
            [ 'collection' => $this->collection, 'id' => $id, 'status' => 'pending' ]
        );
    }

    /** Store transport acceptance separately from the moderation decision. */
    public function mark_sent( int $id, bool $decision ): bool {
        global $wpdb;

        $field = $decision ? 'decision_sent_at' : 'review_sent_at';
        return false !== $wpdb->update(
            $this->table(),
            [ $field => gmdate( 'Y-m-d H:i:s' ) ],
            [ 'collection' => $this->collection, 'id' => $id ]
        );
    }

    /** Serialize a critical section on this site and collection; database disconnect releases it. */
    public function locked( string $resource, Closure $callback ): mixed {
        global $wpdb;

        $lock = 'hexa_review_' . substr( hash( 'sha256', $this->table() . ':' . $this->collection . ':' . $resource ), 0, 48 );
        if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
            throw new RuntimeException( 'This submission is already being processed. Try again shortly.' );
        }

        try {
            return $callback();
        } finally {
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
        }
    }

    /** Remove explicitly selected records, for example after a verified test. */
    public function delete( int $id ): bool {
        global $wpdb;

        return 1 === $wpdb->delete( $this->table(), [ 'collection' => $this->collection, 'id' => $id ] );
    }

    /** Restrict database status values to the shared workflow vocabulary. */
    private function require_status( string $status ): void {
        if ( ! in_array( $status, self::STATUSES, true ) ) {
            throw new InvalidArgumentException( 'Unknown submission status.' );
        }
    }

    /** Keep plugin data typed at the storage boundary. */
    private function decode( array $row ): array {
        $row['id'] = (int) $row['id'];
        $row['payload'] = (array) json_decode( (string) $row['payload'], true );
        $row['result'] = (array) json_decode( (string) $row['result'], true );
        return $row;
    }

    /** Use the current site's table prefix, including on multisite. */
    private function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'hexa_moderated_submissions';
    }
}
