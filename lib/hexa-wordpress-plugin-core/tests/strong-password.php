<?php
/** Check the password rules on the server. `--fixture` prints them for tests/strong-password.js, which compares the page's script. */

declare(strict_types=1);

use Hexa\PluginCore\StrongPassword\PasswordRules;

/** Stand in for WordPress's encoder. */
function wp_json_encode( mixed $value, int $flags = 0 ): string|false {
    return json_encode( $value, $flags );
}

$source = dirname( __DIR__ ) . '/src/StrongPassword';
require_once $source . '/PasswordRules.php';

$custom = [
    'min' => 16, 'max' => 20, 'labels' => [ 'length' => 'From {min} to 20 characters' ],
    'forbid' => [
        'edges'   => [ 'label' => 'No space at the start or end', 'pattern' => '^ | $' ],
        'control' => [ 'label' => 'No tabs or line breaks', 'pattern' => '[\x00-\x1f]' ],
        'tilde'   => [ 'label' => 'No ~~', 'pattern' => '~~' ],
    ],
];
$passwords = [ '', 'short', 'alllowercaseletters', 'Abcdefghij1!', 'Abcdefghijklmn1!', 'Abcdefghijklmnopqrstu1!', ' Abcdefghijklmn1!', 'Abcdefghijklmn1! ', "Abcdefghijklmn1!\n",
    "Abcdefg\thijklmn1!", 'Éabcdéfghijklmn٣€', 'ABCDEFGHIJKLMNOP', '1234567890123456', "Abcdefghijklmnop1\u{A0}", "Abcdefghijklmnop1\u{FEFF}", "Abcdefghijklmnop1\u{85}", 'Abcdefghijklmn1😀',
    'Abcdefghijkl~~1!', 'ǅabcdefghijklmn1!', '<script>Aa1!</b>' ];

if ( in_array( '--fixture', $argv, true ) ) {
    $sets = [];
    foreach ( [ [], $custom, [ 'symbol' => false, 'digit' => false ] ] as $values ) {
        $rules  = new PasswordRules( $values );
        $sets[] = [ 'rules' => json_decode( $rules->json() ), 'cases' => array_map( static fn( string $password ): array => [ $password, $rules->rows( $password ), $rules->rows( $password, 'Abcdefghijklmn1!' ) ], $passwords ) ];
    }
    echo json_encode( $sets, JSON_THROW_ON_ERROR );
    exit;
}

$plain  = new PasswordRules();
$strict = new PasswordRules( $custom );
$checks = [
    'The library copies are the files of the recorded release, unedited.' => '1.1.0' === trim( (string) file_get_contents( $source . '/library/VERSION' ) )
        && 'f69875a2ab23d59edc5f2d59222f3448bb524114' === sha1( 'blob ' . filesize( $source . '/library/rules.json' ) . "\0" . file_get_contents( $source . '/library/rules.json' ) )
        && '19dfe016225fe95e1499426c3376ad3e3855e18a' === sha1( 'blob ' . filesize( $source . '/library/strong-password.js' ) . "\0" . file_get_contents( $source . '/library/strong-password.js' ) ),
    'The defaults come from the rules file.' => [] === $plain->problems( 'Abcdefgh1!' ) && [ 'At least 10 characters' ] === $plain->problems( 'Abcdefg1!' ),
    'Every missing kind of character is named.' => [ 'A capital letter', 'A number', 'A symbol, such as ! or #' ] === $plain->problems( 'abcdefghij' ),
    'Letters and numbers of other alphabets count.' => [] === $plain->problems( 'Éабвгдежзи٣€' ),
    'A plugin changes the length and its words.' => [ 'From 16 to 20 characters' ] === $strict->problems( 'Abcdefghij1!' ) && [ 'From 16 to 20 characters' ] === $strict->problems( 'Abcdefghijklmnopqrstu1!' ),
    'Characters are counted, not bytes.' => [] === $strict->problems( 'Ééééééééééééé1!a' ),
    'A forbidden thing has a row only while it is there.' => [ 'No space at the start or end' ] === $strict->problems( 'Abcdefghijklmn1! ' ) && ! in_array( 'edges', array_column( $strict->rows( 'Abcdefghijklmn1!' ), 'id' ), true ),
    'A dropped rule has no row and no words.' => ! isset( ( new PasswordRules( [ 'symbol' => false ] ) )->labels()['symbol'] ) && [] === ( new PasswordRules( [ 'symbol' => false ] ) )->problems( 'Abcdefghi1' ),
    'The words list every rule a screen can print.' => [ 'length', 'lower', 'upper', 'digit', 'symbol', 'edges', 'control', 'tilde' ] === array_keys( $strict->labels() ) && isset( $strict->labels( true )['match'] ),
    'Two boxes must hold the same.' => [ 'Both boxes match' ] === $plain->problems( 'Abcdefgh1!', 'Abcdefgh1?' ) && [] === $plain->problems( 'Abcdefgh1!', 'Abcdefgh1!' ),
    'Broken text is refused.' => [] !== $plain->problems( "Abcdefgh1!\xFF" ),
];
foreach ( $checks as $statement => $holds ) {
    if ( ! $holds ) {
        fwrite( STDERR, "FAIL: {$statement}\n" );
        exit( 1 );
    }
    echo "PASS: {$statement}\n";
}
