---
name: pix-upload
description: Automatically analyze, age-rate (G through MA), tag, and upload AI or digital artwork to pix.bherville.com using the local MLX vision model and WordPress REST API. Use when uploading images, batch-posting artwork folders, or tagging/rating images for Pix.
compatibility: opencode
---

# pix-upload — Local Vision Tagger & WordPress Uploader

All image analysis runs **100% locally** against your MLX OpenAI-compatible server (`http://127.0.0.1:8080/v1`) and pure-Python PNG chunk parsing. **Images are never sent to Gemini or any cloud LLM**, so `R` and `MA` (explicit) artwork is rated and tagged privately with zero API refusals.

## One-Time Setup

1. In WordPress (**Users → Profile → Application Passwords** on `https://pix.bherville.com`), create an application password (for example, `pix-upload`).
2. Save credentials to `~/.config/pix-upload/config.json` (or export `PIX_WP_USER` and `PIX_WP_APP_PASSWORD`):

```json
{
  "wp_url": "https://pix.bherville.com",
  "wp_user": "your_wp_username",
  "wp_app_password": "xxxx xxxx xxxx xxxx xxxx xxxx",
  "mlx_base_url": "http://127.0.0.1:8080/v1",
  "mlx_model": "mlx-community/gemma-4-26b-a4b-it-4bit"
}
```

Protect the file: `chmod 600 ~/.config/pix-upload/config.json`.

## Verify Connectivity

```bash
python3 scripts/pix_upload.py --check
```

Checks local MLX `/v1/models`, `pix.bherville.com` REST taxonomies (`age_ratings` and `ai_origins`), and WordPress authentication if credentials are configured.

## One-Command Batch Pipeline (`pix-publish`)

Drop Draw Things PNG exports into `~/Documents/AI/inbox/` (loose files = single posts; subfolders = multi-image sets) and run:

```bash
pix-publish              # Auto-starts local-vision, uploads pending review posts, archives to uploaded/YYYY-MM/, stops local-vision
pix-publish --dry-run    # Preview ratings, titles, and tags without uploading or archiving
pix-publish --draft      # Save as private drafts instead of pending review
pix-publish --publish    # Publish immediately instead of queuing for review
pix-publish /path/to.png # Process specific file(s) with auto-server lifecycle (no auto-archive)
```

Before analyzing, `pix_upload.py` fetches your top 60 existing WordPress tags so the model reuses established `#tags` instead of inventing synonyms.

## Common Workflows

Always prefer `--dry-run` first when batch-uploading a new folder so you can review the assigned ratings and tags before publishing.

### Dry Run (No Upload)
```bash
python3 scripts/pix_upload.py --dry-run /path/to/image.png
python3 scripts/pix_upload.py --dry-run /path/to/folder/
```

### Upload to Review Queue (`pending`, Default)
```bash
python3 scripts/pix_upload.py /path/to/image.png
```

New uploads default to `pending` so they appear in the `/review/` approval wizard on `pix.bherville.com`. Pass `--draft` for private drafts or `--publish` to publish immediately.

### Upload and Publish Immediately
```bash
python3 scripts/pix_upload.py --publish /path/to/folder/
```

### Group Multiple Images as One Pixiv-Style Set Post
```bash
python3 scripts/pix_upload.py --group-as-set --title "Character Study Set" /path/to/folder/
```

### Include Extracted AI Prompt Metadata (A1111 / Forge / ComfyUI / NovelAI)
```bash
python3 scripts/pix_upload.py --include-prompt /path/to/image.png
```

### Manual Overrides & Metadata-Only Mode
```bash
python3 scripts/pix_upload.py \
  --rating ma \
  --origin ai-generated \
  --tags "cyberpunk,neon,portrait" \
  --title "Neon Study" \
  --no-vision \
  /path/to/image.png
```

## Supported Flags

| Flag | Description |
| --- | --- |
| `--check` | Check local MLX server, WP REST taxonomies, and WP auth |
| `--dry-run` | Analyze locally and print JSON plan without uploading |
| `--publish` | Publish posts immediately (default status is `pending` review) |
| `--draft` | Save posts as private `draft` instead of `pending` review |
| `--group-as-set` | Upload all input images into one multi-image post |
| `--include-prompt` | Append extracted PNG prompt/workflow notes inside a collapsible `<details>` block |
| `--rating <slug>` | Override age rating (`g`, `pg`, `pg-13`, `r`, `ma`, `ma-scat`) |
| `--origin <slug>` | Override AI origin (`ai-generated`, `ai-assisted`, `human`) |
| `--category "a,b"` | Override comma-separated category slugs/names (otherwise auto-picked from live WP categories) |
| `--tags "a,b,c"` | Override comma-separated tags (no `#` needed) |
| `--title "..."` | Override post title |
| `--model <id>` | Override local MLX model ID |
| `--text-only` | Analyze embedded positive prompt text via local MLX (skips base64 image payload) |
| `--no-vision` | Skip local LLM completely; rely on PNG metadata + defaults/overrides |
| `--inbox-dir <dir>` | Scan staging inbox (loose files = single posts, subfolders = multi-image sets) |
| `--archive-dir <dir>` | Move uploaded files into `<dir>/YYYY-MM/` (preserves subfolder names for sets) |
| `--auto-server` | Auto-start `local-vision` if stopped, and auto-stop when finished |

## Safety Notes

- When PNG AI metadata is detected (Draw Things `XML:com.adobe.xmp`, A1111 `parameters`, ComfyUI `prompt`/`workflow`, NovelAI, InvokeAI, etc.), `ai_origin` is automatically locked to `ai-generated` unless `--origin` is explicitly passed.
- Negative prompts are automatically separated and excluded from tagging and rating so negative terms never leak into tags.
- If your local MLX server is text-only (`mlx_lm.server`, returning `"Only 'text' content type is supported."`), `pix_upload.py` automatically falls back to analyzing the extracted positive prompt (reporting `"analysis_mode": "text-metadata"`). To enable true pixel vision analysis later, switch to `mlx_vlm.server`.
- Never print or commit `~/.config/pix-upload/config.json` or application passwords.
- When acting autonomously for a user, upload as `pending` review (or `--draft` if requested) unless the user explicitly asks to publish.
