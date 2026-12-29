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
    return (int) array_search( $url, $GLOBALS['import_media'] ?? [], true );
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

/** Read unfiltered fixture titles when verifying a stored relationship. */
function get_post_field( string $field, int $id, string $context = 'display' ): mixed {
    return get_post( $id )->$field ?? '';
}

/** Fixture metadata is already hydrated. */
function maybe_unserialize( mixed $value ): mixed {
    return $value;
}

/** Fixture records have no persistent object cache. */
function clean_post_cache( int $id ): void {}

/** Fixture metadata is read directly from the backing arrays. */
function wp_cache_delete( int|string $id, string $group ): void {
    $GLOBALS['cache_cleared'][] = $group . ':' . $id;
}

/** Observe the affected object taxonomies after rollback. */
function clean_object_term_cache( int $id, string $type ): void {
    $GLOBALS['cache_cleared'][] = 'relationships:' . $type . ':' . $id;
}

/** Observe terms that no longer exist in the database. */
function clean_term_cache( array $ids, string $taxonomy ): void {
    foreach ( $ids as $id ) {
        $GLOBALS['cache_cleared'][] = $taxonomy . ':' . $id;
    }
}

/** Record post query invalidation. */
function wp_cache_set_posts_last_changed(): void {
    $GLOBALS['cache_cleared'][] = 'post queries';
}

/** Record term query invalidation. */
function wp_cache_set_terms_last_changed(): void {
    $GLOBALS['cache_cleared'][] = 'term queries';
}

/** Remove just the temporary listener under test. */
if ( ! function_exists( 'remove_action' ) ) {
    function remove_action( string $hook, callable $callback, int $priority = 10 ): bool {
        foreach ( $GLOBALS['test_actions_registered'][ $hook ] ?? [] as $i => $action ) {
            if ( $action['callback'] === $callback && $action['priority'] === $priority ) {
                unset( $GLOBALS['test_actions_registered'][ $hook ][ $i ] );
                return true;
            }
        }
        return false;
    }
}

/** Isolate the next engine test from the previous run. */
function clear_import_fixtures(): void {
    foreach ( array_keys( $GLOBALS['import_posts'] ?? [] ) as $id ) {
        unset( $GLOBALS['test_posts'][ $id ], $GLOBALS['test_post_meta_rows'][ $id ], $GLOBALS['test_post_meta_values'][ $id ] );
    }
    foreach ( array_keys( $GLOBALS['test_options'] ?? [] ) as $key ) {
        if ( str_starts_with( $key, 'smp_import_' ) ) {
            unset( $GLOBALS['test_options'][ $key ] );
        }
    }
    $GLOBALS['fixture_events'] = [];
    $GLOBALS['import_posts'] = $GLOBALS['sheet_cache'] = [];
    unset( $GLOBALS['interrupt_checkpoint'], $GLOBALS['sheet_response'], $GLOBALS['sheet_fetches'] );
}

/** Supply a registered profile type only for the isolated test process. */
if ( ! class_exists( 'SMP\VerifiedProfiles\ProfileTypes\ProfileTypes' ) ) {
    require_once __DIR__ . '/ProfileTypes.php';
}

/** Derive a stable edit URL for posts and media. */
function get_edit_post_link( int $id, string $context = 'display' ): string {
    return admin_url( 'post.php?post=' . $id . '&action=edit' );
}

/** Distinguish fixture previews from public permalinks. */
function get_preview_post_link( int $id ): string {
    return get_permalink( $id ) . '?preview=true';
}

/** Accept only attachments registered for the current test. */
function wp_attachment_is_image( int $id ): bool {
    return isset( $GLOBALS['import_media'][ $id ] );
}

/** Represent a readable local attachment without network or disk writes. */
function get_attached_file( int $id ): string {
    return wp_attachment_is_image( $id ) ? __FILE__ : '';
}

/** Read committed fixture bytes for comparison. */
function wp_get_original_image_path( int $id ): string {
    return $GLOBALS['original_image_path'][ $id ] ?? get_attached_file( $id );
}

/* Supply the exact named derivatives, independently of image sizes registered today. */
function wp_get_attachment_metadata( int $id ): array {
    return $GLOBALS['fixture_metadata'][ $id ] ?? [];
}

/** Return a size-specific address distinct from the original file. */
function wp_get_attachment_image_url( int $id, string $size, bool $icon = false ): string {
    return home_url( $size . '-' . $id . '.png' );
}

/** Save a fixture thumbnail so readback uses the real metadata adapter. */
function set_post_thumbnail( int $id, int $media ): bool {
    update_post_meta( $id, '_thumbnail_id', $media );
    return true;
}

/** Resolve existing terms by taxonomy and name. */
function term_exists( string $name, string $taxonomy ): ?array {
    $id = array_search( $name, $GLOBALS['import_terms'][ $taxonomy ] ?? [], true );
    return $id ? [ 'term_id' => $id ] : null;
}

/** Notify the transaction tracker of a newly created fixture term. */
function wp_insert_term( string $name, string $taxonomy ): array {
    $id = 1 + count( $GLOBALS['import_terms'][ $taxonomy ] ?? [] );
    $GLOBALS['import_terms'][ $taxonomy ][ $id ] = $name;
    do_action( 'create_term', $id, $id, $taxonomy );
    return [ 'term_id' => $id ];
}

/** Keep object assignments separate from the set of available terms. */
function wp_set_object_terms( int $id, array $terms, string $taxonomy ): array {
    $GLOBALS['import_assignments'][ $id ][ $taxonomy ] = $terms;
    do_action( 'set_object_terms', $id, $terms, $terms, $taxonomy );
    return $terms;
}

/** Support both comparison by name and detailed assignment readback. */
function wp_get_object_terms( int $id, string $taxonomy, array $args = [] ): array {
    $terms = [];
    foreach ( $GLOBALS['import_assignments'][ $id ][ $taxonomy ] ?? [] as $term ) {
        $name = $GLOBALS['import_terms'][ $taxonomy ][ $term ];
        $terms[] = 'names' === ( $args['fields'] ?? '' ) ? $name : (object) [ 'term_id' => $term, 'name' => $name ];
    }
    return $terms;
}

/** Match the class-name characters used by Core pill tones in the admin renderer. */
function sanitize_html_class( string $value ): string {
    return preg_replace( '/[^a-zA-Z0-9_-]/', '', $value );
}

/** Flush only the simulated object cache, retaining the fixture database. */
function wp_cache_flush(): bool {
    $GLOBALS['sheet_cache'] = [];
    return true;
}

/** Schedule expiration in memory so the suite cannot enqueue a live job. */
function wp_schedule_single_event( int $when, string $hook, array $args ): bool {
    $GLOBALS['fixture_events'][ $hook ][ $args[0] ] = $when;
    return true;
}

/** Find an already scheduled cleanup. */
function wp_next_scheduled( string $hook, array $args ): int|false {
    return $GLOBALS['fixture_events'][ $hook ][ $args[0] ] ?? false;
}

/** Remove the mock job when its corresponding record has gone. */
function wp_clear_scheduled_hook( string $hook, array $args ): void {
    unset( $GLOBALS['fixture_events'][ $hook ][ $args[0] ] );
}

/** Match Core's single occurrence cleanup call. */
function wp_unschedule_event( int $time, string $hook, array $args ): void {
    wp_clear_scheduled_hook( $hook, $args );
}
