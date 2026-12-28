<?php
/** Separate structural failures from individual record errors. */
namespace SMP\Podcast\Importer;

/** Bind a scan to the ordered data presented by its source. */
final class Dataset {
    /** Index records by their original position. */
    public function __construct( public array $records, public string $problem = '' ) {}

    /** Recheck the complete source before accepting a confirmation. */
    public function fingerprint(): string {
        return hash( 'sha256', serialize( $this ) );
    }
}
