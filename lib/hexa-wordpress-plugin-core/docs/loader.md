# Loader

Namespace and folder: `Hexa\PluginCore\PublicComponents\Loader` in `src/PublicComponents/`.

## Purpose

The loader for public pages. A thin ring turns around an optional mark, such as the company's icon, above one line of text. When the wait is slow or has failed, the same element says so and offers a button to try again. Use it instead of drawing a spinner in a plugin.

```php
use Hexa\PluginCore\PublicComponents\Loader;

Loader::enqueue(); // its styles, once per page
echo Loader::html( [
    'label'  => 'Connecting',
    'slow'   => 'This is taking longer than usual.',      // optional
    'failed' => 'Could not connect. Try again.',          // optional
    'retry'  => 'Try again',                              // optional; leaves the button out when empty
    'mark'   => '<img src="' . esc_url( $icon ) . '" alt="">', // optional markup the host has escaped
    'class'  => 'my-loader',
] );
```

A host that prints its own style element, for example inside a `<template>`, uses `Loader::css()` instead of `enqueue()`.

## Markup

```html
<div class="hexa-loader my-loader" data-hexa-loader="loading" data-loading="Connecting" data-slow="This is taking longer than usual." data-failed="Could not connect. Try again.">
  <span class="hexa-loader__ring" aria-hidden="true"><span class="hexa-loader__mark"><img src="icon.png" alt=""></span></span>
  <p class="hexa-loader__text" role="status">Connecting</p>
  <button type="button" class="hexa-loader__retry" data-hexa-loader-retry hidden>Try again</button>
</div>
```

## States

`data-hexa-loader` is `loading`, `slow` or `failed`. Core ships no script; the host changes the state where it knows the answer. Writing the text is what makes screen readers announce it:

```js
function state(loader, name) {
    loader.dataset.hexaLoader = name;
    loader.querySelector('.hexa-loader__text').textContent = loader.dataset[name];
    loader.querySelector('[data-hexa-loader-retry]').hidden = name === 'loading';
}
```

Hide the whole element with the `hidden` attribute once the content is there.

## Style

Set these on any ancestor or on the element: `--hexa-loader-size` (64px), `--hexa-loader-line` (2.5px), `--hexa-loader-color` (the text color), `--hexa-loader-text`, `--hexa-loader-radius` (the button's corners).

The loader fades in after 150 milliseconds, so a fast answer never flashes it. With reduced motion the ring stands still and shows at once; the text carries the state.

## On admin screens

`WpAdminComponents\AdminLoader` prints the same loader in the admin's colors, with its script. `compact` puts a small ring beside one line of text; `hidden` keeps it out of sight until it is started.

```php
use Hexa\PluginCore\WpAdminComponents\AdminLoader;

echo AdminLoader::render( [ 'label' => 'Reading the list', 'compact' => true ] );
```

```js
// Shows the loader, says when the wait is long, and on a failure gives the reason with a button that tries again.
const data = await window.HexaWpCoreLoader.run(loader, () => window.HexaWpCoreAjax.post(url, {action, nonce}));
window.HexaWpCoreLoader.state(loader, 'failed', 'Another reason.'); // loading, slow or failed
window.HexaWpCoreLoader.done(loader);
```

## Host responsibilities

Decide when a wait counts as slow, stop waiting for a request the visitor retries, and keep the loader inside the part of the page it stands in for.

## Testing

`php tests/loader.php`, and for the admin form `php tests/auto-save.php` and `node tests/auto-save.js`.
