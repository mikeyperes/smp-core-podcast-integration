<?php
/** Report an optional unresolved field without discarding the remaining record. */
namespace SMP\Podcast\Importer;

/** A structure explicitly marks recoverable problems during field preparation. */
final class FieldWarning extends \RuntimeException {
    /** A new record can safely use the verified portion of a multi-value relationship. */
    public function __construct( string $message, public ?array $resolved = null ) {
        parent::__construct( $message );
    }
}
