<?php
/** Defines a host email template and its scoped sample placeholders. */

declare( strict_types=1 );

namespace Hexa\PluginCore\EmailTemplates;

use InvalidArgumentException;

final class EmailTemplate {
    public const FIELDS = [ 'from', 'to', 'reply_to', 'subject', 'body', 'signature' ];

    /** Keep mail placeholders local to this template and provide sample values for preview. */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly array $defaults,
        public readonly array $samples,
        public readonly array $html_shortcodes = []
    ) {
        if ( ! preg_match( '/\A[a-z][a-z0-9_]{0,79}\z/D', $id ) || '' === $label ) {
            throw new InvalidArgumentException( 'Email templates need a valid ID and a label.' );
        }
        if ( array_diff( $html_shortcodes, array_keys( $samples ) ) ) {
            throw new InvalidArgumentException( 'HTML shortcodes must have registered sample values.' );
        }
        foreach ( $samples as $name => $sample ) {
            if ( ! is_string( $name ) || ! preg_match( '/\A[a-z][a-z0-9_]{0,79}\z/D', $name ) || ! is_string( $sample ) ) {
                throw new InvalidArgumentException( 'Email placeholders need a valid name and a sample string.' );
            }
        }
    }

    /** Expand registered placeholders in one pass, escaping data before HTML interpolation. */
    public function expand( string $text, array $data, bool $html = false ): string {
        $replacements = [];
        foreach ( $this->samples as $name => $sample ) {
            $value = $data[ $name ] ?? '';
            $value = is_scalar( $value ) ? (string) $value : '';
            $is_fragment = in_array( $name, $this->html_shortcodes, true );
            $replacements[ '[' . $name . ']' ] = $html
                ? ( $is_fragment ? wp_kses_post( $value ) : esc_html( $value ) )
                : ( $is_fragment ? wp_strip_all_tags( $value, true ) : $value );
        }
        return strtr( $text, $replacements );
    }
}
