# wp-extensions

Public **Nx + Changesets** monorepo for Bherville WordPress plugins and themes, with automated **GitHub Actions CI/CD** and native **WordPress Admin UI auto-updates** (no extra updater plugin required).

## Repository Layout

```text
plugins/
  pix-gallery-ratings/   # Age rating (G–MA), AI origin taxonomies, per-user prefs & blur controls
themes/
  pix-gallery/           # Pixiv-inspired dense artwork gallery theme
scripts/
  lint-php.mjs           # PHP syntax lint (php -l) + ABSPATH & brace checks
  package-wp.mjs         # Builds clean dist/<slug>.zip (excludes dev manifests)
  sync-wp-versions.mjs   # Syncs package.json version -> WP header & PHP constant
  publish-releases.mjs   # Tags <slug>@<version> and attaches dist/<slug>.zip to GitHub Releases
tools/opencode-skill/
  pix-upload/            # Local MLX vision tagger/rater & WordPress REST API uploader skill
.github/workflows/
  ci.yml                 # PR & main CI: PHP 8.3 lint, version sync check, ZIP build
  release.yml            # Changesets release PR + automated GitHub Release publishing
```

## How WordPress Admin UI Updates Work

Both `pix-gallery-ratings` and `pix-gallery` use WordPress 5.8+'s native `Update URI: https://github.com/bherville/wp-extensions` mechanism:

- `plugins/pix-gallery-ratings/includes/github-updater.php` watches releases tagged `pix-gallery-ratings@<version>` and downloads the attached `pix-gallery-ratings.zip`.
- `themes/pix-gallery/inc/github-updater.php` watches releases tagged `pix-gallery@<version>` and downloads the attached `pix-gallery.zip`.
- Updates appear automatically in **WP Admin → Dashboard → Updates**, **Plugins**, and **Appearance → Themes** (checked every 6 hours, or immediately when clicking **Check Again**).
- Starting with `1.0.2`, both updaters always populate WordPress's `no_update` metadata so the native **Enable auto-updates** toggle is available directly in **Plugins** and **Appearance → Themes**.

> **One-time bootstrap:** Installations on `1.0.0` (before the GitHub updater existed) must upload `1.0.2` once via WP Admin. Installations already on `1.0.1` can click **Check Again** in **Dashboard → Updates** to pull `1.0.2` in one click. Every subsequent release updates automatically or in one click inside WordPress.

## Local OpenCode Uploader Skill (`pix-upload`)

See [`tools/opencode-skill/pix-upload/SKILL.md`](tools/opencode-skill/pix-upload/SKILL.md) for a zero-dependency Python CLI + OpenCode skill that:

- Extracts embedded AI generation metadata (Automatic1111, Forge, ComfyUI, NovelAI, InvokeAI) from PNG chunks.
- Analyzes artwork **100% locally** via MLX (`http://127.0.0.1:8080/v1`, e.g. `gemma-4-26b-a4b-it-4bit` / `Qwen3.5-9B-4bit`) — never sending images to Gemini or any cloud API, so `R`/`MA` artwork is rated and tagged privately with zero refusals.
- Uploads media and creates draft or published posts on `https://pix.bherville.com` via the WordPress REST API (`age_ratings`, `ai_origins`, and `tags`).

## Local Development & Commands

```bash
npm install
npm run check-versions   # Verify package.json, WP header, and PHP constant match
npm run lint             # Lint all plugins and themes via Nx
npm run package          # Build clean ZIPs into dist/<slug>.zip
npx changeset            # Record a version bump & changelog entry
```

## Release Flow (Changesets)

1. Make changes in `plugins/*` or `themes/*` on a branch.
2. Run `npx changeset`, choose the affected package(s) and bump type (`patch` / `minor` / `major`), and commit the generated `.changeset/*.md` file.
3. Merge the PR to `main` (CI verifies PHP 8.3 syntax, version sync, and clean ZIP packaging).
4. `release.yml` opens or updates a **"chore(release): version packages"** PR that bumps `package.json`, syncs the WordPress headers & PHP constants, and updates `CHANGELOG.md`.
5. Merging that release PR automatically builds the clean ZIPs, creates `<slug>@<version>` tags, and publishes GitHub Releases with the ZIPs attached — ready for one-click updates in WP Admin.
