<?php
/** Carry one source identity, display position and mapped values. */
namespace SMP\Podcast\Importer;

/** Never use a physical row number as a persistent identity. */
final class Record {
    public array $imageChoice = [];

    /** Ask for a video image only after matching and validating the destination. */
    public function imageRequest( Structures\Structure $type, int $id ): string {
        $mapping = $type->imagePage();
        if ( ! $mapping || $this->error || $this->imageChoice ) {
            return '';
        }
        $field = $mapping['field'];
        $link = trim( $this->values[ $mapping['link'] ] ?? '' );
        $url = trim( $this->values[ $field ] ?? '' );
        $mode = \SMP\Podcast\Settings\ImportSettings::imageMode();
        $this->imageChoice = compact( 'field', 'url', 'link' );
        if ( ! $link || 'off' === $mode || ( 'missing' === $mode && $url ) ) {
            return '';
        }
        // Summary: protect editorial images when filling a gap.
        // Issue: a blank source cell could replace an assigned site photo.
        // Solution: check the matched attachment before requesting a derived image.
        // Test: import-changes.php compares missing and always with an existing photo.
        if ( 'missing' === $mode && $id && Media::assigned( $id, $type->imageFields()[ $field ] ) ) {
            $this->imageChoice['retained'] = true;
            return '';
        }
        return $link;
    }

    /** Apply the reviewed answer without treating a derived URL as an original source cell. */
    public function applyImage( array $answer ): void {
        $field = $this->imageChoice['field'];
        $this->imageChoice = $answer + $this->imageChoice;
        if ( isset( $answer['warning'] ) ) {
            unset( $this->values[ $field ] );
            $this->imageChoice['url'] = '';
        } else {
            $this->values[ $field ] = $answer['url'];
        }
    }

    /** Resolve a legacy row whose checkpoint predates scan-time image choices. */
    public function prepareImage( Structures\Structure $type, int $id = 0 ): void {
        $link = $this->imageRequest( $type, $id );
        if ( $link ) {
            $this->applyImage( VideoImage::lookup( [ $link ] )[ VideoImage::page( $link ) ] );
        }
    }

    /** Keep invalid rows visible in the report without making them writable. */
    public function __construct(
        public int $number, public string $identity, public array $values,
        public string $error = '', public string $context = ''
    ) {}
}
