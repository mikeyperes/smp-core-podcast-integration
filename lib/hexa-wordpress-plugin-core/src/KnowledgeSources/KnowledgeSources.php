<?php
/** Public, opt-in WordPress documents shared by local consumers. */
namespace Hexa\PluginCore\KnowledgeSources;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use WP_Post;
use WP_Query;

/** Query published sources and notify subscribers when their public representation changes. */
final class KnowledgeSources implements ModuleInterface {
    private static bool $registered = false;

    /** Listen once even if several hosts load the same Core package. */
    public function register(): void {
        if ( self::$registered ) {
            return;
        }
        self::$registered = true;
        add_action( 'wp_after_insert_post', [ self::class, 'saved' ], 100, 4 );
        add_action( 'deleted_post', [ self::class, 'deleted' ], 10, 2 );
    }

    /** Hosts opt in entire types or explicit IDs. An empty selection always means none. */
    public static function sources(): array {
        $sources = [];
        foreach ( (array) apply_filters( 'hexa_knowledge_sources', [] ) as $type => $ids ) {
            if ( ! is_string( $type ) || ! post_type_exists( $type ) ) {
                continue;
            }
            if ( true === $ids && ! in_array( $type, [ 'page', 'post' ], true ) ) {
                $sources[ $type ] = true;
            } elseif ( is_array( $ids ) && $ids ) {
                $selected = wp_parse_id_list( $ids );
                if ( $selected ) {
                    $sources[ $type ] = $selected;
                }
            }
        }
        return $sources;
    }

    /** Return a stable page for one source type, or a page per type when omitted. */
    public static function items( string $type = '', int $page = 1, int $size = 50 ): array {
        $items = [];
        foreach ( self::sources() as $key => $ids ) {
            if ( '' !== $type && $type !== $key ) {
                continue;
            }
            if ( ! is_post_type_viewable( $key ) ) {
                continue;
            }
            $args = [
                'post_type' => $key, 'post_status' => 'publish', 'has_password' => false,
                'orderby' => 'ID', 'order' => 'ASC', 'ignore_sticky_posts' => true,
                'paged' => max( 1, $page ), 'posts_per_page' => max( 1, min( 100, $size ) ),
                'no_found_rows' => true,
            ];
            if ( true !== $ids ) {
                $args['post__in'] = $ids;
            }
            foreach ( ( new WP_Query( $args ) )->posts as $post ) {
                $item = self::document( $post );
                if ( $item ) {
                    $items[] = $item;
                }
            }
        }
        return $items;
    }

    /** Never render shortcodes or expose private, protected or unselected material. */
    public static function document( WP_Post $post ): ?array {
        $ids = self::sources()[ $post->post_type ] ?? [];
        if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ||
            ( true !== $ids && ! in_array( $post->ID, $ids, true ) ) ) {
            return null;
        }
        $url = apply_filters( 'hexa_knowledge_source_url', get_permalink( $post ), $post );
        if ( ! $url ) {
            return null;
        }
        $text = strip_shortcodes( $post->post_content );
        $text = preg_replace( '~</(?:p|li|div|h[1-6])>|<br\s*/?>~i', ' ', $text );
        return [
            'id' => $post->ID, 'type' => $post->post_type,
            'title' => self::plain( $post->post_title ), 'text' => self::plain( $text ),
            'url' => esc_url_raw( $url ), 'modified_gmt' => get_post_modified_time( DATE_ATOM, true, $post ),
        ];
    }

    /** Normalize entities and block whitespace for consumers that accept plain text. */
    private static function plain( string $html ): string {
        return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
    }

    /** Notify after WordPress saves the post, including loss of public visibility. */
    public static function saved( int $id, WP_Post $post, bool $update, ?WP_Post $before ): void {
        if ( ! has_action( 'hexa_knowledge_source_changed' ) ) {
            return;
        }
        $now = self::document( $post );
        $old = $before ? self::document( $before ) : null;
        if ( $old && ( ! $now || $old['type'] !== $now['type'] ) ) {
            do_action( 'hexa_knowledge_source_changed', 'delete', $id, $old['type'], null );
            $old = null;
        }
        if ( $now ) {
            do_action( 'hexa_knowledge_source_changed', $old ? 'change' : 'publish', $id, $now['type'], $now );
        }
    }

    /** Emit a tombstone only if trashing did not already remove this entry. */
    public static function deleted( int $id, WP_Post $post ): void {
        if ( has_action( 'hexa_knowledge_source_changed' ) && self::document( $post ) ) {
            do_action( 'hexa_knowledge_source_changed', 'delete', $id, $post->post_type, null );
        }
    }
}
