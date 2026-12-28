<?php
/** Resolve named people against the profile provider, never foreign numeric IDs. */
namespace SMP\Podcast\Importer\Structures;

use SMP\Podcast\Importer\{Dependencies, FieldWarning};
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;

/** Require one match per person before replacing any relationship. */
final class People {
    /** Return ordered, unique profile IDs or a recoverable row warning. */
    public static function resolve( string $names, ?iterable $profiles = null ): array {
        $hosts = new Hosts();
        try {
            $index = Dependencies::index( $hosts, $profiles ?? $hosts->records() );
        } catch ( AjaxFailure $error ) {
            throw new FieldWarning( 'Cannot link ' . $names . '. ' . $error->getMessage() );
        }
        $ids = $warnings = [];
        foreach ( $hosts->names( $names ) as $name ) {
            $matches = $index[ $hosts->referenceKey( $name ) ] ?? [];
            if ( 1 !== count( $matches ) ) {
                $warnings[] = ( $matches ? 'Multiple profiles for ' : 'Missing profile for ' ) . $name . '.';
            } else {
                $ids[] = $matches[0];
            }
        }
        if ( $warnings ) {
            throw new FieldWarning( implode( ' ', $warnings ), array_values( array_unique( $ids ) ) );
        }
        return array_values( array_unique( $ids ) );
    }
}
