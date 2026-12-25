# pix-gallery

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
