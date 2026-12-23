<?php
/** Adds source controls to the existing Hexa WP Core podcast options form. */

namespace SMP\Podcast\EpisodeSources;

/** Register the source selector and validate selections without moving existing fields. */
final class SourceSettings {
    public const KEY = 'field_smp_podcast_episode_source';

    /** Register the choice and any new source fields beside the untouched existing ones. */
    public static function extend( array $fields ): array {
        $choices = [];
        $additional = [];
        $selected = Registry::selected();
        foreach ( Registry::all() as $source ) {
            $choices[ $source->id() ] = $source->label();
            foreach ( $source->fields() as $field ) {
                if ( is_array( $field ) && isset( $field['key'], $field['name'], $field['type'] ) ) {
                    $additional[] = $field;
                }
            }
        }
        $selector = [
            'key' => self::KEY,
            'name' => Registry::FIELD,
            'label' => 'New episodes come from',
            'type' => 'select',
            'required' => 1,
            'choices' => $choices + [ $selected => $selected ],
            'default_value' => $selected,
        ];
        return array_merge( [ $selector ], $additional, $fields );
    }

    /** Namespace each map by provider so switching sources preserves all other maps. */
    public static function map_option( MappedSource $source, array $map ): string {
        return 'smp_core_podcast_integration_' . ( $source instanceof GoogleSheet ? 'google_sheet' : $source->id() ) . '_' . $map['id'] . '_columns';
    }

    /** Validate submitted headers before Core writes anything, ignoring inactive sources and unknown rows. */
    public static function submitted_maps( array $input ): array {
        $id = $input[ self::KEY ] ?? '';
        $source = is_string( $id ) ? ( Registry::all()[ $id ] ?? null ) : null;
        if ( ! $source instanceof MappedSource ) {
            return [];
        }

        $changes = [];
        foreach ( $source->column_maps() as $map ) {
            $option = self::map_option( $source, $map );
            if ( ! isset( $input[ $option ] ) || ! is_array( $input[ $option ] ) ) {
                continue;
            }
            $values = (array) get_option( $option, [] );
            foreach ( $map['columns'] as $key => $row ) {
                $raw = $input[ $option ][ $key ] ?? null;
                if ( ! is_string( $raw ) ) {
                    continue;
                }
                $value = sanitize_text_field( $raw );
                if ( '' === $value && ! empty( $row[2] ) ) {
                    wp_die( esc_html( 'Enter a column name for ' . $row[0] . '.' ), '', [ 'response' => 400, 'back_link' => true ] );
                }
                $values[ $key ] = $value;
            }
            $changes[ $option ] = $values;
        }
        return $changes;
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
