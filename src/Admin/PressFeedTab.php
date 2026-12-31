<?php

namespace SMP\Podcast\Admin;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use SMP\Podcast\Config;
use SMP\Podcast\Integrations\PressNotice;
use SMP\Podcast\Settings\PressFeedSettings;

/** The Press Feed tab: the feed's switch, its address and key, and the show details a press release falls back on. */
final class PressFeedTab implements ModuleInterface {
    public const TAB = 'press-feed';

    /** Adds the tab and its two actions: save, and make a new key. */
    public function register(): void {
        add_filter( 'smp_podcast_dashboard_tabs', [ $this, 'tab' ] );
        add_filter( 'smp_podcast_render_dashboard_tab', [ $this, 'render_tab' ], 10, 2 );
        ( new AjaxActionRegistry( [ 'capability' => Config::CAPABILITY, 'nonce_action' => Config::NONCE_ACTION, 'nonce_field' => 'nonce' ] ) )->register(
            [
                'smp_podcast_save_press_feed' => [ 'callback' => [ $this, 'save' ] ],
                'smp_podcast_new_press_feed_key' => [ 'callback' => [ $this, 'new_key' ] ],
            ]
        );
    }

    /**
     * Adds the tab to the dashboard's list.
     *
     * @param array<string,mixed> $tabs
     * @return array<string,mixed>
     */
    public function tab( array $tabs ): array {
        $tabs[ self::TAB ] = [ 'label' => 'Press Feed', 'group' => 'podcast' ];

        return $tabs;
    }

    /** Draws the tab, one setting under the other. */
    public function render_tab( $handled, string $tab ): bool {
        if ( self::TAB !== $tab ) {
            return (bool) $handled;
        }
        $show = PressFeedSettings::show();
        $key = PressFeedSettings::masked_key();
        $last = (array) get_option( PressNotice::LAST, [] );
        ?>
        <section class="smp-podcast-intro">
            <h2>Press Feed</h2>
            <p>A private feed with everything needed to write a press release about an episode: the episode, its guests and hosts, and the show. It is separate from the public podcast feed and from the internal feed, and each has its own switch. A person's email, phone and address are never in it.</p>
        </section>
        <form data-smp-press-feed-form>
            <section class="hpc-card">
                <h3>Press feed</h3>
                <p><label><input type="checkbox" name="enabled" value="1" <?php checked( PressFeedSettings::enabled() ); ?>> Enabled</label></p>
                <h3>Feed address</h3>
                <p><code><?php echo esc_html( PressFeedSettings::url() ); ?></code></p>
                <h3>Feed key</h3>
                <p><code data-smp-press-feed-key><?php echo esc_html( '' !== $key ? $key : 'Made when the feed is first enabled.' ); ?></code></p>
                <p>The reader sends this key with every request. A new key ends the old one and is shown once, here; copy it into the reader's settings.</p>
                <div class="hpc-actions"><?php echo DynamicButton::render( [ 'label' => 'Make a New Key', 'success_label' => 'New key made', 'error_label' => 'No new key', 'class' => 'smp-podcast-press-feed-new-key' ] ); ?></div>
            </section>
            <section class="hpc-card">
                <h3>Tell the reader about a new episode</h3>
                <p><label><strong>Notice address</strong><br><input type="url" class="regular-text" name="notice_url" value="<?php echo esc_attr( PressFeedSettings::notice_url() ); ?>" placeholder="https://"></label></p>
                <p>The moment an episode is published, a notice signed with the feed key goes here, so its press release is written by itself. Copy the address from Publish, Settings, Podcasts, Automatic releases. Leave it empty to send none. Episodes dated more than 7 days ago are not announced.</p>
                <?php if ( ! empty( $last['at'] ) ) : ?>
                    <p>Last notice: episode <?php echo esc_html( (string) $last['episode'] ); ?>, <?php echo esc_html( ( ! empty( $last['accepted'] ) ? 'accepted. ' : 'not accepted. ' ) . (string) $last['message'] ); ?></p>
                <?php endif; ?>
            </section>
            <section class="hpc-card">
                <h3>Show details for press releases</h3>
                <p>Used when an episode does not carry them. Leave a field empty when it does not apply.</p>
                <?php foreach ( PressFeedSettings::SHOW_FIELDS as $field => $label ) : ?>
                    <p><label><strong><?php echo esc_html( $label ); ?></strong><br><input type="text" class="regular-text" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $show[ $field ] ); ?>"></label></p>
                <?php endforeach; ?>
            </section>
            <div class="hpc-actions">
                <?php echo DynamicButton::render( [ 'label' => 'Save Press Feed Settings', 'success_label' => 'Press feed settings saved', 'error_label' => 'Not saved', 'class' => 'smp-podcast-save-press-feed' ] ); ?>
                <span data-smp-press-feed-status aria-live="polite"></span>
            </div>
        </form>
        <?php

        return true;
    }

    /**
     * Saves the switch and the show details; a refused value stops the save and is named.
     *
     * @return array<string,mixed>
     */
    public function save( AjaxRequest $request ): array {
        $input = [];
        foreach ( array_keys( PressFeedSettings::SHOW_FIELDS ) as $field ) {
            $input[ $field ] = $request->text( $field, '', 'post' );
        }
        $refusal = PressFeedSettings::save_show( $input ) ?: PressFeedSettings::save_notice_url( $request->text( 'notice_url', '', 'post' ) );
        if ( '' !== $refusal ) {
            throw new \Hexa\PluginCore\WpAdminAjax\AjaxFailure( $refusal, 422, 'press_feed_refused' );
        }
        $had_key = '' !== PressFeedSettings::key();
        PressFeedSettings::set_enabled( $request->bool( 'enabled', false, 'post' ) );
        // A key made by this save is shown once, in full, so it can be copied.
        $key = ! $had_key && '' !== PressFeedSettings::key() ? PressFeedSettings::key() : PressFeedSettings::masked_key();

        return [ 'enabled' => PressFeedSettings::enabled(), 'key' => $key, 'url' => PressFeedSettings::url(), 'message' => 'Press feed settings saved.' ];
    }

    /**
     * Makes a new key and returns it to be shown once.
     *
     * @return array<string,mixed>
     */
    public function new_key( AjaxRequest $request ): array {
        unset( $request );

        return [ 'key' => PressFeedSettings::new_key(), 'message' => 'New key made. Copy it now; it is not shown in full again.' ];
    }
}
