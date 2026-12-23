<?php
/** Renders cookie-free confirmations for host-owned signed WordPress actions. */

declare( strict_types=1 );

namespace Hexa\PluginCore\SignedActions;

use Closure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use InvalidArgumentException;
use Throwable;

final class SignedActionPage {
    private const PATH = 'hexa-confirm-action';

    private SignedActionLinks $links;

    /** Configure one POST-only decision callback and one visible label per action. */
    public function __construct(
        private string $route,
        private array $labels,
        private Closure $perform,
        ?SignedActionLinks $links = null,
        private string $retry_url = ''
    ) {
        if ( ! preg_match( '/\A[a-z][a-z0-9_]{0,79}\z/D', $route ) || [] === $labels ) {
            throw new InvalidArgumentException( 'A valid route and action labels are required.' );
        }
        $this->links = $links ?? new SignedActionLinks( $route, home_url( '/' ), wp_salt( 'auth' ), new WpTokenStore() );
    }

    /** Register the front-end endpoint and preserve the original admin-post hooks. */
    public function register(): void {
        add_action( 'parse_request', [ $this, 'dispatch_public' ], 1 );
        add_action( 'admin_post_' . $this->route, [ $this, 'dispatch' ] );
        add_action( 'admin_post_nopriv_' . $this->route, [ $this, 'dispatch' ] );
    }

    /**
     * Summary: handle signed confirmation on a front-end WordPress path.
     * Issue: servers that restrict wp-admin return 404 to signed-out administrators before WordPress runs admin-post.
     * Solution: recognize one dedicated path and action in parse_request, ahead of canonical redirects.
     * Test: tests/signed-actions.php and signed-out HTTP acceptance.
     */
    public function dispatch_public( \WP $wp ): void {
        if ( self::PATH !== trim( (string) $wp->request, '/' ) ) {
            return;
        }
        $source = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? 'post' : 'get';
        if ( $this->route === ( new AjaxRequest() )->key( 'action', '', $source ) ) {
            $this->dispatch();
        }
    }

    /** Resolve the standalone front-end form target on this WordPress site. */
    private function endpoint(): string {
        return home_url( '/' . self::PATH . '/' );
    }

    /** Produce an email URL for a known action and host-owned record. */
    public function url( string $record, string $action ): string {
        if ( ! isset( $this->labels[ $action ] ) ) {
            throw new InvalidArgumentException( 'Unknown confirmation action.' );
        }
        return add_query_arg( [ 'action' => $this->route, 'token' => $this->links->issue( $record, $action ) ], $this->endpoint() );
    }

    /** Deliver a private response that cannot be cached, indexed, or embedded. */
    public function dispatch(): void {
        $request = new AjaxRequest();
        $method  = $_SERVER['REQUEST_METHOD'] ?? '';
        $token   = $request->raw( 'token', '', 'POST' === $method ? 'post' : 'get' );
        $result  = $this->response( $method, is_string( $token ) ? $token : '' );

        do_action( 'litespeed_control_set_nocache', 'Signed action confirmation' );
        status_header( $result['status'] );
        nocache_headers();
        header( 'Cache-Control: no-store, private, max-age=0', true );
        header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
        header( 'Referrer-Policy: no-referrer', true );
        header( "Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'", true );
        header( 'Content-Type: text/html; charset=UTF-8', true );
        echo $result['html'];
        exit;
    }

    /** Render GET without side effects and execute only a validated form POST. */
    public function response( string $method, string $token ): array {
        if ( ! in_array( $method, [ 'GET', 'POST' ], true ) ) {
            return $this->page( 405, __( 'Open your email link to confirm the action.', 'hexa-plugin-core' ) );
        }

        $claims = $this->links->verify( $token );
        if ( 'expired' === $claims['status'] ) {
            return $this->page( 410, __( 'This confirmation link has expired.', 'hexa-plugin-core' ) );
        }
        if ( 'used' === $claims['status'] ) {
            return $this->page( 410, __( 'This confirmation link has already been used.', 'hexa-plugin-core' ) );
        }
        if ( 'valid' !== $claims['status'] || ! isset( $this->labels[ $claims['action'] ] ) ) {
            return $this->page( 400, __( 'This confirmation link is invalid.', 'hexa-plugin-core' ) );
        }

        if ( 'GET' === $method ) {
            $form = '<form method="post" action="' . esc_url( $this->endpoint() ) . '">'
                . '<input type="hidden" name="action" value="' . esc_attr( $this->route ) . '">'
                . '<input type="hidden" name="token" value="' . esc_attr( $token ) . '">'
                . '<button type="submit">' . esc_html( $this->labels[ $claims['action'] ] ) . '</button></form>';

            return $this->page( 200, __( 'Confirm this action.', 'hexa-plugin-core' ), $form );
        }

        $claim = $this->links->verify( $token, true );
        if ( 'valid' !== $claim['status'] ) {
            $message = 'expired' === $claim['status']
                ? __( 'This confirmation link has expired.', 'hexa-plugin-core' )
                : __( 'This confirmation link has already been used.', 'hexa-plugin-core' );
            return $this->page( 410, $message );
        }

        try {
            $done = true === ( $this->perform )( $claim['record'], $claim['action'] );
        } catch ( Throwable ) {
            $done = false;
        }
        // Summary: explain an already-consumed link after a failed domain action.
        // Issue: the failure page did not tell a reviewer that retrying the same link cannot work.
        // Solution: preserve the single-use boundary and direct reviewers to their dashboard for a retry.
        // Test: tests/signed-actions.php.
        if ( $done ) {
            return $this->page( 200, __( 'Your action was recorded.', 'hexa-plugin-core' ) );
        }
        $retry = '' === $this->retry_url ? '' : '<p><a href="' . esc_url( $this->retry_url ) . '">'
            . esc_html( __( 'Open the review dashboard to retry.', 'hexa-plugin-core' ) ) . '</a></p>';

        return $this->page( 409, __( 'This link has been used. The action did not complete.', 'hexa-plugin-core' ), $retry );
    }

    /** Keep redirects, assets, and theme behavior out of the standalone confirmation document. */
    private function page( int $status, string $title, string $form = '' ): array {
        $text = esc_html( $title );
        return [
            'status' => $status,
            'html'   => '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $text . '</title></head>'
                . '<body><main><h1>' . $text . '</h1>' . $form . '</main></body></html>',
        ];
    }
}
