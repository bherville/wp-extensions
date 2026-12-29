# pix-gallery

## 1.18.6

### Patch Changes

- **Clean Single-Row Filter Bar & Relocated MA+ Toggle** (`header.php`, `template-parts/filter-bar.php`, `assets/js/gallery-filters.js`, `style.css`):
  - Moved the 3-way `MA+` (`Hide | Blur | Show`) switcher from the sticky header into the gallery filter bar toolbar.
  - Collapsed Origin, Rating, Category, Series, and Tags into a clean, aligned **Filters** drawer (with active-filter count badge and `localStorage` persistence) and showed active filter pills only when filters are applied.

## 1.18.5

### Patch Changes

- **Header MA+ Hide/Blur/Show Toggle** (`header.php`, `functions.php`, `assets/js/theme.js`, `style.css`):
  - Restored an interactive 3-way `MA+` (`Hide | Blur | Show`) switcher in the sticky header for logged-in users, backed by `POST /wp-json/pix/v1/preferences/ma-mode`, matching the slideshow control.
  - Clears the client-side filter cache and reloads on change so gallery cards, rating chips, Explore covers, and slideshow state stay in sync.

## 1.18.4

### Patch Changes

- **Auto-Expand Positive Prompt on Single Artwork Pages** (`single.php`):
  - Opened the **Generation Details** `<details>` card by default whenever `pix_gen_prompt` is present so viewers see the positive prompt immediately without having to expand it manually.

## 1.18.3

### Patch Changes

- **Dynamic Explicit Rating Blur Label & Cache Ignore** (`inc/slideshow.php`, `inc/cache.php`):
  - Replaced hardcoded `MA-Scat · Explicit` slideshow blur label with the live rating term label (`%s · Explicit`).
  - Added `pix_seeded_default_terms` to cache option-change `$ignored` list.

## 1.18.2

### Patch Changes

- **Gate Standalone Fallback Admin Links** (`inc/dashboard-widgets.php`, `inc/admin-menu.php`):
  - Rendered KPI tiles in the standalone Dashboard Overview widget as static tiles when the user lacks `edit_posts`.
  - Gated standalone Overview links to `options-reading.php` and **Ratings & Content Settings** on `manage_options`, and **Manage Plugins** (`plugins.php`) on `activate_plugins`.

## 1.18.1

### Patch Changes

- **Remove Front-End `/roles/` Links** (`header.php`, `footer.php`, `functions.php`, `page.php`):
  - Removed the Roles & Permissions header icon link, footer link, `pix_theme_get_roles_url()` helper, and `pix_is_role_manager_page()` full-width page check now that Roles & Permissions lives exclusively in wp-admin.

## 1.18.0

### Minor Changes

- **Unified Native WP-Admin UI** (`assets/css/pix-admin-ui.css`, `inc/admin-menu.php`, `inc/cache-dashboard.php`, `assets/css/cache-admin.css`):
  - Added standalone `assets/css/pix-admin-ui.css` matching the Audit Log / Tag Cleanup card system (`#fff` cards, `1px solid #dcdcde`, `8px` radius, header + action buttons, KPI strip, flat Cache Dashboard cards).
  - Updated `Overview` and `Theme Settings` pages to use the unified card layout and grouped settings into **Appearance & Pagination**, **Slideshow & Discovery**, and **Appearance Shortcuts**.
  - Added `pix_theme_get_current_admin_page_slug()` so Cache Dashboard assets load reliably when menu titles contain pending badges.

## 1.17.0

### Minor Changes

- **Gallery Layout & Density Switcher** (`functions.php`, `template-parts/filter-bar.php`, `template-parts/artwork-card.php`, `assets/js/theme.js`, `assets/js/gallery-filters.js`, `style.css`): added zero-FOUC user-saved Grid/Masonry (natural aspect ratio with uncropped `medium_large` WebP swap) and Compact/Cozy/Large card density controls.
- **Explore Navigation Links** (`functions.php`, `header.php`, `footer.php`): added `pix_theme_get_explore_url()` and Explore links in the header and footer.
- **Companion Integrations** (`inc/gallery-api.php`, `inc/quick-edit.php`, `inc/bulk-edit.php`, `inc/cache.php`): wired muted tag/category tax clauses into dynamic gallery & slideshow REST queries, added autocomplete attributes to quick-edit and bulk-edit tag/series inputs, added audit log hooks for quick-edit/bulk-edit/unapprove/trash actions, and ignored `pix_shared_collections_index` and `pix_audit_db_version` in cache option-change invalidation.

## 1.16.0

### Minor Changes

- **Upload Artwork Navigation Links** (`functions.php`, `header.php`, `footer.php`, `style.css`):
  - Added `pix_theme_get_upload_url()` and capability-gated **Upload Artwork** links in the sticky header bar (icon button) and footer for authorized uploaders when `pix-gallery-ratings` is active.

## 1.15.1

### Patch Changes

- Fix Redis telemetry key names (`connected`, `engine`, `used_memory_human`, `maxmemory_human`) in the standalone **Pix Cache & Performance** dashboard widget fallback.

## 1.15.0

### Minor Changes

- **Standalone WordPress Main Dashboard Widgets Fallback** (`inc/dashboard-widgets.php`, `assets/css/dashboard-widgets.css`, `assets/js/dashboard-widgets.js`):
  - Add **Pix Gallery Overview** (Published/Pending/Drafts KPIs, 4 recent artworks with thumbnails, and theme quick links) and **Pix Cache & Performance** (hit rate, generation, backend telemetry, and zero-reload **Purge Cache**) when running without `pix-gallery-ratings`.
  - Automatically defers to the plugin's widgets when `pix-gallery-ratings` is active (`PIX_DASHBOARD_WIDGETS_REGISTERED`).

## 1.14.0

### Minor Changes

- **Single-Artwork Quick Edit Drawer** (`inc/quick-edit.php`, `assets/js/quick-edit.js`, `single.php`):
  - Add an **Edit Artwork** slide-over drawer on single artwork views for authorized editors/approvers to edit title, age rating, AI origin, categories, tags, series, and prompt visibility, or trigger **Send to AI Agent** directly without leaving the page.
- **Discovery & Browsing Modes** (`inc/gallery-api.php`, `inc/slideshow.php`, `inc/admin-menu.php`, `assets/js/gallery-filters.js`):
  - Add **Random** (seeded short-window shuffle consistent across pagination, slideshow, and caching) and **Most bookmarked** sort modes.
  - Add **Gallery Pagination** setting under **Pix Gallery → Theme Settings** supporting **Numbered pages**, **"Load more" button**, and **Infinite scroll**.
- **LCP Image Hints** (`template-parts/artwork-card.php`):
  - Eager-load the first row of page-1 gallery cards (`loading="eager"`) and mark the first card `fetchpriority="high"`.

## 1.13.1

### Patch Changes

- Fix stale cache after Bulk Edit or taxonomy edits:
  - Hook `set_object_terms`, `deleted_term_relationships`, and `added_post_meta`/`updated_post_meta`/`deleted_post_meta` (`_thumbnail_id`, `pix_gen_*`) in standalone `inc/cache.php`.
  - Explicitly call `pix_theme_bump_cache_generation()` in `pix_theme_rest_bulk_update()` and return `cacheGeneration` on `/bulk/update` and `/gallery` REST responses.
  - Use `fetchOpts.cache = 'no-cache'` on forced refreshes and update `cacheScope` from `data.cacheGeneration` in `gallery-filters.js` so `sessionStorage` stays aligned after Bulk Edit or Trash.

## 1.13.0

### Minor Changes

- Add granular **Cache Configuration, Live Statistics & Standalone Dashboard Fallback** (`inc/cache.php`, `inc/cache-dashboard.php`, `assets/css/cache-admin.css`, `assets/js/cache-admin.js`):
  - Honors master enable/disable switch, Audience (`all` / `guests`), Entry TTL (`60–86400s`), per-channel toggles (`gallery`, `slideshow`, `terms`, `queries`), Weak `ETag`/304 toggle, `X-Pix-Cache` debug header toggle, `sessionStorage` cache toggle + max views (`5–50`), and hover/focus prefetch toggle + delay (`40–500 ms`).
  - Records per-channel hits/misses/writes and gallery/slideshow render timings in memory (flushed on `shutdown` with zero per-call SQL overhead).
  - Provides a full standalone **Pix Gallery → Cache & Performance** dashboard, `pix-gallery/v1/cache/{stats,purge,reset-stats,toggle}` REST routes, and status-aware **Pix Cache** WP Admin Bar dropdown when running without `pix-gallery-ratings`.
  - Upgrades fallback **Pix Gallery → Overview** Cache card with live hit rate, **Cache Dashboard**, **Purge Cache**, and **Disable / Enable** actions.

## 1.12.0

### Minor Changes

- Add **Preference-Aware Viewer-Bucket Caching, Weak ETag/304 & Client Prefetch** (`inc/cache.php`):
  - Caches gallery view bundles (HTML grid, archive header, labels, pagination, and initial slideshow payload), slideshow REST batches, filter-bar term lists, per-post extracted slide metadata, and related-artwork IDs using `pix_gallery` object cache group (delegates to `pix-gallery-ratings` or runs standalone with a single bounded transient fallback for filter terms on MySQL-only hosts).
  - Emits `Cache-Control: private, no-cache, must-revalidate`, `Vary: Cookie`, and weak `ETag` (`304 Not Modified`) on `/pix-gallery/v1/gallery` and `/pix-gallery/v1/slideshow` (overriding WordPress core's `rest_send_nocache_headers` for logged-in users).
  - Defers card bookmark state when paired with `pix-gallery-ratings >= 1.11.0` so users sharing rating preferences share cached grids (`pixBookmarks` hydrates buttons client-side and syncs live with Slideshow View via `pix:bookmark-changed`).
  - Persists the filter cache in `sessionStorage` scoped by `(cacheGeneration, viewerBucket)` and adds `90 ms` hover/focus intent prefetch on filter chips and pagination links (skipped under `Save-Data`).
  - Adds a **Cache & Performance** card and **Purge Pix Cache** button to the fallback **Overview** page.

## 1.11.0

### Minor Changes

- Add unified top-level **Pix Gallery** wp-admin menu fallback and dedicated **Theme Settings** submenu (`inc/admin-menu.php`, `admin.php?page=pix-gallery-theme`) designed to share the menu cleanly with the `pix-gallery-ratings` plugin or stand alone when only the theme is active:
  - **Default Color Mode** (`System`, `Light`, or `Dark`) applied before first paint and used as the fallback when visitors have no saved `localStorage` preference.
  - **Fullscreen Slideshow** enable/disable toggle and **Default Slideshow Interval** (`3s`–`20s`).
  - **SEO Meta & ImageObject Schema** enable/disable toggle for guest-safe views.
  - Fallback **Overview** hub page (when plugin is inactive) and Appearance shortcuts (Customize, Navigation Menus, Reading Settings).

## 1.10.0

### Minor Changes

- Honor granular capabilities from `pix-gallery-ratings` (`pix_edit_published_artworks`, `pix_unapprove_artworks`, `pix_trash_published_artworks`, `pix_use_ai_reclassify`, `pix_manage_roles`) with clean `function_exists()` fallbacks when the plugin is inactive:
  - **Bulk Edit Mode** shows whenever the user holds *any* bulk-eligible capability and conditionally renders and enforces **Edit Fields**, **Send to AI Agent** (now supports reclassifying published posts), **Move to Pending**, and **Trash** strictly by their individual capability.
  - **Trash Buttons** in Slideshow, Lightbox, Single Artwork page, and Bulk Edit check `pix_current_user_can_trash_published()`.
  - Add subtle **Roles & Permissions** shield icon in the header and **Roles** link in the footer for users with `pix_manage_roles` / `manage_options`.
  - Render `[pix_role_manager]` pages full-width (matching `/review/`).

## 1.9.0

### Minor Changes

- Add admin/approver-only **Bulk Edit Mode** (`inc/bulk-edit.php`, `assets/js/bulk-edit.js`) right inside the main filtered gallery view (`pix_theme_current_user_can_bulk_manage()`):
  - Multi-card selection via click, **`Shift+Click`** range select, and **Select All** (prunes invisible selections automatically when filters or page change).
  - Sticky bulk toolbar with collapsible metadata drawer: **Age Rating**, **AI Origin** (set or clear), **Series** (keep/set/clear), **Categories** (keep/add/replace), **Add Tags**, and **Remove Tags**.
  - **Send to AI Agent** sequential bulk reclassification (with configurable warning confirmation modal and live progress strip).
  - **Move to Pending** (syncs header pending counter badge) and **Trash** (with confirmation modal).
  - Seamlessly clears filter cache and refreshes the active filtered grid and Slideshow View after every operation (`pix:gallery-refresh`).

## 1.8.0

### Minor Changes

- Add a **Move to Trash** button directly in all front-end artwork viewers for admins and approvers (`pix_approve_artworks` / `manage_options` + `delete_post` capability):
  - **Slideshow View:** top-bar Trash icon (and **`Delete`** shortcut) with an in-viewer confirmation overlay that pauses autoplay, prevents accidental deletion, removes all slides for the trashed post, advances to the next slide, and syncs the underlying gallery grid and cache (`pix:artwork-trashed`).
  - **Lightbox Viewer:** **Trash** toolbar button with matching confirmation overlay when viewing single artworks (stays hidden in Review Queue lightboxes).
  - **Single Artwork Page:** **Move to Trash** sidebar button redirecting cleanly to the next/previous artwork or gallery home.
- Backed by `POST /wp-json/pix-gallery/v1/artwork/trash` (reversible WordPress `wp_trash_post()`).

## 1.7.0

### Minor Changes

- Enable **multi-select across all gallery filters** (`Origin`, `Rating`, `Category`, `Series`, and `Tag`): selecting multiple values within a group matches **any** of them (OR / `IN`, e.g., `G` + `PG`), while combining across groups matches **all** (AND).
- Render individual removable active-filter pills (remove one value without clearing the rest of the group), emit readable comma-separated URL parameters (`/?rating=g,pg&category_name=anime,portraits`), and keep **Slideshow View** pagination and browser Back/Forward history fully synced.

## 1.6.0

### Minor Changes

- Make gallery filtering, sorting, live search, tag selection, and pagination **fully dynamic (zero page reloads)** via `inc/gallery-api.php` (`GET /wp-json/pix-gallery/v1/gallery`) and `assets/js/gallery-filters.js`.
- Support combining **Origin + Rating + Category + Series + Tag + Search + Sort** simultaneously with History API URL sync (`pushState` / `popstate`), optimistic chip updates, `AbortController` cancellation, in-memory response caching (invalidated on bookmark toggle), removable active-filter pills, live artwork count, `Clear all` control, shimmer loading bar, subtle card entrance transitions, and live **Slideshow View** payload synchronization (`pix:gallery-updated`).
- Preserve full progressive enhancement: all chips, card tags, and pagination links keep real `href`s for middle-click/new-tab and no-JS fallback, and server-side rating ceilings remain strictly enforced with `Cache-Control: no-store`.

## 1.5.2

### Patch Changes

- Replace the slideshow dock's **Show MA+** checkbox and **MA: Blurred** button with a single 3-way **MA+ (`Hide` / `Blur` / `Show`)** segmented toggle that defaults to the user's profile setting (`Blur` or `Show`), applies blur immediately even when the user's profile is set to `Show`, keeps autoplay progress intact when toggling between `Blur` and `Show`, and cycles via the **`M`** key (`Blur → Show → Hide → Blur`).

## 1.5.1

### Patch Changes

- Fix MA / MA-Scat images failing to blur in the fullscreen **Slideshow View** caused by an invalid `scale(1.06)` placed inside the CSS `filter` property. Move scaling to `transform`, increase blur radius (`calc(var(--pix-blur-radius, 24px) * 1.6)`), remove `filter` transition delay on blurred slides, and add a frosted `backdrop-filter` veil.
- Add a **Show MA+** checkbox control in the slideshow dock (with **`M`** keyboard shortcut and empty-state recovery button) so users allowed to view explicit ratings can hide or show MA / MA-Scat slides on the fly.

## 1.5.0

### Minor Changes

- Add fullscreen **Slideshow View** (`inc/slideshow.php`, `assets/js/slideshow.js`) triggered from the gallery filter bar and honoring the user's currently active filters (`origin`, `rating`, `sort`, `category`, `tag`, `series`, search, author, date) and content rating preferences.
- Include instant launch from already-loaded posts, background pagination via `GET /wp-json/pix-gallery/v1/slideshow` (with strict server-side rating filtering and `no-store` caching), multi-image set expansion, autoplay progress bar with configurable interval (`3s`–`20s`), Shuffle (`S`), Loop (`L`), Fit/Fill (`Z`), Bookmark sync (`B`), Artwork Info drawer (`I`), MA blur veil with per-slide reveal (`U`) and optional session toggle, native Fullscreen (`F`), touch swipe navigation, auto-hiding HUD on idle, and explicit **Hide HUD** lock (`H` or click image to restore).

## 1.4.2

### Patch Changes

- Add the **`ma-scat` (`MA-Scat` / `MA — Explicit (Scat)`, level 6)** rating tier with full explicit protection (login-required, MA blur/unblur mode, SEO/sitemap/OpenGraph suppression, and `pix_upload.py` support), plus a configurable **AI Agent Confirmation Warning** threshold (`pix_ai_warn_min_rating`, default `ma`) in **Settings → Pix Ratings** controlling which rating levels trigger the Review Queue confirmation modal and server-side check.

## 1.4.1

### Patch Changes

- Remove the rating / MA status pill from the sticky site header (users continue to manage rating and MA blur preferences from `/preferences/` and the account/footer links).

## 1.4.0

### Minor Changes

- Add the front-end Artwork Review Queue & Approval Wizard (`[pix_review_queue]`) with both step-by-step Wizard and Bulk Grid views, inline editing (title, age rating, AI origin, categories, tags, series, show/hide AI prompt), full AI generation metadata inspection, keyboard shortcuts, bulk Approve & Publish / Trash actions, dedicated `Artwork Reviewer` role (`pix_reviewer` + `pix_approve_artworks` capability), header/footer review link with live pending counter badge, full-width page template support, and shared lightbox integration.

## 1.3.0

### Minor Changes

- - **100% Site-Agnostic Portability (`pix-gallery-ratings`):** Replace hardcoded `"Bherville Pix"` text with `get_bloginfo( 'name' )`, add Yoast SEO & Rank Math OpenGraph/Twitter guards alongside Jetpack, add **Preferences Page** & **Bookmarks Page** dropdowns in **Settings → Pix Ratings** (auto-creating default pages on fresh activation and auto-binding existing slug-matched pages on upgrade), return `''` instead of 404 `/bookmarks/` URLs when unconfigured, generalize editor placeholders, and allow overriding `PIX_RATINGS_GH_REPO` via `wp-config.php`.
  - **Standalone Portability (`pix-gallery`):** Derive fallback header monogram dynamically from the site title, hide plugin-dependent rating/preference links when `pix-gallery-ratings` is inactive, use `pix_theme_get_bookmarks_url()` in the footer, skip `<meta name="description">` when Yoast/Rank Math/AIOSEO is active, and allow overriding `PIX_THEME_GH_REPO` via `wp-config.php`.

## 1.2.1

### Patch Changes

- Share a single 6-hour cached GitHub Releases API transient (`pix_wp_extensions_gh_releases`) across both the plugin and theme updaters to eliminate redundant outbound HTTP calls in WP Admin while keeping **Check again** instant.

## 1.2.0

### Minor Changes

- - **Series / Collections (`pix-gallery-ratings` + `pix-gallery`):** Register the `pix_series` taxonomy (`rest_base: series`, `/series/<slug>/`) with `pix_get_post_series_context()`, add a Series card with *Part X of Y* and Prev/Next-in-Series navigation on artwork pages, and show a Series filter row in the gallery bar whenever series exist.
  - **Image Resolution & Keyboard Shortcuts (`pix-gallery`):** Display artwork pixel dimensions, aspect ratio chip, and **Full Res** link in the sidebar; add `←`/`→` for Previous/Next artwork and `B` to toggle Bookmark on single artwork views.
  - **Clean SEO & `ImageObject` JSON-LD (`pix-gallery`):** Output `<meta name="description">` and schema.org `ImageObject` JSON-LD on guest-safe (`G`–`PG-13`) artworks while automatically omitting them on `R`/`MA` posts.
  - **CI Modernization:** Upgrade GitHub Actions (`checkout`, `setup-node`, `upload-artifact`) to `v7` to clear Node.js 20 deprecation warnings.

## 1.1.3

### Patch Changes

- Fix Safari/WebKit collapsing single artwork stage images to a tiny size by switching `.pix-stage-canvas` off flexbox and rendering the hero stage image directly at `pix-stage` / `full` resolution without `srcset`/`sizes` auto-sizing conflicts.

## 1.1.2

### Patch Changes

- Subtract WordPress admin bar height (`32px` desktop / `46px` mobile) from `body.admin-bar` min-height so the footer never clips off the bottom of the viewport, and offset the sticky header below the desktop admin bar.

## 1.1.1

### Patch Changes

- Scope `.pix-page-content` prose styles with `:where()` and protect `.pix-btn` contrast so button links inside pages (such as `/bookmarks/` and `/preferences/`) render with crisp white text instead of inheriting link blue. Flatten nested card borders on `/bookmarks/`.

## 1.1.0

### Minor Changes

- - **Security & Privacy Hardening (`pix-gallery-ratings`):** Block single-post REST API (`403`) and oEmbed leaks for disallowed ratings, exclude guest-disallowed posts (including `MA`) from XML sitemaps, strip OpenGraph / Twitter Card preview images on `MA` and guest-hidden posts, filter `Previous` / `Next` post links to skip hidden ratings, and register WordPress Privacy Tools data exporter & eraser hooks.
  - **Structured AI Generation Details (`pix-gallery-ratings` + `pix-gallery`):** Register REST-exposed `pix_gen_*` post meta with a WP Admin editor meta box and render a collapsible Generation Details card with Copy Prompt buttons and parameter chips on single artwork views.
  - **Per-User Bookmarks (`pix-gallery-ratings` + `pix-gallery`):** Add user-meta bookmarks, `POST /wp-json/pix/v1/bookmarks/toggle` REST endpoint, `[pix_bookmarks]` shortcode, card corner & sidebar bookmark buttons, and header/footer links.
  - **Theme UX & Performance (`pix-gallery`):** Switch gallery cards and single stage artwork to responsive `wp_get_attachment_image()` (`srcset`/`sizes`), upgrade related artworks to match shared tags/categories first, add Light/Dark prose typography for standard pages, and add Lightbox click-to-zoom (`Z`) plus a Full Res toolbar link.

## 1.0.7

### Patch Changes

- Add a dynamic Privacy Policy link to the site footer whenever a published Privacy Policy page is configured in WordPress Settings → Privacy.

## 1.0.6

### Patch Changes

- Add 3-way **System (default) / Light / Dark** theme mode switcher in the header (`header.php`, `assets/js/theme.js`, `style.css`).
- Track OS `prefers-color-scheme` changes live when set to System, with zero-flash early paint script (`functions.php`) and CSS `@media (prefers-color-scheme: dark)` fallback.

## 1.0.5

### Patch Changes

- Add Category filter chip row in `template-parts/filter-bar.php` (preserving active origin, rating, and sort parameters).
- Display clickable **Categories** links in the single artwork sidebar (`single.php`).

## 1.0.4

### Patch Changes

- Honor **Check again** (`update-core.php?force-check=1`) immediately by purging the GitHub release transient and resetting WordPress's 60-second update throttle.
- Shorten internal GitHub Releases API cache TTL from 6 hours to 5 minutes.
- Invalidate GitHub release cache whenever `update_themes` transient is cleared.

## 1.0.3

### Patch Changes

- Add `1200×900` `screenshot.png` thumbnail for the WordPress **Appearance → Themes** selector.

## 1.0.2

### Patch Changes

- Always return metadata from `update_themes_github.com` so WordPress populates `no_update` and exposes the native **Enable auto-updates** toggle in WP Admin → Appearance → Themes.

## 1.0.1

### Patch Changes

- Add native WordPress `Update URI` theme updater backed by GitHub Releases (`bherville/wp-extensions`, tag prefix `pix-gallery@`, asset `pix-gallery.zip`).
- Add automatic update cache invalidation after theme upgrades.

## 1.0.0

### Initial Release

- Pixiv-inspired dense responsive square-card artwork grid with sticky search, rating status pill, AI origin & allowed-rating filter chips, sort control, and popular `#tag` ribbon.
- Single artwork stage with high-res lightbox viewer, metadata sidebar, related artworks grid, and comments.
- Light/dark mode toggle persisted in `localStorage` with zero-flash early paint script.
- Full integration with `pix-gallery-ratings` corner badges, multi-image counters, restricted-rating notices, and MA click-to-unblur overlays.
