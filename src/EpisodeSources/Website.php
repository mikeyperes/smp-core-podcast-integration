<?php
/** Uses the site's normal WordPress editor for local episodes. */

namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Settings\PodcastSettings;

/** Follows the configured post type without changing its registration or behavior. */
final class Website implements EpisodeSource {
    public const ID = 'website';

    /** Supply the stored identifier for site entry. */
    public function id(): string {
        return self::ID;
    }

    /** Identify the local editor choice. */
    public function label(): string {
        return 'Website';
    }

    /** Explain what editors enter locally. */
    public function description(): string {
        return 'Enter episodes directly in WordPress using the current content model.';
    }

    /** Check the site configuration independently of the current visitor. */
    public function unavailable_reason(): ?string {
        $type = get_post_type_object( PodcastSettings::content_type() );
        return $type && $type->show_ui ? null : 'Enable the configured episode editor.';
    }

    /** Link to the standard editor until the dedicated entry screen exists. */
    public function fields(): array {
        $url = admin_url( 'post-new.php?post_type=' . PodcastSettings::content_type() );
        return [
            [
                'key' => 'field_smp_podcast_new_episode',
                'name' => 'smp_podcast_new_episode',
                'type' => 'message',
                'label' => '',
                'message' => '<a href="' . esc_url( $url ) . '">New episode</a>',
            ],
        ];
    }

    /** Standard WordPress saves already trigger the podcast processing pipeline. */
    public function register_hooks(): void {}
}
