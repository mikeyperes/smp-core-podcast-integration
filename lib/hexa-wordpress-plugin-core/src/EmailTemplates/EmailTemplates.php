<?php
/** Stores editable email templates and sends rendered, validated WordPress mail. */

declare( strict_types=1 );

namespace Hexa\PluginCore\EmailTemplates;

use InvalidArgumentException;

final class EmailTemplates {
    private array $templates = [];

    /** Set a separate WordPress option namespace for each plugin's templates. */
    public function __construct( private string $prefix ) {
        if ( ! preg_match( '/\A[a-z][a-z0-9_]{0,79}\z/D', $prefix ) ) {
            throw new InvalidArgumentException( 'Invalid email template prefix.' );
        }
    }

    /** Register a definition once so previews and live sends share its full schema. */
    public function add( EmailTemplate $template ): void {
        if ( isset( $this->templates[ $template->id ] ) ) {
            throw new InvalidArgumentException( 'Duplicate email template ID.' );
        }
        $this->templates[ $template->id ] = $template;
    }

    /** List registered definitions for the host's editor. */
    public function all(): array {
        return $this->templates;
    }

    /** Load the template definition or reject an unknown identifier. */
    public function definition( string $id ): EmailTemplate {
        return $this->templates[ $id ] ?? throw new InvalidArgumentException( 'Unknown email template.' );
    }

    /** Combine editable values with defaults, including fields added by later releases. */
    public function fields( string $id ): array {
        $template = $this->definition( $id );
        $saved    = get_option( $this->option( $id ), [] );

        return $this->sanitize( array_replace( $template->defaults, (array) $saved ) );
    }

    /** Save only defined fields and accept WordPress's unchanged-value result. */
    public function save( string $id, array $fields ): bool {
        $this->definition( $id );
        $fields = $this->sanitize( $fields );
        $option = $this->option( $id );

        return get_option( $option ) === $fields || update_option( $option, $fields, false );
    }

    /** Render a template against host data, using a draft when previewing editor changes. */
    public function render( string $id, array $data, ?array $draft = null ): array {
        $template = $this->definition( $id );
        $fields   = null === $draft ? $this->fields( $id ) : $this->sanitize( $draft );

        foreach ( $fields as $field => $value ) {
            $html = in_array( $field, [ 'body', 'signature' ], true );
            $value = $template->expand( $value, $data, $html );
            $fields[ $field ] = $html ? wp_kses_post( wpautop( $value ) ) : $this->header_line( $value );
        }
        return $fields;
    }

    /** Send the live message to its rendered To address. */
    public function send( string $id, array $data ): bool {
        $message = $this->render( $id, $data );

        return $this->deliver( $message, $message['to'] );
    }

    /** Send sample data only to the server-selected recipient, even with an unsaved To field. */
    public function send_test( string $id, string $recipient, array $draft ): bool {
        $message = $this->render( $id, $this->definition( $id )->samples, $draft );
        $message['subject'] = '[Test] ' . $message['subject'];

        return $this->deliver( $message, $recipient );
    }

    /** Create one safe HTML message with validated sender, recipient, and reply address. */
    private function deliver( array $message, string $to ): bool {
        $from  = $this->mailbox( $message['from'] );
        $reply = '' === $message['reply_to'] ? '' : $this->mailbox( $message['reply_to'] );
        $to    = $this->mailbox( $to );
        if ( null === $from || null === $reply || null === $to || '' === $message['subject'] ) {
            return false;
        }
        $headers = [ 'Content-Type: text/html; charset=UTF-8', 'From: ' . $from ];
        if ( '' !== $reply ) {
            $headers[] = 'Reply-To: ' . $reply;
        }

        $body = $message['body'] . $message['signature'];
        $plain = self::plain_text( $body );
        // Pair the alternative with this one message, including when WordPress reuses its mailer.
        $add_alternative = static function ( $mailer ) use ( $message, $plain ): void {
            if ( $mailer->Subject === $message['subject'] ) {
                $mailer->AltBody = $plain;
            }
        };
        add_action( 'phpmailer_init', $add_alternative );
        try {
            return wp_mail( [ $to ], $message['subject'], $body, $headers );
        } finally {
            remove_action( 'phpmailer_init', $add_alternative );
        }
    }

    /** Preserve paragraph boundaries and destinations in the plain-text MIME alternative. */
    public static function plain_text( string $html ): string {
        $html = preg_replace_callback(
            '~<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)</a>~is',
            static function ( array $link ): string {
                $label = trim( wp_strip_all_tags( $link[3] ) );
                return $label === '' || $label === $link[2] ? $link[2] : $label . ' (' . $link[2] . ')';
            },
            $html
        ) ?? $html;
        $html = preg_replace( '~<br\s*/?>|</(?:p|div|li|tr|h[1-6])\s*>~i', "\n", $html ) ?? $html;
        $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        return trim( preg_replace( '~\h*\n(?:\h*\n){2,}~u', "\n\n", $text ) ?? $text );
    }

    /** Accept a single mailbox with an optional display name and reject header delimiters. */
    private function mailbox( string $value ): ?string {
        if ( preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
            return null;
        }
        $address = $value;
        if ( preg_match( '/\A([^<>]+)\s*<([^<>]+)>\z/uD', $value, $parts ) ) {
            $address = $parts[2];
        }

        return is_email( $address ) ? $value : null;
    }

    /** Normalize supported fields without stripping the template's HTML or placeholders. */
    private function sanitize( array $fields ): array {
        $clean = [];
        foreach ( EmailTemplate::FIELDS as $field ) {
            $value = $fields[ $field ] ?? '';
            $value = is_string( $value ) ? $value : '';
            $clean[ $field ] = in_array( $field, [ 'body', 'signature' ], true )
                ? wp_kses_post( $value )
                : $this->header_line( $value );
        }
        return $clean;
    }

    /** Keep subject and address input on one line before WordPress builds headers. */
    private function header_line( string $value ): string {
        return trim( preg_replace( '/[\x00-\x1f\x7f]+/', ' ', wp_check_invalid_utf8( $value ) ) ?? '' );
    }

    /** Keep updates to different templates independent. */
    private function option( string $id ): string {
        return $this->prefix . '_email_template_' . $id;
    }
}
