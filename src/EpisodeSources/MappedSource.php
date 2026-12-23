<?php
/** Let sources describe header or field names without changing existing providers. */

namespace SMP\Podcast\EpisodeSources;

/** Optional extension for sources with editable field maps. */
interface MappedSource extends EpisodeSource {
    /** Key maps by the preceding field key and rows by stable field identifiers. */
    public function column_maps(): array;
}
