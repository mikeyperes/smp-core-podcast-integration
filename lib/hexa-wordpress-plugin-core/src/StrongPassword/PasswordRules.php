<?php
/** The password rules of one screen, checked on the server from the same file as the page's script. */
declare(strict_types=1);

namespace Hexa\PluginCore\StrongPassword;

/**
 * Values are laid over `library/rules.json`. Rows, ids and words match the library's own `check()`.
 * The library is a tagged copy that is never edited here (docs/strong-password.md).
 */
final class PasswordRules {
    /** What each rule looks for, as the library's README gives it for servers. */
    private const TESTS = [
        'lower' => '/\p{Ll}/u',
        'upper' => '/\p{Lu}/u',
        'digit' => '/\p{Nd}/u',
        // The spaces are spelled out because PHP and the browser count a few of them differently.
        'symbol' => '/[^\p{L}\p{N}\x{09}-\x{0D} \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]/u',
    ];

    /** @var array<string,mixed> */
    private array $values;

    /**
     * Accept the library's own values (`min`, `max`, `lower`, `upper`, `digit`, `symbol`, `labels`) and `forbid`:
     * things a password may not hold, as id => [ 'label' => words, 'pattern' => expression without delimiters ].
     * A forbidden thing has a row only while the password holds it. Patterns run in PHP and in the browser, so keep
     * them to syntax both know.
     *
     * @param array<string,mixed> $values
     */
    public function __construct( array $values = [] ) {
        $defaults     = json_decode( (string) file_get_contents( __DIR__ . '/library/rules.json' ), true, 8, JSON_THROW_ON_ERROR );
        $labels       = array_merge( $defaults['labels'], $values['labels'] ?? [] );
        $this->values = array_merge( $defaults, [ 'forbid' => [] ], $values, [ 'labels' => $labels ] );
    }

    /**
     * Check one password. Leave `$again` out where the screen has one box.
     *
     * @return array<int,array{id:string,label:string,ok:bool}>
     */
    public function rows( string $password, ?string $again = null ): array {
        $labels = $this->labels( null !== $again );
        $length = mb_strlen( $password, 'UTF-8' );
        $rows   = [ [ 'id' => 'length', 'label' => $labels['length'], 'ok' => $length >= $this->values['min'] && $length <= $this->values['max'] ] ];
        foreach ( self::TESTS as $id => $pattern ) {
            if ( $this->values[ $id ] ) {
                $rows[] = [ 'id' => $id, 'label' => $labels[ $id ], 'ok' => 1 === preg_match( $pattern, $password ) ];
            }
        }
        if ( null !== $again ) {
            $rows[] = [ 'id' => 'match', 'label' => $labels['match'], 'ok' => '' !== $password && $password === $again ];
        }
        foreach ( $this->values['forbid'] as $id => $rule ) {
            // D keeps "$" at the very end, as in the browser. Anything but a clean "not found" counts as held.
            if ( 0 !== preg_match( '~' . str_replace( '~', '\~', $rule['pattern'] ) . '~uD', $password ) ) {
                $rows[] = [ 'id' => (string) $id, 'label' => $rule['label'], 'ok' => false ];
            }
        }
        return $rows;
    }

    /**
     * Name every rule the password breaks, in the words the page shows. An empty list means it may be used.
     *
     * @return string[]
     */
    public function problems( string $password, ?string $again = null ): array {
        return array_column( array_filter( $this->rows( $password, $again ), static fn( array $row ): bool => ! $row['ok'] ), 'label' );
    }

    /**
     * Give the words of every rule in use, for a screen that prints its own rows. Forbidden things come last.
     * Ask for `$again` when the screen has a second box, whose rule is "both boxes match".
     *
     * @return array<string,string>
     */
    public function labels( bool $again = false ): array {
        $labels = array_filter( $this->values['labels'], fn( string $id ): bool => 'match' === $id ? $again : (bool) ( $this->values[ $id ] ?? true ), ARRAY_FILTER_USE_KEY );
        $labels['length'] = str_replace( '{min}', (string) $this->values['min'], $labels['length'] );
        return $labels + array_map( static fn( array $rule ): string => $rule['label'], $this->values['forbid'] );
    }

    /** Give the same values to the page, for the `data-password-rules` attribute. Escape it as any attribute. */
    public function json(): string {
        return (string) wp_json_encode( $this->values, JSON_UNESCAPED_UNICODE );
    }
}
