<?php
/** Carry one source identity, display position and mapped values. */
namespace SMP\Podcast\Importer;

/** Never use a physical row number as a persistent identity. */
final class Record {
    /** Keep invalid rows visible in the report without making them writable. */
    public function __construct(
        public int $number, public string $identity, public array $values,
        public string $error = '', public string $context = ''
    ) {}
}
