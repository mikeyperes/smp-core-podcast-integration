<?php
/** Resolve reusable featured images and validate downloaded bytes before sideloading. */
namespace SMP\Podcast\Importer;

use RuntimeException;

/** A rejected image never removes the old thumbnail or rolls back other fields. */
final class Media {
    private const LIMIT = 8388608;

    /** Compare a local attachment with the address it was fetched from. */
    public static function original( int $id ): string {
        $thumbnail = get_post_thumbnail_id( $id );
        return $thumbnail ? ( get_post_meta( $thumbnail, '_source_url', true ) ?: ( get_the_post_thumbnail_url( $id, 'full' ) ?: '' ) ) : '';
    }

    /** Require supported, decodable image data even after a successful redirect. */
    public static function extension( string $bytes ): string {
        if ( strlen( $bytes ) > self::LIMIT ) {
            throw new RuntimeException( 'Image exceeds 8 MB.' );
        }
        // Summary: verify the file itself before creating an attachment.
        // Issue: a missing media URL can redirect to an HTML page returning 200.
        // Solution: require a supported image signature and bounded dimensions after all redirects.
        // Test: import-media.php rejects HTML with a forged image content type.
        $info = @getimagesizefromstring( $bytes );
        $type = $info['mime'] ?? '';
        if ( ! $info || $info[0] * $info[1] > 40000000 ) {
            throw new RuntimeException( 'Not a readable image or dimensions too large.' );
        }
        return match ( $type ) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            default => throw new RuntimeException( 'Unsupported image type.' ),
        };
    }

    /** Reuse local media by URL before making any request. */
    public static function resolve( string $url, ?bool &$added = null ): int {
        $added = false;
        if ( ! current_user_can( 'upload_files' ) || ! wp_http_validate_url( $url ) ) {
            throw new RuntimeException( 'Check the image link and upload permission.' );
        }
        $existing = attachment_url_to_postid( $url );
        if ( ! $existing ) {
            $ids = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
                'meta_key' => '_source_url', 'meta_value' => $url, 'posts_per_page' => 1 ] );
            $existing = $ids[0] ?? 0;
        }
        if ( $existing && wp_attachment_is_image( $existing ) && is_file( get_attached_file( $existing ) ) ) {
            return (int) $existing;
        }
        $response = wp_safe_remote_get( $url, [ 'timeout' => 10, 'redirection' => 3, 'limit_response_size' => self::LIMIT + 1 ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            throw new RuntimeException( 'Image not found or download failed.' );
        }
        $bytes = wp_remote_retrieve_body( $response );
        $extension = self::extension( $bytes );
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $name = sanitize_file_name( pathinfo( parse_url( $url, PHP_URL_PATH ) ?: '', PATHINFO_FILENAME ) ?: 'podcast' ) . '.' . $extension;
        $file = wp_tempnam( $name );
        try {
            if ( ! $file || strlen( $bytes ) !== file_put_contents( $file, $bytes ) ) {
                throw new RuntimeException( 'Could not store the image.' );
            }
            $editor = wp_get_image_editor( $file );
            if ( is_wp_error( $editor ) ) {
                throw new RuntimeException( 'The image could not be decoded.' );
            }
            unset( $editor );
            $id = media_handle_sideload( [ 'name' => $name, 'tmp_name' => $file ], 0 );
            if ( is_wp_error( $id ) ) {
                throw new RuntimeException( 'Could not add the image to Media.' );
            }
            if ( ! add_post_meta( $id, '_source_url', wp_slash( $url ), true ) ) {
                wp_delete_attachment( $id, true );
                throw new RuntimeException( 'Could not save the image address.' );
            }
            $added = true;
            return (int) $id;
        } finally {
            if ( $file && is_file( $file ) ) {
                wp_delete_file( $file );
            }
        }
    }
}
