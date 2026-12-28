<?php
/** Verify the contract with a source that has no spreadsheet implementation. */
use SMP\Podcast\Importer\{Catalog, Dataset, Engine, FieldWriter, Fields, Matcher, Media, People, Planner, Record, Report, RunLock, RunStore, Source, Writer};
use SMP\Podcast\Importer\Structures\{Episodes, Hosts, Structure};
use SMP\Podcast\Tests\FixtureSource;

( static function (): void {
    $source = new FixtureSource( [ 'a' => [ 'name' => 'Alex' ] ] );
    check( 'a' === $source->read( new Hosts() )->records[1]->identity, 'Second source supplies external IDs and neutral records' );
    check( ! isset( \SMP\Podcast\EpisodeSources\Registry::all()[ $source->id() ] ), 'Fixture provider is absent from normal discovery' );
    foreach ( [ Engine::class, Catalog::class, Dataset::class, FieldWriter::class, Fields::class, Matcher::class, Media::class, People::class, Planner::class, Record::class, Report::class, RunLock::class, RunStore::class, Source::class, Writer::class, Structure::class, Episodes::class, Hosts::class ] as $class ) {
        $code = file_get_contents( ( new ReflectionClass( $class ) )->getFileName() );
        check( ! preg_match( '/EpisodeSources|GoogleSheet|SheetHeaders|SheetRecords|FixtureSource/', $code ), $class . ' has no source dependency' );
    }
} )();
