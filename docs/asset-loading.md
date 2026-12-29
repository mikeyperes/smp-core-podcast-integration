# Asset loading

## Front end

- `assets/frontend-player.css` and `assets/frontend-player.js`: only with the enabled player on the homepage, singular podcast episodes, or requests that actually render a usable Listen/Watch shortcode. MPP's Listen wrapper delegates to that same shortcode and therefore marks usage too. Profile/category pages retain these assets only when their episode widgets render media controls.
- Media shortcode callbacks mark request-local FeatureUsage and enqueue the runtime during rendering, covering WordPress content, Elementor templates and loops without guessing which template is selected. Footer priority 5 prints a late stylesheet once when it missed wp_head. Footer scripts retain their existing defer/protection contract. Player markup prints only for the same usage boundary.
- `assets/home-interactions.css` and `assets/home-interactions.js`: homepage only, checked by is_front_page(). Exact legacy malformed Custom Code retirement remains global so the retired snippet cannot reappear on other pages.
- Profile and directory CSS prints once with the first shortcode output.
- External-link indicator footer CSS and its optional snippet/module have been removed. The old option is left untouched and unused.

## Release 3.3.5 asset inventory

Before (3.3.4): home, episode, profile and category each load home-interactions.css/js and frontend-player.css/js. Admin Playback loads admin.css/js only.

After: home retains all four; the episode, profile and category lose home-interactions.css/js and retain player.css/js because their actual media controls use it. A page without media shortcodes or episode classification loads neither front-end runtime. Admin Playback retains admin.css/js only.

## Admin

### Sync / Import (3.18.0)

Live row updates, result folds and thumbnail styles use the existing dashboard-only admin.js and admin.css. No new public assets or external libraries load. The observer runs only while a saved source has an incomplete run.

### Sync / Import (3.15.0)

The existing dashboard `assets/admin.css` and `assets/admin.js` handle the scanner only inside the settings form. The combined scan uses Core cards, detail folds, external links, pills, buttons and task progress. Only the import panel sizes selection controls and wraps the toolbar. Direct and AJAX tab visits use the same initializer. There is no new front-end asset. Check the homepage, an article, the podcast page and Settings before and after updating. Only Settings should include the dashboard assets.

The single-column dashboard in 3.11.1 and 3.11.2 changes only the existing admin stylesheet and Overview markup. Podcast examples use the dashboard stylesheet inside the Shortcodes panel. The asset list stays the same as in 3.11.0.

| Screen | 3.11.0 | 3.11.1 and 3.11.2 |
| --- | --- | --- |
| Home | home-interactions.css and .js | Same |
| Article without media | None | None |
| Podcast page without media controls | None | None |
| Podcast dashboard | admin.css and .js | Same |

Versions 3.12.0 through 3.14.0 keep the 3.11.2 inventory above. In 3.14.0 the same admin assets update and wrap Core external links under the two Google Sheet fields on Podcast Settings. The existing settings script updates the Episodes and Hosts marks and Core buttons independently. The existing dashboard admin.js and admin.css target the single-column settings form. Direct and Core AJAX tab loads initialize saved links once. Edits and Check again refresh only their own field through the existing administrator-only dashboard action and nonce. No new front-end scripts or styles load.

| Page | 3.10.0 | 3.11.0 |
| --- | --- | --- |
| Home | home-interactions.css and .js | Same |
| Article without media | None | None |
| Podcast page without media controls | None | None |
| Podcast Settings | admin.css and .js | Same |

The settings tab uses only the plugin's existing `admin.css` and `admin.js`. The delegated change handler disables hidden source fieldsets so their values are not submitted. Core loads WordPress media and its delegated field controls once on the plugin dashboard, including when another tab opens first.

In 3.9.1 and 3.10.0 the homepage, articles and podcast pages load neither admin asset. Existing front-end features keep their own loading rules.

- `assets/admin.css` and `assets/admin.js`: Dashboard::enqueue_assets checks the plugin settings page and matching screen hook. Other dashboard tabs share their navigation and form client.
- Core renderer assets belong to the tab rendering each Core component.

## Styling and markup

[Front-end HTML and selector map](frontend.html). Runtime output remains in `src/Frontend`; samples never replace runtime values or site styling.

## Release 3.3.7: About page cache correction

`/about/` has no media shortcode output, is not the homepage and is not podcast content. An uncached request correctly loads neither player nor homepage assets and emits no player markup. The normal anonymous address was a LiteSpeed cache hit still serving HTML with `ver=3.3.1` references. Purge affected page caches after installing this release, then check the normal anonymous address as well as an uncached URL. A cache-bypass check alone does not prove that existing cached pages were refreshed. No extra path exclusion or playback-code change is needed.

## Release 3.4.0 AJAX player inventory
Before: home loads player and homepage CSS/JS; an article with media controls loads player CSS/JS; About loads neither; Persistent Player admin loads admin CSS/JS.
After, both continuity switches on: home retains all four; articles and About load player CSS/JS and permanent markup. Every public destination needs the same permanent container. Admin remains admin CSS/JS only.
After, either continuity switch off: the existing feature-usage boundary remains; About loads neither, home and media output retain the player.
The player script contains no fetch, swap, head or asset synchronization. Base Tools alone loads its Turbo/navigation assets. The player runtime guards repeated execution and refreshes delegated controls after each completed navigation.

3.4.1 retains the same asset handles and boundaries. A scoped child-list observer refreshes playback state only when new Listen/Watch elements appear, including late search results.

## Sync / Import

The existing dashboard handles load assets/admin.css and assets/admin.js on the plugin settings screen. Core supplies TaskRunner for direct and AJAX-mounted tabs. Import logic starts only inside Sync / Import. No public asset handles were added. Verify the homepage, a published article, the podcast page and the signed-in settings tab before and after deployment.

Sync / Import photo results and image tests reuse the settings screen’s admin.js and admin.css. Photo links omit the text-link arrow. Test uses its intrinsic button width and shows the image provider. No additional visitor assets are loaded.

### Import thumbnails in 3.21.0

The existing admin script displays the prepared preview and row dimensions. Core's API key control renders in Sync / Import only. No new visitor assets are registered.
