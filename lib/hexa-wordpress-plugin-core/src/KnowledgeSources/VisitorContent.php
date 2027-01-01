<?php
/** The content of a public post as markup, the way a signed-out visitor gets it. */
namespace Hexa\PluginCore\KnowledgeSources;

use Hexa\PluginCore\PublicComponents\ElementorVisitorHtml;
use WP_Post;

/**
 * Reads the page an Elementor post draws, and the stored content of any other one.
 *
 * Shortcodes never run, whatever the post is built with: one that sends signed-out visitors away would end the job that
 * reads the page. The caller decides whether the post may be read at all; `KnowledgeSources` does that for its documents.
 */
final class VisitorContent {
    /** Elementor widgets that repeat on many pages or only lead elsewhere: forms, menus, search, sharing and lists of other posts. */
    private const FURNITURE = '~forms?(?:$|[-_.])|(?:^|[-_])(?:nav|mega|simple|advanced|vertical|site)[-_]menu|(?:^|[-_])(?:breadcrumbs?|search|login|register|share|social|sitemap|posts|portfolio|loop|listing|comments|pagination|tracker|shortcode)(?:$|[-_])'
        . '|^(?:menu-anchor|post-navigation|post-info|author-box|table-of-contents|wp-widget-(?!text|custom_html))~';

    /** Return the markup of one post. */
    public static function html( WP_Post $post ): string {
        $built = self::built( $post );

        return '' !== $built ? $built : self::written( $post->post_content );
    }

    /** Let Elementor draw its page without furniture, or return '' when the page is not built with it or cannot be drawn. */
    private static function built( WP_Post $post ): string {
        if ( 'builder' !== get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) {
            return '';
        }
        $filters = [
            // Elementor keeps what it draws and shows it to visitors. This shortened page must neither be kept nor come from there.
            'pre_option_elementor_element_cache_ttl' => static fn() => 'disable',
            'pre_do_shortcode_tag' => static fn() => '',
            // Summary: draws the page as an ordinary page view, also from a button in the admin.
            // Issue: in an admin request Elementor wrote every page's whole stylesheet into it, so reading 495 pages took 84
            // seconds instead of about 20, and the styles were thrown away with the markup.
            // Solution: answer "no" while the page is drawn; a visitor never gets it from an admin request either.
            // Test: tests/structured-text.php.
            'wp_doing_ajax' => static fn() => false,
            'elementor/frontend/builder_content_data' => static fn( $elements ) => self::without_furniture( (array) $elements ),
        ];
        foreach ( $filters as $hook => $filter ) {
            add_filter( $hook, $filter, PHP_INT_MAX );
        }
        try {
            return (string) ElementorVisitorHtml::render( $post->ID );
        } catch ( \Throwable $problem ) {
            // One broken widget must not keep the page out: Elementor also stores the page's text with the post.
            return '';
        } finally {
            foreach ( $filters as $hook => $filter ) {
                remove_filter( $hook, $filter, PHP_INT_MAX );
            }
        }
    }

    /** Take the furniture out of an Elementor page before it is drawn, so a form or a list of posts never runs either. */
    private static function without_furniture( array $elements ): array {
        $kept = [];
        foreach ( $elements as $element ) {
            if ( is_array( $element ) && preg_match( self::FURNITURE, (string) ( $element['widgetType'] ?? '' ) ) ) {
                continue;
            }
            if ( ! empty( $element['elements'] ) ) {
                $element['elements'] = self::without_furniture( $element['elements'] );
            }
            $kept[] = $element;
        }

        return $kept;
    }

    /** Prepare stored content: its patterns in place, no shortcodes, and the paragraphs the classic editor leaves to WordPress. */
    private static function written( string $content ): string {
        $content = strip_shortcodes( self::with_patterns( $content ) );

        return has_blocks( $content ) ? $content : wpautop( $content );
    }

    /** Put each synced pattern where the page shows it. Patterns can hold patterns, so this stops after a few levels. */
    private static function with_patterns( string $content, int $level = 0 ): string {
        return (string) preg_replace_callback(
            '~<!-- wp:block (\{[^>]*?\}) /-->~',
            static function ( array $match ) use ( $level ): string {
                $pattern = get_post( (int) ( json_decode( $match[1], true )['ref'] ?? 0 ) );
                $public = $pattern instanceof WP_Post && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && '' === $pattern->post_password;

                return $public && $level < 3 ? self::with_patterns( $pattern->post_content, $level + 1 ) : '';
            },
            $content
        );
    }
}
