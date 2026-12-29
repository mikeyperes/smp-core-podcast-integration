# Podcast importer

In Settings → Scale My Podcast → Settings → Sync / Import, press Scan once. Guests appear before Episodes. A missing or unreadable sheet is identified separately. The other sheet can still be used. Scanning does not write records.

Each episode shows the people already on the site, the people this import can add, and any missing or ambiguous names. Selecting an episode includes required rows and explains why. Review the combined selection, then confirm once. Each row has its own result. If a person fails, the episode still runs. New records keep all resolved names. An incomplete list never replaces existing relationships.

## Review and live results

A completed scan selects every new or changed record. The review count includes required references once. Clear, Select new and Select changed apply to one section. Back retains manual changes. Only Confirm import starts the run.

The image rule can be Off, fill a gap when the sheet and site both lack an image, or Always prefer the video. Scan reads og:image first. An optional YouTube Data API key in Core's credential store enables the official thumbnail list. The largest usable unpadded image wins. Without a key or a suitable image, the plugin reads YouTube oEmbed. The detector measures full-width digital black at both edges of a 4:3 JPEG and allows a short JPEG compression fringe. Matching margins stop at the 16:9 boundary or earlier for taller artwork. A bright transition is unnecessary. Dark camera noise and asymmetric margins remain intact. Test shows the prepared file without importing it. Each row reports the provider and dimensions. The source address remains unchanged and file matching uses the prepared bytes.

Confirmation saves the operator's run, reviewed rows, cursor and receipts in non-autoloaded WordPress options. The last report is separate. A full object-cache flush cannot discard those records. Activity renews the 24-hour deadline. The plugin deletes finished item snapshots and receipts, rejects expired reads and schedules deletion of abandoned state. Scan and review tickets are short-lived transients. A run already lost before this release cannot be recreated.

Each section shows its remaining and completed counts. The active browser advances one locked request at a time. Another tab reads the current operator’s checkpoints and can resume a paused import. Review, Confirm and progress share the same space above the list. Each finished row opens in place with its saved field values, edit and public or preview links, related records, terms and media. Incoming updates keep the visible record in place while earlier rows expand. The report reads current attachments and public links without rewriting stored receipts. Declare the structure’s images in its imageFields() map, using an empty metadata key for the featured image or a post metadata key for attachment IDs. Each photo shows its Media library link, file, generated sizes and added, reused or unchanged status. Source links appear for media attempted by this run. Failed rows show their reason. Last import opens with the same details for 24 hours.

## Older checkpoints

If the separate pending snapshot has expired, the dashboard identifies the current source and shows the remaining rows for review. Resume uses those current values. It checks every remaining row position, label, match and publication state again under the lock. A changed review or ambiguous match stops the write. Opening the screen never advances or rewrites the checkpoint. Completed records are never replayed.

## Change detection

Scan trims surrounding whitespace and normalizes line endings. Internal whitespace and text case matter. Post text compares decoded HTML entities. Taxonomy order and duplicate terms do not matter. Relationship order matters. A missing column never clears data. Explicitly emptying a previously supplied optional cell shows Changed once. Confirmation keeps the site value. A legacy row without field history cannot prove a blank was previously populated.

Image addresses compare exactly after trimming, including case, protocol, query and trailing slash. On import, the assigned original and prior imports with the same digest can be reused without changing other records’ addresses. Failed downloads keep the old image and remain eligible for retry. A scan does not fetch unchanged addresses. To detect a replacement behind an identical address, version the source URL or fetch and compare the file contents separately.

## Add a source

1. Implement one class using `SMP\Podcast\EpisodeSources\ImportSource`. Its settings methods are `id`, `label`, `description`, `unavailable_reason`, `fields` and `register_hooks`. Use an empty fields array and empty hook method for providers needing no setup.
2. Implement `identity(Structure $structure)` to return a stable data set ID without network access, then `describe(Structure $structure)` for the title and link. Keep the provider’s settings in its own binding map keyed by structure ID. Optional display metadata must fall back to the saved link when unavailable. Implement `read(Structure $structure)` returning an `Importer\Dataset` indexed by positive display positions. Each `Importer\Record` carries that position, an immutable external ID, the values from the structure's declared columns, and an optional row error and label. Pass structural errors as the dataset's second argument. Validate required columns and bound transport size and time in the provider.
3. Append an instance to the array passed to `smp_core_podcast_integration_episode_sources` and return the array. No engine, screen or structure change is needed. See `tests/support/FixtureSource.php` for an unregistered example.

## Add a structure

1. Extend `SMP\Podcast\Importer\Structures\Structure`. Define `definition` with a unique `id` and a `columns` map of field names to required flags. The definition contains only `id`, `title` and `columns`. A provider extension can register a saved setting separately. For Google Sheet, supply its Core link field key and option suffix under the structure ID via `smp_core_podcast_integration_google_sheet_bindings`.
2. Supply `label`, `heading`, `keys`, `query`, `identity` and `field`. Use `target` for post columns, metadata, taxonomy terms and featured images. For a custom destination, return a new kind and implement `prepareField` and `writeField` on the structure. Throw `FieldWarning` during preparation only for an optional field whose existing value should be kept. See `tests/support/FixtureStructure.php`. Override `identityKey`, `validate`, `comparable`, `initialMeta` or `status` when necessary. A status override must explicitly map and validate a filled status column. Published is the default. The New records setting also applies when resuming a saved run. Existing status is always retained.
   To add object details, override `reportField`, call the parent for the verified field value, then use `RowResult::person`, `taxonomy` or `asset` with local IDs. Report a skipped asset with ID zero and its reason. An external text URL alone does not count as a media import.
3. Declare related fields in `references()` as field names mapped to target structure IDs. The engine sorts targets before dependents and rejects cycles. List optional alternative headers in `aliases()` keyed by the canonical heading.
4. Return the new instance under its ID from `smp_core_podcast_integration_import_structures`. Add a structure suite for round trips, blank input, collisions and updates. Providers consume the definition automatically.

## Safety and recovery

The engine binds an external ID to the provider, data set and structure. Google exports use `ID` when populated, then the structure's best key. Episodes use video ID, audio URL or normalized title. Hosts use knowledge graph ID, email, slug or normalized name. A source without an immutable ID cannot reliably identify a renamed row if every other identifying field also changes. Supply an immutable ID for those records. Row positions never serve as identity.

Matching prefers saved keys, then video ID and eligible title fallback for episodes, or normalized name for profiles. Blank values never clear a site field. Existing records absent from the input remain intact. Guests use `name`, or `Title` only when the `name` header is absent. A blank `name` cell stays blank. `Title_custom_field` is the job title. `Audio File` is a required header that can have empty cells.

Core checks the dashboard capability and nonce. Review tickets expire after 15 minutes. Confirmation rechecks the source and site. The source title is pinned at scan time. No title fetch is required during a batch. Distinct video IDs can share a title. A title without a strong ID remains ambiguous when repeated. Each Core TaskRunner request processes one row under a connection lock and a two-minute reservation. Run checkpoints expire after 24 hours. After a pause, resume the confirmed snapshot or scan again. Changed site data is refused. Content, terms and metadata are verified within a database transaction. Rollback invalidates affected post, metadata, term, relationship and query caches. A temporary receipt records recoverable field warnings until the row checkpoint is saved. File downloads are separate. A missing profile or rejected image produces a row warning. Correct the source or create the profile and scan again to retry that field. The image limit is 8 MiB and 40 million pixels. CSV exports must be under 4 MiB.

Run `php tests/run.php`. The fixture source is loaded only by tests and is never registered in production.
