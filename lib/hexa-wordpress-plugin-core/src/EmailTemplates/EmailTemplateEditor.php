<?php
/** Adds an embeddable template editor with protected AJAX preview, save, and test send. */

declare( strict_types=1 );

namespace Hexa\PluginCore\EmailTemplates;

use Closure;
use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpAdminComponents\CoreUi;
use WP_Error;

final class EmailTemplateEditor {
    private string $action;

    /** Accept the host's capability and optional server-owned test-recipient policy. */
    public function __construct(
        private EmailTemplates $templates,
        string $prefix,
        private string $capability,
        private ?Closure $test_recipient = null
    ) {
        $this->action = $prefix . '_email_template';
    }

    /** Register one authenticated operation with the Core capability and nonce guard. */
    public function register(): void {
        AjaxActionRegistry::create( [
            'capability'   => $this->capability,
            'nonce_action' => $this->action,
        ] )->register( [ $this->action => [ $this, 'handle' ] ] );
    }

    /** Route editor operations without running live shortcodes or accepting a test address from the request. */
    public function handle( AjaxRequest $request ): array|WP_Error {
        $id = $request->key( 'template', '', 'post' );
        if ( ! isset( $this->templates->all()[ $id ] ) ) {
            return new WP_Error( 'template_unknown', __( 'This email template does not exist.', 'hexa-plugin-core' ) );
        }

        $fields = $request->raw( 'fields', [], 'post' );
        if ( ! is_array( $fields ) || array_diff( EmailTemplate::FIELDS, array_keys( $fields ) ) ) {
            return new WP_Error( 'template_invalid', __( 'Send all email template fields.', 'hexa-plugin-core' ) );
        }

        return match ( $request->key( 'operation', '', 'post' ) ) {
            'preview' => [ 'message' => $this->templates->render( $id, $this->templates->definition( $id )->samples, $fields ) ],
            'save'    => $this->templates->save( $id, $fields )
                ? [ 'status' => __( 'Template saved.', 'hexa-plugin-core' ) ]
                : new WP_Error( 'template_save', __( 'The template could not be saved.', 'hexa-plugin-core' ) ),
            'test'    => $this->send_test( $id, $fields ),
            default   => new WP_Error( 'operation_unknown', __( 'Unknown email editor operation.', 'hexa-plugin-core' ) ),
        };
    }

    /** Render template cards and the scoped script only on the host's selected tab. */
    public function render(): string {
        if ( ! current_user_can( $this->capability ) ) {
            return '';
        }

        $id   = wp_unique_id( 'hexa-email-templates-' );
        $html = '<div id="' . esc_attr( $id ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">';
        foreach ( $this->templates->all() as $template ) {
            $html .= CoreUi::card( [
                'title'     => $template->label,
                'body_html' => $this->form( $template ),
            ] );
        }

        return $html . '</div>' . $this->script( $id );
    }

    /** Resolve the test address from server-side policy or the signed-in editor's account. */
    private function send_test( string $id, array $fields ): array|WP_Error {
        $recipient = null === $this->test_recipient ? wp_get_current_user()->user_email : ( $this->test_recipient )();
        if ( is_string( $recipient ) && is_email( $recipient ) && $this->templates->send_test( $id, $recipient, $fields ) ) {
            return [ 'status' => sprintf( __( 'Test email accepted for %s.', 'hexa-plugin-core' ), $recipient ) ];
        }

        return new WP_Error( 'template_test', __( 'The test email could not be sent. Check the sender and test address.', 'hexa-plugin-core' ) );
    }

    /** Render accessible inputs with the exact field names expected by the AJAX handler. */
    private function form( EmailTemplate $template ): string {
        $labels = [
            'from'      => __( 'From', 'hexa-plugin-core' ),
            'to'        => __( 'To', 'hexa-plugin-core' ),
            'reply_to'  => __( 'Reply-to', 'hexa-plugin-core' ),
            'subject'   => __( 'Subject', 'hexa-plugin-core' ),
            'body'      => __( 'Body', 'hexa-plugin-core' ),
            'signature' => __( 'Signature', 'hexa-plugin-core' ),
        ];
        $html = '<form method="post"><input type="hidden" name="action" value="' . esc_attr( $this->action ) . '">'
            . '<input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( $this->action ) ) . '">'
            . '<input type="hidden" name="template" value="' . esc_attr( $template->id ) . '">';
        foreach ( $this->templates->fields( $template->id ) as $field => $value ) {
            $name = 'fields[' . esc_attr( $field ) . ']';
            $html .= '<p><label><strong>' . esc_html( $labels[ $field ] ) . '</strong><br>';
            $html .= in_array( $field, [ 'body', 'signature' ], true )
                ? '<textarea class="large-text code" rows="' . ( 'body' === $field ? '8' : '3' ) . '" name="' . $name . '">' . esc_textarea( $value ) . '</textarea>'
                : '<input class="large-text" type="text" name="' . $name . '" value="' . esc_attr( $value ) . '">';
            $html .= '</label></p>';
        }

        if ( [] !== $template->samples ) {
            $html .= '<p>' . esc_html__( 'Available shortcodes', 'hexa-plugin-core' ) . ' <code>'
                . esc_html( '[' . implode( '] [', array_keys( $template->samples ) ) . ']' ) . '</code></p>';
        }
        $html .= '<p><button type="submit" class="button button-primary" value="save">' . esc_html__( 'Save template', 'hexa-plugin-core' ) . '</button> '
            . '<button type="submit" class="button" value="preview">' . esc_html__( 'Preview', 'hexa-plugin-core' ) . '</button> '
            . '<button type="submit" class="button" value="test">' . esc_html__( 'Send me a test', 'hexa-plugin-core' ) . '</button></p>'
            . '<p role="status" data-email-status></p><div hidden data-email-preview><p data-email-headers></p>'
            . '<iframe class="large-text" sandbox title="' . esc_attr__( 'Sample email body', 'hexa-plugin-core' ) . '"></iframe></div></form>';

        return $html;
    }

    /** Isolate the sample HTML and prevent concurrent requests from overwriting editor feedback. */
    private function script( string $id ): string {
        $script = <<<'JS'
(() => {
    const editor = document.getElementById(__EDITOR__);
    if (!editor) return;

    editor.addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.target;
        const buttons = [...form.querySelectorAll('button')];
        const status = form.querySelector('[data-email-status]');
        const data = new FormData(form);
        data.set('operation', event.submitter?.value || 'save');
        buttons.forEach(button => { button.disabled = true; });
        status.textContent = '';

        try {
            const response = await fetch(editor.dataset.ajax, {method: 'POST', body: data, credentials: 'same-origin'});
            const payload = await response.json();
            if (!payload.success) throw new Error(payload.data?.message || form.dataset.failure);
            const preview = form.querySelector('[data-email-preview]');
            if (payload.data.message) {
                const mail = payload.data.message;
                preview.querySelector('[data-email-headers]').textContent =
                    Object.entries({'From': mail.from, 'To': mail.to, 'Reply-To': mail.reply_to, 'Subject': mail.subject})
                        .filter(([, value]) => value).map(([label, value]) => label + ': ' + value).join(' · ');
                preview.querySelector('iframe').srcdoc =
                    '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src https:">' +
                    '<meta name="referrer" content="no-referrer">' + mail.body + mail.signature;
                preview.hidden = false;
            }
            status.textContent = payload.data.status || form.dataset.ready;
        } catch (error) {
            status.textContent = error.message || form.dataset.failure;
        } finally {
            buttons.forEach(button => { button.disabled = false; });
        }
    });

    editor.querySelectorAll('form').forEach(form => {
        form.dataset.ready = __READY__;
        form.dataset.failure = __FAILURE__;
    });
})();
JS;
        $script = strtr( $script, [
            '__EDITOR__'  => wp_json_encode( $id ),
            '__READY__'   => wp_json_encode( __( 'Sample preview ready.', 'hexa-plugin-core' ) ),
            '__FAILURE__' => wp_json_encode( __( 'The email editor request failed.', 'hexa-plugin-core' ) ),
        ] );

        return '<script>' . $script . '</script>';
    }
}
