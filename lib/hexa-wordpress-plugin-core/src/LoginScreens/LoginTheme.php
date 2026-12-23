<?php
namespace Hexa\PluginCore\LoginScreens;

/** The brand values every dark sign-in screen shares: logo, accent color and page background. */
final class LoginTheme {
    /** One site-wide option, so the WordPress login screen and plugin sign-in pages show one look. */
    public const OPTION = 'hexa_plugin_core_login_theme';
    public const DEFAULT_ACCENT = '#4ade80';
    public const DEFAULT_BACKGROUND = '#070b08';

    /** Keep the normalized values; build instances through from() or saved(). */
    private function __construct( private string $logo, private string $accent, private string $background ) {}

    /** Normalize raw values: an empty or invalid color falls back to the design default. */
    public static function from( array $values ): self {
        return new self(
            trim( (string) ( $values['logo'] ?? '' ) ),
            self::hex( (string) ( $values['accent'] ?? '' ), self::DEFAULT_ACCENT ),
            self::hex( (string) ( $values['background'] ?? '' ), self::DEFAULT_BACKGROUND )
        );
    }

    /** The theme saved for this site, with defaults for anything not set. */
    public static function saved(): self {
        $saved = get_option( self::OPTION, [] );
        return self::from( is_array( $saved ) ? $saved : [] );
    }

    /** Save normalized values and return them; only a valid http(s) URL is kept as the logo. */
    public static function save( array $values ): self {
        $theme = self::from( [ 'logo' => esc_url_raw( (string) ( $values['logo'] ?? '' ), [ 'http', 'https' ] ) ] + $values );
        update_option( self::OPTION, $theme->to_array(), false );
        return $theme;
    }

    /** The stored values, as saved and as shown in settings screens. */
    public function to_array(): array {
        return [ 'logo' => $this->logo, 'accent' => $this->accent, 'background' => $this->background ];
    }

    /** The logo URL to show: the saved logo, else the WordPress site icon, else none. */
    public function logo(): string {
        return '' !== $this->logo ? $this->logo : (string) get_site_icon_url( 256 );
    }

    /** CSS custom properties that brand the shared stylesheet; safe inside a <style> element or a style attribute. */
    public function variables(): string {
        // A raw URL (no HTML entities, which a <style> element would not decode), with no quote or backslash left to end the string.
        $logo = str_replace( [ '"', '\\' ], '', esc_url_raw( $this->logo() ) );
        return '--hx-login-accent:' . $this->accent . ';--hx-login-bg:' . $this->background . ';'
            . ( '' !== $logo ? '--hx-login-logo:url("' . $logo . '");' : '' );
    }

    /** Return a #rrggbb or #rgb color, or the fallback when the value is not one. */
    private static function hex( string $value, string $fallback ): string {
        $value = strtolower( trim( $value ) );
        return 1 === preg_match( '/^#(?:[0-9a-f]{3}){1,2}$/', $value ) ? $value : $fallback;
    }
}
