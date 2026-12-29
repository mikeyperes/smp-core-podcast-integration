<?php
/** Resolve reusable featured images and validate downloaded bytes before sideloading. */
namespace SMP\Podcast\Importer;

use RuntimeException;

/** A rejected image never removes the old thumbnail or rolls back other fields. */
final class Media {
    private const LIMIT = 8388608;

    /** Compare a local attachment with the address it was fetched from. */
    public static function original( int $id, string $key = '' ): string {
        $media = self::assigned( $id, $key );
        if ( ! $media ) {
            return '';
        }
        $saved = get_post_meta( $id, '_smp_image_source_' . $key, true );
        if ( ( $saved['id'] ?? 0 ) === $media ) {
            return $saved['url'];
        }
        return (string) ( get_post_meta( $media, '_source_url', true ) ?: wp_get_attachment_url( $media ) );
    }

    /** Read the mapped attachment without assuming every image is featured. */
    public static function assigned( int $id, string $key ): int {
        return (int) ( '' === $key ? get_post_thumbnail_id( $id ) : get_post_meta( $id, $key, true ) );
    }

    /** Remember the address on this assignment, without renaming a shared library item. */
    public static function assign( int $id, string $key, int $media, string $url, array $origin = [] ): void {
        if ( $media !== self::assigned( $id, $key ) ) {
            if ( '' === $key ) {
                set_post_thumbnail( $id, $media );
            } else {
                update_post_meta( $id, $key, $media );
            }
        }
        if ( $media !== self::assigned( $id, $key ) ) {
            throw new RuntimeException( 'Could not set the image.' );
        }
        update_post_meta( $id, '_smp_image_source_' . $key, wp_slash( [ 'id' => $media, 'url' => $url, 'provider' => $origin['provider'] ?? 'Source image' ] ) );
        if ( self::original( $id, $key ) !== $url ) {
            throw new RuntimeException( 'Could not verify the image address.' );
        }
    }

    /** Check the assigned file and recorded download fingerprints without scanning the library. */
    private static function identical( int $current, string $digest ): int {
        // Summary: reuse identical image bytes across distinct URLs.
        // Issue: URL-only matching sideloaded a duplicate after a source changed its address.
        // Solution: check the current original and indexed import candidates before adding a file.
        // Test: import-changes.php exercises new addresses with identical bytes.
        $ids = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
            'meta_key' => '_smp_image_digest', 'meta_value' => $digest, 'posts_per_page' => 5 ] );
        foreach ( array_unique( array_merge( [ $current ], $ids ) ) as $candidate ) {
            if ( ! $candidate || ! wp_attachment_is_image( $candidate ) ) {
                continue;
            }
            $file = wp_get_original_image_path( $candidate ) ?: get_attached_file( $candidate );
            if ( $file && is_readable( $file ) && hash_file( 'sha256', $file ) === $digest ) {
                return (int) $candidate;
            }
        }
        return 0;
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

    /** Inspect and import the same size-limited response using WordPress safe redirects. */
    public static function download( string $url ): string {
        $response = wp_safe_remote_get( $url, [ 'timeout' => 10, 'redirection' => 3, 'limit_response_size' => self::LIMIT + 1 ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            throw new RuntimeException( 'Image not found or download failed.' );
        }
        return wp_remote_retrieve_body( $response );
    }

    /** Show the actual stored image dimensions for retained and previously imported files. */
    public static function dimensions( int $media ): array {
        $meta = wp_get_attachment_metadata( $media );
        return ! empty( $meta['width'] ) && ! empty( $meta['height'] )
            ? [ 'width' => (int) $meta['width'], 'height' => (int) $meta['height'] ] : [];
    }

    /** Reuse local media by URL before making any request. */
    public static function resolve( string $url, ?bool &$added = null, int $current = 0, array $origin = [] ): int {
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
        // Database collations can match a different case-sensitive path or query.
        if ( $existing && in_array( $url, [ wp_get_attachment_url( $existing ), get_post_meta( $existing, '_source_url', true ) ], true )
            && wp_attachment_is_image( $existing ) && is_file( get_attached_file( $existing ) ) ) {
            // Summary: avoid reusing an older padded download for the same provider URL.
            // Issue: a URL alone cannot distinguish a cropped file from its original.
            // Solution: check the reviewed file digest before accepting a remote URL match.
            // Test: import-thumbnail.php verifies URL and identical-file reuse.
            if ( empty( $origin['digest'] ) || wp_get_attachment_url( $existing ) === $url
                || hash_file( 'sha256', wp_get_original_image_path( $existing ) ?: get_attached_file( $existing ) ) === $origin['digest'] ) {
                return (int) $existing;
            }
        }
        $bytes = self::download( $url );
        if ( ! empty( $origin['page'] ) ) {
            $bytes = YouTubeThumbnail::prepare( $bytes );
        }
        $extension = self::extension( $bytes );
        $digest = hash( 'sha256', $bytes );
        if ( isset( $origin['digest'] ) && $origin['digest'] !== $digest ) {
            throw new RuntimeException( 'Video thumbnail changed since review. Check the image again.' );
        }
        $same = self::identical( $current, $digest );
        if ( $same ) {
            return $same;
        }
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
            update_post_meta( $id, '_smp_image_digest', $digest );
            $added = true;
            return (int) $id;
        } finally {
            if ( $file && is_file( $file ) ) {
                wp_delete_file( $file );
            }
        }
    }
}
