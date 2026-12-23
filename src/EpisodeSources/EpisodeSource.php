<?php
/** Defines a way to bring episodes into the existing podcast content model. */

namespace SMP\Podcast\EpisodeSources;

/** Sources own their settings and intake hooks, independent of downstream processing. */
interface EpisodeSource {
    /** Return a stable, unique WordPress key for stored selections. */
    public function id(): string;

    /** Name this source in the settings select and discovery APIs. */
    public function label(): string;

    /** Explain how editors bring in episodes. */
    public function description(): string;

    /** Return null when ready, or a short, public-safe reason when unavailable. */
    public function unavailable_reason(): ?string;

    /** Return Core field definitions or existing field keys to show for this source. */
    public function fields(): array;

    /** Attach intake hooks once selected and ready, without running an import. */
    public function register_hooks(): void;
}
