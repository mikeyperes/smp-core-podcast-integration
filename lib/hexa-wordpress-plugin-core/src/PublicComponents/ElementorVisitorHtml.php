<?php

namespace Hexa\PluginCore\PublicComponents;

/**
 * Draws one Elementor page the way a signed-out visitor gets it, from a job or an admin request.
 *
 * The search index reads it for its words and the knowledge reader for its structure.
 */
final class ElementorVisitorHtml {
    /** Return the page's markup, '' when the post is not built with Elementor, or null when Elementor cannot be asked. */
    public static function render( int $post_id ): ?string {
        if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
            return null;
        }

        $plugin = \Elementor\Plugin::$instance;
        if ( ! is_object( $plugin ) || ! isset( $plugin->documents, $plugin->frontend )
            || ! method_exists( $plugin->documents, 'get' )
            || ! method_exists( $plugin->frontend, 'get_builder_content_for_display' )
        ) {
            return null;
        }

        $document = $plugin->documents->get( $post_id );
        if ( ! is_object( $document ) || ! method_exists( $document, 'is_built_with_elementor' )
            || ! $document->is_built_with_elementor()
        ) {
            return '';
        }

        // Elementor refuses to draw the page that is already current, and a widget may show more to someone signed in.
        $had_post = array_key_exists( 'post', $GLOBALS );
        $previous_post = $GLOBALS['post'] ?? null;
        $previous_user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

        try {
            unset( $GLOBALS['post'] );
            if ( function_exists( 'wp_set_current_user' ) ) {
                wp_set_current_user( 0 );
            }

            return (string) $plugin->frontend->get_builder_content_for_display( $post_id, false );
        } finally {
            if ( $had_post ) {
                $GLOBALS['post'] = $previous_post;
            } else {
                unset( $GLOBALS['post'] );
            }
            if ( function_exists( 'wp_set_current_user' ) ) {
                wp_set_current_user( $previous_user_id );
            }
        }
    }
}
