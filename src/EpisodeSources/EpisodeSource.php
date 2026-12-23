<?php
/** Defines a way to bring episodes into the existing podcast content model. */

namespace SMP\Podcast\EpisodeSources;

/** Sources own their settings and intake hooks, independent of downstream processing. */
interface EpisodeSource {
    /** Return a stable, unique WordPress key for stored selections. */
    public function id(): string;

    /** Name the source in one to four words for its card and discovery APIs. */
    public function label(): string;

    /** Describe intake in one card line of up to eight words. */
    public function description(): string;

    /** Return null when ready, or the next setup step in up to eight words. */
    public function unavailable_reason(): ?string;

    /** Return Core definitions or field keys in display order. Set 'advanced' => true for the Advanced fold. */
    public function fields(): array;

    /** Attach intake hooks once selected and ready, without running an import. */
    public function register_hooks(): void;
}
