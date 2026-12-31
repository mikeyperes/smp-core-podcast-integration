<?php

namespace SMP\Podcast\Admin;

use Hexa\PluginCore\ContentTypes\ContentTypeRenderer;
use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\CoreRuntime\CoreVersion;
use Hexa\PluginCore\Fields\Form;
use Hexa\PluginCore\Fields\Renderer;
use Hexa\PluginCore\FieldStructures\AcfFieldGroupRenderer;
use Hexa\PluginCore\SnippetRegistry\SnippetsTableRenderer;
use Hexa\PluginCore\WpAdminComponents\CoreUi;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use Hexa\PluginCore\WpAdminTabs\HostTabsRenderer;
use SMP\Podcast\Bootstrap\Registries;
use SMP\Podcast\Config;
use SMP\Podcast\Settings\PlaybackSettings;
use SMP\Podcast\Settings\PodcastSettings;
use SMP\Podcast\Support\Dependencies;

final class Dashboard implements ModuleInterface {
    private static string $hook_suffix = '';

    public function register(): void {
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        add_action( 'admin_init', [ $this, 'redirect_legacy_page' ], 1 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_smp_podcast_load_tab', [ $this, 'ajax_load_tab' ] );
    }

    public function register_menu(): void {
        self::$hook_suffix = (string) add_options_page(
            'Scale My Podcast',
            'Scale My Podcast',
            Config::CAPABILITY,
            Config::SETTINGS_PAGE,
            [ $this, 'render' ]
        );
    }

    public function redirect_legacy_page(): void {
        $page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
        $tab = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
        if ( in_array( $page, [ Config::SETTINGS_PAGE, Config::LEGACY_SETTINGS_PAGE ], true ) && 'updates' === $tab ) {
            wp_safe_redirect( admin_url( 'options-general.php?page=' . Config::SETTINGS_PAGE . '&tab=update-center' ) );
            exit;
        }
        if ( Config::LEGACY_SETTINGS_PAGE !== $page ) {
            return;
        }

        wp_safe_redirect( admin_url( 'options-general.php?page=' . Config::SETTINGS_PAGE ) );
        exit;
    }

    public function enqueue_assets( string $hook_suffix ): void {
        if ( ( self::$hook_suffix && self::$hook_suffix !== $hook_suffix ) || ! $this->is_dashboard_request() ) {
            return;
        }

        // Summary: prepare the Core field editor once for this dashboard.
        // Issue: AJAX tabs cannot enqueue media in the original page, and running
        // the field script per visit binds multiple pickers to a single click.
        // Solution: load the media library here and let Core bind its delegated
        // handlers once in the page footer, regardless of the initial tab.
        Form::enqueue();
        Renderer::standalone();
        // The settings panel can be mounted by AJAX after the dashboard initially loads.
        add_action( 'admin_footer', [ \Hexa\PluginCore\WpAdminComponents\TaskRunner::class, 'render_assets' ], 5 );

        wp_enqueue_style(
            'smp-podcast-admin',
            plugin_dir_url( SMP_PODCAST_PLUGIN_FILE ) . 'assets/admin.css',
            [],
            Config::VERSION
        );
        wp_enqueue_script(
            'smp-podcast-admin',
            plugin_dir_url( SMP_PODCAST_PLUGIN_FILE ) . 'assets/admin.js',
            [],
            // Summary: serve the script matching this importer protocol.
            // Issue: a cached admin tab could omit the pending review on an upgraded run.
            // Solution: key the script to the deployed file as well as the plugin version.
            Config::VERSION . '.' . filemtime( SMP_PODCAST_PLUGIN_ROOT . '/assets/admin.js' ),
            true
        );
        wp_localize_script(
            'smp-podcast-admin',
            'smpPodcastAdmin',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce' => wp_create_nonce( Config::NONCE_ACTION ),
            ]
        );
    }

    public function render(): void {
        if ( ! current_user_can( Config::CAPABILITY ) ) {
            wp_die( 'You do not have permission to manage podcast settings.' );
        }

        $tabs = $this->tabs();
        $active = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'overview';
        if ( ! isset( $tabs[ $active ] ) ) {
            $active = 'overview';
        }

        CoreUi::render_assets();
        DynamicButton::render_assets();
        ?>
        <div class="wrap smp-podcast-dashboard">
            <header class="smp-podcast-header">
                <div><h1>Scale My Podcast</h1><p>Podcast content, profile relationships, feeds, shortcodes, and delivery integrations.</p></div>
                <div class="smp-podcast-version"><strong>v<?php echo esc_html( Config::VERSION ); ?></strong><span>Hexa WP Core <?php echo esc_html( CoreVersion::current() ); ?></span></div>
            </header>
            <?php
            ( new HostTabsRenderer() )->render(
                [
                    'tabs' => $tabs,
                    'active' => $active,
                    'page_url' => admin_url( 'options-general.php?page=' . Config::SETTINGS_PAGE ),
                    'ajax_url' => admin_url( 'admin-ajax.php' ),
                    'ajax_action' => 'smp_podcast_load_tab',
                    'nonce' => wp_create_nonce( Config::NONCE_ACTION ),
                    'nonce_field' => 'nonce',
                    'root_id' => 'smp-podcast-tabs',
                    'panel_id' => 'smp-podcast-tab-panel',
                    'label' => 'Podcast settings sections',
                    'layout' => 'sidebar',
                    'groups' => $this->groups(),
                    'sidebar_collapsible' => false,
                    'sidebar_identity' => [
                        'plugin_name' => Config::NAME,
                        'current_version' => Config::VERSION,
                        'github_url' => 'https://github.com/' . Config::GITHUB_REPO,
                        'core_name' => 'Hexa WP Core',
                        'core_version' => CoreVersion::current(),
                        'core_github_url' => 'https://github.com/mikeyperes/hexa-wordpress-plugin-core',
                    ],
                    'render_callback' => [ $this, 'render_tab' ],
                ]
            );
            ?>
        </div>
        <?php
    }

    public function ajax_load_tab(): void {
        if ( ! current_user_can( Config::CAPABILITY ) ) {
            wp_send_json_error( [ 'message' => 'Permission denied.' ], 403 );
        }
        check_ajax_referer( Config::NONCE_ACTION, 'nonce' );

        $tabs = $this->tabs();
        $tab = isset( $_POST['tab'] ) && is_scalar( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : '';
        if ( ! isset( $tabs[ $tab ] ) ) {
            wp_send_json_error( [ 'message' => 'Unknown dashboard tab.' ], 400 );
        }

        ob_start();
        $this->render_tab( $tab );
        wp_send_json_success( [ 'tab' => $tab, 'label' => $this->tab_label( $tabs[ $tab ] ), 'html' => (string) ob_get_clean() ] );
    }

    /** @return array<string,string> */
    public function tabs(): array {
        return apply_filters(
            'smp_podcast_dashboard_tabs',
            [
                'overview' => 'Overview',
                'settings' => 'Podcast Settings',
                'playback' => 'Persistent Player',
                'custom-fields' => 'Custom Fields',
                'snippets' => 'Snippets',
                'shortcodes' => 'Shortcodes',
                'operations' => 'Operations',
                'integrations' => 'Integrations',
                'update-center' => 'Update Center',
            ]
        );
    }

    /** @return array<string,array<string,mixed>> */
    private function groups(): array {
        return [
            'overview' => [ 'label' => 'Overview', 'tabs' => [ 'overview' ] ],
            'podcast' => [ 'label' => 'Podcast', 'tabs' => [ 'settings', 'metadata', 'playback', 'press-feed', 'custom-fields', 'snippets', 'shortcodes' ] ],
            'operations' => [ 'label' => 'Operations', 'tabs' => [ 'operations', 'integrations' ] ],
            'system' => [ 'label' => 'System', 'tabs' => [ 'update-center', 'hexa-core' ] ],
        ];
    }

    public function render_tab( string $tab ): void {
        if ( apply_filters( 'smp_podcast_render_dashboard_tab', false, $tab ) ) {
            return;
        }

        match ( $tab ) {
            'settings' => ( new SettingsTab() )->render(),
            'playback' => $this->render_playback(),
            'custom-fields' => $this->render_custom_fields(),
            'snippets' => $this->render_snippets(),
            'shortcodes' => $this->render_shortcodes(),
            'operations' => $this->render_operations(),
            'integrations' => $this->render_integrations(),
            'update-center' => $this->render_updates(),
            default => $this->render_overview(),
        };
    }

    private function render_overview(): void {
        $content = PodcastSettings::content();
        $published = $this->content_count( 'publish' );
        $drafts = $this->content_count( 'draft' );
        $host_id = PodcastSettings::default_host_id();
        $test_url = \Hexa\PluginCore\IntegrationTests\TestEndpointController::url( [ 'host' => Config::SLUG ] );
        ?>
        <section class="smp-podcast-intro"><h2>Podcast system</h2><p>The current site uses <strong><?php echo esc_html( $content['plural'] ); ?></strong> as its podcast content source.</p></section>
        <div class="smp-podcast-metrics">
            <?php $this->metric( 'Content type', $content['post_type'], 'Fixed WordPress key' ); ?>
            <?php $this->metric( 'Published', (string) $published, $content['plural'] ); ?>
            <?php $this->metric( 'Drafts', (string) $drafts, $content['plural'] ); ?>
            <?php $this->metric( 'Default host', $host_id ? get_the_title( $host_id ) : 'Not set', $host_id ? 'Profile #' . $host_id : 'Optional' ); ?>
        </div>
        <?php
        // Summary: Give each Overview card a full row.
        // Issue: The explicit two-column layout paired Release checks with Public feed.
        // Solution: Use Core's stack here so other Core panels retain their own layout.
        ?>
        <div class="hpc-stack">
            <article class="hpc-card"><h3>Release checks</h3><p>Run the shared read-only Hexa integration suite for Core, plugin metadata, fields, shortcodes, feed registration, and saved audio alignment.</p><a class="hpc-button hpc-external" href="<?php echo esc_url( $test_url ); ?>" target="_blank" rel="noopener noreferrer">Run Integration Tests</a></article>
            <article class="hpc-card"><h3>Public feed</h3><p><code><?php echo esc_html( home_url( '/feed/podcast/' ) ); ?></code></p><a class="hpc-button secondary hpc-external" href="<?php echo esc_url( home_url( '/feed/podcast/' ) ); ?>" target="_blank" rel="noopener noreferrer">Open Feed</a></article>
        </div>
        <?php $this->recent_content(); ?>
        <?php
    }

    private function render_custom_fields(): void {
        echo ( new ContentTypeRenderer() )->render( Registries::content_types(), [ 'title' => 'Podcast Content Type', 'description' => 'Hexa WP Core owns the registration state, field toggle, labels, and URL behavior for podcast content.', 'persist_prefix' => 'smp-podcast' ] );
        echo ( new AcfFieldGroupRenderer() )->render( Registries::option_fields(), [ 'title' => 'Podcast Option Fields', 'description' => 'The settings field group is separately managed through the same shared Hexa WP Core structure.', 'persist_prefix' => 'smp-podcast' ] );
    }

    private function render_playback(): void {
        $settings = PlaybackSettings::get();
        ?>
        <section class="smp-podcast-intro">
            <h2>Persistent Media Player</h2>
            <p>One fixed audio or video player handles playback. Enable AJAX player with HWS Base Tools AJAX Navigation to keep it playing across page clicks.</p>
        </section>
        <form class="smp-podcast-playback-form" data-smp-playback-form>
            <section class="hpc-card">
                <div class="smp-podcast-setting-heading"><div><h3>Runtime</h3><p>Enable the player and choose its playback controls.</p></div><?php echo CoreUi::pill( $settings['enabled'] ? 'Enabled' : 'Disabled', $settings['enabled'] ? 'success' : 'warning' ); ?></div>
                <div class="smp-podcast-toggle-grid">
                    <?php $this->playback_toggle( 'enabled', 'Enable persistent podcast player', 'Renders one accessible media surface and fixed bottom control bar.', (bool) $settings['enabled'] ); ?>
                    <?php $this->playback_toggle( 'video_enabled', 'Enable inline episode video', 'Loads a real episode YouTube video inside the persistent media surface after a Watch click.', (bool) $settings['video_enabled'] ); ?>
                    <?php $this->playback_toggle( 'show_mode_switch', 'Show Audio / Video switch', 'Lets visitors switch formats for the same episode without leaving the current page.', (bool) $settings['show_mode_switch'] ); ?>
                    <?php $this->playback_toggle( 'sync_media_position', 'Keep position when switching formats', 'Carries the current timestamp between audio and video when both versions are available.', (bool) $settings['sync_media_position'] ); ?>
                    <?php $this->playback_toggle( 'media_session', 'Use browser Media Session controls', 'Adds lock-screen and hardware play, pause, seek, and metadata support.', (bool) $settings['media_session'] ); ?>
                    <?php $this->playback_toggle( 'remember_preferences', 'Remember speed and volume', 'Stores only playback rate and volume in local browser storage.', (bool) $settings['remember_preferences'] ); ?>
                </div>
            </section>

            <section class="hpc-card">
                <h3>AJAX player</h3>
                <?php $this->playback_toggle( 'ajax_player', 'Keep playing across page clicks', 'Keeps this player alive while HWS Base Tools loads the next page.', (bool) $settings['ajax_player'] ); ?>
                <p><a href="<?php echo esc_url( PlaybackSettings::navigation_settings_url() ); ?>">HWS Base Tools AJAX Navigation</a></p>
                <?php if ( ! PlaybackSettings::navigation_ready() ) : ?>
                    <p role="status">Requires AJAX Navigation in HWS Base Tools. Until it's on, the player stops when a page reloads.</p>
                    <p><a class="hpc-button" href="<?php echo esc_url( PlaybackSettings::navigation_settings_url() ); ?>">Open AJAX Navigation</a></p>
                <?php elseif ( $settings['ajax_player'] ) : ?>
                    <p role="status" style="color:#16733c">Ready: the player keeps playing across page clicks.</p>
                <?php endif; ?>
            </section>

            <section class="hpc-card">
                <h3>Player Controls</h3>
                <div class="smp-podcast-field-grid smp-podcast-skip-grid">
                    <label class="hpc-field"><span>Skip backward (seconds)</span><input type="number" name="skip_back" min="5" max="120" step="5" value="<?php echo (int) $settings['skip_back']; ?>"></label>
                    <label class="hpc-field"><span>Skip forward (seconds)</span><input type="number" name="skip_forward" min="5" max="120" step="5" value="<?php echo (int) $settings['skip_forward']; ?>"></label>
                </div>
                <div class="smp-podcast-toggle-grid">
                    <?php $this->playback_toggle( 'show_cover', 'Episode cover', 'Show the current episode artwork.', (bool) $settings['show_cover'] ); ?>
                    <?php $this->playback_toggle( 'show_skip', 'Skip controls', 'Show backward and forward buttons.', (bool) $settings['show_skip'] ); ?>
                    <?php $this->playback_toggle( 'show_rate', 'Playback speed', 'Show the playback-rate selector.', (bool) $settings['show_rate'] ); ?>
                    <?php $this->playback_toggle( 'show_volume', 'Volume controls', 'Show mute and volume controls.', (bool) $settings['show_volume'] ); ?>
                    <?php $this->playback_toggle( 'show_download', 'Download control', 'Use the direct media URL when one is available.', (bool) $settings['show_download'] ); ?>
                    <?php $this->playback_toggle( 'show_close', 'Close control', 'Allow listeners to stop and clear the active track.', (bool) $settings['show_close'] ); ?>
                </div>
            </section>

            <div class="hpc-actions smp-podcast-playback-actions">
                <?php echo DynamicButton::render( [ 'label' => 'Save Player Settings', 'class' => 'smp-podcast-save-playback' ] ); ?>
                <span data-smp-playback-status aria-live="polite"></span>
            </div>
        </form>
        <?php
    }

    private function playback_toggle( string $name, string $label, string $description, bool $enabled ): void {
        ?>
        <label class="smp-podcast-toggle">
            <input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1"<?php checked( $enabled ); ?>>
            <span><strong><?php echo esc_html( $label ); ?></strong><small><?php echo esc_html( $description ); ?></small></span>
        </label>
        <?php
    }

    private function render_snippets(): void {
        echo ( new SnippetsTableRenderer() )->render(
            Registries::snippets(),
            [
                'title' => 'Podcast Snippets',
                'description' => 'Each optional behavior has one saved switch, one implementation owner, and an executable status test.',
                'toggle_action' => 'smp_podcast_toggle_snippet',
                'test_action' => 'smp_podcast_test_snippet',
                'nonce' => wp_create_nonce( Config::NONCE_ACTION ),
                'nonce_field' => 'nonce',
                'categories' => [
                    'content' => 'Content',
                    'custom-fields' => 'Custom Fields',
                    'feeds' => 'Feeds',
                    'integrations' => 'Integrations',
                    'display' => 'Display',
                ],
            ]
        );
    }

    private function render_shortcodes(): void {
        $items = [];
        $post_id = $this->latest_content_id();
        foreach ( \SMP\Podcast\Frontend\Shortcodes::registry()->all() as $definition ) {
            $items[] = [
                'id' => $definition->id,
                'label' => $definition->label,
                'shortcode' => $definition->shortcode( (string) $post_id ),
                'description' => $definition->description,
                'test_method' => $definition->test_method,
                'source' => 'src/Frontend/ShortcodeCallbacks.php',
                'evaluate' => true,
            ];
        }
        echo ( new \Hexa\PluginCore\ShortcodeRegistry\ShortcodeDisplayRenderer() )->render(
            $items,
            [ 'title' => 'Podcast Shortcodes', 'description' => 'All 11 existing tags, registered through Core, with examples and live output tests.' ]
        );
    }

    private function render_operations(): void {
        echo '<section class="smp-podcast-intro"><h2>Podcast Operations</h2><p>Each operation discovers the current podcast content first, then processes one item per authenticated AJAX request with a live before-and-after report.</p></section>';
        $this->operation_card( 'default-host', 'Apply Default Host', 'Assigns the selected default profile only to podcast items whose Hosts field is empty. Existing hosts are never overwritten.' );
        $this->operation_card( 'audio', 'Synchronize Audio and PowerPress', 'Aligns the stored audio URL and PowerPress enclosure while preserving the existing serialized PowerPress settings line.' );
        $this->operation_card( 'migrate-urls', 'Migrate Legacy URL Fields', 'Copies the legacy YouTube ID field into the canonical grouped YouTube field only when the destination is empty.' );
    }

    private function render_integrations(): void {
        echo '<section class="smp-podcast-intro"><h2>Integrations</h2><p>Availability is detected at runtime. Optional integrations do not prevent the dashboard or unrelated podcast features from loading.</p></section><div class="hpc-stack">';
        foreach ( Dependencies::all() as $dependency ) {
            $active = ! empty( $dependency['active'] );
            $meta = CoreUi::pill( $active ? 'Active' : ( ! empty( $dependency['required'] ) ? 'Required' : 'Optional' ), $active ? 'success' : ( ! empty( $dependency['required'] ) ? 'danger' : 'warning' ) );
            echo CoreUi::collapsible( [ 'title' => (string) $dependency['label'], 'body_html' => '<p>' . esc_html( (string) $dependency['purpose'] ) . '</p>', 'meta_html' => $meta, 'open' => true, 'persist_key' => 'smp-podcast-integration-' . sanitize_key( (string) $dependency['label'] ) ] );
        }
        echo '</div>';
    }

    private function render_updates(): void {
        ( new \Hexa\PluginCore\PluginUpdates\UpdaterPanelRenderer( \SMP\Podcast\updater_config() ) )->render();
        ( new \Hexa\PluginCore\CorePackageUpdates\CorePackagePanelRenderer( \SMP\Podcast\core_package_config() ) )->render();
    }

    private function operation_card( string $operation, string $title, string $description ): void {
        $body = '<div class="smp-podcast-operation" data-smp-operation="' . esc_attr( $operation ) . '"><p>' . esc_html( $description ) . '</p><div class="hpc-actions">' . DynamicButton::render( [ 'label' => 'Run ' . $title, 'class' => 'smp-podcast-operation-run' ] ) . '<span data-smp-operation-status aria-live="polite"></span></div><div class="smp-podcast-operation-progress" hidden><progress max="1" value="0"></progress><span></span></div><div class="smp-podcast-operation-log" hidden aria-live="polite"></div></div>';
        echo CoreUi::collapsible( [ 'title' => $title, 'body_html' => $body, 'open' => false, 'persist_key' => 'smp-podcast-operation-' . $operation ] );
    }

    private function metric( string $label, string $value, string $note ): void {
        echo '<article><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong><small>' . esc_html( $note ) . '</small></article>';
    }

    private function recent_content(): void {
        $posts = get_posts( PodcastSettings::scoped_query_args( [ 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => 5, 'orderby' => 'modified', 'order' => 'DESC' ] ) );
        $body = '<div class="smp-podcast-recent">';
        foreach ( $posts as $post ) {
            $body .= '<div><div><strong>' . esc_html( get_the_title( $post ) ) . '</strong><code>' . esc_html( get_permalink( $post ) ) . '</code></div><a class="hpc-button secondary hpc-external" href="' . esc_url( get_edit_post_link( $post->ID, 'raw' ) ) . '" target="_blank" rel="noopener noreferrer">Edit</a></div>';
        }
        $body .= $posts ? '</div>' : '<p>No podcast content found.</p></div>';
        echo CoreUi::collapsible( [ 'title' => 'Recently Modified', 'body_html' => $body, 'open' => true, 'persist_key' => 'smp-podcast-recent' ] );
    }

    private function latest_content_id(): int {
        $ids = get_posts( PodcastSettings::scoped_query_args( [ 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'modified', 'order' => 'DESC' ] ) );
        return $ids ? (int) $ids[0] : 0;
    }

    private function content_count( string $status ): int {
        $query = new \WP_Query(
            PodcastSettings::scoped_query_args(
                [
                    'post_status' => $status,
                    'posts_per_page' => 1,
                    'fields' => 'ids',
                    'no_found_rows' => false,
                ]
            )
        );
        return (int) $query->found_posts;
    }

    private function tab_label( mixed $tab ): string {
        if ( is_object( $tab ) && method_exists( $tab, 'label' ) ) {
            return (string) $tab->label();
        }
        return is_scalar( $tab ) ? (string) $tab : 'Section';
    }

    private function is_dashboard_request(): bool {
        $page = isset( $_REQUEST['page'] ) && is_scalar( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['page'] ) ) : '';
        return in_array( $page, [ Config::SETTINGS_PAGE, Config::LEGACY_SETTINGS_PAGE ], true );
    }
}
