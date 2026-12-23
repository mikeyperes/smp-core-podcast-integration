<?php
namespace Hexa\PluginCore\LoginScreens;

/** The one dark sign-in stylesheet, drawn for a plugin's sign-in card and for the WordPress login screen. */
final class LoginStyles {
    /** Design tokens shared by both screens; brand values come from LoginTheme::variables(). */
    private const CARD = 'background:#0f1511;border:1px solid rgba(255,255,255,.08);border-radius:16px;box-shadow:0 24px 60px rgba(0,0,0,.55),0 2px 6px rgba(0,0,0,.4);';
    private const RING = '0 0 0 3px color-mix(in srgb,var(--hx-login-accent) 25%,transparent)';
    private const GLOW = 'radial-gradient(ellipse 55% 50% at 50% 45%,color-mix(in srgb,var(--hx-login-accent) 15%,transparent),transparent 72%)';

    /** Styles for LoginCard markup, placed inside a site's own page and background. */
    public static function card(): string {
        $s = '.hx-login-card';
        return '.hx-login{box-sizing:border-box;display:grid;place-items:center;width:100%;padding:48px 0;background:' . self::GLOW . ';color:#fff}'
            . $s . '{position:relative;box-sizing:border-box;width:100%;max-width:420px;padding:36px 32px 32px;overflow:hidden;text-align:left;' . self::CARD . '}'
            . self::accent_line( $s )
            . '.hx-login-logo{display:block;width:auto;max-width:180px;height:68px;margin:0 auto 20px;object-fit:contain;background:none!important;border:0!important;border-radius:0;box-shadow:none!important;padding:0!important}'
            . '.hx-login-head{margin:0 0 24px}.hx-login-title{margin:0;color:#fff;font-size:22px;font-weight:600;line-height:1.3;letter-spacing:-.01em;text-align:center}'
            . '.hx-login-sub{margin:6px 0 0;color:#a7b0aa;font-size:14px;line-height:1.5;text-align:center}'
            . self::notices( $s, $s . ' .hx-login-notice--error', $s . ' .hx-login-notice' )
            . self::fields( $s )
            . $s . ' .login-remember label{display:inline-flex;align-items:center;gap:10px;margin:0;color:#d6dbd8;font-size:14px;cursor:pointer}'
            . $s . ' .login-remember{margin:2px 0 20px}'
            . $s . ' .hx-login-footer{margin:18px 0 0;text-align:center;font-size:13.5px;line-height:1.5}'
            // The card sits inside a site's page content, whose article rules (paragraph spacing, green underlined
            // links) are often more specific than any component selector, so these few properties are enforced.
            . $s . ' p{margin:0 0 16px!important;font-size:inherit!important;line-height:1.5!important;color:inherit!important}'
            . $s . ' p.login-remember{margin:2px 0 20px!important}'
            . $s . ' p.login-submit{margin:0!important}'
            . $s . ' .hx-login-notice p{margin:0!important}'
            . $s . ' a,' . $s . ' a:visited{color:#a7b0aa!important;text-decoration:none!important;border:0!important;box-shadow:none!important}'
            . $s . ' a:hover,' . $s . ' a:focus{color:#fff!important;text-decoration:underline!important;text-underline-offset:3px}'
            . $s . ' .hx-login-notice a{color:inherit!important;text-decoration:underline!important}'
            . '@media (max-width:480px){.hx-login{padding:32px 0}' . $s . '{padding:28px 20px 24px}}';
    }

    /** Styles for wp-login.php, mapped onto WordPress's own login markup so every action keeps working. */
    public static function screen(): string {
        $b = 'body.login.hx-login-screen';
        $s = $b . ' #login';
        return $b . '{box-sizing:border-box;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;margin:0;padding:48px 16px 104px;color:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;'
            . 'background:' . self::GLOW . ',repeating-linear-gradient(45deg,rgba(255,255,255,.018) 0 1px,transparent 1px 34px),repeating-linear-gradient(-45deg,rgba(255,255,255,.018) 0 1px,transparent 1px 34px),var(--hx-login-bg)}'
            . $s . '{position:relative;box-sizing:border-box;width:100%;max-width:420px;margin:0;padding:36px 32px 32px;' . self::CARD . '}'
            . self::accent_line( $s )
            // WordPress prints the logo as a link's background image; show the brand logo the same way.
            . $s . ' h1.wp-login-logo a{display:block;width:100%;height:68px;margin:0 auto 20px;padding:0;background:var(--hx-login-logo) center/contain no-repeat;outline-offset:6px}'
            . $s . ' .hx-login-head{margin:0 0 24px}'
            . $s . ' .hx-login-title{margin:0;color:#fff;font-size:22px;font-weight:600;line-height:1.3;letter-spacing:-.01em;text-align:center}'
            . $s . ' .hx-login-sub{margin:6px 0 0;color:#a7b0aa;font-size:14px;line-height:1.5;text-align:center}'
            . $s . ' form{margin:0;padding:0;overflow:visible;background:none;border:0;box-shadow:none}'
            . self::notices( $s, $s . ' #login_error,' . $s . ' .notice-error', $s . ' .notice,' . $s . ' .message,' . $s . ' .success' )
            // Reset instructions are guidance, not a status, so they read as muted text under the title. The head marks
            // those actions itself: behind a masked login address WordPress prints an empty login-action- body class.
            . $s . ' .hx-login-head--guide+.message:not([id]){margin:-12px 0 20px;padding:0;background:none;border:0;color:#a7b0aa;text-align:center}'
            . self::fields( $s )
            . $s . ' .input.password-input{padding-right:48px;font-family:inherit}'
            . $s . ' .wp-pwd{position:relative}'
            . $s . ' .wp-hide-pw{position:absolute;top:0;right:0;display:grid;place-items:center;width:44px;height:44px;min-height:44px;margin:0;padding:0;background:transparent;border:0;border-radius:10px;color:#a7b0aa;box-shadow:none}'
            . $s . ' .wp-hide-pw:hover{color:#fff;background:transparent}'
            . $s . ' .wp-hide-pw:focus{box-shadow:' . self::RING . ';outline:0}'
            . $s . ' .wp-hide-pw .dashicons{top:0;width:20px;height:20px;font-size:20px}'
            . $s . ' .user-pass-wrap{margin:0 0 16px}'
            . $s . ' .forgetmenot{display:flex;align-items:center;gap:10px;float:none;margin:2px 0 20px}'
            . $s . ' .forgetmenot label{display:inline;margin:0;color:#d6dbd8;font-size:14px;cursor:pointer}'
            . $s . ' .forgetmenot .wp-tooltip{display:none}'
            . $s . ' p.submit,' . $s . ' .reset-pass-submit{display:flex;flex-direction:column;gap:10px;margin:0;padding:0;float:none}'
            . $s . ' .button:not([type=submit]):not(.wp-hide-pw){box-sizing:border-box;width:100%;min-height:44px;margin:0;background:transparent;border:1px solid #26302a;border-radius:10px;color:#d6dbd8;box-shadow:none}'
            . $s . ' #pass-strength-result{box-sizing:border-box;width:100%;margin:8px 0 12px;padding:6px 10px;background:#151d18;border:1px solid #26302a;border-radius:8px;color:#d6dbd8}'
            . $s . ' .description,' . $s . ' .indicator-hint{color:#a7b0aa}'
            . $s . ' #nav{margin:18px 0 0;padding:0;text-align:center;font-size:13.5px}'
            // The back link sits under the card, so it is lifted out of the card's flow.
            . $s . ' #backtoblog{position:absolute;top:calc(100% + 20px);left:0;right:0;margin:0;padding:0;text-align:center;font-size:13px}'
            . $b . ' .privacy-policy-page-link,' . $b . ' .language-switcher{display:none}'
            . '@media (max-width:480px){' . $b . '{justify-content:flex-start;padding:32px 16px 96px}' . $s . '{padding:28px 20px 24px}}';
    }

    /** The thin accent line along the card's top edge. */
    private static function accent_line( string $s ): string {
        return $s . '::before{content:"";position:absolute;top:0;left:0;right:0;height:2px;border-radius:16px 16px 0 0;background:linear-gradient(90deg,transparent,var(--hx-login-accent) 20%,var(--hx-login-accent) 80%,transparent)}';
    }

    /** Status boxes inside the card: red for errors, accent-tinted for everything else. */
    private static function notices( string $s, string $error, string $info ): string {
        return $info . '{box-sizing:border-box;margin:0 0 18px;padding:10px 14px;background:color-mix(in srgb,var(--hx-login-accent) 10%,transparent);border:1px solid color-mix(in srgb,var(--hx-login-accent) 35%,transparent);border-radius:10px;box-shadow:none;color:#d1fae5;font-size:13.5px;line-height:1.5;overflow-wrap:anywhere}'
            . $error . '{background:rgba(248,113,113,.1);border:1px solid rgba(248,113,113,.38);color:#fecaca}'
            . $s . ' .notice p,' . $s . ' .message p,' . $s . ' .hx-login-notice p{margin:0;padding:0;font-size:inherit;line-height:inherit}'
            . $s . ' .notice a,' . $s . ' .message a,' . $s . ' .hx-login-notice a{color:inherit;text-decoration:underline}';
    }

    /** Labels, inputs, the styled checkbox, the accent button and muted links. */
    private static function fields( string $s ): string {
        $inputs = $s . ' input[type=text],' . $s . ' input[type=email],' . $s . ' input[type=password]';
        $focus  = str_replace( ']', ']:focus', $inputs );
        $submit = $s . ' input[type=submit]';
        return $s . ' p{margin:0 0 16px}'
            . $s . ' label{display:block;margin:0 0 6px;color:#a7b0aa;font-size:13px;font-weight:500;line-height:1.4}'
            . $inputs . '{box-sizing:border-box;display:block;width:100%;max-width:none;height:44px;min-height:44px;margin:0;padding:0 14px;background:#151d18;border:1px solid #26302a;border-radius:10px;color:#fff;font-size:15px;line-height:normal;box-shadow:none;outline:0;transition:border-color .15s ease,box-shadow .15s ease}'
            . $focus . '{border-color:var(--hx-login-accent);box-shadow:' . self::RING . ';outline:0}'
            . $s . ' input[type=checkbox]{-webkit-appearance:none;appearance:none;display:inline-grid;place-content:center;flex:none;box-sizing:border-box;width:18px;height:18px;min-width:18px;margin:0;padding:0;background:#151d18;border:1px solid #3a4740;border-radius:5px;box-shadow:none;cursor:pointer;transition:background-color .15s ease,border-color .15s ease}'
            . $s . ' input[type=checkbox]::before{content:"";float:none;width:10px;height:10px;margin:0;background:#06120a;clip-path:polygon(14% 44%,0 65%,50% 100%,100% 16%,80% 0,43% 62%);transform:scale(0);transition:transform .12s ease}'
            . $s . ' input[type=checkbox]:checked{background:var(--hx-login-accent);border-color:var(--hx-login-accent)}'
            . $s . ' input[type=checkbox]:checked::before{content:"";transform:scale(1)}'
            . $s . ' input[type=checkbox]:focus-visible{box-shadow:' . self::RING . ';outline:0}'
            . $submit . '{box-sizing:border-box;display:block;float:none;width:100%;height:46px;min-height:46px;margin:0;padding:0 18px;background:var(--hx-login-accent);border:0;border-radius:10px;color:#06120a;font-size:15px;font-weight:600;line-height:46px;text-shadow:none;cursor:pointer;box-shadow:0 10px 24px color-mix(in srgb,var(--hx-login-accent) 22%,transparent),inset 0 1px 0 rgba(255,255,255,.25);transition:transform .15s ease,filter .15s ease,box-shadow .15s ease}'
            . $submit . ':hover,' . $submit . ':focus{background:var(--hx-login-accent);color:#06120a;transform:translateY(-1px);filter:brightness(1.08);box-shadow:0 14px 30px color-mix(in srgb,var(--hx-login-accent) 30%,transparent),inset 0 1px 0 rgba(255,255,255,.25)}'
            . $submit . ':focus-visible{outline:0;box-shadow:' . self::RING . ',0 14px 30px color-mix(in srgb,var(--hx-login-accent) 30%,transparent)}'
            . $submit . ':active{transform:none;filter:brightness(.98)}'
            . $s . ' a{color:#a7b0aa;text-decoration:none;transition:color .15s ease}'
            . $s . ' a:hover,' . $s . ' a:focus{color:#fff;text-decoration:underline;text-underline-offset:3px}';
    }
}
