# Scale My Podcast - Core Functionality

Hexa WordPress integration for podcast content, field structures, profile relationships, PowerPress metadata, feeds, shortcodes, a persistent audio/video player, Base Tools playback continuity, and release diagnostics.


> Feature base for HWS Skills. Read before building on this plugin; use or
> extend these features instead of rebuilding them.

**Purpose:** Podcast publishing, relationships, playback and delivery. **Admin:** WP Admin → Settings → Scale My Podcast. **Depends on:** PowerPress for feed synchronization; SMP Verified Profiles for profile-backed relationships.

## Design examples and styling

- [Front-end HTML and selector map](docs/frontend.html)
- [Asset loading and screen boundaries](docs/asset-loading.md)
- [Bundled Core library](HEXA_PLUGIN_CORE_LIBRARY.md)

## Features

### 3.24.0

- **Connect to Hexa PR Wire:** one button asks hexaprwire.com to turn every new episode into a press release. An administrator there approves it in the phone app; this site then gets its notice address by itself. The owner approves each release first. It looks again hourly while it waits.
- **Guest company:** guest profiles have a Press Release box with the company and its website; the press feed gives both (`company`, `company_url`). A title that only repeats the person's name is no longer given as a job title.
- **Switch:** Settings, Podcast, Press Feed tab. Nothing is sent before the button is pressed.
- **Code:** `src/Integrations/WireConnection.php`, `src/Fields/GuestPressFieldGroup.php`, Core's `PressReleaseSyndication\PodcastProtocol`. Test: `wp eval-file tests/wire-connection-wp.php`.

### 3.23.0

- **Press notice:** the moment an episode is published (by hand or on schedule), a signed notice (`X-Hexa-Timestamp`, `X-Hexa-Signature`: HMAC-SHA256 of `<time>.<body>` with the press feed's key; body `event`, `episode_id`, `site`) goes to the address saved in the Press Feed tab, so Publish writes its press release by itself. Each episode is announced once; one dated more than 7 days ago is not. A receiver that does not answer is tried again every 15 minutes, five times in all.
- **Switch:** Settings, Podcast, Press Feed tab, Notice address. Empty (the default) sends none. The tab shows the last notice's answer.
- **Code:** `src/Integrations/PressNotice.php`. Test: `wp eval-file tests/press-notice-wp.php`.

### 3.22.0

- **Press feed:** a private feed at `/feed/podcast-press/` with everything needed to write a press release about an episode: title, date, summary, number, season, duration, audio and video links, picture, categories, tags, every platform link, a transcript when the episode has one, each guest and host (name, job title, website, profile page, biographies, city, photo, public profile links) and the show (name, links, and the location, publication and press contact saved in the tab). A person's email, phone and address are never in it. The reader sends the feed's key in the `X-Hexa-Feed-Key` header; `q`, `limit` (up to 100) and `episode` narrow it; it is never cached. Off by default and separate from the internal feed and the public podcast feed, each with its own switch. Format: [docs/press-feed.md](docs/press-feed.md).
- **Switch:** Settings, Podcast, Press Feed tab. The key is made when the feed is first enabled, kept in Core's credential store, shown in full once, and replaced with "Make a New Key".
- **Code:** `src/Frontend/PressFeed.php`, `src/Settings/PressFeedSettings.php`, `src/Admin/PressFeedTab.php`.

### 3.21.1

- **YouTube featured images** measure paired black margins independently on both sides, including on dark artwork. The shared detector preserves 3:2 pictures and stops at the widescreen boundary. The 15 original thumbnails in the regression suite cover both formats.

### 3.21.0

- **Sync / Import** previews the final thumbnail and dimensions, prefers Open Graph, optionally uses the YouTube Data API through Core, then falls back to public oEmbed. It checks both margins before removing black bars. [Import details](docs/importer.md)
- **Resume** keeps confirmed rows and reports in non-autoloaded, expiring WordPress options across cache flushes. A completed import releases its private pending items.
- **Seasons & Schema** can point a show to a dedicated published page. The default remains the homepage. For video-only imports, enter a measured duration in the episode_duration column as MM:SS or HH:MM:SS. A dedicated page uses it for episode markup if measured seconds are unavailable.


### YouTube featured image
- **Does** Fill an empty source and record image from the video page’s og:image, with optional official thumbnails and a YouTube oEmbed fallback, or choose Always. Test shows the provider, URL, photo, dimensions and file type without importing.
- **Switch** Settings → Scale My Podcast → Settings → Sync / Import → YouTube featured image. Off until enabled.
- **Code** [Page image](src/Importer/VideoImage.php), [settings](src/Settings/ImportSettings.php).

### Sync / Import
- **Does** Scan Guests and Episodes together, resolve guest and host names, and show missing links. A saved sheet still works when the other one is missing. Guests use `name` or, when absent, `Title`. The job title stays in `Title_custom_field`.
- **Use** Open Settings → Scale My Podcast → Settings → Sync / Import. Every new and changed row starts checked. Clear a section or uncheck exceptions. Problem rows show why they cannot be selected. Selecting an episode includes its required new guests. Review once and confirm to write people first, then episodes. Review, confirmation and progress share one position above the list. Each completed row opens immediately with the record, saved fields, linked people, terms, images, media IDs, file and source links, warnings and errors. The record’s current photos appear even when unchanged, with Media library links and each generated size, dimensions and file address. A record without a photo says No image. Other rows remain Pending or Working. Reload, check a second tab or resume without losing completed details. Last import stays available for 24 hours.
- **Safety** New records default to Published. Choose Draft in Sync / Import to keep new records private. Changes save immediately and apply to remaining creations on Resume. Updates preserve status, plain-text ampersands and existing values under blank cells. Distinct video IDs may share a title. Conflicting source IDs and site matches block the row. Rollbacks invalidate affected caches, and interrupted rows retain field warnings. Missing required columns block import. Duplicate identities and ambiguous matches are reported. Failed images and unresolved people leave existing media or links intact and show a warning.
- **Extend** [Register a source or structure](docs/importer.md). One planner powers both preview and import.
- **Code** [Engine](src/Importer/Engine.php), [screen](src/Admin/ScanPanel.php), [provider](src/EpisodeSources/GoogleSheet.php).

### Podcast dashboard layout
- **Does** Overview figures, cards, recent items, player settings and operation results each use a full row at every screen width. Checkboxes stay with their labels. Podcast output inside Shortcodes previews stacks in admin only. Shared Hexa WP Core panels keep their own layout.
- **Use** Open Settings → Scale My Podcast. The layout applies automatically.
- **Code** [Dashboard](src/Admin/Dashboard.php) and [admin styles](assets/admin.css).

### Podcast settings and sheet columns
- **Does** Settings stay in one column. Episodes and Hosts each have sharing steps, a link and a live list of fixed headers (33 and 27). A Google Sheets URL appears below its field as a link that opens in a new tab (↗). It follows edits immediately and disappears when cleared or invalid. Each row starts with ⚪ while unchecked, ✅ when found or ❌ when missing. Required labels stay visible.
- **Switch** Go to Settings → Scale My Podcast → Podcast Settings → Google Sheet. Share each sheet with anyone who has the link as a Viewer, then paste each link.
- **Use** The administrator check reads only row one of the selected tab. It verifies anonymous access before comparing trimmed, case-sensitive names. Each check opens its list and updates public access and the count in place. Unreadable sheets leave the marks neutral. Episodes need `title` and `Audio File` for Ready. Hosts are optional and require `name` for their own check.
- **Refresh** Initial loads can reuse a saved result for one hour while the link and column rules match. Changing the link or choosing Check again refreshes the check. Unsaved previews write no settings or cache entries. No check imports records.
- **Extend** Implement [MappedSource](src/EpisodeSources/MappedSource.php) with `column_maps()` keyed by the preceding field key. Each list supplies an `id`, a `title` and `columns` keyed by fixed header with a boolean required flag. Google Sheet also identifies the saved link option for each list.
- **Code** [Fixed headers](src/EpisodeSources/SheetColumns.php), [header check](src/EpisodeSources/SheetHeaders.php) and [settings form](src/Admin/SettingsTab.php).

### Episode sources
- **Does:** One source supplies incoming episodes. Google Sheet keeps the manual WP All Import workflow for episodes and guest profiles. It needs an episodes link and WP All Import to be ready. Website opens the normal New episode editor for the configured post type. Existing saves, feed generation, audio precedence and PowerPress sync continue independently.
- **Switch:** Settings → Scale My Podcast → Podcast Settings → Episodes → New episodes come from. Core saves `option_podcast_episode_source`. On first load either saved sheet link selects `google-sheet`, otherwise `website`. An explicit selection wins, even when a provider becomes unavailable. Changing the selection preserves inactive fields.
- **Use:** `\SMP\Podcast\episode_source()` returns the saved ID. `wp smp-podcast episode-sources` and `GET /wp-json/smp-podcast/v1/episode-sources` return `selected` and a `sources` list with `id`, `label`, `description`, `ready` and `reason`. REST requires `manage_options`. No field values are returned.
- **Extend:** Implement [EpisodeSource](src/EpisodeSources/EpisodeSource.php) in one class. Use a unique lowercase WordPress key for `id()`, plain text for `label()` and `description()`, and null for `unavailable_reason()` when ready or a short reason otherwise. Keep discovery free of side effects. Return an array of uniquely named Hexa WP Core field definitions from `fields()` (or existing field keys to keep their locations). Store settings under the existing `option_podcast` context. Use `register_hooks()` to attach intake callbacks. It runs on init at priority 30 only for the selected, ready source. Never start the import during discovery.
- **Source cards:** Use a one-to-four-word label and a description of up to eight words. A null readiness reason shows Ready. Otherwise show Setup needed and name the next step in up to eight words. Return fields in display order and mark import files with `'advanced' => true` to put them under Advanced.
- **Website:** Choose New episode. For Posts, choose Podcast episode and save a draft first. Add the title, guest, audio and YouTube link. On save, WordPress measures readable uploaded audio and a blank season uses the previous or latest available season. Publishing assigns a number if automatic numbering is on. PowerPress can include the saved audio in the feed. Podcast search metadata appears on the episode page when enabled.
- **Google Sheet:** Share each sheet with anyone who has the link. Enter the episodes link and optionally the Hosts link. Advanced holds the two import files. Enable WP All Import, update the sheet, then run the corresponding import manually in WP All Import. Selecting this source starts no import.
- **Storage:** Posts uses regular WordPress posts. Episodes section keeps episodes separate from articles. Changing storage does not move existing episodes. They may disappear from podcast pages and the feed. [Podcast Settings](src/Admin/SettingsTab.php) saves source, storage, host and links together.
- **Host:** Choose a published Person as the primary host. When enabled, default-host assignment fills only new episodes without a host. Existing assignments stay intact.
- **Code:** [Registry](src/EpisodeSources/Registry.php) consumes the `smp_core_podcast_integration_episode_sources` filter once per request. Register the filter in the provider plugin when loaded, before field registration. Let the provider's autoloader load its class inside the callback after the podcast interface is available. Duplicate IDs and invalid entries are ignored. If the provider is disabled its saved ID remains visible as unavailable, and no substitute intake runs.

```php
// Append the provider without changing the podcast selector or discovery APIs.
add_filter( 'smp_core_podcast_integration_episode_sources', static function ( array $sources ): array {
    $sources[] = new \MyPlugin\EpisodeSource();
    return $sources;
} );
```

- Podcast links lists each platform once and counts only valid web addresses. The platform keys and shortcode are under [Podcast platform URL](#podcast-platform-url).

- Episode and settings diagnostics name Hexa WP Core as the field engine. Existing diagnostic and snippet IDs remain compatible.

- Hexa WP Core 3.69.2 owns episode and podcast settings fields, including front-end relationship and audio attachment reads. Existing keys and PowerPress enclosure precedence are preserved. When PowerPress sync is enabled, Core renders the synced summary, audio URL and duration as read-only.

- Every page a podcast site's default menus link to is in the page catalog: About the Podcast and the Host page under About, Become a Guest, and the contact page named Connect (`/connect/`, the old `/contact/` address still matches).
- Site-type sitemap rule: on a podcast site the authors sitemap is off, since the episodes are the posts. Bundles Hexa WP Core 3.54.0.
- `[smp_season_field name="number|date_range|episode_count|first_date|last_date" format="M j, Y"]` reads the current season archive or an explicit `term` ID/slug. A shared season cache stores published episode counts and date bounds, invalidated on post, classification and term changes. Missing context or dates return empty output. See [season shortcode](docs/season-fields.md).

- Public season archives, episode numbering, measured MP3 duration and size, linked podcast schema, complete RSS tags, and required page setup. New schema and numbering switches default off.


- **Primary host**: the existing show-level host picker now explicitly selects a published Person profile. `PodcastSettings::primary_host_id()` validates the profile and exposes it to consumers; `default_host_id()` remains compatible and seeds only episodes with no assigned host. The picker lists published profiles and rejects non-Person selections when saved in Core. The show publisher is a separate identity. PodcastSeries schema references the primary host as actor without duplicating their Person definition.


- Explicit page surfaces provide episode counts, formatted metrics, the latest episode, and a subject table through the existing shortcode registry. No automatic assets or output.
- Optional profile episode schema references the configured canonical site publisher and merges typed relationship fragments by ID so Person subjectOf links survive graph validation. It uses the shared Hexa graph and the profile owner's Person ID. Enable `smp_podcast_profile_episode_schema` only for sites migrating existing output.
- See [page surfaces](docs/page-surfaces.md).


- `[smp_guest_count]` displays the distinct linked guest profiles across published episodes, plus distinct sanitized fallback names only for episodes without a linked guest. Uses the configured episode type and EpisodeData APIs, caches for one hour (including zero), and invalidates on episode saves, metadata changes, and deletion. Plain localized number, no markup or assets, no output until used. [Guest count](docs/guest-count.md).

- The catalog owns Episodes, single episodes, Podcast Host and Become a Guest. Native layouts belong to Base Tools; Voices and guest profiles belong to Verified Profiles, with historical key ownership recorded.

- Canonical page definitions: [src/Pages/PageTypes.php](src/Pages/PageTypes.php), including native episode and taxonomy addresses, the Guests archive and its profile layout, and Podcast Host under About. Voices uses the live overview page; no Listen and Subscribe page is defined. The shared page manager handles ordinary pages only, through explicit setup; no automatic publishing.

- Episode presence checks via `[smp_episode_presence field="audio" post_id="0"]`, with `[mpp_episode_presence]` retained as a compatibility alias. Uses episode-owned parsed content, valid profile relationships, usable media and category filtering. No automatic visitor output. [Presence fields](docs/episode-elementor.md#episode-presence).

- Owns episode-to-guest relationships and Elementor host, guest and guest-episode queries; resolves profile context through the full Verified Profiles type list and guest type through Verified Profiles and episode type through podcast settings, including saved Elementor widget sources before query validation.

- Episode data shortcodes and related queries. [Usage and HTML](docs/episode-elementor.md).

### Listen button
- **Does:** Accessible audio trigger with matching video identity.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[smp_listen_button post_id="0" label="Listen" class=""]`; post_id 0 uses the current post.
- **Style:** `smp-listen-button`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::listen_button`.

### Watch button
- **Does:** Crawlable YouTube link with optional inline playback.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[smp_watch_button post_id="0" label="Watch" class="" element="a"]`; post_id 0 uses the current post.
- **Style:** `smp-watch-button`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::watch_button`.

### Podcast platform URL
- **Does:** Owner platform URL with podcast-options fallback.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[podcast_url social="spotify"]` loads Spotify. The default social key is empty and post_id 0 uses the current post.
- **Podcast links:** `listen_notes`, `spotify`, `soundcloud`, `google_podcast`, `apple_podcast`, `amazon`, `pandora`, `iheart`, `stitcher`, `blubrry`, `podchaser`, `deezer`, `tunein`, `anghami`, `jiosaavn`, `rss`, `inc_verified_profile`, `audible`, `imdb`, `gaana`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::podcast_url`.

### Episode field value
- **Does:** Reads a field or grouped field for an episode.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[episode_fields name="" post_id="0"]`; post_id 0 uses the current post.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::episode_fields`.

### Article guest links
- **Does:** Linked profile names from article relationships.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[article_guests post_id="0"]`; post_id 0 uses the current post.
- **Style:** `shortcode_article_guests`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::article_guests`.

### Episode host links
- **Does:** Linked host names for an episode.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[podcast_hosts post_id="0"]`; post_id 0 uses the current post.
- **Style:** `shortcode_podcast_hosts`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::podcast_hosts`.

### Episode host cards
- **Does:** Host template 20001 with profile-card fallback.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[display_single_episode_hosts post_id="0" must_have_thumbnail="false"]`; post_id 0 uses the current post.
- **Style:** `display_single_episode_hosts`.
- **Extend:** `smp_podcast_host_template_id` selects the host template.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::episode_hosts`.

### Guest directory
- **Does:** WordPress user cards linked to author pages.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[guest_grid]`; post_id 0 uses the current post.
- **Style:** `user-grid, user-card, view-member-button`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::guest_grid`.

### Episode guest profiles
- **Does:** Guest user profiles with legacy repeater fallback.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[display_guest_profile_info post_id="0"]`; post_id 0 uses the current post.
- **Style:** `guest-profile-wrapper, guest-profile`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::guest_profiles`.

### Episode host profiles
- **Does:** Host profile-post cards for an episode.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[display_host_profile_info post_id="0"]`; post_id 0 uses the current post.
- **Style:** `host-profile-wrapper`.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::host_profiles`.

### Default host value
- **Does:** Default host title, biography or platform URL.
- **Switch:** Always registered; empty when required episode/profile data is unavailable.
- **Use:** `[podcast_host id="title"] (also biography and url_<key>)`; post_id 0 uses the current post.
- **Code:** `src/Frontend/ShortcodeCallbacks.php::podcast_host`.

### Podcast content and classification
- **Does:** Podcast metadata on posts or an intentionally selected episode content type; explicit episode/article classification.
- **Switch:** Content settings; editor Content Kind control.
- **Use:** Automatic; `_mpp_content_kind` values `episode` and `article`.
- **Code:** `src/Content/ContentKind.php; src/Bootstrap/Registries.php; src/Settings/PodcastSettings.php`.

### Episode fields
- **Does:** Platform URLs, hosts, audio, numbering, duration and references.
- **Switch:** Custom Fields; `regsiter_acf_post_podcast`.
- **Use:** Automatic; stable group `group_6844c5d5cf57f`.
- **Code:** `src/Fields/EpisodeFieldGroup.php`.

### Podcast option fields
- **Does:** Podcast labels, importer settings, default host and platform URLs.
- **Switch:** Custom Fields; `register_theme_options`.
- **Use:** Podcast Settings; stable group `group_6848b7b0247cc`.
- **Code:** `src/Fields/PodcastOptionsFieldGroup.php`.

### Persistent player and navigation
- **Acceptance:** [Browser evidence and known automated-browser YouTube condition](docs/persistent-player-acceptance.md).
- **Does:** Singleton audio/video player; optional continuity uses HWS Base Tools AJAX Navigation 13.47.0 or newer.
- **Switch:** Persistent Player; `smp_podcast_playback_settings`, disabled by default.
- **Use:** Listen/Watch triggers; see Player and Elementor Contract below.
- **Code:** `src/Frontend/PersistentPlayer.php; src/Settings/PlaybackSettings.php`.

### Homepage interactions
- **Does:** Homepage-only filters, presentation rails and scroll cue.
- **Switch:** Automatic on the existing homepage presentation.
- **Use:** Automatic; Elementor homepage markup.
- **Code:** `src/Frontend/HomeInteractions.php`.

### Default host assignment
- **Does:** Assigns the selected default host without overwriting existing hosts.
- **Switch:** Snippets; `enable_post_functionality`, disabled by default.
- **Use:** Automatic on eligible content saves.
- **Code:** `src/Content/DefaultHost.php`.

### PowerPress synchronization
- **Does:** Synchronizes episode audio, duration, summary, numbering and enclosure.
- **Switch:** Snippets; `enable_powerpress_post_functionality`, disabled by default.
- **Use:** Automatic on eligible content saves.
- **Code:** `src/Integrations/PowerPressSync.php`.

### Internal RSS
- **Does:** Scoped internal podcast feed alongside the public PowerPress feed.
- **Switch:** Snippets; `enable_rss`, disabled by default.
- **Use:** `/feed/internal-rss/`.
- **Code:** `src/Frontend/InternalFeed.php`.

### Update Center
- **Does:** Displays plugin and bundled Core update reports on one tab.
- **Use:** Settings → Scale My Podcast → Update Center (`tab=update-center`); old `tab=updates` redirects.
- **Code:** `src/Admin/Dashboard.php`; `src/Bootstrap/runtime.php`.

### Core shortcode catalog
- **Does:** Lists all 11 distinct existing tags with parameterized examples, test descriptions and live output. The pre-refactor source contains 11 tags, not 22.
- **Use:** Settings → Scale My Podcast → Shortcodes.
- **Code:** `src/Frontend/Shortcodes.php` uses Core `ShortcodeRegistry` and `ShortcodeDefinition`; `src/Admin/Dashboard.php` uses Core `ShortcodeDisplayRenderer`.

### Elementor content-kind display rules
- **Does:** Adds Episodes and Articles under Singular using the plugin-owned `_mpp_content_kind` classification and existing episode compatibility rules.
- **Use:** Theme Builder display conditions `mpp_episode` and `mpp_article`; existing template assignments require no changes.
- **Extend:** Registers at priority 30 after the MPP helper, replacing matching instances without duplicate child entries.
- **Code:** `src/Integrations/Elementor/ContentKindRules.php`; `ContentKindCondition.php`, `EpisodeCondition.php`, `ArticleCondition.php`.

## Internals

- Standalone regression harness models WordPress metadata for the bundled Core field engine; `php tests/run.php` and `php tests/content-kind-migration.php`.
- Core registries, updater panels, authenticated operations and integration diagnostics live under `src/Bootstrap`, `src/Admin` and `src/Diagnostics`.

## Requirements

- WordPress 6.2 or newer
- PHP 8.0 or newer
- PowerPress for enclosure synchronization and the public podcast feed
- SMP Verified Profiles for profile-backed hosts and guests

Podcast fields use Hexa WP Core and retain their existing post metadata and option names.

## Architecture

- `smp-core-podcast-integration.php`: canonical WordPress bootstrap and updater configuration
- `initialization.php`: compatibility entrypoint for installations activated under the old basename
- `src/Bootstrap`: Core module registration and registries
- `src/Admin`: Hexa WP Core dashboard and authenticated operations
- `src/Fields`: canonical podcast field groups with stable field keys
- `src/Content`: content and default-host behavior
- `src/Frontend`: shortcodes, audio-source resolution, the persistent player, playback continuity, displays, and feeds
- `src/Integrations`: PowerPress synchronization
- `src/Diagnostics`: shared Hexa integration tests
- `lib/hexa-wordpress-plugin-core`: bundled shared UI, updater, registry, AJAX, and test runtime

The plugin defaults to existing WordPress posts. It does not migrate podcast archives to a new post type. A dedicated `episode` content model can be selected intentionally from the dashboard.

### Mixed-post content-kind contract

ScaleMyPodcast owns the protected `_mpp_content_kind` post-meta contract. Its
only valid values are `episode` and `article`. An explicit `episode` is
authoritative even before incidental podcast fields exist; an explicit
`article` vetoes podcast queries, Core episode fields, default-host processing,
PowerPress synchronization, and podcast player/shortcode resolution even if
legacy podcast metadata remains. Only posts with no content-kind metadata may
temporarily use the historical podcast-marker fallback. Invalid explicit
values fail closed.

Legacy podcast-marker fallback is a pre-backfill compatibility bridge, not a
permanent classifier. The guarded exact-ID migration disables it in the same
transaction that assigns the reviewed episode corpus, preventing a future
unclassified article with ordinary linked-media `enclosure` metadata from
entering podcast queries or integrations.

Classification is authored through the normal nonce-protected editor meta box.
The protected key is deliberately not REST-writable because first-time episode
classification has lifecycle side effects, including default-host assignment;
allowing a data-only REST write would bypass those guarantees.

The tools-only migration under `tools/` is not loaded by WordPress. It refuses
to infer corpus identity from the 158 published, 6 draft, and 1 private counts:
planning requires a read-only, externally reviewed, checksummed list of the
exact 165 IDs. It must not be run without its documented production gates.

## Compatibility Contracts

- Existing post, option, custom-field, and PowerPress metadata remains in place.
- Field group keys `group_6844c5d5cf57f` and `group_6848b7b0247cc` remain canonical.
- All nine legacy shortcode tags remain registered, plus the canonical `[smp_listen_button]` and `[smp_watch_button]` media triggers.
- The old active basename `smp-core-podcast-integration/initialization.php` migrates to the canonical plugin file automatically.
- The public PowerPress feed remains `/feed/podcast/`.
- Optional internal integration feed: `/feed/internal-rss/`.
- The player uses one audio element and one on-demand privacy-enhanced YouTube iframe. Audio URLs prefer PowerPress, then the episode `audio` field, `audio_url`, and the WordPress `enclosure` value; video uses the validated episode `urls_youtube` value.
- No unauthenticated admin AJAX action, public REST route, app shell, hash router, or alternate indexable response is introduced.

## Admin

Open **Settings > Scale My Podcast**. The dashboard uses Hexa WP Core for sidebar tabs, collapsible structures, content-type and field controls, snippets, shortcodes, update panels, dynamic buttons, and integration tests.

The **Persistent Player** tab includes an **AJAX player** section. **Keep playing across page clicks** is off by default; an explicitly stored legacy navigation choice migrates to it. The section links to Base Tools AJAX Navigation and warns when its dependency is missing, too old or disabled. With both switches on it shows a green ready note.

## Player and Elementor Contract

Use `[smp_listen_button]` or `[smp_watch_button]` in an Elementor Shortcode widget, WordPress content, or a PHP template. Optional attributes are `post_id`, `label`, and `class`; Watch also accepts `element="button"` for legacy button-only placement while its default output is a real YouTube anchor. The server-rendered controls carry both available media sources so visitors can switch formats without leaving the current episode. A native Elementor Watch button may retain its real dynamic YouTube URL and add the `smp-watch-button` class; the runtime intercepts only an unmodified primary click while inline video is enabled.

When AJAX player and HWS Base Tools AJAX Navigation (13.47.0+) are both on, the player renders on every eligible public page as a permanent aside with id smp-podcast-player. Its audio and YouTube frame remain inside that stable container. Base Tools owns all fetching, assets, document replacement, metadata and history. On hws:page-changed, delegated Listen/Watch controls reflect the current track and body spacing is restored. Later search-result insertions also inherit the current playback state. On hws:page-will-change, a nonpermanent player stops and releases its page handlers. Full reloads stop playback.

## Testing

Run the repository checks:

```bash
php tests/run.php
php tests/content-kind-migration.php
node tests/browser-player-runtime.mjs
```

Run the browser test with modern Node and Chrome in the same server test environment with loopback access. On a managed host, use `hexa-run <server> -- node <live-plugin-path>/tests/browser-player-runtime.mjs`. The site account can bind a local socket yet refuse its own HTTP requests. The preflight checks that socket before launching Chrome. No live pages or server changes are required.

On an authenticated WordPress installation, use **Tools > Hexa Integration Tests** and filter to `smp-core-podcast-integration`.

## Release History

### 3.4.2
- Record accepted desktop/phone playback evidence and the automated-browser YouTube sign-in condition. No playback behavior change.

### 3.4.1
- Refresh media button state when asynchronously loaded search results add new Listen/Watch controls.

### 3.4.0
- Remove the player-owned navigation, swap, asset and head synchronization engine.
- Add the opt-in AJAX player settings section, dependency warning and ready state.
- Migrate the stored legacy navigation choice; preserve audio/video with Base Tools permanent markup and refresh new page controls.


### 3.3.7

- Keeps source-archive housekeeping in the changelog instead of the Features list.
- Expands docs/frontend.html into separate real-markup and selector references for media controls, profile cards, the guest directory, and the player bar.
- Confirms unused About page runtime is already excluded; purges stale LiteSpeed HTML from 3.3.1 during rollout. No playback or template behavior changes.
- Bundles Hexa WP Core 3.47.0.

### 3.3.6

- Owns Episodes and Articles Elementor display rules under the existing mpp_episode/mpp_article keys and precedence.
- Supersedes matching helper rule instances without editing the helper or changing stored template conditions.
- Bundles Hexa WP Core 3.47.0.

### 3.3.5

- Scopes player loading to homepage, episodes and actual media shortcode output, including Elementor loops and MPP wrappers. Prints late shortcode stylesheet once.
- Loads homepage interactions only on the homepage and removes the footer external-link indicator module/CSS.
- Documents before/after asset inventories. Bundles Hexa WP Core 3.47.0.

### 3.3.4

- Registers all 11 existing shortcode tags through Core ShortcodeRegistry, preserving callback bindings and output.
- Drives the Shortcodes tab from the same definitions, with examples, test descriptions and real output.
- Bundles Hexa WP Core 3.47.0.

### 3.3.3

- Adds front-end HTML, asset documentation and the bundled Core library reference; completes the feature documentation.
- Renames Updates to Update Center with a legacy-address redirect, moves lifecycle/updater functions out of the main file, and stops tracking PHP runtime logs.
- Bundles Hexa WP Core 3.47.0.

### 3.3.2

- Preserves all three stale source copies on verified archive branches and establishes the live installed folder as the sole Git source on main.
- Bundles Hexa WP Core 3.47.0; runtime unchanged.

### 3.3.1

- Updates standalone WordPress stand-ins for Core 3.47.0, including initialized ACF and generic metadata APIs.
- Reads the bundled Core version dynamically; preserves the existing media markup expectations and fixtures.
- Bundles Hexa WP Core 3.47.0 and documents the feature base. Runtime behavior is unchanged.

### 3.3.0

- Removes the ACF Pro requirement: podcast settings, episode fields, row loops, location matching and ACF hooks run on Hexa WP Core 3.4.8 `Fields` (ACF when active, native otherwise). ACF is no longer a required dependency, admin notice or snippet test.
- Bundles Hexa WP Core 3.4.8 (from 1.1.9); tests use Core's shared Fields test support.

### 3.2.3

- Replaced the malformed legacy homepage scroll-cue snippet with a throttled,
  accessible, AJAX-lifecycle-safe runtime owned by the plugin.
- Contained the mobile homepage's horizontal presentation rails without
  changing desktop sizing or the persistent player surface.

### 3.2.2

- Added a protected, explicit `episode|article` content-kind contract for
  mixed WordPress post installations.
- Added fail-closed episode queries and integration boundaries so editorial
  articles cannot enter podcast playback, ACF, host, or PowerPress behavior.
- Added the guarded, exact-ID WP-CLI migration and rollback artifacts for the
  reviewed Michael Peres Podcast episode corpus.

### 3.2.1

- Kept every server-rendered Watch control as a real crawlable YouTube anchor while preserving inline video interception for ordinary primary clicks
- Created episode artwork only after a real track is selected so the idle fixed player cannot emit a broken empty image

### 3.2.0

- Rebuilt the fixed player as a branded persistent audio/video surface with dependency-free SVG controls and landscape episode artwork
- Added validated YouTube episode resolution, native Watch interception, and an Elementor-ready `[smp_watch_button]` trigger
- Added accessible Audio / Video switching with optional timestamp transfer while ensuring only one medium plays at a time
- Kept AJAX navigation fail-closed and eligible only while the selected audio or video medium is actually playing
- Added video, mode-switch, and timestamp-sync controls to the Persistent Player settings tab

### 3.1.7

- Reinitialized every imported Elementor element through its supported ready trigger so AJAX-loaded forms attach their submit lifecycle while active audio remains uninterrupted
- Strengthened the reCAPTCHA browser scenario to require a functional form submit handler, not only loaded markup and scripts

### 3.1.6

- Preserved active playback on an immediate first navigation to a Wordfence-protected destination by accepting only its byte-exact captured human-logger wrapper and exact same-origin 32-hex endpoint, then reconstructing the one-shot logger without executing fetched inline code
- Added browser coverage proving the safe logger runs once, altered Wordfence-like code still forces hard navigation, and audio remains continuous

### 3.1.5

- Reconciled the strict JetEngine initializer and Elementor reCAPTCHA policies into one runtime so both Loop Grid and form destinations preserve active playback
- Added combined browser coverage for trusted dependencies, tampered inline scripts, aborted execution, and a spoofed external reCAPTCHA host

### 3.1.4

- Preserved active playback across JetEngine Loop Grid destinations by allowing only byte-exact captured JetEngine data-store and popup initializers, revalidating and abort-checking them immediately before ordered execution, and retaining hard-navigation fallback for altered or unknown inline scripts
- Preserved active audio when navigating to Elementor form pages by accepting only the exact Elementor reCAPTCHA handle from its validated HTTPS hosts, API path, and explicit render mode

### 3.1.3

- Added strict JSON-only synchronization for JetEngine's exact page-context localization handle so Loop Grid surfaces can replace one another without re-executing fetched JavaScript

### 3.1.2

- Preserved strict JSON-only Elementor configuration synchronization while accepting WordPress's exact trailing `sourceURL` annotation on the already allowlisted Elementor config blocks

### 3.1.1

- Kept active audio playing across Cloudflare-protected pages by recognizing the exact same-origin, self-removing email-decoder asset during AJAX script preflight without executing fetched inline or untrusted scripts

### 3.1.0

- Added an accessible singleton bottom audio player with play/pause, seek, skip, rate, volume, artwork, download, close, Media Session, and remembered-preference controls
- Added PowerPress-first audio resolution with ACF `audio`, `audio_url`, and enclosure fallbacks
- Added the canonical `[smp_listen_button]` shortcode and compatibility with redesign `.ep-listen[data-mp3]` and `#ap-toggle` triggers
- Added playback-only same-origin HTML navigation with lazy history ownership, strict root/script/style/Elementor preflight, hard-navigation fallbacks, common head/schema synchronization, and bounded Elementor reinitialization
- Added a fully AJAX-saved Persistent Player settings tab with granular feature, timing, selector, and exclusion controls
- Preserved direct server-rendered HTTP documents, canonicals, JSON-LD, crawlable links, feeds, and the absence of public mutation endpoints
- Expanded local and live integration contracts for settings, source resolution, accessibility, SEO, and navigation safety

### 3.0.3

- Restored legacy guest-profile rendering when repeater rows exist in post meta but their historical ACF field definition is unavailable

### 3.0.2

- Fixed the AJAX-rendered ACF settings form so saves return to the canonical Podcast Settings tab instead of `admin-ajax.php`

### 3.0.1

- Replaced six expensive podcast-marker joins with one indexed `meta_key IN (...)` query
- Kept mixed post archives scoped without timing out dashboard, operation, shortcode, or schema checks

### 3.0.0

- Major namespaced and modular rewrite
- Hexa WP Core dashboard, registries, updater, and integration tests
- Existing-post content model preserved by default
- Corrected post-aware host and PowerPress processing
- Safe internal feed without global query mutation
- Consolidated shortcode runtime with legacy wrappers
- Removed duplicate profile/schema ownership and superseded flat dashboard code

### 2.1

- Legacy procedural plugin baseline

## License

Proprietary. Copyright Michael Peres / Hexa Web Systems.
