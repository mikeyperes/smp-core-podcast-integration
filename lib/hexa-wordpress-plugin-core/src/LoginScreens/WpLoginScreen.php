<?php
namespace Hexa\PluginCore\LoginScreens;

/** Dresses WordPress's own login screen (every action, at wp-login.php or a masked address) in the dark sign-in card. */
final class WpLoginScreen {
    /** Keep the brand used for this request. */
    public function __construct( private LoginTheme $theme ) {}

    /** Add the login-screen hooks; call before wp-login.php runs (plugins_loaded is early enough). */
    public function register(): void {
        add_action( 'login_enqueue_scripts', [ $this, 'styles' ], 30 );
        add_filter( 'login_body_class', [ $this, 'body_class' ] );
        add_filter( 'login_headerurl', [ $this, 'home' ] );
        add_filter( 'login_headertext', [ $this, 'site_name' ] );
        add_filter( 'login_display_language_dropdown', '__return_false' );
        add_filter( 'login_site_html_link', [ $this, 'back_link' ] );
        // Last, so the heading sits above every message other plugins add.
        add_filter( 'login_message', [ $this, 'heading' ], PHP_INT_MAX );
        // Relabel only while wp-login.php runs, so no other screen pays for a gettext filter.
        add_action( 'login_init', [ $this, 'relabel' ] );
    }

    /** Start the login-screen relabeling. */
    public function relabel(): void {
        add_filter( 'gettext', [ $this, 'label' ], 10, 3 );
    }

    /** Use the card's wording for WordPress's button and reset link (English sites only, where the translation is the source text). */
    public function label( string $translation, string $text, string $domain ): string {
        // Literal strings: calling __() here would re-enter this gettext filter without end.
        $labels = [ 'Log In' => 'Sign in', 'Lost your password?' => 'Forgot your password?' ];
        return 'default' === $domain && $translation === $text && isset( $labels[ $text ] ) ? $labels[ $text ] : $translation;
    }

    /** Print the brand variables and the shared screen stylesheet in the login head. */
    public function styles(): void {
        echo '<style id="hexa-login-screen-css">body.login.hx-login-screen{' . $this->theme->variables() . '}' . LoginStyles::screen() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated colors and a raw URL with no quotes.
    }

    /** Mark the body so every rule stays scoped to this screen. */
    public function body_class( array $classes ): array {
        $classes[] = 'hx-login-screen';
        return $classes;
    }

    /** Link the logo to the site's home page instead of wordpress.org. */
    public function home(): string {
        return home_url( '/' );
    }

    /** Name the logo link after the site. */
    public function site_name(): string {
        return (string) get_bloginfo( 'name' );
    }

    /** Replace "Go to <site>" with a quiet "Back to <site>" link under the card. */
    public function back_link(): string {
        /* translators: %s: site name. */
        return '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( sprintf( __( 'Back to %s' ), get_bloginfo( 'name' ) ) ) . '</a>';
    }

    /** Put the title and one muted line for the current login action above WordPress's own messages. */
    public function heading( mixed $message ): string {
        // wp-login.php may run inside a masked-login function, so its $action variable is not global.
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification -- display only.
        $titles = [
            'lostpassword'    => [ __( 'Reset your password' ), '' ],
            'retrievepassword' => [ __( 'Reset your password' ), '' ],
            'rp'              => [ __( 'Choose a new password' ), '' ],
            'resetpass'       => [ __( 'Choose a new password' ), '' ],
            'register'        => [ __( 'Create an account' ), '' ],
        ];
        /* translators: %s: site name. */
        [ $title, $line ] = $titles[ $action ] ?? [ __( 'Sign in' ), sprintf( __( 'Welcome back to %s' ), get_bloginfo( 'name' ) ) ];
        $guide = in_array( $action, [ 'lostpassword', 'retrievepassword', 'rp', 'resetpass' ], true );
        $head  = '<div class="hx-login-head' . ( $guide ? ' hx-login-head--guide' : '' ) . '"><h2 class="hx-login-title">' . esc_html( $title ) . '</h2>'
            . ( '' !== $line ? '<p class="hx-login-sub">' . esc_html( $line ) . '</p>' : '' ) . '</div>';
        return $head . (string) $message;
    }
}
