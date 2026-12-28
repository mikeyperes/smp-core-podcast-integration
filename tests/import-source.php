<?php
/** Verify the contract with a source that has no spreadsheet implementation. */
use SMP\Podcast\Importer\Catalog;
use SMP\Podcast\Importer\Structures\Hosts;
use SMP\Podcast\Tests\FixtureSource;

( static function (): void {
    $source = new FixtureSource( [ 'a' => [ 'name' => 'Alex' ] ] );
    check( 'a' === $source->read( new Hosts() )->records[1]->identity, 'Second source supplies external IDs and neutral records' );
    check( ! isset( \SMP\Podcast\EpisodeSources\Registry::all()[ $source->id() ] ), 'Fixture provider is absent from normal discovery' );
    foreach ( Catalog::all() as $structure ) {
        check( [ 'id', 'title', 'columns' ] === array_keys( $structure->definition() ), $structure->label() . ' declares only a portable schema' );
    }
    $directory = dirname( __DIR__ ) . '/src/Importer';
    $files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ) );
    foreach ( $files as $file ) {
        if ( 'php' !== $file->getExtension() ) {
            continue;
        }
        $code = file_get_contents( $file->getPathname() );
        check( ! preg_match( '/EpisodeSources|GoogleSheet|SheetHeaders|SheetRecords|FixtureSource|google_sheet|field_68490cabe88f|field_68490cabe879f|smp_podcast_title_/i', $code ),
            $file->getBasename() . ' has no provider or provider setting dependency' );
    }
} )();
