# WP Admin AJAX Namespace

Namespace:

```text
Hexa\PluginCore\WpAdminAjax
```

Folder:

```text
src/WpAdminAjax/
```

Purpose:

- Create and verify WordPress nonces for admin AJAX endpoints.
- Read nonce values from `nonce`, `_ajax_nonce`, or `_wpnonce`.
- Enforce capabilities with consistent JSON errors.
- Register AJAX actions consistently.
- Normalize request values through `AjaxRequest`.
- Wrap AJAX callbacks with capability checks, nonce checks, exception handling, and JSON responses.

Primary low-level guard:

```php
use Hexa\PluginCore\WpAdminAjax\AjaxGuard;

$nonce = AjaxGuard::create_nonce( 'example_action' );
AjaxGuard::require_nonce_or_error( 'example_action' );
AjaxGuard::require_capability_or_error( 'manage_options' );

AjaxGuard::handle(
    static function () {
        return [ 'message' => 'Done' ];
    },
    [
        'capability'   => 'manage_options',
        'nonce_action' => 'example_action',
    ]
);
```

Preferred action registry:

```php
use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;

( new AjaxActionRegistry(
    [
        'capability'   => 'manage_options',
        'nonce_action' => 'example_admin',
        'nonce_field'  => 'nonce',
    ]
) )->register(
    [
        'example_search' => [
            'callback' => static function ( AjaxRequest $request ): array {
                $term = $request->text( 'term', '' );

                if ( '' === $term ) {
                    throw AjaxFailure::bad_request( 'Search term is required.' );
                }

                return [ 'term' => $term, 'results' => [] ];
            },
        ],
    ]
);
```

In the browser, `AjaxClient::render_assets()` provides the matching request, so no screen writes its own:

```js
const data = await window.HexaWpCoreAjax.post(url, {action, nonce, rows: [1, 2]}); // plain fields, pairs, FormData or files
const text = await window.HexaWpCoreAjax.text(url);                                // a plain text file
```

A failure is an Error whose message can be shown as it is: `error.lost` means no usable answer, `error.refused` means the server said no, with its `error.code`. Pass `{signal}` to stop a request and `{keepalive: true}` to let a small one finish after the page closes.

`SaveLock::run( $name, $work, $options )` lets saves of the same settings run one after another (see [Settings that save themselves](auto-save.md)).

Registry callback rules:

- Return an array for `wp_send_json_success`.
- Throw `AjaxFailure` for expected validation errors.
- Return `WP_Error` only when wrapping a WordPress API result.
- Do not call `wp_send_json_*` inside host callbacks registered through the registry.
- Read request values from `AjaxRequest`, not raw `$_POST`.
