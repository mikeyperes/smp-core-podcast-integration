<?php
/** WordPress fixtures for the importer's isolated test suite. */
require_once __DIR__ . '/FixtureSource.php';

/** Assert the expected refusal as well as its operator-facing reason. */
function import_rejects( callable $attempt, string $message, string $case ): void {
    try {
        $attempt();
        check( false, $case );
    } catch ( Throwable $error ) {
        check( str_contains( $error->getMessage(), $message ), $case, $error->getMessage() );
    }
}

/** Keep the transport double independent of network access. */
require_once __DIR__ . '/WP_Error.php';

/** Bind transient state to a fixture operator. */
function get_current_user_id(): int {
    return $GLOBALS['import_operator'] ?? 1;
}

/** Turn Core JSON failures into exceptions instead of exiting the test process. */
function wp_send_json_error( mixed $data, ?int $status = null ): void {
    throw new RuntimeException( $data['message'] ?? 'Unknown error' );
}

/** Scope each test query to its own virtual posts. */
function get_posts( array $args = [] ): array {
    return array_values( array_filter( $GLOBALS['import_posts'] ?? [], static fn( $p ) => in_array( $p->post_type, (array) $args['post_type'], true ) ) );
}

/** Provide the post type capability used for draft creation. */
function get_post_type_object( string $type ): object {
    return (object) [ 'cap' => (object) [ 'create_posts' => 'edit_posts', 'publish_posts' => 'publish_posts' ] ];
}

/** Return an existing fixture thumbnail without a network call. */
function attachment_url_to_postid( string $url ): int {
    return 0;
}

/** Read the assigned media identifier. */
function get_post_thumbnail_id( int $id ): int {
    return (int) get_post_meta( $id, '_thumbnail_id', true );
}

/** Store a draft in the fixture database, including its stable key. */
function wp_insert_post( array $post, bool $error = false ): int {
    $id = 91000 + count( $GLOBALS['import_posts'] );
    $post = wp_unslash( $post );
    $GLOBALS['test_posts'][ $id ] = $GLOBALS['import_posts'][ $id ] = new WP_Post( [ 'ID' => $id ] + $post );
    foreach ( $post['meta_input'] as $key => $value ) {
        add_post_meta( $id, $key, $value );
    }
    return $id;
}

/** Track which post columns were submitted by the writer. */
function wp_update_post( array $post, bool $error = false ): int {
    $GLOBALS['import_last_update'] = $post;
    foreach ( wp_unslash( $post ) as $key => $value ) {
        $GLOBALS['test_posts'][ $post['ID'] ]->$key = $value;
    }
    return $post['ID'];
}

/** Check that existing publication state is preserved. */
function get_post_status( int $id ): string {
    return get_post( $id )->post_status;
}

/** Fixture records have no persistent object cache. */
function clean_post_cache( int $id ): void {}

/** Fixture metadata is read directly from the backing arrays. */
function wp_cache_delete( int $id, string $group ): void {}

/** Supply a registered profile type only for the isolated test process. */
if ( ! class_exists( 'SMP\VerifiedProfiles\ProfileTypes\ProfileTypes' ) ) {
    require_once __DIR__ . '/ProfileTypes.php';
}
