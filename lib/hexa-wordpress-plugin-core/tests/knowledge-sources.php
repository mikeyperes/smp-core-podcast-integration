<?php
/** CLI regression test for document selection, privacy and lifecycle notifications. */
use Hexa\PluginCore\KnowledgeSources\KnowledgeSources;

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) { exit; }
require dirname( __DIR__ ) . '/src/CoreContracts/ModuleInterface.php';
require dirname( __DIR__ ) . '/src/KnowledgeSources/KnowledgeSources.php';

/** Isolated WordPress post data. */
final class WP_Post {
    public int $ID = 8;
    public string $post_type = 'page';
    public string $post_status = 'publish';
    public string $post_password = '';
    public string $post_content = '<p>Hello</p><p>world &amp; friends.</p>';
    public string $post_title = 'A <em>title</em>';
}
/** Supply the selection without a database. */
function apply_filters( $hook, $value, ...$args ) { return $hook === 'hexa_knowledge_sources' ? [ 'page' => [ 8 ], 'post' => [], 'manual' => true ] : $value; }
/** All fixture types exist. */
function post_type_exists( $key ) { return true; }
/** Preserve integer fixture selections. */
function wp_parse_id_list( $ids ) { return $ids; }
/** Only the selected page is publicly viewable. */
function is_post_publicly_viewable( $post ) { return 'page' === $post->post_type; }
/** Return the public address for the fixture. */
function get_permalink( $post ) { return 'https://example.org/page/'; }
/** No shortcodes are registered for this test. */
function strip_shortcodes( $text ) { return $text; }
/** Use the fixture's safe HTML. */
function wp_strip_all_tags( $text ) { return strip_tags( $text ); }
/** The test domain is already a valid URL. */
function esc_url_raw( $url ) { return $url; }
/** Use a stable modification instant. */
function get_post_modified_time( ...$args ) { return gmdate( DATE_ATOM, 100 ); }
/** A consumer is listening. */
function has_action( $name ) { return true; }
/** Record the actual action contract. */
function do_action( $name, ...$args ) { $GLOBALS['events'][] = $args; }
/** Fail explicitly on servers where assertions are disabled. */
function check_source( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    echo "PASS $label\n";
}
$page = new WP_Post();
$item = KnowledgeSources::document( $page );
check_source( $item['text'] === 'Hello world & friends.' && $item['title'] === 'A title' && $item['url'] && $item['modified_gmt'], 'plain text, title, URL and time' );
foreach ( [ 'ID' => 9, 'post_password' => 'protected', 'post_type' => 'manual', 'post_status' => 'draft' ] as $field => $value ) {
    $other = clone $page;
    $other->$field = $value;
    check_source( null === KnowledgeSources::document( $other ), 'excluded ' . $field );
}
KnowledgeSources::saved( 8, $page, false, null );
KnowledgeSources::saved( 8, $page, true, clone $page );
KnowledgeSources::saved( 8, $other, true, $page );
KnowledgeSources::deleted( 8, $other );
check_source( [ 'publish', 'change', 'delete' ] === array_column( $events, 0 ) && $events[2][3] === null, 'publish, edit and one removal on unpublish' );
KnowledgeSources::deleted( 8, $page );
check_source( [ 'delete', 8, 'page', null ] === end( $events ), 'direct deletion' );
