<?php
/** Report an optional unresolved field without discarding the remaining record. */
namespace SMP\Podcast\Importer;

/** A structure explicitly marks recoverable problems during field preparation. */
final class FieldWarning extends \RuntimeException {}
