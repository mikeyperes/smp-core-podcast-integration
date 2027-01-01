<?php

namespace Hexa\PluginCore\PublicComponents;

/**
 * The loader for public pages: a thin ring turning around an optional mark (such as a company icon),
 * with one line of text and, when the wait is slow or has failed, a button to try again.
 *
 * `html()` prints the markup, `enqueue()` prints its styles once per page, and `css()` returns them for a
 * host that prints its own style element. There is no script: the host sets `data-hexa-loader` to `loading`,
 * `slow` or `failed` and writes the words for that state into the text line, which screen readers announce.
 * `--hexa-loader-*` custom properties on any ancestor restyle it. Without the styles it is still readable text.
 */
final class Loader {
    /** The states a loader can be in; the first one is how it starts. */
    public const STATES = [ 'loading', 'slow', 'failed' ];

    /**
     * Print one loader, ready to show.
     *
     * `mark` is markup the host has already escaped. `slow` and `failed` are the words for those states, kept on
     * the element so a script never holds wording. An empty `retry` leaves the button out.
     *
     * @param array{label?:string,slow?:string,failed?:string,retry?:string,mark?:string,class?:string} $args
     */
    public static function html( array $args = [] ): string {
        $label = trim( (string) ( $args['label'] ?? '' ) );
        $label = '' !== $label ? $label : __( 'Loading' );
        $words = ' data-loading="' . esc_attr( $label ) . '"';
        foreach ( [ 'slow', 'failed' ] as $state ) {
            $text   = trim( (string) ( $args[ $state ] ?? '' ) );
            $words .= '' !== $text ? ' data-' . $state . '="' . esc_attr( $text ) . '"' : '';
        }
        $mark  = (string) ( $args['mark'] ?? '' );
        $retry = trim( (string) ( $args['retry'] ?? '' ) );

        return '<div class="' . esc_attr( trim( 'hexa-loader ' . ( $args['class'] ?? '' ) ) ) . '" data-hexa-loader="' . self::STATES[0] . '"' . $words . '>'
            . '<span class="hexa-loader__ring" aria-hidden="true">' . ( '' !== $mark ? '<span class="hexa-loader__mark">' . $mark . '</span>' : '' ) . '</span>'
            . '<p class="hexa-loader__text" role="status">' . esc_html( $label ) . '</p>'
            . ( '' !== $retry ? '<button type="button" class="hexa-loader__retry" data-hexa-loader-retry hidden>' . esc_html( $retry ) . '</button>' : '' )
            . '</div>';
    }

    /** Print the styles once per page, wherever the first loader appears. */
    public static function enqueue(): void {
        InlineStyles::enqueue( 'hexa-loader', self::css() );
    }

    /** The styles alone. They start showing after a short pause, so a fast answer never flashes a loader. */
    public static function css(): string {
        return '.hexa-loader{--hexa-loader-size:64px;--hexa-loader-line:2.5px;box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;max-width:100%;padding:16px;text-align:center}'
            . '.hexa-loader[hidden],.hexa-loader [hidden]{display:none}'
            . '.hexa-loader__ring{position:relative;display:grid;place-items:center;flex:none;width:var(--hexa-loader-size);height:var(--hexa-loader-size)}'
            // The faint full circle, then the bright arc that travels along it. Both are masked to a thin line, so the mark stays clear.
            . '.hexa-loader__ring::before,.hexa-loader__ring::after{content:"";position:absolute;inset:0;border-radius:50%;-webkit-mask:radial-gradient(farthest-side,#0000 calc(100% - var(--hexa-loader-line)),#000 calc(100% - var(--hexa-loader-line) + .5px));mask:radial-gradient(farthest-side,#0000 calc(100% - var(--hexa-loader-line)),#000 calc(100% - var(--hexa-loader-line) + .5px))}'
            . '.hexa-loader__ring::before{background:var(--hexa-loader-color,currentColor);opacity:.16}'
            . '.hexa-loader__ring::after{background:conic-gradient(from 0deg,#0000 0 30%,var(--hexa-loader-color,currentColor) 92%,#0000 92%)}'
            . '.hexa-loader__mark{display:grid;place-items:center;width:52%;height:52%;overflow:hidden}'
            . '.hexa-loader__mark :is(img,svg){display:block;width:100%;height:100%;object-fit:contain}'
            . '.hexa-loader__text{margin:0;max-width:34ch;font-size:14px;line-height:1.45;color:var(--hexa-loader-text,inherit);text-wrap:balance}'
            . '.hexa-loader__retry{box-sizing:border-box;min-height:40px;margin:0;padding:8px 18px;border:1px solid var(--hexa-loader-color,currentColor);border-radius:var(--hexa-loader-radius,8px);background:none;color:var(--hexa-loader-color,inherit);font-family:inherit;font-size:14px;font-weight:600;line-height:1.3;cursor:pointer}'
            . '.hexa-loader__retry:focus-visible{outline:2px solid var(--hexa-loader-color,currentColor);outline-offset:2px}'
            // Nothing is on its way any more: the arc goes and the mark steps back.
            . '.hexa-loader[data-hexa-loader=failed] .hexa-loader__ring::after{display:none}'
            . '.hexa-loader[data-hexa-loader=failed] .hexa-loader__mark{opacity:.55}'
            . '@media (prefers-reduced-motion:no-preference){'
            . '.hexa-loader[data-hexa-loader=loading]{animation:hexa-loader-in .3s ease .15s both}'
            . '.hexa-loader__ring::after{animation:hexa-loader-turn 1.1s linear infinite}'
            . '.hexa-loader:not([data-hexa-loader=failed]) .hexa-loader__mark{animation:hexa-loader-breathe 2.2s ease-in-out infinite}'
            . '@keyframes hexa-loader-in{from{opacity:0}}'
            . '@keyframes hexa-loader-turn{to{transform:rotate(1turn)}}'
            . '@keyframes hexa-loader-breathe{50%{opacity:.62}}'
            . '}';
    }
}
