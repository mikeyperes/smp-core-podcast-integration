# Login screens

Namespace: `Hexa\PluginCore\LoginScreens`

One dark sign-in look shared by WordPress's own login screen and any plugin's sign-in page.

## Pieces

- `LoginTheme`: the brand values (logo URL, accent color, page background) in the site option `hexa_plugin_core_login_theme`. `LoginTheme::saved()` reads it with defaults (site icon, `#4ade80`, `#070b08`); `LoginTheme::save( $values )` normalizes and stores it.
- `LoginStyles`: the one stylesheet. `card()` styles `LoginCard` markup; `screen()` maps the same design onto wp-login.php markup.
- `LoginCard::html( $args )`: the card a plugin renders on its own page.
- `WpLoginScreen`: hooks that dress wp-login.php (every action, also behind a masked login address) in the card.

## Design

Near-black page with a soft accent glow, one centered 420px card (`#0f1511`, 1px `rgba(255,255,255,.08)` border, 16px radius, layered shadow, thin accent line on top), 68px logo, 22px semibold title, one muted line, 44px fields with an accent focus ring, a styled remember-me checkbox, a 46px accent button that lifts on hover, muted centered links and tinted status boxes (red for errors, accent for everything else). Phones keep a 16px gutter.

## Use

```php
use Hexa\PluginCore\LoginScreens\LoginCard;

echo LoginCard::html( [
    'title'    => 'Host sign-in',
    'subtitle' => 'Manage your profile and events',
    'notices'  => [ [ 'error', 'The email or password is incorrect.' ] ],
    'form'     => wp_login_form( [ 'echo' => false ] ),
    'footer'   => '<a href="' . esc_url( wp_lostpassword_url() ) . '">Forgot your password?</a>',
] );
```

`styled => false` prints the same HTML with no plugin CSS. The title is a `div` with a heading role and the card enforces its paragraph spacing and link colors, because page-content templates often restyle every `h2`, `p` and link with selectors no component can outrank. The card prints its stylesheet beside itself (a page holds one card), never in every page head.

```php
( new \Hexa\PluginCore\LoginScreens\WpLoginScreen( LoginTheme::saved() ) )->register();
```

Call it on `plugins_loaded` (before wp-login.php runs) and only while the host plugin's switch is on. It adds the brand styles, a title and line per action (Sign in, Reset your password, Choose a new password; reset instructions read as muted text), relabels the button "Sign in" and the reset link "Forgot your password?" on English sites, links the logo to the home page, hides the language switcher and privacy link, and turns "Go to site" into "Back to <site>" under the card.

## Markup

```html
<div class="hx-login" style="--hx-login-accent:#4ade80;--hx-login-bg:#070b08;--hx-login-logo:url(...)">
  <div class="hx-login-card">
    <img class="hx-login-logo" src="..." alt="Site" height="68">
    <div class="hx-login-head">
      <div class="hx-login-title" role="heading" aria-level="2">Host sign-in</div>
      <div class="hx-login-sub">Manage your profile and events</div>
    </div>
    <div class="hx-login-notice hx-login-notice--error" role="alert"><p>...</p></div>
    <form>...</form>
    <div class="hx-login-footer"><a href="...">Forgot your password?</a></div>
  </div>
</div>
```

## Testing

```bash
php tests/login-screens.php
```
