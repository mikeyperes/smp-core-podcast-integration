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
        $selector = [
            'key' => self::KEY,
            'name' => Registry::FIELD,
            'label' => 'Episode source',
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

    /** Defer readiness checks until rendering, after WordPress registers post types. */
    public static function describe( array $field ): array {
        $lines = [];
        foreach ( Registry::report()['sources'] as $row ) {
            $status = $row['ready'] ? 'Ready' : 'Not ready. ' . $row['reason'];
            $lines[] = '<strong>' . esc_html( $row['label'] ) . '</strong> (' . esc_html( $status ) . ') ' . esc_html( $row['description'] );
        }
        $field['instructions'] = implode( '<br>', $lines );
        return $field;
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
