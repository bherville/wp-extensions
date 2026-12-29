# pix-gallery-ratings

## 1.20.4

### Patch Changes

- **Explore Cover Censoring & MA+ Toggle Endpoint** (`includes/taxonomy-tools.php`, `assets/pix-taxonomy-tools.css`, `includes/user-preferences.php`):
  - Updated `pix_get_explore_directory_data()` to prefer non-explicit, non-muted artworks as category/series covers across all visible posts, and to blur fallback explicit/muted covers (`cover_blurred`) so explicit art is never shown uncensored in Explore.
  - Added `POST /wp-json/pix/v1/preferences/ma-mode` REST endpoint for toggling `disabled` / `blur` / `show` from the main viewer header, and preserved the user's highest explicit rating (`pix_last_explicit_rating`, e.g. `ma-extreme`) across Hide/Blur/Show toggles.

## 1.20.3

### Patch Changes

- **Positive Prompt Preview on Review Queue Bulk Grid** (`assets/pix-review.js`, `assets/pix-review.css`):
  - Added a compact 2-line **Positive Prompt** preview snippet (with full prompt tooltip) on Review Queue Bulk Grid cards whenever `gen_meta.prompt` is present.

## 1.20.2

### Patch Changes

- **Fix `__call()` Model Preference Bug & Add Google Gemini Model Setting** (`includes/ai-reclassify.php`, `includes/admin-settings.php`):
  - Fixed `using_model_preference()` being skipped because `WP_AI_Client_Prompt_Builder` delegates it via `__call()` (so `method_exists()` always returned `false`), which had left Google defaulting to the deprecated `gemini-4-argon`.
  - Added **Google Gemini Model** (`pix_google_ai_model`, default `auto`) under **Pix Gallery → Ratings & Content → AI Agent Reclassification**, populated from live Google models with automatic fallback.

## 1.20.1

### Patch Changes

- **Fix Google Gemini Deprecated Model (`gemini-4-argon`) Error in AI Reclassify** (`includes/ai-reclassify.php`):
  - Added `pix_get_google_preferred_models()` (`gemini-3-flash-preview`, `gemini-3.5-flash-lite`, `gemini-3.8-flash`, `gemini-3.5-flash`, `gemini-4-carbon`, filterable via `pix_google_ai_model_preferences`) so WordPress AI Client no longer defaults to the deprecated `gemini-4-argon`.
  - Added automatic retry across fallback models (plus dynamic extraction of any suggested `models/<id>` replacement) on 404 deprecation, free-tier `limit: 0`, 503 high-demand, or timeout errors.

## 1.20.0

### Minor Changes

- **Dynamic Live `age_rating` & `ai_origin` Taxonomies** (`includes/taxonomies.php`, `pix-gallery-ratings.php`, `includes/rendering.php`, `includes/user-preferences.php`, `includes/ai-reclassify.php`, `includes/cache.php`):
  - Replaced hardcoded rating/origin definitions in `pix_get_rating_levels()` and `pix_get_ai_origins()` with live WordPress taxonomy queries (`get_terms`) backed by durable term metadata (`_pix_rating_level`, `_pix_rating_explicit`, `_pix_rating_color`, `_pix_origin_short_label`, `_pix_origin_color`).
  - Added wp-admin term meta fields for `age_rating` and `ai_origin`, automatic slug-rename migration across site options and user `pix_max_rating` preferences (`edited_age_rating`), dynamic inline badge/pill CSS (`pix_get_dynamic_taxonomy_badge_css()`), and dynamic blur overlay & AI rubric labels (removing hardcoded `MA-Scat` strings).
  - Updated `pix_seed_default_terms()` to track seeded defaults in `pix_seeded_default_terms` (ignored by cache invalidation) so renamed or deleted default terms are never resurrected.

## 1.19.4

### Patch Changes

- **Bulk Edit Pending Artworks in Review Queue** (`includes/review-queue.php`, `assets/pix-review.js`, `assets/pix-review.css`, `assets/pix-admin-ui.css`):
  - Added `POST /wp-json/pix/v1/review/bulk-update` (`pix_current_user_can_approve`) to batch-update age rating, AI origin, categories (add/replace), tags (add/remove), series (set/clear), and AI prompt visibility across up to 50 pending artworks with audit logging.
  - Added **Bulk Edit (N)** panel in the Review Queue Bulk Grid (both `wp-admin` and front-end `/review/`) with Shift+Click range selection, tag/series autocomplete, **Apply Changes**, and **Apply & Approve**.

## 1.19.3

### Patch Changes

- **Role Manager `edit_theme_options` Toggle & Theme Link Gate** (`includes/roles-manager.php`, `assets/pix-roles.js`, `includes/admin-settings.php`):
  - Added `edit_theme_options` (**Manage Theme & Cache Settings**) to the Role Manager WordPress Core Capabilities accordion as an **Administrator-only** toggle (`admin_only: true`), enforced both client-side and server-side on save and role clone.
  - Gated the **Manage Themes** (`themes.php`) button on the Overview page's inactive-theme card on `switch_themes`.

## 1.19.2

### Patch Changes

- **Fix Delegated Role & WP-Admin Capability Access Gaps** (`includes/admin-settings.php`, `includes/cache-dashboard.php`, `includes/cache.php`, `includes/roles-manager.php`, `includes/upload-page.php`, `includes/review-queue.php`, `includes/dashboard-widgets.php`):
  - Allowed `edit_theme_options` users to access **Pix Gallery → Overview** (Theme & Cache cards) and **Cache & Performance** (submenu, page render, `option_page_capability_pix_cache_settings_group`, and admin bar Cache menu), matching `pix_current_user_can_manage_cache()`.
  - Enforced `read` lockout protection in `pix_rest_roles_save()` whenever a role retains any wp-admin Pix/management capability (`pix_manage_roles`, `pix_view_audit_log`, `pix_upload_artworks`, `pix_approve_artworks`, `manage_categories`, `edit_theme_options`).
  - Gated **Upload Artwork** and **Review Queue** submenu registration on `pix_current_user_can_upload()` / `pix_current_user_can_approve()` to prevent dead 403 menu links when required WP core capabilities are missing.
  - Broadened `pix_dashboard_can_view_overview()` to include delegated Upload, Role Manager, Audit Log, and Tag Cleanup capabilities, gated `edit.php` widget links on `edit_posts`, added Audit Log / Tag Cleanup footer links, and gated the **WordPress Users** button on `list_users`.

## 1.19.1

### Patch Changes

- **Remove Front-End `/roles/` View** (`includes/roles-manager.php`, `pix-gallery-ratings.php`, `includes/admin-settings.php`):
  - Removed the `[pix_role_manager]` shortcode, `pix_is_role_manager_page()`, nocache/noindex front-end hooks, `pix_roles_page_id` option/auto-page creation/settings row, and the `"Open Front-End Page ↗"` header button from the admin screen.
  - Updated `pix_get_roles_page_url()` to return the native wp-admin **Pix Gallery → Roles & Permissions** URL (`admin.php?page=pix-gallery-roles`) so `pix/get-site-summary` continues returning a valid link.

## 1.19.0

### Minor Changes

- **Unified Native WP-Admin UI & Navigation** (`assets/pix-admin-ui.css`, `pix-gallery-ratings.php`, `includes/admin-settings.php`, `includes/upload-page.php`, `includes/review-queue.php`, `includes/roles-manager.php`, `includes/taxonomy-tools.php`, `includes/audit-log.php`, `includes/cache-dashboard.php`, `includes/dashboard-widgets.php`):
  - Added native wp-admin submenu pages for **Upload Artwork** (`pix-gallery-upload`), **Review Queue** (`pix-gallery-review`), and **Roles & Permissions** (`pix-gallery-roles`) and removed the legacy front-end submenu shortcut links so every `Pix Gallery` menu item opens inside wp-admin.
  - Standardized all wp-admin screens onto the **Audit Log / Tag Cleanup** design system (`pix-admin-ui.css`: `#fff` cards, `1px solid #dcdcde`, `8px` radius, native WP header + actions, KPI strip, `.widefat striped` tables, and WP `#2271b1` controls) while preserving the front-end shortcodes (`/upload/`, `/review/`, `/roles/`) unchanged.
  - Fixed pending-badge `$hook` matching via `pix_get_current_admin_page_slug()` so Cache Dashboard and embedded app assets load reliably even when the `Pix Gallery` menu displays a pending count badge.
  - Added `pix-autocomplete` enqueue on `profile.php` / `user-edit.php` for the Muted Tags field.

## 1.18.0

### Minor Changes

- **Per-User Muted Tags & Categories** (`includes/muted-filters.php`, `user-preferences.php`, `rendering.php`, `query-filter.php`, `cache.php`): hide or blur specific tags and categories per user, enforced across browse, REST, feeds, adjacent links, slideshow, and viewer cache buckets (v3).
- **Named Bookmark Collections** (`includes/collections.php`, `bookmarks.php`, `assets/pix-ratings.js`): organize saved artworks into named collections with a quick collection picker popover, owner management bar, and optional shareable public links (`?collection=<token>`) that honor every viewer's content rating and mute settings.
- **Tag Autocomplete, Cleanup/Merge Tool & Explore Directory** (`includes/taxonomy-tools.php`, `assets/pix-autocomplete.js`, `assets/pix-taxonomy-tools.css`): live `/pix/v1/terms/suggest` autocomplete across upload, review, quick edit, bulk edit, and muted tags; `Pix Gallery → Tag Cleanup` admin tool with near-duplicate detection, manual merge, and unused term pruning; and a viewer-safe `/explore/` directory (`[pix_explore]`).
- **Duplicate & Near-Duplicate Detection** (`includes/duplicate-detection.php`, `upload-page.php`, `assets/pix-upload.js`): SHA-256 + 8×8 perceptual dHash indexing, batched admin backfill compatible with Advanced Media Offloader, `/pix/v1/duplicates/check` REST route, and client/server duplicate warnings on `/upload/` with override support.
- **Moderation & Activity Audit Log** (`includes/audit-log.php`, `roles-manager.php`, `abilities.php`): append-only `wp_pix_audit_log` table, `pix_view_audit_log` capability (schema v4), instrumentation across upload/review/AI/cache/roles/taxonomy/quick-edit/bulk-edit, `Pix Gallery → Audit Log` screen with CSV export, and 12th MCP ability `pix/get-audit-log`.

## 1.17.0

### Minor Changes

- **Embedded `pix:*` PNG Metadata Auto-Fill in `/upload/`** (`assets/pix-upload.js`):
  - Dropping a PNG tagged by `pix_upload.py` now parses `pix:metadata` (or individual `pix:*` / `Title` / `Description` / `Keywords` `iTXt` chunks) alongside existing A1111/ComfyUI generation metadata and automatically pre-fills Title, Caption, Age Rating, AI Origin, Categories, Tags, Series, and Generation Details.

## 1.16.1

### Patch Changes

- Add `'default' => array()` to optional/no-input `pix/*` ability `input_schema` definitions so calling `GET /wp-json/wp-abilities/v1/abilities/pix/<name>/run` without query args defaults cleanly instead of returning `400 ability_invalid_input`.

## 1.16.0

### Minor Changes

- **WordPress Abilities API & Built-In MCP Integration** (`includes/abilities.php`):
  - Registered the `pix-gallery` ability category and 11 `pix/*` abilities with `meta.show_in_rest = true` and `meta.mcp = { public: true, type: 'tool' }` so WordPress 7.2+, Jetpack MCP, and any MCP Adapter expose them automatically with zero separate server:
    - Read/Discovery: `pix/get-gallery-stats`, `pix/list-artworks`, `pix/get-artwork`, `pix/list-review-queue`, `pix/get-cache-stats`, `pix/list-roles`.
    - Moderation & Operations: `pix/approve-artwork`, `pix/update-artwork`, `pix/trash-artwork`, `pix/reclassify-artwork` (with explicit-rating confirmation guard), `pix/purge-cache`.
  - Safely no-ops on older WordPress installs lacking the Abilities API.
- **Fix Role Manager REST `permission_callback` TypeError** (`includes/roles-manager.php`):
  - Wrapped `pix_current_user_can_manage_roles()` in a zero-arg closure across all 8 `/pix/v1/roles/*` routes so PHP 8.3 does not throw a `TypeError` when WordPress passes `WP_REST_Request` as argument #1.

## 1.15.1

### Patch Changes

- Fix `TypeError` on `POST /wp-json/pix/v1/upload` by wrapping `pix_current_user_can_upload()` in a zero-arg closure so WordPress's `WP_REST_Request` argument is not passed as `?int $user_id`.

## 1.15.0

### Minor Changes

- **Custom Web UI Artwork Upload Page (`/upload/`, `[pix_upload_artwork]`)** (`includes/upload-page.php`, `assets/pix-upload.css`, `assets/pix-upload.js`):
  - Drag-and-drop, file picker, and clipboard-paste uploader supporting single images and multi-image sets (up to 10 images per post, validated strictly before sideloading with rollback on failure).
  - Pure-JS local PNG AI metadata parser (`tEXt`, `iTXt`, `zTXt`) auto-filling Automatic1111/Forge and ComfyUI generation details and defaulting AI origin to `ai-generated`.
  - Theme-matched controls for Title, Caption, Age Rating pills, AI Origin pills, Category chips, Tags + popular quick-add chips, Series with datalist, collapsible AI Generation Details, optional AI Agent reclassification (honoring explicit-rating confirmation warnings), destination selector (`Send to Review`, `Publish Now`, `Save Draft`), upload progress bar, and rich success card.
  - `POST /wp-json/pix/v1/upload` automatically links every attachment's `post_parent` and featured image, commits ratings/metadata before status transition, and integrates cleanly with WebP sub-sizes and media offloaders.
- **New `pix_upload_artworks` Capability** (`includes/roles-manager.php`, schema v3):
  - Added under the new **Uploads** capability group and granted by default to Administrator, Editor, Author, Artwork Reviewer, and Gallery Moderator roles (`pix_current_user_can_upload()`).
- **Navigation & Admin Integration** (`includes/admin-settings.php`, `includes/dashboard-widgets.php`):
  - Auto-creates the `/upload/` page on activation/upgrade, adds the **Upload Artwork Page** setting and `[pix_upload_artwork]` shortcode entry, adds **Upload Artwork** shortcuts to the **Pix Gallery** wp-admin menu and **Overview** hub page, and adds **Upload Artwork** buttons to the **Pix Gallery Overview** and **Pix Review Queue** dashboard widgets.

## 1.14.1

### Patch Changes

- Fix Redis telemetry key names (`connected`, `engine`, `used_memory_human`, `maxmemory_human`) in the **Pix Cache & Performance** dashboard widget so live Redis memory and key counts display instead of the generic fallback label.

## 1.14.0

### Minor Changes

- **WordPress Main Dashboard Widgets** (`includes/dashboard-widgets.php`, `assets/pix-dashboard-widgets.css`, `assets/pix-dashboard-widgets.js`):
  - Add **Pix Gallery Overview** widget (Published, Pending Review, Drafts, and total Bookmarks KPIs, proportional age-rating bar & chips, AI origin chips, and quick links; cached per generation).
  - Add **Pix Review Queue** widget for approvers (5 oldest pending artworks with explicit-rating blur protection matching user preferences and one-click REST **Approve**).
  - Add **Pix Cache & Performance** widget for cache managers (status pill, cache generation, hit rate bar, latency & time saved, Redis/backend telemetry, cached WebP conversion status, and zero-reload **Purge Cache**).
  - Scope CSS/JS strictly to `wp-admin/index.php` and coordinate with the theme via `PIX_DASHBOARD_WIDGETS_REGISTERED` so widgets never duplicate.

## 1.13.0

### Minor Changes

- **REST & Feed Hardening** (`includes/rest-guard.php`):
  - Restrict `/wp/v2/media` and `/wp/v2/media/<id>` so non-moderators only see attachments associated with viewable, published posts (via `post_parent`, `_thumbnail_id`, or post content) plus public site branding assets.
  - Enforce rating ceilings on `/wp/v2/search`, `/wp/v2/comments`, `/comments/feed/`, Recent Comments widget, and `/wp/v2/age_ratings` term counts.
  - Disable guest `/wp/v2/users` enumeration and the users XML sitemap (filterable via `pix_restrict_guest_user_enumeration` / `PIX_ALLOW_GUEST_USER_ENUMERATION`), and auto-link `_thumbnail_id` attachments to their parent post.
- **WebP Intermediate Sub-Sizes & Backfill Tool** (`includes/image-optimization.php`):
  - Convert intermediate generated sizes (`pix-card`, `pix-stage`, `thumbnail`, `medium`, `large`) to WebP via WordPress core `image_editor_output_format` while keeping original full-res uploads untouched and lossless, with an admin toggle in **Ratings & Content** (`PIX_WEBP_SUBSIZES` override) and batched regeneration button compatible with media offloaders.
- **True Prompt, Model & Tag Search** (`includes/search.php`, `includes/generation-meta.php`):
  - Extend front-end search (`?s=`) to match `post_tag`, `category`, `pix_series`, `pix_gen_model`, and `pix_gen_prompt` (strictly honoring `pix_gen_show_prompt`, including fixing `pix_is_prompt_visible()` boolean `false` storage checks).
- **Per-Request AI Provider Memoization** (`includes/ai-reclassify.php`):
  - Memoize `pix_get_registered_ai_providers()` per request to eliminate redundant AI provider probes.
- **Bookmark Popularity Counters** (`includes/bookmarks.php`):
  - Track `pix_bookmark_count` per post (with one-time backfill) to power **Most bookmarked** sorting.

## 1.12.1

### Patch Changes

- Fix stale cache after Bulk Edit or taxonomy edits: hook `set_object_terms`, `deleted_term_relationships`, and `added_post_meta`/`updated_post_meta`/`deleted_post_meta` (`_thumbnail_id`, `pix_gen_*`) in `includes/cache.php` so `wp_set_object_terms()`, `wp_set_post_categories()`, and `wp_set_post_tags()` immediately bump `pix_cache_generation`.

## 1.12.0

### Minor Changes

- Add dedicated **Cache & Performance Dashboard** (`includes/cache-dashboard.php`, `assets/pix-cache-admin.css`, `assets/pix-cache-admin.js`, `admin.php?page=pix-gallery-cache`):
  - Live KPI cards: **Cache Hit Rate** (SVG donut ring, hits/misses/bypasses/REST 304), **Latency & Compute Saved** (avg hit vs avg miss bars), **Invalidation & Generation** (auto/manual purges, writes, last trigger), and **Object Cache / Redis Telemetry** (Predis/PhpRedis memory bar, eviction policy, site DB key count & TTL keys, hit ratio, uptime — graceful fallback on non-persistent hosts).
  - **Per-Channel Performance** table (6 channels) and **Recent Cache Invalidations** timeline (last 10 generation bumps with reasons).
  - Zero-reload REST controls (`pix/v1/cache/{stats,purge,reset-stats,toggle}`) plus status-aware **Pix Cache** WP Admin Bar dropdown (`Cache & Performance`, `Purge`, `Disable / Enable`).
- Add granular **Cache Configuration** (`pix_cache_settings_group`) with master kill switch (plus `PIX_ENABLE_FRAGMENT_CACHE` / `PIX_CACHE_TTL` overrides), Audience (`all` / `guests`), Entry TTL (`60–86400s` + presets), 4 per-channel toggles, Weak `ETag`/304 toggle, Browser `sessionStorage` cache toggle + max views (`5–50`), Hover/Focus prefetch toggle + delay (`40–500 ms`), stats collection toggle, and `X-Pix-Cache` debug header toggle.
- Zero-SQL-overhead stats engine: accumulates deltas in memory per request, flushes once on `shutdown` to an independent `pix_gallery_stats` group (survives purges), and checkpoints to non-autoloaded `pix_cache_stats_snapshot` option periodically without triggering invalidations.
- Upgrade **Pix Gallery → Overview** Cache card with live hit rate, **Cache Dashboard**, **Purge Cache**, and **Disable / Enable** actions.

## 1.11.0

### Minor Changes

- Add **Preference-Aware Fragment & REST Cache Engine** (`includes/cache.php`):
  - Generation-scoped `wp_cache_*` layer (`pix_gallery` group) backed by Redis/Memcached when persistent object cache is active, with zero `wp_options` bloat on MySQL-only hosts.
  - Server-verified viewer-bucket key (`auth`, `allowed_ratings`, `ma_mode`, `ai_filter`, `can_bulk`, `posts_per_page`) so users with identical preferences share cached grids/REST responses with zero cross-tier leakage.
  - Automatic single-bump-per-request atomic invalidation on post, status, trash, taxonomy, and `pix_*` option changes.
  - Manual **Purge Pix Cache** admin action (`admin-post.php?action=pix_purge_cache`), confirmation notice, WP Admin Bar shortcut, **Cache & Performance** card on **Pix Gallery → Overview**, and `pix_enable_fragment_cache` setting (overridable via `PIX_ENABLE_FRAGMENT_CACHE`).
- Memoize `pix_get_effective_prefs()` per request (reset on user switch and preference save), cache `pix_count_post_images()` and `pix_get_pending_review_count()`, and allow `pix_render_restricted_notice()` to accept an explicit return URL.
- Decouple per-user bookmark state from shared card HTML via `pix_render_bookmark_button( ..., $defer_user_state )`, `pixRatingsData.bookmarkedIds`, and `window.pixBookmarks` client-side hydration (`pix:bookmark-changed`).

## 1.10.0

### Minor Changes

- Add unified top-level **Pix Gallery** menu (`pix-gallery`) in wp-admin shared cleanly with the **Pix Gallery** theme (works whether only the plugin, only the theme, or both are installed):
  - **Overview** hub page with installed component statuses, gallery snapshot, and quick links.
  - **Ratings & Content** submenu (`admin.php?page=pix-gallery-ratings`) replacing the old Settings → Pix Ratings location, with an automatic redirect from the legacy URL.
  - Direct front-end shortcut links to **Review Queue** (with live pending count badge) and **Roles & Permissions** for authorized users (including non-admin reviewers and role managers).
  - Updated plugin action link, `connectorsUrl`, and `settingsUrl` to the new admin page URL.

## 1.9.0

### Minor Changes

- Add **Granular Roles, Permissions & Front-end Role Manager** (`includes/roles-manager.php`, `assets/pix-roles.css`, `assets/pix-roles.js`):
  - **6 built-in Pix capabilities**: `pix_approve_artworks`, `pix_edit_published_artworks`, `pix_unapprove_artworks`, `pix_trash_published_artworks`, `pix_use_ai_reclassify`, and `pix_manage_roles`.
  - **3 default Pix roles**: **Artwork Reviewer (`pix_reviewer`)**, **Gallery Moderator (`pix_moderator`)**, and **Gallery Curator (`pix_curator`)**, seeded idempotently via `pix_roles_seeded_version` so plugin upgrades never overwrite administrator customizations.
  - **Front-end `/roles/` Role Manager (`[pix_role_manager]`)** with Light/Dark/System styling, `nocache_headers()`, and `noindex, nofollow`:
    - **Roles & Permissions tab**: grouped capability toggles, companion WP core cap auto-sync & missing-cap warnings, custom role creation (with clone-from template), renaming, safe deletion (with user reassignment), and **Reset Pix Defaults**.
    - **Custom Permissions tab**: create/delete custom WordPress capability slugs (`pix_custom_capabilities` option) assignable to any role.
    - **Users tab**: live search, role filter, pagination, direct role assignment with self-lockout and last-admin protection.
  - Gate **Send to AI Agent** in Review Queue behind `pix_use_ai_reclassify` and allow `pix_apply_review_edits()` / `pix_reclassify_post_with_ai()` to opt into editing non-pending posts for Bulk Edit.
  - Add **Role Manager Page** selector and shortcut link under **Settings → Pix Ratings**.

## 1.8.2

### Patch Changes

- Suppress Jetpack SEO JSON-LD (`Automattic\Jetpack\SEO\Schema_Builder::emit`) on restricted/explicit posts so raw artwork image URLs and descriptions never leak into guest HTML or page caches.

## 1.8.1

### Patch Changes

- Support comma-separated multi-select values for `?rating=` (e.g., `?rating=g,pg`) and `?origin=` (e.g., `?origin=ai-generated,ai-assisted`) in server-side query filtering. Mixed rating lists safely filter to allowed tiers only; the restricted notice triggers only when every requested valid rating is disallowed.

## 1.8.0

### Minor Changes

- Add the **`ma-scat` (`MA-Scat` / `MA — Explicit (Scat)`, level 6)** rating tier with full explicit protection (login-required, MA blur/unblur mode, SEO/sitemap/OpenGraph suppression, and `pix_upload.py` support), plus a configurable **AI Agent Confirmation Warning** threshold (`pix_ai_warn_min_rating`, default `ma`) in **Settings → Pix Ratings** controlling which rating levels trigger the Review Queue confirmation modal and server-side check.

## 1.7.0

### Minor Changes

- Generalize **Send to Gemini** to provider-agnostic **Send to AI Agent** using WordPress AI Client provider discovery (`Google (Gemini)`, `Anthropic (Claude)`, `OpenAI (ChatGPT)`, `OpenRouter`, etc.). Add a **Default AI Classification Agent** site setting (**Settings → Pix Ratings**), a per-reviewer preference on `/preferences/` and **Users → Profile**, and an on-the-fly provider switcher in the Review Queue toolbar when multiple providers are ready.

## 1.6.0

### Minor Changes

- Redesign the `/preferences/` (`[pix_content_preferences]`) UI with clean **Content Ratings** and **AI & Discovery** sections/subsections (removing the numbered list while preserving cards, badges, and live blur preview), and add a custom branded plugin icon (`icon.svg`, `icon-128x128.png`, `icon-256x256.png`) wired into WP Admin Updates and plugin info modals.

## 1.5.0

### Minor Changes

- Add **Send to Gemini** reclassification via WordPress `wp_ai_client_prompt()` (`AI Provider for Google`) to both the Wizard action bar and Bulk Grid (per-card and bulk action bar), with a confirmation modal before sending `MA` (Explicit) artworks while non-explicit artworks are sent immediately.

## 1.4.1

### Patch Changes

- Move `Approve & Publish`, `Save Changes`, `Trash`, and `WP Editor` into a sticky top Wizard action bar so actions are always visible above the fold without scrolling.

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

## 1.1.0

### Minor Changes

- - **Security & Privacy Hardening (`pix-gallery-ratings`):** Block single-post REST API (`403`) and oEmbed leaks for disallowed ratings, exclude guest-disallowed posts (including `MA`) from XML sitemaps, strip OpenGraph / Twitter Card preview images on `MA` and guest-hidden posts, filter `Previous` / `Next` post links to skip hidden ratings, and register WordPress Privacy Tools data exporter & eraser hooks.
  - **Structured AI Generation Details (`pix-gallery-ratings` + `pix-gallery`):** Register REST-exposed `pix_gen_*` post meta with a WP Admin editor meta box and render a collapsible Generation Details card with Copy Prompt buttons and parameter chips on single artwork views.
  - **Per-User Bookmarks (`pix-gallery-ratings` + `pix-gallery`):** Add user-meta bookmarks, `POST /wp-json/pix/v1/bookmarks/toggle` REST endpoint, `[pix_bookmarks]` shortcode, card corner & sidebar bookmark buttons, and header/footer links.
  - **Theme UX & Performance (`pix-gallery`):** Switch gallery cards and single stage artwork to responsive `wp_get_attachment_image()` (`srcset`/`sizes`), upgrade related artworks to match shared tags/categories first, add Light/Dark prose typography for standard pages, and add Lightbox click-to-zoom (`Z`) plus a Full Res toolbar link.

## 1.0.3

### Patch Changes

- Honor **Check again** (`update-core.php?force-check=1`) immediately by purging the GitHub release transient and resetting WordPress's 60-second update throttle.
- Shorten internal GitHub Releases API cache TTL from 6 hours to 5 minutes.
- Invalidate GitHub release cache whenever `update_plugins` transient is cleared.

## 1.0.2

### Patch Changes

- Always return metadata from `update_plugins_github.com` so WordPress populates `no_update` and exposes the native **Enable auto-updates** toggle in WP Admin → Plugins.

## 1.0.1

### Patch Changes

- Add native WordPress `Update URI` updater backed by GitHub Releases (`bherville/wp-extensions`, tag prefix `pix-gallery-ratings@`, asset `pix-gallery-ratings.zip`).
- Add WP Admin "View version details" changelog modal integration and automatic update cache invalidation.

## 1.0.0

### Initial Release

- Register `age_rating` (`G`, `PG`, `PG-13`, `R`, `MA`) and `ai_origin` (`AI-Generated`, `AI-Assisted`, `Human / Original`) taxonomies on Posts.
- Add per-user rating ceiling and 3-way MA display mode (`disabled`, `blur`, `show`) to both WordPress User Profiles and the `[pix_content_preferences]` front-end shortcode.
- Enforce guest limits and user rating preferences server-side across main queries, archives, feeds, search, direct URLs, and public REST API reads.
- Add click-to-unblur overlays, re-blur buttons, live preview, and **Settings → Pix Ratings** admin options.
