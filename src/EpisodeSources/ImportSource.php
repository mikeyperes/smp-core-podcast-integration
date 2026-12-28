<?php
/** Combine settings discovery with the portable importer source contract. */
namespace SMP\Podcast\EpisodeSources;

use SMP\Podcast\Importer\Source;

/** A provider implements this single interface to participate in both workflows. */
interface ImportSource extends EpisodeSource, Source {}
