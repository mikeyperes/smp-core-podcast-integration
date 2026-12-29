<?php
/** Own the publication choice for newly imported records. */
namespace SMP\Podcast\Settings;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Validate the option independently of the source and any outstanding checkpoint. */
final class ImportSettings {
    public const YOUTUBE_KEY = 'smp_core_podcast_integration_youtube_data';

    /** Let Core own the masked field, protected storage and authenticated save and removal. */
    public static function registerKey(): void {
        \Hexa\PluginCore\ApiKeys\ApiKeyFields::register( new \Hexa\PluginCore\ApiKeys\ApiKeyField(
            self::YOUTUBE_KEY, \SMP\Podcast\Config::SLUG, 'youtube_data', 'YouTube Data API key (optional)',
            steps: [ 'Leave empty to use the public thumbnail when the video page has no picture.' ]
        ) );
    }

    public const IMAGE_OPTION = 'smp_core_podcast_integration_video_image';
    public const IMAGE_CHOICES = [ 'missing' => 'When both source and record have no image', 'always' => 'Always', 'off' => 'Off' ];

    /** Enable extraction only after an administrator chooses it on the site. */
    public static function imageMode(): string {
        $mode = get_option( self::IMAGE_OPTION, 'off' );
        return isset( self::IMAGE_CHOICES[ $mode ] ) ? $mode : 'off';
    }

    /** Persist a validated image policy independently of the publication setting. */
    public static function saveImage( string $mode ): array {
        if ( ! isset( self::IMAGE_CHOICES[ $mode ] ) ) {
            throw new AjaxFailure( 'Choose an image rule.' );
        }
        update_option( self::IMAGE_OPTION, $mode, false );
        if ( self::imageMode() !== $mode ) {
            throw new AjaxFailure( 'Could not save the image rule.' );
        }
        return [ 'imageMode' => $mode ];
    }

    public const OPTION = 'smp_core_podcast_integration_new_status';
    public const CHOICES = [ 'publish' => 'Published', 'draft' => 'Draft' ];

    /** Default new installations and upgrades to Published. */
    public static function status(): string {
        return 'draft' === get_option( self::OPTION, 'publish' ) ? 'draft' : 'publish';
    }

    /** Verify the stored value even when the option already has the requested value. */
    public static function save( string $status ): array {
        if ( ! isset( self::CHOICES[ $status ] ) ) {
            throw new AjaxFailure( 'Choose Published or Draft.' );
        }
        update_option( self::OPTION, $status, false );
        if ( get_option( self::OPTION ) !== $status ) {
            throw new AjaxFailure( 'Could not save the new record status.' );
        }
        return [ 'publication' => $status ];
    }
}
