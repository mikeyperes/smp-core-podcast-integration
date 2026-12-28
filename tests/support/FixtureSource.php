<?php
/** Standalone provider used by tests and explicitly loaded CLI proof only. */
namespace SMP\Podcast\Tests;

use SMP\Podcast\EpisodeSources\ImportSource;
use SMP\Podcast\Importer\{Dataset, Record};
use SMP\Podcast\Importer\Structures\Structure;

/** No registration hook or production reference exposes this provider. */
final class FixtureSource implements ImportSource {
    /** Accept records keyed by an immutable external ID. */
    public function __construct( public array $rows, private string $name = 'Draft fixtures', private bool $grouped = false ) {}

    /** Isolate the test identity from any live provider. */
    public function id(): string {
        return 'fixture-source';
    }

    /** Mark every test report clearly. */
    public function label(): string {
        return 'Test source';
    }

    /** Use an unmistakable name in fixture-only settings tests. */
    public function description(): string {
        return 'Isolated test records';
    }

    /** Fixtures require no setup. */
    public function unavailable_reason(): ?string {
        return null;
    }

    /** Never expose a persistent settings field. */
    public function fields(): array {
        return [];
    }

    /** Tests inject this provider directly and never attach hooks. */
    public function register_hooks(): void {}

    /** Return the fixture namespace without loading records. */
    public function identity( Structure $structure ): string {
        $id = $structure->definition()['id'];
        if ( $this->grouped && ! isset( $this->rows[ $id ] ) ) {
            throw new \Hexa\PluginCore\WpAdminAjax\AjaxFailure( 'No saved link.' );
        }
        return $this->name;
    }

    /** No external service or saved option is needed. */
    public function describe( Structure $structure ): array {
        return [ 'identity' => $this->identity( $structure ), 'title' => $this->name, 'link' => '' ];
    }

    /** Translate arrays to the same contract as a remote provider. */
    public function read( Structure $structure ): Dataset {
        $records = [];
        $this->identity( $structure );
        $rows = $this->grouped ? $this->rows[ $structure->definition()['id'] ] : $this->rows;
        foreach ( $rows as $identity => $values ) {
            $number = count( $records ) + 1;
            $records[ $number ] = new Record( $number, (string) $identity, $values );
        }
        return new Dataset( $records );
    }
}
