<?php
/** Exercises template registration, storage, sample rendering, and test-recipient isolation. */

declare( strict_types=1 );

use Hexa\PluginCore\EmailTemplates\EmailTemplate;
use Hexa\PluginCore\EmailTemplates\EmailTemplateEditor;
use Hexa\PluginCore\EmailTemplates\EmailTemplates;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;

require_once dirname( __DIR__ ) . '/bootstrap.php';
hexa_plugin_core_register_package( 'test-email-templates', dirname( __DIR__ ) );
HexaPluginCorePackageRegistry::resolve();

/** WordPress error value used by guarded admin operations. */
final class WP_Error {
    /** Retain the error identifier for assertions. */
    public function __construct( public string $code, public string $message ) {}
}

/** Capture the registered WordPress AJAX callback. */
function add_action( string $name, callable $callback ): void { $GLOBALS['hooks'][ $name ] = $callback; }

/** Remove only the callback owned by the current send. */
function remove_action( string $name, callable $callback ): void {
    if ( ( $GLOBALS['hooks'][ $name ] ?? null ) === $callback ) {
        unset( $GLOBALS['hooks'][ $name ] );
    }
}

/** Strip HTML while preserving readable alternative text. */
function wp_strip_all_tags( string $value, bool $remove_breaks = false ): string {
    $value = strip_tags( $value );
    return trim( $remove_breaks ? preg_replace( '/[\r\n\t ]+/', ' ', $value ) : $value );
}

/** Read an isolated per-test settings store. */
function get_option( string $key, mixed $default = false ): mixed { return $GLOBALS['options'][ $key ] ?? $default; }

/** Simulate WordPress returning false for no settings change. */
function update_option( string $key, mixed $value, bool $autoload ): bool {
    if ( $value === get_option( $key ) ) {
        return false;
    }
    $GLOBALS['options'][ $key ] = $value;
    return true;
}

/** Capture the generated message without sending email. */
function wp_mail( string|array $to, string $subject, string $body, array $headers ): bool {
    $mailer = (object) [ 'Subject' => $subject, 'AltBody' => '' ];
    if ( isset( $GLOBALS['hooks']['phpmailer_init'] ) ) {
        ($GLOBALS['hooks']['phpmailer_init'])( $mailer );
    }
    $alternative = $mailer->AltBody;
    $GLOBALS['mail'][] = compact( 'to', 'subject', 'body', 'headers', 'alternative' );
    return true;
}

/** Validate each test mailbox. */
function is_email( string $value ): bool { return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ); }

/** Filter the test's small HTML subset without a database. */
function wp_kses_post( string $value ): string { return strip_tags( $value, [ 'a', 'br', 'p', 'strong' ] ); }

/** Preserve the fixture HTML instead of adding a WordPress paragraph. */
function wpautop( string $value ): string { return $value; }

/** Return valid UTF-8 fixture strings. */
function wp_check_invalid_utf8( string $value ): string { return $value; }

/** Keep unslashing separate from the fixture's already normalized values. */
function wp_unslash( mixed $value ): mixed { return $value; }

/** Keep the fixture translations in English. */
function __( string $value, string $domain ): string { return $value; }

/** Escape untrusted template variables before interpolation. */
function esc_html( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES ); }

/** Escape the attribute values rendered in the editor. */
function esc_attr( string $value ): string { return esc_html( $value ); }

/** Render the fixture URL as an attribute. */
function esc_url( string $value ): string { return esc_attr( $value ); }

/** Escape text inside the editor's textarea. */
function esc_textarea( string $value ): string { return esc_html( $value ); }

/** Render translated button labels. */
function esc_html__( string $value, string $domain ): string { return esc_html( $value ); }

/** Render translated attributes. */
function esc_attr__( string $value, string $domain ): string { return esc_attr( $value ); }

/** Emulate the template capability check. */
function current_user_can( string $capability ): bool { return $GLOBALS['can_edit'] && 'manage_example' === $capability; }

/** Return uniquely scoped editor IDs. */
function wp_unique_id( string $prefix ): string { return $prefix . '1'; }

/** Return the fixture's AJAX URI. */
function admin_url( string $path ): string { return 'https://example.test/wp-admin/' . $path; }

/** Return a fake nonce for markup tests. */
function wp_create_nonce( string $action ): string { return 'nonce-for-' . $action; }

/** Encode script arguments as WordPress does. */
function wp_json_encode( mixed $value ): string { return json_encode( $value ); }

/** Fail immediately on a broken invariant and count assertions. */
function check( bool $condition, string $label ): void {
    if ( ! $condition ) {
        throw new RuntimeException( $label );
    }
    ++$GLOBALS['assertions'];
}

/** Build the editor request used by the preview, save and test operations. */
function editor_request( string $operation, array $fields, string $id = 'review' ): AjaxRequest {
    return new AjaxRequest( [ 'template' => $id, 'operation' => $operation, 'fields' => $fields, 'recipient' => 'ignored@example.test' ] );
}

$GLOBALS['assertions'] = 0;
$GLOBALS['can_edit'] = true;
$GLOBALS['options'] = $GLOBALS['mail'] = $GLOBALS['hooks'] = [];
$defaults = [
    'from' => 'JPN Review <review@example.test>',
    'to' => '[email]',
    'reply_to' => '[reply]',
    'subject' => 'New submission from [name]',
    'body' => '<p>[name]</p><a href="[link]">Open</a> [unregistered]',
    'signature' => '<strong>JPN Review</strong>',
];
$sample = [
    'email' => 'sample@example.test',
    'reply' => 'reply@example.test',
    'name' => 'Sample <name>',
    'link' => 'https://example.test/?a=1&b=2',
];
$template = new EmailTemplate( 'review', 'Review', $defaults, $sample );
$templates = new EmailTemplates( 'example' );
$templates->add( $template );
check( [ 'review' ] === array_keys( $templates->all() ), 'Registered template available' );
check( $defaults === $templates->fields( 'review' ), 'Defaults have all six fields' );
try {
    $templates->add( $template );
    throw new RuntimeException( 'Duplicate accepted' );
} catch ( InvalidArgumentException ) {
    check( true, 'Duplicate template rejected' );
}
try {
    new EmailTemplate( 'bad', 'Bad', [], [ 'bad key' => 'x' ] );
    throw new RuntimeException( 'Unsupported placeholder name accepted' );
} catch ( InvalidArgumentException ) {
    check( true, 'Invalid placeholder rejected' );
}
check( '[email]' === $template->expand( '[name]', [ 'name' => '[email]', 'email' => 'unsafe@example.test' ] ), 'No recursive shortcode execution' );
$rendered = $templates->render( 'review', $sample );
check( 'New submission from Sample <name>' === $rendered['subject'], 'Text expansion' );
check( str_contains( $rendered['body'], 'Sample &lt;name&gt;' ), 'HTML data escaped' );
check( str_contains( $rendered['body'], 'a=1&amp;b=2' ), 'Link data escaped for HTML' );
check( str_contains( $rendered['body'], '[unregistered]' ), 'Unregistered shortcode stays literal' );
check( $templates->send( 'review', $sample ), 'Live send accepted in fixture' );
check( str_contains( $GLOBALS['mail'][0]['body'], '<strong>JPN Review</strong>' ), 'Signature included' );
check( in_array( 'Reply-To: reply@example.test', $GLOBALS['mail'][0]['headers'], true ), 'Reply-to set' );
check( str_contains( $GLOBALS['mail'][0]['alternative'], 'Open (https://example.test/?a=1&b=2)' ), 'Plain-text alternative keeps link destinations' );
check( ! isset( $GLOBALS['hooks']['phpmailer_init'] ), 'Alternative hook does not leak into other messages' );
$fragment = new EmailTemplate( 'fragment', 'Fragment', [], [ 'section' => '<strong>Sample</strong>' ], [ 'section' ] );
check( '<strong>Sample</strong>' === $fragment->expand( '[section]', $fragment->samples, true ), 'Registered HTML section renders in the preview' );
check( 'Sample' === $fragment->expand( '[section]', $fragment->samples ), 'HTML section is plain text in header context' );
check( ! $templates->send( 'review', array_replace( $sample, [ 'email' => 'invalid mailbox' ] ) ), 'Bad recipient rejected' );
check( ! $templates->send( 'review', array_replace( $sample, [ 'email' => "sample@example.test\r\nBcc: hidden@example.test" ] ) ), 'Header line injection cannot create a recipient' );

$editor = new EmailTemplateEditor( $templates, 'example', 'manage_example', static fn(): string => 'authorized@example.test' );
$editor->register();
check( isset( $GLOBALS['hooks']['wp_ajax_example_email_template'] ) && 1 === count( $GLOBALS['hooks'] ), 'Authenticated AJAX only' );
$markup = $editor->render();
check( str_contains( $markup, 'Send me a test' ) && str_contains( $markup, 'nonce-for-example_email_template' ), 'Editor offers nonce-guarded preview and send' );
check( str_contains( $markup, 'sandbox' ), 'Preview has a sandboxed frame' );
$GLOBALS['can_edit'] = false;
check( '' === $editor->render(), 'Unauthorized editor hidden' );
$draft = array_replace( $defaults, [ 'subject' => 'New draft for [name]', 'to' => 'ignored@example.test' ] );
$preview = $editor->handle( editor_request( 'preview', $draft ) );
check( 'New draft for Sample <name>' === $preview['message']['subject'], 'Preview renders unsaved sample data' );
check( $defaults === $templates->fields( 'review' ) && 1 === count( $GLOBALS['mail'] ), 'Preview neither sends nor saves' );
check( 'template_invalid' === $editor->handle( editor_request( 'save', [] ) )->code, 'Incomplete update rejected' );
check( 'template_unknown' === $editor->handle( editor_request( 'preview', $draft, 'missing' ) )->code, 'Unknown template rejected' );
check( isset( $editor->handle( editor_request( 'save', $draft ) )['status'] ), 'Editor saves draft values' );
check( $templates->save( 'review', $draft ) && $draft === $templates->fields( 'review' ), 'Saving unchanged values succeeds' );
check( isset( $editor->handle( editor_request( 'test', $draft ) )['status'] ), 'Test send accepted' );
check( [ 'authorized@example.test' ] === (array) $GLOBALS['mail'][1]['to'] && '[Test] New draft for Sample <name>' === $GLOBALS['mail'][1]['subject'], 'Test uses sample and server recipient only' );

echo 'PASS email templates: ' . $GLOBALS['assertions'] . " assertions\n";
