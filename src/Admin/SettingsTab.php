<?php
/** Draws and saves the Podcast Settings tab. */

namespace SMP\Podcast\Admin;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\Fields\Field;
use Hexa\PluginCore\Fields\FieldGroups;
use Hexa\PluginCore\Fields\Form;
use Hexa\PluginCore\Fields\Hooks;
use Hexa\PluginCore\Fields\Renderer;
use Hexa\PluginCore\Fields\Storage;
use Hexa\PluginCore\Fields\Values;
use Hexa\PluginCore\WpAdminComponents\CoreUi;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use SMP\Podcast\Config;
use SMP\Podcast\EpisodeSources\EpisodeSource;
use SMP\Podcast\EpisodeSources\GoogleSheet;
use SMP\Podcast\EpisodeSources\MappedSource;
use SMP\Podcast\EpisodeSources\Registry;
use SMP\Podcast\EpisodeSources\SourceSettings;
use SMP\Podcast\Fields\PodcastOptionsFieldGroup;
use SMP\Podcast\Settings\PodcastSettings;

/** Arranges the existing option fields in three cards under one Save button. */
final class SettingsTab implements ModuleInterface {
    private const SAVE = 'smp_podcast_settings_save';
    private const STORAGE = 'smp_podcast_storage';
    private const HOST_KEY = 'field_6848b7b0373d3';
    private const LINKS_KEY = 'field_68490cabe8089';

    /** @var array<string,array{field:array<string,mixed>,value:mixed,input:string,depth:int}> */
    private array $fields = [];

    /** Save before WordPress prints the page, so the redirect can still be sent. */
    public function register(): void {
        add_action( 'admin_init', [ $this, 'save' ], 5 );
    }

    /** Store fields through Core, then the storage choice, and return to the tab. */
    public function save(): void {
        // Summary: scope the shared Core nonce to the podcast settings form.
        // Issue: other Core editors also issue a valid Fields nonce.
        // Solution: verify this form's own action before accepting its fields.
        if ( empty( $_POST[ self::SAVE ] ) ) {
            return;
        }
        check_admin_referer( self::SAVE );
        if ( ! Renderer::verify() || ! current_user_can( Config::CAPABILITY ) ) {
            wp_die( 'You do not have permission to manage podcast settings.', 403 );
        }

        $group = $this->group();
        if ( $group ) {
            // Core validates every value first and stops here, before anything is stored.
            $context = Storage::context( PodcastSettings::OPTIONS_POST_ID );
            $input = Renderer::posted();
            Form::save( [ $group ], $context, $input );
            Hooks::action( 'save_post', Storage::acf_id( $context ) );
        }
        $storage = $_POST[ self::STORAGE ] ?? '';
        PodcastSettings::save_content_type( is_string( $storage ) ? sanitize_key( wp_unslash( $storage ) ) : '' );

        wp_safe_redirect( $this->url( [ 'updated' => '1' ] ) );
        exit;
    }

    /** Print all three cards in one form for direct and AJAX tab visits. */
    public function render(): void {
        $this->load();
        echo '<form method="post" action="' . esc_url( $this->url() ) . '" class="smp-settings" autocomplete="off">';
        wp_nonce_field( self::SAVE, '_wpnonce', false );
        Renderer::nonce( true );
        echo '<input type="hidden" name="' . esc_attr( self::SAVE ) . '" value="1">';
        echo CoreUi::card( [ 'title' => 'Episodes', 'body_html' => $this->sources() . $this->storage() ] );
        if ( $this->fields ) {
            echo CoreUi::card( [ 'title' => 'Host', 'body_html' => $this->host() ] );
            echo $this->links();
        }
        $saved = isset( $_GET['updated'] ) ? CoreUi::pill( 'Saved', 'success' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '<div class="smp-settings-save" role="status">' . $saved . '<button type="submit" class="hpc-button">Save</button></div></form>';
    }

    /** Offer one card per registered source, and only the chosen source's fields. */
    private function sources(): string {
        if ( ! isset( $this->fields[ SourceSettings::KEY ] ) ) {
            return '';
        }
        $selected = Registry::selected();
        $cards = '';
        $panels = '';
        foreach ( Registry::all() as $id => $source ) {
            $reason = $source->unavailable_reason();
            $badge = $this->readiness( $reason );
            if ( $source instanceof GoogleSheet ) {
                $badge = '<span data-smp-readiness>' . $badge . '</span>';
            }
            $cards .= $this->choice( $this->fields[ SourceSettings::KEY ]['input'], $id, $source->label(), $source->description(), $selected === $id, $badge );
            $panels .= $this->source_panel( $source, $reason, $selected === $id );
        }
        // A disabled provider stays selected, so saving the tab cannot switch sources by accident.
        if ( ! isset( Registry::all()[ $selected ] ) ) {
            $cards .= $this->choice( $this->fields[ SourceSettings::KEY ]['input'], $selected, $selected, 'Source plugin is off', true, $this->readiness( 'Turn on its plugin.' ) );
        }
        return $this->choices( 'New episodes come from', $cards, 'data-smp-sources' ) . $panels;
    }

    /**
     * Group one source's fields. A disabled fieldset is never submitted, so the
     * other sources keep their stored values.
     */
    private function source_panel( EpisodeSource $source, ?string $reason, bool $active ): string {
        $id = $source->id();
        $maps = $source instanceof MappedSource ? $source->column_maps() : [];
        $main = null === $reason ? '' : '<p class="smp-settings-note">' . esc_html( $reason ) . '</p>';
        if ( $source instanceof GoogleSheet ) {
            $main = '<div class="smp-settings-note" data-smp-reason>' . esc_html( (string) $reason ) . '</div>'
                . '<template data-smp-pill="ready">' . CoreUi::pill( 'Ready', 'success' ) . '</template>'
                . '<template data-smp-pill="setup">' . CoreUi::pill( 'Setup needed', 'warning' ) . '</template>';
        }
        if ( $source instanceof \SMP\Podcast\Importer\Source ) {
            $main .= ScanPanel::render( $source );
        }
        $advanced = '';
        foreach ( $source->fields() as $definition ) {
            $key = is_array( $definition ) ? (string) ( $definition['key'] ?? '' ) : $definition;
            $html = $this->field( $key );
            if ( '' !== $html && isset( $maps[ $key ] ) ) {
                $list = $maps[ $key ];
                $sheet = $source instanceof GoogleSheet;
                $marker = $sheet ? ' data-smp-sheet="' . esc_attr( $list['id'] ) . '"' : '';
                $steps = $sheet ? '<ol class="smp-share-steps"><li>Open the sheet, click Share.</li>'
                    . '<li>Set General access to: Anyone with the link, Viewer.</li>'
                    . '<li>Paste the sheet link here.</li></ol>' : '';
                // Core supplies the new-tab attributes and arrow. The field supplies the live URL.
                if ( $sheet ) {
                    $html .= '<template data-smp-link-template>' . CoreUi::external_link( '', '', 'smp-sheet-link' ) . '</template>';
                }
                $check = $sheet ? DynamicButton::render( [
                    'label' => 'Check again',
                    'working_label' => 'Checking…',
                    'class' => 'hpc-button secondary',
                    'disabled' => true,
                    'attrs' => [ 'data-smp-check-sheet' => true ],
                    'render_assets' => false, // The dashboard loads Core buttons for direct and AJAX tabs.
                ] ) . '<div role="status" aria-atomic="true"><div data-smp-count></div><div data-smp-check-status></div></div>' : '';
                $html = '<div class="smp-mapped-field"' . $marker . '>' . $steps . $html . $check . $this->columns( $list, $sheet ) . '</div>';
            }
            if ( ! empty( $this->fields[ $key ]['field']['advanced'] ) ) {
                $advanced .= $html;
            } else {
                $main .= $html;
            }
        }
        if ( '' !== $advanced ) {
            $advanced = CoreUi::detail_card( [ 'title' => 'Advanced', 'variant' => 'subtle', 'body_html' => '<div class="smp-settings-grid">' . $advanced . '</div>' ] );
        }
        return '<fieldset class="smp-settings-source" data-smp-source="' . esc_attr( $id ) . '"' . ( $active ? '' : ' hidden disabled' ) . '>'
            . '<div class="smp-settings-grid">' . $main . '</div>' . $advanced . '</fieldset>';
    }

    /** Render the source's exact column names without creating any form values. */
    private function columns( array $list, bool $sheet ): string {
        // Summary: show the provider's fixed first-row names as text.
        // Issue: header inputs suggested that an administrator could change the import contract.
        // Solution: only the sheet link is editable, and checks decorate these read-only rows.
        // Summary: keep the requirement visible independently of the live result.
        // Issue: resetting the old result removed the Required pill until a public response arrived.
        // Solution: render the requirement once and update only the leading mark on each check.
        $mark = $sheet ? '<span data-smp-result role="img" aria-label="Unchecked">⚪</span>' : '';
        $body = '';
        foreach ( $list['columns'] as $name => $required ) {
            $body .= '<li class="smp-column">' . $mark . '<span data-smp-name>' . esc_html( $name ) . '</span>'
                . ( isset( $list['aliases'][ $name ] ) ? ' or ' . esc_html( $list['aliases'][ $name ] ) : '' )
                . ( $required && $sheet ? CoreUi::pill( 'Required', 'warning' ) : '' ) . '</li>';
        }
        return CoreUi::collapsible( [
            'title' => $list['title'],
            'open' => $sheet,
            'body_html' => '<ul class="smp-columns">' . $body . '</ul>',
            'query_state' => false,
        ] );
    }

    /** Offer both storage choices with a warning the script shows on a change. */
    private function storage(): string {
        $current = PodcastSettings::content_type();
        $cards = $this->choice( self::STORAGE, 'post', 'Posts', 'Episodes are regular posts', 'post' === $current )
            . $this->choice( self::STORAGE, 'episode', 'Episodes section', 'Separate from posts and articles', 'episode' === $current );
        return $this->choices( 'Episodes are stored as', $cards, 'data-smp-storage' )
            . '<p class="smp-settings-warning" data-smp-storage-warning role="status" hidden>Existing episodes will not be moved.</p>';
    }

    /** Show the host in use above the picker that sets it. */
    private function host(): string {
        $id = PodcastSettings::default_host_id();
        $current = $id
            ? get_the_post_thumbnail( $id, 'thumbnail' ) . '<strong>' . esc_html( get_the_title( $id ) ) . '</strong>'
            : CoreUi::pill( 'Not set' );
        return '<div class="smp-settings-grid"><div class="hexa-field"><span class="hexa-field-label">Default host</span><div class="smp-settings-host">' . $current . '</div></div>'
            . $this->field( self::HOST_KEY ) . '</div>';
    }

    /** List each platform once in a closed card with a count of real links. */
    private function links(): string {
        // Summary: shows one input for each platform's saved link.
        // Issue: Listen Notes is defined twice with one storage name, so the second input overwrote an edit made in the first.
        // Solution: keep the last definition per name, the one whose value was already stored last. Both definitions stay registered.
        // Test: "each platform link has one input" in tests/run.php.
        $platforms = array_column( (array) ( $this->fields[ self::LINKS_KEY ]['field']['sub_fields'] ?? [] ), 'key', 'name' );
        $inputs = '';
        $added = 0;
        foreach ( $platforms as $key ) {
            $inputs .= $this->field( $key );
            $added += PodcastSettings::is_link( $this->fields[ $key ]['value'] ?? '' ) ? 1 : 0;
        }
        return CoreUi::collapsible(
            [
                'title' => 'Podcast links',
                'meta_html' => CoreUi::pill( $added . ' of ' . count( $platforms ) . ' added' ),
                'body_html' => '<div class="smp-settings-grid">' . $inputs . '</div>',
                'query_state' => false,
            ]
        );
    }

    /** Wrap a stack of choice cards in a named group for screen readers. */
    private function choices( string $label, string $cards, string $marker ): string {
        return '<fieldset class="smp-choices" ' . $marker . '><legend>' . esc_html( $label ) . '</legend><div class="smp-settings-grid">' . $cards . '</div></fieldset>';
    }

    /** Build one clickable card around a native radio button. */
    private function choice( string $name, string $value, string $title, string $line, bool $checked, string $pill = '' ): string {
        return '<label class="smp-choice"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '>'
            . '<span class="smp-choice-text"><strong>' . esc_html( $title ) . '</strong><span>' . esc_html( $line ) . '</span></span>' . $pill . '</label>';
    }

    /** Show readiness as a pill with the reason as its tooltip. */
    private function readiness( ?string $reason ): string {
        return null === $reason
            ? CoreUi::pill( 'Ready', 'success' )
            : '<span title="' . esc_attr( $reason ) . '">' . CoreUi::pill( 'Setup needed', 'warning' ) . '</span>';
    }

    /** Render one loaded field through Core with its normal input name. */
    private function field( string $key ): string {
        if ( ! isset( $this->fields[ $key ] ) ) {
            return '';
        }
        $item = $this->fields[ $key ];
        ob_start();
        Renderer::field( $item['field'], $item['value'], $item['input'], $item['depth'] );
        return (string) ob_get_clean();
    }

    /** Index fields and their children by key, so each can be placed in any card. */
    private function load(): void {
        $this->fields = [];
        $context = Storage::context( PodcastSettings::OPTIONS_POST_ID );
        foreach ( (array) ( $this->group()['fields'] ?? [] ) as $field ) {
            $value = Values::load( $context, $field, (string) $field['name'], true );
            $input = Renderer::INPUT . '[' . $field['key'] . ']';
            $this->add( $field, $value, $input, 0 );
            if ( 'group' === $field['type'] ) {
                foreach ( (array) ( $field['sub_fields'] ?? [] ) as $child ) {
                    $this->add( $child, $value[ $child['key'] ] ?? null, $input . '[' . $child['key'] . ']', 1 );
                }
            }
        }
    }

    /** Keep one field unless a Core prepare_field hook hides it. */
    private function add( array $field, mixed $value, string $input, int $depth ): void {
        $field = Hooks::field_filter( 'prepare_field', $field, $field );
        if ( is_array( $field ) ) {
            $this->fields[ $field['key'] ] = compact( 'field', 'value', 'input', 'depth' );
        }
    }

    /** Return the option group, or null when Core or the group is switched off. */
    private function group(): ?array {
        return Field::available() ? FieldGroups::get_group( PodcastOptionsFieldGroup::GROUP_KEY ) : null;
    }

    /** Build this tab's address. */
    private function url( array $args = [] ): string {
        return add_query_arg( [ 'page' => Config::SETTINGS_PAGE, 'tab' => 'settings' ] + $args, admin_url( 'options-general.php' ) );
    }
}
