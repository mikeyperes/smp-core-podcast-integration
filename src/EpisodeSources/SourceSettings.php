<?php
/** Adds source controls to the existing Hexa WP Core podcast options form. */

namespace SMP\Podcast\EpisodeSources;

/** Decorate existing fields in place and let extensions supply new Core fields. */
final class SourceSettings {
    public const KEY = 'field_smp_podcast_episode_source';

    /** Insert one select and source-owned fields without regrouping legacy options. */
    public static function extend( array $fields ): array {
        $choices = [];
        $additional = [];
        $owners = [];
        $selected = Registry::selected();
        foreach ( Registry::all() as $source ) {
            $id = $source->id();
            $choices[ $id ] = $source->label();
            foreach ( $source->fields() as $field ) {
                if ( is_string( $field ) ) {
                    $owners[ $field ] = $id;
                } elseif ( is_array( $field ) && isset( $field['key'], $field['name'], $field['type'] ) ) {
                    $owners[ $field['key'] ] = $id;
                    $additional[] = $field;
                }
            }
        }
        if ( ! isset( $choices[ $selected ] ) ) {
            $choices[ $selected ] = $selected . ' (source unavailable)';
        }
        // The existing New episode message now holds the comparison for every source.
        unset( $owners[ Website::MESSAGE_KEY ] );
        $selector = [
            'key' => self::KEY,
            'name' => Registry::FIELD,
            'label' => 'Where new episodes come from',
            'instructions' => 'Pick the one place new episodes are created. The episode pages and the podcast feed are built from the episodes saved in WordPress.',
            'type' => 'select',
            'required' => 1,
            'choices' => $choices,
            'default_value' => $selected,
        ];
        return array_merge( [ $selector ], self::decorate( array_merge( $additional, $fields ), $owners, $selected ) );
    }

    /** Core message fields omit their wrapper, so mark the message contents instead. */
    private static function decorate( array $fields, array $owners, string $selected ): array {
        foreach ( $fields as &$field ) {
            if ( ! empty( $field['sub_fields'] ) ) {
                $field['sub_fields'] = self::decorate( $field['sub_fields'], $owners, $selected );
            }
            $id = $owners[ $field['key'] ] ?? null;
            if ( null === $id ) {
                continue;
            }
            $classes = 'smp-source-setting smp-source-' . $id . ( $selected === $id ? '' : ' hidden' );
            if ( 'message' === $field['type'] ) {
                $field['message'] = '<div class="' . esc_attr( $classes ) . '">' . $field['message'] . '</div>';
            } else {
                $field['wrapper']['class'] = trim( ( $field['wrapper']['class'] ?? '' ) . ' ' . $classes );
            }
        }
        return $fields;
    }

    /** Build the comparison after WordPress has registered the available editors. */
    public static function describe( array $field ): array {
        $selected = Registry::selected();
        $sources = Registry::all();
        $blocks = [];
        foreach ( [ Website::ID => $sources[ Website::ID ] ] + $sources as $source ) {
            $id = $source->id();
            $state = $selected === $id ? 'In use now' : 'Not in use';
            $reason = $source->unavailable_reason();
            $html = '<h4>' . esc_html( $source->label() ) . ' (' . $state . ')</h4>';
            $html .= self::row( 'What it is', $source->description() );
            if ( method_exists( $source, 'settings_rows' ) && is_callable( [ $source, 'settings_rows' ] ) ) {
                foreach ( $source->settings_rows() as $label => $text ) {
                    if ( is_array( $text ) ) {
                        $html .= '<p><strong>' . esc_html( $label ) . ':</strong></p>';
                        foreach ( $text as $item => $detail ) {
                            $html .= self::row( $item, $detail );
                        }
                    } else {
                        $html .= self::row( $label, $text );
                    }
                }
            }
            $html .= self::row( 'Status', null === $reason ? 'Ready' : 'Not ready. ' . $reason );
            if ( Website::ID === $id ) {
                $html .= $field['message'];
            }
            $blocks[] = '<div>' . $html . '</div>';
        }
        $field['message'] = implode( '', $blocks );
        return $field;
    }

    /** Keep provider labels and explanations plain text inside the Core message. */
    private static function row( string $label, string $text ): string {
        return '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $text ) . '</p>';
    }

    /** Reject unknown submitted IDs while preserving a previously selected offline provider. */
    public static function validate( mixed $valid, mixed $value ): mixed {
        if ( true !== $valid ) {
            return $valid;
        }
        return is_string( $value ) && ( isset( Registry::all()[ $value ] ) || Registry::selected() === $value )
            ? true : 'Choose a registered episode source.';
    }
}
