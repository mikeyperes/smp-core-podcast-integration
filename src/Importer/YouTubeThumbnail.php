<?php
/** Inspect YouTube thumbnails before preview, comparison or sideload. */
namespace SMP\Podcast\Importer;

/** Limit edge detection to YouTube's padded standard-definition JPEGs. */
final class YouTubeThumbnail {
    /** Return the exact bytes to display and save, leaving uncertain or asymmetric edges alone. */
    public static function prepare( string $bytes, bool $rejectBars = false ): string {
        $type = Media::extension( $bytes );
        [ $width, $height ] = getimagesizefromstring( $bytes );
        // Summary: remove only matching full-width bars around a widescreen frame.
        // Issue: YouTube's 4:3 oEmbed JPEG embeds black margins above and below the picture.
        // Solution: verify every margin pixel and both sharp transitions before touching the original.
        // Test: import-thumbnail.php checks padded, dark, asymmetric and unpadded pictures.
        if ( 'jpg' !== $type || 3 * $width !== 4 * $height || $width > 1920 || ! function_exists( 'imagecreatefromstring' ) ) {
            return $bytes;
        }
        $bar = (int) round( ( $height - $width * 9 / 16 ) / 2 );
        $image = @imagecreatefromstring( $bytes );
        if ( ! $image || $bar < 3 || ! self::edge( $image, $width, $bar, 0, 1 )
            || ! self::edge( $image, $width, $bar, $height - 1, -1 ) ) {
            return $bytes;
        }
        if ( $rejectBars ) {
            return '';
        }
        $frame = imagecrop( $image, [ 'x' => 0, 'y' => $bar, 'width' => $width, 'height' => $height - 2 * $bar ] );
        if ( ! $frame ) {
            return $bytes;
        }
        ob_start();
        try {
            return imagejpeg( $frame, null, 95 ) ? ( ob_get_contents() ?: $bytes ) : $bytes;
        } finally {
            ob_end_clean();
        }
    }

    /** Tolerate JPEG ringing next to the boundary, but require visible content right inside it. */
    private static function edge( \GdImage $image, int $width, int $bar, int $start, int $step ): bool {
        for ( $row = 0; $row <= $bar; ++$row ) {
            $sum = $visible = 0;
            $boundary = $row === $bar - 1;
            for ( $x = 0; $x < $width; ++$x ) {
                $rgb = imagecolorat( $image, $x, $start + $step * $row );
                $peak = max( $rgb >> 16, ( $rgb >> 8 ) & 255, $rgb & 255 );
                if ( $row < $bar && $peak > ( $boundary ? 42 : 24 ) ) {
                    return false;
                }
                // Chroma can bleed into the last JPEG row. Check average brightness as well as every channel's peak.
                $sum += ( ( $rgb >> 16 ) + 2 * ( ( $rgb >> 8 ) & 255 ) + ( $rgb & 255 ) ) / 4;
                $visible += (int) ( $peak > 48 );
            }
            if ( $row < $bar && $sum > $width * ( $boundary ? 11 : 6 ) ) {
                return false;
            }
        }
        return $visible >= $width / 20;
    }
}
