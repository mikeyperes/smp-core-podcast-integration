<?php
/** Carry one source identity, display position and mapped values. */
namespace SMP\Podcast\Importer;

/** Never use a physical row number as a persistent identity. */
final class Record {
    public array $imageChoice = [];

    /** Resolve the mapped page before comparison, preserving a warning on optional failure. */
    public function prepareImage( Structures\Structure $type ): void {
        $mapping = $type->imagePage();
        if ( ! $mapping || $this->error || $this->imageChoice ) {
            return;
        }
        $field = $mapping['field'];
        $page = trim( $this->values[ $mapping['link'] ] ?? '' );
        $url = trim( $this->values[ $field ] ?? '' );
        $mode = \SMP\Podcast\Settings\ImportSettings::imageMode();
        $this->imageChoice = compact( 'field', 'url' ) + [ 'link' => $page ];
        if ( ! $page || 'off' === $mode || ( 'missing' === $mode && $url ) ) {
            return;
        }
        try {
            $found = VideoImage::find( $page );
            $this->imageChoice = $found + $this->imageChoice;
            $this->values[ $field ] = $found['url'];
        } catch ( \Hexa\PluginCore\WpAdminAjax\AjaxFailure $error ) {
            unset( $this->values[ $field ] );
            $this->imageChoice['url'] = '';
            $this->imageChoice['warning'] = $error->getMessage();
        }
    }

    /** Keep invalid rows visible in the report without making them writable. */
    public function __construct(
        public int $number, public string $identity, public array $values,
        public string $error = '', public string $context = ''
    ) {}
}
