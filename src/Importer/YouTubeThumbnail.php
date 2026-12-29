<?php
/** Inspect YouTube thumbnails before preview, comparison or sideload. */
namespace SMP\Podcast\Importer;

/** Limit edge detection to YouTube's padded standard-definition JPEGs. */
final class YouTubeThumbnail {
    /** Return the exact bytes to display and save, leaving uncertain or asymmetric edges alone. */
    public static function prepare( string $bytes, bool $rejectBars = false ): string {
        $type = Media::extension( $bytes );
        [ $width, $height ] = getimagesizefromstring( $bytes );
        // Summary: remove paired YouTube padding without relying on a bright first picture row.
        // Issue: faded artwork failed a contrast test and a fixed 16:9 cut could remove 3:2 content.
        // Solution: measure digital black from each side, allow JPEG bleed and cap the trim at the video frame.
        // Test: import-thumbnail.php includes all 15 real samples and asymmetric, dark and bordered images.
        if ( 'jpg' !== $type || 3 * $width !== 4 * $height || $width > 1920 || ! function_exists( 'imagecreatefromstring' ) ) {
            return $bytes;
        }
        $limit = (int) round( ( $height - $width * 9 / 16 ) / 2 );
        $image = @imagecreatefromstring( $bytes );
        if ( ! $image || $limit < 8 ) {
            return $bytes;
        }
        $top = self::edge( $image, $width, $limit, 0, 1 );
        $bottom = self::edge( $image, $width, $limit, $height - 1, -1 );
        $bar = min( $top, $bottom );
        if ( ! $bar || abs( $top - $bottom ) > 2 || ( $bar < $limit && max( $top, $bottom ) === $limit ) ) {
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

    /** Count one full-width margin, then its compression fringe, stopping at the first artwork. */
    private static function edge( \GdImage $image, int $width, int $limit, int $start, int $step ): int {
        $black = 0;
        for ( $row = 0; $row < $limit; ++$row ) {
            $sum = $peak = 0;
            for ( $x = 0; $x < $width; ++$x ) {
                $rgb = imagecolorat( $image, $x, $start + $step * $row );
                $red = $rgb >> 16;
                $green = ( $rgb >> 8 ) & 255;
                $blue = $rgb & 255;
                $peak = max( $peak, $red, $green, $blue );
                $sum += $red + 2 * $green + $blue;
            }
            // The 3:2 sample has isolated channel values up to 5 but averages under 0.25.
            if ( $black === $row && $peak <= 5 && $sum <= $width ) {
                ++$black;
                continue;
            }
            // Require one complete black JPEG block. Allow at most one chroma block of bleed.
            if ( $black < 8 ) {
                return 0;
            }
            if ( $row - $black >= 16 ) {
                return $black;
            }
            // Only snap to widescreen when the black run reaches its boundary block.
            // Real fringes peak at 55. The solid color regression frame averages 7.25 on its final row.
            $wide = $limit - $black <= 16;
            if ( $peak > ( $wide ? 55 : 19 ) || $sum > $width * ( $wide ? 32 : 6 ) ) {
                return $row;
            }
        }
        return $limit;
    }
}
