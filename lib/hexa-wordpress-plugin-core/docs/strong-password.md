# Strong password

Namespace: `Hexa\PluginCore\StrongPassword`

One set of password rules for a screen: a checklist that ticks while the person types, and the same check on the server. The module prints no HTML. The plugin prints its own list, and the module sets the state of each rule in it.

## Pieces

- `PasswordRules`: the rules of one screen, checked in PHP. `rows( $password )` gives `id`, `label` and `ok` for each rule, `problems( $password )` the words of every broken rule, `labels()` the words to print, and `json()` the same values for the page. Pass the second box's text to `rows()` or `problems()` where there is one, and use `labels( true )`.
- `PasswordScript`: `register()` returns the handle of the page script, to name as a dependency.
- `password-list.js`: `window.HexaWpCoreStrongPassword`. It joins every `[data-password-rules]` list in the page to its box. A list added later is joined with `connect( list )`.
- `library/`: `strong-password.js` and `rules.json` from [js-hexa-package-strong-password](https://github.com/mikeyperes/js-hexa-package-strong-password), with the release in `VERSION`. Never edit these copies: change the library, release it and copy both files from the new tag. `tests/strong-password.php` holds their fingerprints.

## Use

Define the rules once, for the page and the server:

```php
use Hexa\PluginCore\StrongPassword\{PasswordRules, PasswordScript};

$rules = new PasswordRules( [ 'min' => 12 ] );
wp_enqueue_script( 'my-screen', $url, [ PasswordScript::register() ], $version, true );
```

Print any markup. Only the `data-password-…` marks matter:

```php
<input type="password" id="my-password" name="password" autocomplete="new-password">
<ul id="my-password-rules" data-password-for="my-password" data-password-rules="<?php echo esc_attr( $rules->json() ); ?>">
<?php foreach ( $rules->labels() as $id => $words ) : ?>
    <li data-password-rule="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $words ); ?>
        <span data-password-when="ok">done</span><span data-password-when="open">missing</span></li>
<?php endforeach; ?>
</ul>
```

Style the state with `[data-ok="true"]` and `[data-ok="false"]`. Refuse a weak password on the server, whatever the page did:

```php
if ( $problems = $rules->problems( $password ) ) {
    // Show $problems, one line each.
}
```

Ask the page, or fill in a password that passes:

```js
const password = window.HexaWpCoreStrongPassword.of(input);
password.passes();   // before the form is sent
password.generate(); // fills the box and returns the password
```

## Marks

- `data-password-rules` on the list: the values from `json()`.
- `data-password-for`: the id of the password box. `data-password-again`: the id of the second box, when there is one.
- `data-password-rule` on each row: `length`, `lower`, `upper`, `digit`, `symbol`, `match` or the id of a forbidden thing. The module sets `data-ok` and hides a row that does not apply.
- `data-password-when="ok"` and `data-password-when="open"` inside a row, optional: shown only in that state.
- A list with an id is added to the box's `aria-describedby`.

## Values

- `min`, `max`: characters, not bytes. `lower`, `upper`, `digit`, `symbol`: set one to false to drop it. `labels`: the words of any rule, by id, where `{min}` becomes the number. The defaults are in `library/rules.json`.
- `forbid`: things the password may not hold, as id => `label` and `pattern`. Its row shows only while the password holds it. For example `'edges' => [ 'label' => 'No space at the start or end', 'pattern' => '^ | $' ]`. The pattern has no delimiters and runs in PHP and in the browser.

## Behavior

The list follows typing, pasting, Generate and password managers. Some managers fill a box without telling the page, so the box is also looked at three times a second. A generated password has 24 characters, or the nearest length the rules allow, from letters, digits and signs that are easy to read. Nothing is stored, sent or looked up.

## Tests

`php tests/strong-password.php`, then `node tests/strong-password.js`, which compares the page's check with the server's.
