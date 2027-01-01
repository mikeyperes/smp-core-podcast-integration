# Settings that save themselves

Classes: `Hexa\PluginCore\WpAdminComponents\AutoSave` (the screen) and `Hexa\PluginCore\WpAdminAjax\SaveLock` (the server).

## Purpose

A settings screen without a Save button. Every change is stored when it is made: a choice, a switch or a tick at once, a text when its field is left or typing rests. The confirmation, or the reason it was not saved, stands beside the setting.

## Markup

Mark each setting with `data-hpc-autosave-unit` (`AutoSave::UNIT`). Everything named inside it is saved together; when marked elements are nested, the outermost one counts, so a card that only makes sense as a whole is one setting. An element with `data-hpc-autosave-line` (`AutoSave::LINE`) inside it holds the confirmation; without one it goes at the end.

```php
use Hexa\PluginCore\WpAdminComponents\AutoSave;

AutoSave::render_assets();
echo '<form id="settings"><div ' . AutoSave::UNIT . '><label>Name <input name="name" value="' . esc_attr( $name ) . '"></label></div></form>';
```

## In the browser

```js
const saves = window.HexaWpCoreAutoSave.attach(form, {
    url: ajaxurl,
    fields: {action: 'my_save', nonce},     // sent with every save
    pause: 1200,                            // how long typing must rest, in milliseconds
    ready: unit => true,                    // or a sentence: the setting waits and shows it; false does nothing
    saved: (result, unit, newer) => {},     // the server's answer; newer: the owner changed the setting again meanwhile
});
```

| Call | Use |
| --- | --- |
| `saves.touch(element)` | A script changed a value itself |
| `saves.accept(element)` | A script put the server's own values in a setting, so it counts as saved |
| `saves.show(unit, state, text)` | Write another confirmation: `saving`, `saved`, `waiting`, `warning`, `error` or an empty state |
| `saves.settled()` | Resolves when nothing is being sent |
| `saves.detach()` | The form is replaced; what is still being typed is sent first |

- Only the changed setting is sent, with a switched-off box as an empty value. One request runs at a time, so quick changes arrive in order.
- A refused value stays on the screen with its reason until it is changed. A lost answer offers to try again.
- Leaving the page with something refused or unfinished asks first. A small save under way is finished by the browser.

## On the server

Register the action with `AjaxActionRegistry` and return `[ 'tone' => 'success'|'warning'|'error', 'message' => '...' ]`; with no message the screen says "Saved". Merge only what was posted into what is stored, inside `SaveLock`, so two windows never undo each other:

```php
use Hexa\PluginCore\WpAdminAjax\SaveLock;

SaveLock::run( 'my-settings', static function () use ( $input ): void {
    update_option( 'my_settings', array_merge( (array) get_option( 'my_settings', [] ), clean( $input ) ) );
}, [ 'my_settings' ] );
```

Name the options the work reads, so they are read again once it is this save's turn. A save inside a save uses the same lock. After 25 seconds without a turn it throws an `AjaxFailure` with the code `busy`, which the screen shows with a button to try again.

## Host responsibilities

Decide what one setting is, check it on the server, and keep a button with a question for whatever is costly or cannot be undone.

## Testing

`php tests/auto-save.php` and `node tests/auto-save.js`.
