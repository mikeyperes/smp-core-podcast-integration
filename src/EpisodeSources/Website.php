<?php
/** Uses the site's normal WordPress editor for local episodes. */

namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Settings\PodcastSettings;

/** Follows the configured post type without changing its registration or behavior. */
final class Website implements EpisodeSource {
    public const ID = 'website';
    public const MESSAGE_KEY = 'field_smp_podcast_new_episode';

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
        return 'you add each episode here, in WordPress.';
    }

    /** Explain which details depend on publishing, settings or readable audio. */
    public function settings_rows(): array {
        $steps = 'click New episode, then add the title, the guest, the audio file and the YouTube link.';
        if ( 'post' === PodcastSettings::content_type() ) {
            $steps = 'click New episode, choose Podcast episode and save a draft. Then add the title, the guest, the audio file and the YouTube link.';
        }
        return [
            'What you do' => $steps,
            'What the site does for you' => [
                'Episode number' => 'given when the episode is published, if automatic numbering is on.',
                'Season' => 'if you leave it blank, the site uses the previous season saved for this episode or the latest season available.',
                'Duration' => 'measured on save if WordPress can read the uploaded audio file.',
                'Podcast feed' => 'when you publish, PowerPress can include the episode using the saved audio details.',
                'Search engine data' => 'added to the episode page when podcast search engine data is turned on.',
            ],
        ];
    }

    /** Check the site configuration independently of the current visitor. */
    public function unavailable_reason(): ?string {
        $type = get_post_type_object( PodcastSettings::content_type() );
        return $type && $type->show_ui ? null : 'Turn on the WordPress editor for episodes.';
    }

    /** Link to the standard editor until the dedicated entry screen exists. */
    public function fields(): array {
        $url = admin_url( 'post-new.php?post_type=' . PodcastSettings::content_type() );
        return [
            [
                'key' => self::MESSAGE_KEY,
                'name' => 'smp_podcast_new_episode',
                'type' => 'message',
                'label' => '',
                'message' => '<a class="hpc-button secondary hpc-external" href="' . esc_url( $url ) . '">New episode</a>',
            ],
        ];
    }

    /** Standard WordPress saves already trigger the podcast processing pipeline. */
    public function register_hooks(): void {}
}
