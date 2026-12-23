<?php
/** Let sources describe header or field names without changing existing providers. */

namespace SMP\Podcast\EpisodeSources;

/** Optional extension for sources with fixed column lists. */
interface MappedSource extends EpisodeSource {
    /** Key lists by source field key and columns by exact header name with a required flag. */
    public function column_maps(): array;
}
