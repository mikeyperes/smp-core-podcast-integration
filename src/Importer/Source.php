<?php
/** Supply a named data set and neutral records for a registered structure. */
namespace SMP\Podcast\Importer;

use SMP\Podcast\Importer\Structures\Structure;

/** A source owns transport, access checks and translation into declared fields. */
interface Source {
    /** Return the registered source ID. */
    public function id(): string;
    /** Name the provider on the screen. */
    public function label(): string;
    /** Return a stable data set ID without a network request. */
    public function identity( Structure $structure ): string;
    /** Describe the saved data set with title, link and stable identity. */
    public function describe( Structure $structure ): array;
    /** Return the current records and any structural error. */
    public function read( Structure $structure ): Dataset;
}
