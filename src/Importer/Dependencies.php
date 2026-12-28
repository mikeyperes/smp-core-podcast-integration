<?php
/** Order registered structures and plan the links between their rows. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Importer\Structures\Structure;

/** Resolve references within a single preview without caching uncommitted records. */
final class Dependencies {
    /** Visit each target before its dependents regardless of registration order. */
    public static function ordered( array $structures ): array {
        $pending = $ordered = [];
        foreach ( $structures as $structure ) {
            $pending[ $structure->definition()['id'] ] = $structure;
        }
        while ( $pending ) {
            $before = count( $pending );
            foreach ( $pending as $id => $structure ) {
                if ( ! array_intersect( $structure->references(), array_keys( $pending ) ) ) {
                    $ordered[ $id ] = $structure;
                    unset( $pending[ $id ] );
                }
            }
            if ( count( $pending ) === $before ) {
                throw new AjaxFailure( 'Circular import dependencies. Check the registered structures.' );
            }
        }
        return $ordered;
    }

    /** Include only display names, never unrelated profile fields, in the lookup. */
    public static function index( Structure $type, iterable $records ): array {
        $index = [];
        foreach ( $records as $id => $values ) {
            $key = $type->referenceKey( $values[ $type->heading() ] ?? '' );
            if ( '' !== $key ) {
                $index[ $key ][] = $id;
            }
        }
        return $index;
    }

    /** Resolve each named reference once per target, even if several fields use it. */
    public static function annotate( Structure $type, Dataset $data, array $plan, array $types, array $sections ): array {
        // Summary: match against both the site and earlier sections of this scan.
        // Issue: references were discovered only at write time, after selection was locked.
        // Solution: carry the exact prerequisite row keys into review and resolve IDs afresh after commit.
        // Test: import-combined.php covers linked drafts, missing names and a rolled-back target.
        foreach ( array_unique( $type->references() ) as $target ) {
            $other = $types[ $target ] ?? null;
            $site = $incoming = [];
            if ( $other ) {
                try {
                    $site = self::index( $other, $other->records() );
                } catch ( AjaxFailure $error ) {
                    // A disabled record provider cannot supply a safe match.
                    $other = null;
                }
            }
            foreach ( $sections[ $target ]['rows'] ?? [] as $candidate ) {
                if ( $other ) {
                    $incoming[ $other->referenceKey( $candidate['label'] ) ][] = $candidate;
                }
            }
            foreach ( $plan['rows'] as &$row ) {
                $values = $data->records[ $row['row'] ]->values;
                foreach ( array_keys( $type->references(), $target, true ) as $field ) {
                    foreach ( $type->names( $values[ $field ] ?? '' ) as $name ) {
                        $key = $other ? $other->referenceKey( $name ) : '';
                        $matches = $site[ $key ] ?? [];
                        $candidates = $incoming[ $key ] ?? [];
                        $candidate = count( $candidates ) === 1 ? $candidates[0] : null;
                        $label = ucfirst( $field ) . ' · ' . $name;
                        if ( count( $matches ) === 1 ) {
                            $row['links'][] = [ 'label' => $label . ' · On site', 'id' => $matches[0] ];
                        } elseif ( ! $matches && $candidate && in_array( $candidate['status'], [ 'new', 'changed' ], true ) ) {
                            $row['links'][] = [ 'label' => $label . ( $candidate['status'] === 'new' ? ' · Will be created' : ' · Will be updated' ),
                                'requires' => $target . ':' . $candidate['row'] ];
                        } else {
                            $reason = match ( true ) {
                                ! $other => 'Could not check site records',
                                ! empty( $matches ), count( $candidates ) > 1 => 'Multiple matches',
                                null !== $candidate => 'Cannot import this row',
                                default => 'Missing link',
                            };
                            $row['links'][] = [ 'label' => $label . ' · ' . $reason, 'warning' => true ];
                        }
                    }
                }
            }
            unset( $row );
        }
        return $plan;
    }

    /** Use one eligibility rule for initial checks and server-side review. */
    public static function eligible( array $sections ): array {
        $allowed = [];
        foreach ( $sections as $id => $section ) {
            foreach ( $section['rows'] as $row ) {
                if ( in_array( $row['status'], [ 'new', 'changed' ], true ) ) {
                    $allowed[ $id . ':' . $row['row'] ] = $row;
                }
            }
        }
        return $allowed;
    }

    /** Expand only server-issued prerequisites, never row content supplied by the browser. */
    public static function selection( array $sections, array $keys ): array {
        $allowed = self::eligible( $sections );
        $selected = [];
        if ( ! $keys || count( $keys ) !== count( array_unique( $keys ) ) ) {
            throw new AjaxFailure( 'Choose one or more new or changed rows.' );
        }
        while ( $keys ) {
            $key = array_pop( $keys );
            if ( ! isset( $allowed[ $key ] ) ) {
                throw new AjaxFailure( 'Choose one or more new or changed rows.' );
            }
            if ( isset( $selected[ $key ] ) ) {
                continue;
            }
            $selected[ $key ] = true;
            foreach ( array_column( $allowed[ $key ]['links'] ?? [], 'requires' ) as $required ) {
                $keys[] = $required;
            }
        }
        return $selected;
    }
}
