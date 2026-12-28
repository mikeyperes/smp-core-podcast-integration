# Podcast importer

In Settings → Scale My Podcast → Settings → Sync / Import, choose a structure. Check the provider, title and link. Scan, select rows individually or by group, review and confirm. A scan alone cannot create records. Only the selected, saved provider is read.

## Add a source

1. Implement one class using `SMP\Podcast\EpisodeSources\ImportSource`. Its settings methods are `id`, `label`, `description`, `unavailable_reason`, `fields` and `register_hooks`. Use an empty fields array and empty hook method for providers needing no setup.
2. Implement `describe(Structure $structure)` returning `identity`, `title` and `link`. The identity permanently identifies the data set. Implement `read(Structure $structure)` returning an `Importer\Dataset` indexed by positive display positions. Each `Importer\Record` carries that position, an immutable external ID, the values from the structure's declared columns, and an optional row error and label. Pass structural errors as the dataset's second argument. Validate required columns and bound transport size and time in the provider.
3. Append an instance to the array passed to `smp_core_podcast_integration_episode_sources` and return the array. No engine, screen or structure change is needed. See `tests/support/FixtureSource.php` for an unregistered example.

## Add a structure

1. Extend `SMP\Podcast\Importer\Structures\Structure`. Define `definition` with a unique `id` and a `columns` map of field names to required flags. For a configurable data set include the Core link field key as `field`, saved option suffix as `option` and a display `title`. Register any new Core setting with the structure's own module.
2. Supply `label`, `heading`, `keys`, `query`, `identity` and `field`. Map writes in `target`, using the base targets for common fields. Override `identityKey`, `validate`, `comparable`, `initialMeta` or `status` when necessary. A status override must explicitly map and validate a filled status column. The default is draft. Existing status is always retained.
3. Return the new instance under its ID from `smp_core_podcast_integration_import_structures`. Add a structure suite for round trips, blank input, collisions and updates. Providers consume the definition automatically.

## Safety and recovery

The engine binds an external ID to the provider, data set and structure. Google exports use `ID` when populated, then the structure's best key. Episodes use video ID, audio URL or normalized title. Hosts use knowledge graph ID, email, slug or normalized name. A source without an immutable ID cannot reliably identify a renamed row if every other identifying field also changes. Supply an immutable ID for those records. Row positions never serve as identity.

Matching prefers saved keys, then video ID and eligible title fallback for episodes, or normalized name for profiles. Blank values never clear a site field. Existing records absent from the input remain intact. The exact `name` column is required for Hosts. `Title` remains a different field. `Audio File` is a required header that can have empty cells.

Core checks the dashboard capability and nonce. Review tickets expire after 15 minutes. Confirmation rechecks the source and site. Each Core TaskRunner request processes one row under a connection lock and a two-minute reservation. Run checkpoints expire after 24 hours. After a pause, resume the confirmed snapshot or scan again. Changed site data is refused. Content, terms and metadata are verified within a database transaction. File downloads are separate. A missing profile or rejected image produces a row warning. Correct the source or create the profile and scan again to retry that field. The image limit is 8 MiB and 40 million pixels. CSV exports must be under 4 MiB.

Run `php tests/run.php`. The fixture source is loaded only by tests and is never registered in production.
