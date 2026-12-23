<?php
namespace Hexa\PluginCore\LoginScreens;

/** The dark sign-in card a plugin places on its own page: logo, title, one muted line, notices, form and footer. */
final class LoginCard {
    /**
     * Render the card. Keys: theme (LoginTheme, default the saved one), title, subtitle,
     * notices (list of [ 'error'|'success', text ]), form (trusted HTML, such as wp_login_form()),
     * footer (trusted HTML under the form), styled (false prints no plugin CSS).
     */
    public static function html( array $args ): string {
        $theme  = ( $args['theme'] ?? null ) instanceof LoginTheme ? $args['theme'] : LoginTheme::saved();
        $logo   = $theme->logo();
        $styles = ! array_key_exists( 'styled', $args ) || ! empty( $args['styled'] );
        $html   = '<div class="hx-login" style="' . esc_attr( $theme->variables() ) . '"><div class="hx-login-card">';
        if ( '' !== $logo ) {
            $html .= '<img class="hx-login-logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( (string) get_bloginfo( 'name' ) ) . '" height="68" decoding="async">';
        }
        // Divs with a heading role, not h2 and p: article templates restyle every h2, p and link in page content.
        $html .= '<div class="hx-login-head"><div class="hx-login-title" role="heading" aria-level="2">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</div>';
        if ( '' !== (string) ( $args['subtitle'] ?? '' ) ) {
            $html .= '<div class="hx-login-sub">' . esc_html( (string) $args['subtitle'] ) . '</div>';
        }
        $html .= '</div>';
        foreach ( (array) ( $args['notices'] ?? [] ) as $notice ) {
            [ $type, $text ] = array_values( (array) $notice ) + [ 'success', '' ];
            $html .= '<div class="hx-login-notice' . ( 'error' === $type ? ' hx-login-notice--error' : '' ) . '" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '"><p>' . esc_html( (string) $text ) . '</p></div>';
        }
        $html .= (string) ( $args['form'] ?? '' );
        if ( '' !== (string) ( $args['footer'] ?? '' ) ) {
            $html .= '<div class="hx-login-footer">' . $args['footer'] . '</div>';
        }
        // The stylesheet travels with each card (a page holds one), never in every page head; a once-only flag
        // would be spent by SEO plugins that expand shortcodes for meta descriptions and discard the output.
        $css = $styles ? '<style id="hexa-login-card-css">' . LoginStyles::card() . '</style>' : '';
        return $css . $html . '</div></div>';
    }
}
