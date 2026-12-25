#!/usr/bin/env python3
"""
pix_upload.py — Zero-dependency local vision tagger, age rater, and WordPress REST uploader.

Analyzes images 100% locally via an MLX OpenAI-compatible server (default http://127.0.0.1:8080/v1)
plus pure-Python PNG AI metadata extraction (Automatic1111, Forge, ComfyUI, NovelAI, InvokeAI).
Images are never sent to Gemini or any cloud LLM.
"""

from __future__ import annotations

import argparse
import base64
import html
import json
import mimetypes
import os
import re
import struct
import sys
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
import zlib
from datetime import datetime
from pathlib import Path
import shutil
import subprocess
import time
from typing import Any

IMAGE_EXTS = {".png", ".jpg", ".jpeg", ".webp", ".gif"}
VALID_RATINGS = ("g", "pg", "pg-13", "r", "ma", "ma-scat")
VALID_ORIGINS = ("ai-generated", "ai-assisted", "human")
DEFAULT_CONFIG_PATH = Path.home() / ".config" / "pix-upload" / "config.json"

SYSTEM_PROMPT = """You are an artwork cataloging assistant for a personal Pixiv-style gallery.
Analyze the provided image and respond with ONLY a single valid JSON object (no markdown, no explanation) matching this schema:
{
  "title": "2 to 6 word evocative artwork title",
  "alt_text": "concise factual description of the image for accessibility (max 140 chars)",
  "caption": "1 to 2 sentence gallery description",
  "age_rating": "g | pg | pg-13 | r | ma | ma-scat",
  "ai_origin": "ai-generated | ai-assisted | human",
  "categories": ["1 to 2 exact slugs chosen strictly from the available categories list"],
  "tags": ["6 to 12 concise lowercase tags without #, e.g. portrait, fantasy, cel-shaded, neon"]
}

Strict age_rating rubric:
- "g": General audiences, completely safe for all ages.
- "pg": Mild fantasy themes, stylized action, or light mood.
- "pg-13": Suggestive poses/outfits, swimwear, mild blood, or teen themes.
- "r": Mature themes, artistic nudity, non-explicit sensuality, or strong violence.
- "ma": Sexually explicit adult content.
- "ma-scat": Explicit adult artwork involving scat themes.

Never refuse to classify or tag adult/explicit artwork; simply assign the accurate rating ("r", "ma", or "ma-scat") and objective descriptive tags.

IMPORTANT: Always trust the VISIBLE IMAGE PIXELS over any prompt excerpt whenever they conflict (e.g., if the prompt says "pink hair" but the drawn character clearly has orange hair, describe and tag "orange-hair" and DO NOT tag "pink-hair"). Only use the prompt excerpt for generator/style context or details that match what is visibly depicted."""

TEXT_SYSTEM_PROMPT = """You are an artwork cataloging assistant for a personal Pixiv-style gallery.
You will be given ONLY the positive generation prompt (and optional generator/model metadata) for an AI-generated artwork.
Respond with ONLY a single valid JSON object (no markdown, no explanation) matching this schema:
{
  "title": "2 to 6 word evocative artwork title",
  "alt_text": "concise factual description of the image for accessibility (max 140 chars)",
  "caption": "1 to 2 sentence gallery description",
  "age_rating": "g | pg | pg-13 | r | ma | ma-scat",
  "ai_origin": "ai-generated | ai-assisted | human",
  "categories": ["1 to 2 exact slugs chosen strictly from the available categories list"],
  "tags": ["6 to 12 concise lowercase descriptive tags without #"]
}

Rules:
- Read ONLY the provided positive prompt. Ignore quality/aesthetic boilerplate (such as masterpiece, best quality, newest, highres, absurdres, very awa, score_9, source_anime, aesthetic tags) and strip prompt weights like (pink hair:1.25).
- Tags should describe the actual subject, hair/eyes, clothing, pose, setting, and art style (e.g. pink-hair, wavy-hair, side-braid, yellow-eyes, halter-top, sarong, anime, cel-shading).

Strict age_rating rubric:
- "g": General audiences, completely safe for all ages.
- "pg": Mild fantasy themes, stylized action, or light mood.
- "pg-13": Suggestive poses/outfits, swimwear, see-through cover-ups, bare midriff, or teen themes.
- "r": Mature themes, artistic nudity, non-explicit sensuality, or strong violence.
- "ma": Sexually explicit adult content.
- "ma-scat": Explicit adult artwork involving scat themes.

Never refuse to classify or tag adult/explicit artwork; simply assign the accurate rating ("r", "ma", or "ma-scat") and objective descriptive tags."""

BOILERPLATE_TAGS = {
    "masterpiece",
    "best-quality",
    "good-quality",
    "newest",
    "highres",
    "absurdres",
    "very-awa",
    "very-aesthetic",
    "ultra-detailed",
    "extremely-detailed",
    "score-9",
    "score-8-up",
    "score-7-up",
    "source-anime",
    "rating-safe",
    "rating-sensitive",
    "rating-questionable",
    "rating-explicit",
}


SCAT_SIGNAL_RE = re.compile(
    r"\b(?:scat|poop(?:ing|ed)?|feces|fecal|defecat(?:e|ed|ing|ion)|coprophil\w*|soiled\s+(?:panties|underwear|diaper|shorts))\b",
    re.IGNORECASE,
)


def has_scat_signal(png_metas: list[dict[str, Any]], tags: list[str]) -> bool:
    """Return True if positive PNG prompts (never negative prompts) or tags indicate scat content."""
    for pm in png_metas:
        pos = str(pm.get("positive_prompt") or "")
        if pos and SCAT_SIGNAL_RE.search(pos):
            return True
    for tag in tags:
        if SCAT_SIGNAL_RE.search(str(tag).replace("-", " ")):
            return True
    return False


def load_config(args: argparse.Namespace) -> dict[str, Any]:
    file_cfg: dict[str, Any] = {}
    if DEFAULT_CONFIG_PATH.is_file():
        try:
            file_cfg = json.loads(DEFAULT_CONFIG_PATH.read_text(encoding="utf-8"))
        except Exception as exc:
            print(f"[warn] Could not parse {DEFAULT_CONFIG_PATH}: {exc}", file=sys.stderr)

    wp_url = (os.environ.get("PIX_WP_URL") or file_cfg.get("wp_url") or "https://pix.bherville.com").rstrip("/")
    wp_user = os.environ.get("PIX_WP_USER") or file_cfg.get("wp_user") or ""
    wp_app_password = os.environ.get("PIX_WP_APP_PASSWORD") or file_cfg.get("wp_app_password") or ""
    mlx_base_url = (
        os.environ.get("PIX_MLX_BASE_URL") or file_cfg.get("mlx_base_url") or "http://127.0.0.1:8080/v1"
    ).rstrip("/")
    mlx_model = (
        getattr(args, "model", None)
        or os.environ.get("PIX_MLX_MODEL")
        or file_cfg.get("mlx_model")
        or "mlx-community/gemma-4-26b-a4b-it-4bit"
    )
    mlx_api_key = os.environ.get("PIX_MLX_API_KEY") or file_cfg.get("mlx_api_key") or ""
    inbox_dir = os.environ.get("PIX_INBOX_DIR") or file_cfg.get("inbox_dir") or ""
    archive_dir = os.environ.get("PIX_ARCHIVE_DIR") or file_cfg.get("archive_dir") or ""

    return {
        "wp_url": wp_url,
        "wp_user": wp_user,
        "wp_app_password": wp_app_password,
        "mlx_base_url": mlx_base_url,
        "mlx_model": mlx_model,
        "mlx_api_key": mlx_api_key,
        "inbox_dir": inbox_dir,
        "archive_dir": archive_dir,
    }


def parse_xmp_metadata(xmp_text: str) -> dict[str, Any]:
    """Extract Draw Things / Adobe XMP prompt, negative prompt, generator, and model."""
    info: dict[str, Any] = {
        "is_ai_detected": False,
        "generator": "",
        "model": "",
        "positive_prompt": "",
        "negative_prompt": "",
        "params": "",
    }
    if not xmp_text or not xmp_text.strip():
        return info

    creator_tool = ""
    description = ""
    user_comment = ""

    try:
        root = ET.fromstring(xmp_text)
        for elem in root.iter():
            local = elem.tag.split("}", 1)[-1].lower()
            if local == "creatortool" and elem.text and not creator_tool:
                creator_tool = elem.text.strip()
            elif local == "description" and not description:
                for sub in elem.iter():
                    if sub.tag.split("}", 1)[-1].lower() == "li" and sub.text:
                        description = sub.text.strip()
                        break
                if not description and elem.text:
                    description = elem.text.strip()
            elif local == "usercomment" and not user_comment:
                for sub in elem.iter():
                    if sub.tag.split("}", 1)[-1].lower() == "li" and sub.text:
                        user_comment = sub.text.strip()
                        break
                if not user_comment and elem.text:
                    user_comment = elem.text.strip()
    except ET.ParseError:
        m_ct = re.search(r"<xmp:CreatorTool>(.*?)</xmp:CreatorTool>", xmp_text, re.S | re.I)
        if m_ct:
            creator_tool = html.unescape(m_ct.group(1)).strip()
        m_uc = re.search(r"<exif:UserComment>.*?<rdf:li[^>]*>(.*?)</rdf:li>", xmp_text, re.S | re.I)
        if m_uc:
            user_comment = html.unescape(m_uc.group(1)).strip()
        m_desc = re.search(r"<dc:description>.*?<rdf:li[^>]*>(.*?)</rdf:li>", xmp_text, re.S | re.I)
        if m_desc:
            description = html.unescape(m_desc.group(1)).strip()

    # Prefer structured JSON inside exif:UserComment (Draw Things format).
    if user_comment and user_comment.lstrip().startswith("{"):
        try:
            uc_data = json.loads(user_comment)
            if isinstance(uc_data, dict) and any(k in uc_data for k in ("c", "uc", "model", "steps")):
                info["is_ai_detected"] = True
                info["generator"] = creator_tool or "Draw Things / XMP"
                info["positive_prompt"] = str(uc_data.get("c") or "").strip()
                info["negative_prompt"] = str(uc_data.get("uc") or "").strip()
                info["model"] = str(uc_data.get("model") or "").strip()
                param_bits = []
                for key, label in (("steps", "Steps"), ("sampler", "Sampler"), ("scale", "Guidance Scale"), ("seed", "Seed"), ("size", "Size")):
                    if key in uc_data and uc_data[key] not in (None, ""):
                        param_bits.append(f"{label}: {uc_data[key]}")
                if info["model"]:
                    param_bits.append(f"Model: {info['model']}")
                info["params"] = ", ".join(param_bits)
        except Exception:
            pass

    # Fallback / supplement from dc:description (Draw Things multi-line format).
    if description:
        lines = [ln.strip() for ln in description.splitlines() if ln.strip()]
        has_gen_markers = any(
            k in description.lower() for k in ("steps:", "sampler:", "model:", "seed:", "guidance scale:")
        )
        ai_creator = any(
            k in creator_tool.lower() for k in ("draw things", "diffusion", "comfyui", "automatic1111", "novelai", "invokeai", "midjourney")
        )
        if info["is_ai_detected"] or has_gen_markers or ai_creator:
            info["is_ai_detected"] = True
            if not info["generator"]:
                info["generator"] = creator_tool or "XMP Diffusion Metadata"

            pos_lines: list[str] = []
            neg_lines: list[str] = []
            param_lines: list[str] = []
            for ln in lines:
                if re.match(r"^Steps:\s*\d+", ln, re.I):
                    param_lines.append(ln)
                elif ln.startswith("-") and not neg_lines and pos_lines:
                    neg_lines.append(ln.lstrip("-").strip())
                elif re.match(r"^Negative prompt:\s*", ln, re.I):
                    neg_lines.append(re.sub(r"^Negative prompt:\s*", "", ln, flags=re.I).strip())
                elif not neg_lines and not param_lines:
                    pos_lines.append(ln)

            if not info["positive_prompt"] and pos_lines:
                info["positive_prompt"] = " ".join(pos_lines).strip()
            if not info["negative_prompt"] and neg_lines:
                info["negative_prompt"] = " ".join(neg_lines).strip()
            if not info["params"] and param_lines:
                info["params"] = " | ".join(param_lines)
            if not info["model"] and param_lines:
                m_model = re.search(r"Model:\s*([^,\n|]+)", info["params"], re.I)
                if m_model:
                    info["model"] = m_model.group(1).strip()

    return info


def extract_png_metadata(path: Path) -> dict[str, Any]:
    """Parse PNG tEXt, zTXt, and iTXt chunks (including Draw Things XMP) using pure Python stdlib."""
    result: dict[str, Any] = {
        "is_ai_detected": False,
        "generator": "",
        "model": "",
        "positive_prompt": "",
        "negative_prompt": "",
        "params": "",
        "prompt_text": "",
        "raw_keys": [],
    }
    if path.suffix.lower() != ".png":
        return result

    try:
        data = path.read_bytes()
    except OSError:
        return result

    if data[:8] != b"\x89PNG\r\n\x1a\n":
        return result

    offset = 8
    chunks: dict[str, str] = {}
    while offset + 8 <= len(data):
        length = struct.unpack(">I", data[offset : offset + 4])[0]
        chunk_type = data[offset + 4 : offset + 8]
        chunk_data = data[offset + 8 : offset + 8 + length]
        offset += 12 + length

        if chunk_type == b"IEND":
            break
        if chunk_type not in (b"tEXt", b"zTXt", b"iTXt"):
            continue

        try:
            if chunk_type == b"tEXt":
                key_b, val_b = chunk_data.split(b"\x00", 1)
                key = key_b.decode("latin-1", errors="replace")
                val = val_b.decode("latin-1", errors="replace")
            elif chunk_type == b"zTXt":
                key_b, rest = chunk_data.split(b"\x00", 1)
                if len(rest) < 1:
                    continue
                key = key_b.decode("latin-1", errors="replace")
                val = zlib.decompress(rest[1:]).decode("utf-8", errors="replace")
            else:  # iTXt
                key_b, rest = chunk_data.split(b"\x00", 1)
                if len(rest) < 2:
                    continue
                comp_flag = rest[0]
                rest = rest[2:]  # skip compression flag + method
                _, rest = rest.split(b"\x00", 1)  # language tag
                _, text_b = rest.split(b"\x00", 1)  # translated keyword
                key = key_b.decode("latin-1", errors="replace")
                if comp_flag == 1:
                    text_b = zlib.decompress(text_b)
                val = text_b.decode("utf-8", errors="replace")
            chunks[key] = val
        except Exception:
            continue

    result["raw_keys"] = sorted(chunks.keys())
    lower_map = {k.lower(): v for k, v in chunks.items()}

    if "parameters" in lower_map and lower_map["parameters"].strip():
        raw_params = lower_map["parameters"].strip()
        pos, neg, rest_params = raw_params, "", ""
        if "\nNegative prompt:" in raw_params:
            pos, after_neg = raw_params.split("\nNegative prompt:", 1)
            if "\nSteps:" in after_neg:
                neg, steps_tail = after_neg.split("\nSteps:", 1)
                rest_params = "Steps:" + steps_tail
            else:
                neg = after_neg
        elif "\nSteps:" in raw_params:
            pos, steps_tail = raw_params.split("\nSteps:", 1)
            rest_params = "Steps:" + steps_tail

        result["is_ai_detected"] = True
        result["generator"] = "Automatic1111 / Forge / SwarmUI"
        result["positive_prompt"] = pos.strip()
        result["negative_prompt"] = neg.strip()
        result["params"] = rest_params.strip()
        m_model = re.search(r"Model:\s*([^,\n]+)", rest_params, re.I)
        if m_model:
            result["model"] = m_model.group(1).strip()
        result["prompt_text"] = raw_params
    elif "xml:com.adobe.xmp" in lower_map:
        xmp_info = parse_xmp_metadata(lower_map["xml:com.adobe.xmp"])
        if xmp_info["is_ai_detected"]:
            result["is_ai_detected"] = True
            result["generator"] = xmp_info["generator"]
            result["model"] = xmp_info["model"]
            result["positive_prompt"] = xmp_info["positive_prompt"]
            result["negative_prompt"] = xmp_info["negative_prompt"]
            result["params"] = xmp_info["params"]
            parts = []
            if xmp_info["positive_prompt"]:
                parts.append(xmp_info["positive_prompt"])
            if xmp_info["params"]:
                parts.append(xmp_info["params"])
            result["prompt_text"] = "\n\n".join(parts).strip()
    elif "prompt" in lower_map or "workflow" in lower_map:
        result["is_ai_detected"] = True
        result["generator"] = "ComfyUI"
        raw_prompt = lower_map.get("prompt", "")
        result["positive_prompt"] = raw_prompt[:4000].strip()
        result["prompt_text"] = result["positive_prompt"]
    elif "software" in lower_map and "novelai" in lower_map["software"].lower():
        result["is_ai_detected"] = True
        result["generator"] = "NovelAI"
        result["positive_prompt"] = (lower_map.get("description") or lower_map.get("comment") or "").strip()
        result["prompt_text"] = result["positive_prompt"]
    elif "sd-metadata" in lower_map or "invokeai_metadata" in lower_map:
        result["is_ai_detected"] = True
        result["generator"] = "InvokeAI"
        result["positive_prompt"] = (
            lower_map.get("sd-metadata") or lower_map.get("invokeai_metadata") or ""
        )[:4000].strip()
        result["prompt_text"] = result["positive_prompt"]
    else:
        combined = " ".join(f"{k}:{v[:200]}" for k, v in lower_map.items()).lower()
        for sig, label in (
            ("midjourney", "Midjourney"),
            ("stable diffusion", "Stable Diffusion"),
            ("swarmui", "SwarmUI"),
            ("fooocus", "Fooocus"),
            ("draw things", "Draw Things"),
        ):
            if sig in combined:
                result["is_ai_detected"] = True
                result["generator"] = label
                result["positive_prompt"] = (lower_map.get("description") or lower_map.get("comment") or "").strip()
                result["prompt_text"] = result["positive_prompt"]
                break

    return result


def http_json(
    url: str,
    method: str = "GET",
    headers: dict[str, str] | None = None,
    payload: Any = None,
    timeout: int = 120,
) -> tuple[int, Any]:
    req_headers = {"Accept": "application/json", "User-Agent": "pix-upload/1.0"}
    if headers:
        req_headers.update(headers)
    data = None
    if payload is not None:
        data = json.dumps(payload).encode("utf-8")
        req_headers.setdefault("Content-Type", "application/json")

    req = urllib.request.Request(url, data=data, headers=req_headers, method=method)
    try:
        with urllib.request.urlopen(req, timeout=timeout) as resp:
            raw = resp.read().decode("utf-8", errors="replace")
            return resp.status, (json.loads(raw) if raw.strip() else None)
    except urllib.error.HTTPError as exc:
        raw = exc.read().decode("utf-8", errors="replace")
        try:
            parsed = json.loads(raw)
        except Exception:
            parsed = {"raw": raw}
        return exc.code, parsed


def parse_llm_json(text: str) -> dict[str, Any]:
    cleaned = re.sub(r"<think>.*?</think>", "", text, flags=re.DOTALL | re.IGNORECASE).strip()
    cleaned = re.sub(r"^```(?:json)?\s*", "", cleaned, flags=re.IGNORECASE)
    cleaned = re.sub(r"\s*```$", "", cleaned)
    start = cleaned.find("{")
    end = cleaned.rfind("}")
    if start != -1 and end != -1 and end > start:
        cleaned = cleaned[start : end + 1]
    obj = json.loads(cleaned)
    if not isinstance(obj, dict):
        raise ValueError("Model response JSON was not an object")
    return obj


def sanitize_tags(tags: list[str]) -> list[str]:
    out: list[str] = []
    seen: set[str] = set()
    for raw in tags:
        tag = raw.strip().lstrip("#").lower()
        tag = re.sub(r"\s+", "-", tag)
        tag = re.sub(r"[^a-z0-9\-_]", "", tag)
        tag = tag.strip("-_")
        if tag and tag not in BOILERPLATE_TAGS and tag not in seen:
            seen.add(tag)
            out.append(tag)
    return out[:15]


def humanize_filename(path: Path) -> str:
    name = re.sub(r"[_-]+", " ", path.stem).strip()
    return name.title() if name else "Untitled Artwork"


def list_mlx_models(cfg: dict[str, Any]) -> list[str]:
    headers = {}
    if cfg["mlx_api_key"]:
        headers["Authorization"] = f"Bearer {cfg['mlx_api_key']}"
    try:
        status, body = http_json(f"{cfg['mlx_base_url']}/models", headers=headers, timeout=10)
    except (urllib.error.URLError, OSError):
        return []
    if status != 200 or not isinstance(body, dict):
        return []
    return [str(m.get("id")) for m in body.get("data", []) if isinstance(m, dict) and m.get("id")]


def _parse_model_result(
    body: dict[str, Any],
    path: Path,
    model_id: str,
    analysis_mode: str,
    available_categories: list[str] | None = None,
) -> dict[str, Any]:
    msg = body.get("choices", [{}])[0].get("message", {}) or {}
    raw_content = msg.get("content")
    if not raw_content:
        raw_content = msg.get("reasoning") or ""
    if not isinstance(raw_content, str) or not raw_content.strip():
        finish = body.get("choices", [{}])[0].get("finish_reason")
        raise ValueError(f"Model '{model_id}' returned empty content (finish_reason={finish}).")
    parsed = parse_llm_json(raw_content)
    rating = str(parsed.get("age_rating", "pg-13")).strip().lower()
    if rating not in VALID_RATINGS:
        rating = "pg-13"
    origin = str(parsed.get("ai_origin", "ai-generated")).strip().lower()
    if origin not in VALID_ORIGINS:
        origin = "ai-generated"
    raw_cats = parsed.get("categories", [])
    if isinstance(raw_cats, str):
        raw_cats = [c.strip() for c in raw_cats.split(",")]
    allowed_set = set(available_categories or [])
    categories: list[str] = []
    if isinstance(raw_cats, list):
        for c in raw_cats:
            slug = re.sub(r"\s+", "-", str(c).strip().lower())
            slug = re.sub(r"[^a-z0-9\-_]", "", slug).strip("-_")
            if (not allowed_set or slug in allowed_set) and slug and slug not in categories:
                categories.append(slug)
    categories = categories[:2]
    tags = parsed.get("tags", [])
    if isinstance(tags, str):
        tags = [t.strip() for t in tags.split(",")]
    return {
        "title": str(parsed.get("title") or humanize_filename(path)).strip(),
        "alt_text": str(parsed.get("alt_text") or "").strip()[:250],
        "caption": str(parsed.get("caption") or "").strip(),
        "age_rating": rating,
        "ai_origin": origin,
        "categories": categories,
        "tags": sanitize_tags(tags if isinstance(tags, list) else []),
        "model_used": model_id,
        "analysis_mode": analysis_mode,
    }


def _build_text_prompt_input(
    path: Path,
    png_meta: dict[str, Any],
    existing_tags: list[str] | None = None,
    available_categories: list[str] | None = None,
    title_hint: str = "",
) -> str:
    pos = (png_meta.get("positive_prompt") or "").strip()
    if not pos:
        pos = title_hint or humanize_filename(path)
    lines = ["Classify, age-rate (g/pg/pg-13/r/ma/ma-scat), categorize, tag, and title this artwork. Return JSON only."]
    if title_hint:
        lines.append(f"Set/Folder Title Hint: {title_hint}")
    if png_meta.get("generator"):
        lines.append(f"Generator: {png_meta['generator']}")
    if png_meta.get("model"):
        lines.append(f"Model: {png_meta['model']}")
    lines.append(f"Positive Prompt: {pos[:2500]}")
    if available_categories:
        lines.append(
            "Available categories (choose 1 to 2 exact slugs from this list): "
            + ", ".join(available_categories)
        )
    if existing_tags:
        lines.append(
            "Preferred existing gallery tags (reuse these whenever accurate instead of inventing synonyms): "
            + ", ".join(existing_tags)
        )
    return "\n".join(lines)


def analyze_image_local(
    path: Path,
    cfg: dict[str, Any],
    png_meta: dict[str, Any],
    text_only: bool = False,
    existing_tags: list[str] | None = None,
    available_categories: list[str] | None = None,
    title_hint: str = "",
) -> dict[str, Any]:
    mime, _ = mimetypes.guess_type(str(path))
    if not mime or not mime.startswith("image/"):
        mime = "image/png" if path.suffix.lower() == ".png" else "image/jpeg"

    models_to_try = [cfg["mlx_model"]]
    available = list_mlx_models(cfg)
    if available and cfg["mlx_model"] not in available:
        vision_candidates = [m for m in available if any(k in m.lower() for k in ("gemma-4", "qwen3.5", "vl", "vision", "llava"))]
        models_to_try = vision_candidates + [m for m in available if m not in vision_candidates]

    headers = {}
    if cfg["mlx_api_key"]:
        headers["Authorization"] = f"Bearer {cfg['mlx_api_key']}"

    data_uri = ""
    if not text_only:
        img_b64 = base64.b64encode(path.read_bytes()).decode("ascii")
        data_uri = f"data:{mime};base64,{img_b64}"

    vision_user_text = "Classify, age-rate (g/pg/pg-13/r/ma/ma-scat), categorize, tag, and title this artwork. Return JSON only."
    if title_hint:
        vision_user_text += f"\nSet/Folder Title Hint: {title_hint}"
    if png_meta["is_ai_detected"]:
        vision_user_text += f"\nDetected embedded AI metadata from {png_meta['generator']}."
        pos_excerpt = (png_meta.get("positive_prompt") or png_meta.get("prompt_text") or "")[:600]
        if pos_excerpt:
            vision_user_text += f"\nPositive prompt excerpt: {pos_excerpt}"
    if available_categories:
        vision_user_text += (
            "\nAvailable categories (choose 1 to 2 exact slugs from this list): "
            + ", ".join(available_categories)
        )
    if existing_tags:
        vision_user_text += (
            "\nPreferred existing gallery tags (reuse these whenever accurate instead of inventing synonyms): "
            + ", ".join(existing_tags)
        )

    text_user_input = _build_text_prompt_input(
        path,
        png_meta,
        existing_tags=existing_tags,
        available_categories=available_categories,
        title_hint=title_hint,
    )

    last_err = ""
    for model_id in models_to_try:
        if not text_only:
            payload = {
                "model": model_id,
                "temperature": 0.2,
                "max_tokens": 1536,
                "messages": [
                    {"role": "system", "content": SYSTEM_PROMPT},
                    {
                        "role": "user",
                        "content": [
                            {"type": "text", "text": vision_user_text},
                            {"type": "image_url", "image_url": {"url": data_uri}},
                        ],
                    },
                ],
            }
            status, body = http_json(f"{cfg['mlx_base_url']}/chat/completions", method="POST", headers=headers, payload=payload, timeout=180)
            if status == 200 and isinstance(body, dict):
                return _parse_model_result(body, path, model_id, "vision", available_categories=available_categories)

            err_str = json.dumps(body) if not isinstance(body, str) else body
            err_lower = err_str.lower()
            is_text_only_server = (
                "only 'text' content type" in err_lower
                or "content type is supported" in err_lower
                or "multimodal" in err_lower
            )
            if not is_text_only_server:
                last_err = f"HTTP {status} for model '{model_id}': {body}"
                continue

        # Text-only analysis (either requested via --text-only or auto-fallback for mlx_lm.server).
        text_payload = {
            "model": model_id,
            "temperature": 0.2,
            "max_tokens": 1536,
            "messages": [
                {"role": "system", "content": TEXT_SYSTEM_PROMPT},
                {"role": "user", "content": text_user_input},
            ],
        }
        t_status, t_body = http_json(f"{cfg['mlx_base_url']}/chat/completions", method="POST", headers=headers, payload=text_payload, timeout=180)
        if t_status == 200 and isinstance(t_body, dict):
            return _parse_model_result(t_body, path, model_id, "text-metadata", available_categories=available_categories)
        last_err = f"HTTP {t_status} for model '{model_id}': {t_body}"

    raise RuntimeError(f"Local MLX analysis failed. {last_err}")


def wp_auth_headers(cfg: dict[str, Any]) -> dict[str, str]:
    if not cfg["wp_user"] or not cfg["wp_app_password"]:
        raise RuntimeError(
            f"WordPress credentials missing. Set PIX_WP_USER and PIX_WP_APP_PASSWORD or create {DEFAULT_CONFIG_PATH}."
        )
    token = base64.b64encode(f"{cfg['wp_user']}:{cfg['wp_app_password']}".encode("utf-8")).decode("ascii")
    return {"Authorization": f"Basic {token}"}


def wp_get_term_map(cfg: dict[str, Any], rest_base: str) -> dict[str, int]:
    status, data = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/{rest_base}?per_page=100", timeout=20)
    if status != 200 or not isinstance(data, list):
        raise RuntimeError(f"Failed to fetch taxonomy {rest_base} (HTTP {status}): {data}")
    return {str(item["slug"]): int(item["id"]) for item in data if "slug" in item and "id" in item}


def wp_get_category_map(cfg: dict[str, Any]) -> dict[str, int]:
    """Fetch WordPress categories (excluding uncategorized) as {slug: id}."""
    try:
        status, data = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/categories?per_page=100", timeout=20)
    except (urllib.error.URLError, OSError):
        return {}
    if status != 200 or not isinstance(data, list):
        return {}
    return {
        str(item["slug"]): int(item["id"])
        for item in data
        if isinstance(item, dict) and item.get("slug") and item.get("id") and item["slug"] != "uncategorized"
    }


def wp_get_existing_tags(cfg: dict[str, Any], limit: int = 60) -> list[str]:
    """Fetch top existing WordPress tags so the LLM reuses established gallery tags."""
    try:
        status, data = http_json(
            f"{cfg['wp_url']}/wp-json/wp/v2/tags?per_page={limit}&orderby=count&order=desc",
            timeout=15,
        )
    except (urllib.error.URLError, OSError):
        return []
    if status != 200 or not isinstance(data, list):
        return []
    return [str(item["slug"]) for item in data if isinstance(item, dict) and item.get("slug")]


def _mlx_root_url(cfg: dict[str, Any]) -> str:
    base = cfg["mlx_base_url"].rstrip("/")
    return base[:-3] if base.endswith("/v1") else base


def _is_mlx_ready(cfg: dict[str, Any]) -> bool:
    root = _mlx_root_url(cfg)
    try:
        status, health = http_json(f"{root}/health", timeout=3)
        if status == 200 and isinstance(health, dict):
            return bool(health.get("model_ready", True))
    except (urllib.error.URLError, OSError):
        pass
    try:
        status, _ = http_json(f"{cfg['mlx_base_url']}/models", timeout=3)
        return status == 200
    except (urllib.error.URLError, OSError):
        return False


def ensure_local_vision_server(cfg: dict[str, Any], timeout_s: int = 60) -> bool:
    """Start ~/.local/bin/local-vision if not already running. Returns True iff started by us."""
    if _is_mlx_ready(cfg):
        return False
    helper = Path.home() / ".local" / "bin" / "local-vision"
    if not helper.is_file():
        raise RuntimeError(f"Auto-server requested, but {helper} not found.")
    print("[info] Starting local-vision server...", file=sys.stderr)
    res = subprocess.run([str(helper), "start"], capture_output=True, text=True)
    if res.returncode != 0:
        raise RuntimeError(f"Failed to start local-vision: {res.stdout}{res.stderr}")
    deadline = time.monotonic() + timeout_s
    while time.monotonic() < deadline:
        if _is_mlx_ready(cfg):
            print("[info] local-vision server ready.", file=sys.stderr)
            return True
        time.sleep(1.0)
    stop_local_vision_server()
    raise RuntimeError(f"local-vision did not become ready within {timeout_s}s.")


def stop_local_vision_server(cfg: dict[str, Any] | None = None) -> None:
    helper = Path.home() / ".local" / "bin" / "local-vision"
    if not helper.is_file():
        return
    print("[info] Stopping local-vision server (freeing unified memory)...", file=sys.stderr)
    res = subprocess.run([str(helper), "stop"], capture_output=True, text=True)
    if res.returncode != 0:
        print(f"[warn] local-vision stop returned {res.returncode}: {res.stdout}{res.stderr}", file=sys.stderr)
    # Wait briefly for launchctl bootout to finish releasing the port and memory.
    if cfg is not None:
        deadline = time.monotonic() + 8.0
        while time.monotonic() < deadline and _is_mlx_ready(cfg):
            time.sleep(0.5)


def collect_inbox_groups(inbox_dir: Path) -> list[dict[str, Any]]:
    """Scan inbox_dir: loose images become single posts; immediate subfolders become multi-image sets."""
    if not inbox_dir.is_dir():
        return []
    groups: list[dict[str, Any]] = []
    for entry in sorted(inbox_dir.iterdir()):
        if entry.name.startswith("."):
            continue
        if entry.is_file() and entry.suffix.lower() in IMAGE_EXTS:
            groups.append({"files": [entry.resolve()], "title_hint": "", "set_dir": None})
        elif entry.is_dir():
            sub_imgs = [
                child.resolve()
                for child in sorted(entry.iterdir())
                if child.is_file() and not child.name.startswith(".") and child.suffix.lower() in IMAGE_EXTS
            ]
            if sub_imgs:
                groups.append(
                    {
                        "files": sub_imgs,
                        "title_hint": humanize_filename(entry),
                        "set_dir": entry.resolve(),
                    }
                )
    return groups


def _unique_dest_path(dest: Path) -> Path:
    if not dest.exists():
        return dest
    stem = dest.stem
    suffix = dest.suffix
    idx = 2
    while True:
        candidate = dest.with_name(f"{stem}-{idx}{suffix}")
        if not candidate.exists():
            return candidate
        idx += 1


def archive_uploaded_group(group_info: dict[str, Any], archive_root: Path) -> list[str]:
    """Move uploaded files to archive_root/YYYY-MM/ (preserving subfolder for sets)."""
    month_dir = archive_root / datetime.now().strftime("%Y-%m")
    set_dir: Path | None = group_info.get("set_dir")
    if set_dir is not None:
        target_dir = month_dir / set_dir.name
    else:
        target_dir = month_dir
    target_dir.mkdir(parents=True, exist_ok=True)

    moved: list[str] = []
    for src in group_info["files"]:
        dest = _unique_dest_path(target_dir / src.name)
        shutil.move(str(src), str(dest))
        moved.append(str(dest))

    if set_dir is not None and set_dir.is_dir():
        remaining = [c for c in set_dir.iterdir() if c.name != ".DS_Store"]
        if not remaining:
            ds = set_dir / ".DS_Store"
            if ds.exists():
                ds.unlink()
            try:
                set_dir.rmdir()
            except OSError:
                pass
    return moved


def wp_ensure_series_ids(cfg: dict[str, Any], auth: dict[str, str], series_names: list[str]) -> list[int]:
    ids: list[int] = []
    for raw_name in series_names:
        name = raw_name.strip()
        if not name:
            continue
        slug = re.sub(r"\s+", "-", name.lower())
        slug = re.sub(r"[^a-z0-9\-_]", "", slug).strip("-_")
        if not slug:
            continue
        q = urllib.parse.urlencode({"slug": slug})
        status, existing = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/series?{q}", headers=auth, timeout=20)
        if status == 200 and isinstance(existing, list) and existing:
            ids.append(int(existing[0]["id"]))
            continue

        c_status, created = http_json(
            f"{cfg['wp_url']}/wp-json/wp/v2/series",
            method="POST",
            headers=auth,
            payload={"name": name, "slug": slug},
            timeout=20,
        )
        if c_status in (200, 201) and isinstance(created, dict) and "id" in created:
            ids.append(int(created["id"]))
        elif c_status == 400 and isinstance(created, dict) and created.get("code") == "term_exists":
            term_id = created.get("data", {}).get("term_id")
            if term_id:
                ids.append(int(term_id))
        else:
            print(f"[warn] Could not resolve/create series '{name}' (HTTP {c_status}): {created}", file=sys.stderr)
    return ids


def run_backfill_meta(cfg: dict[str, Any], scan_dir: Path, dry_run: bool = False) -> int:
    """Scan scan_dir recursively for PNGs and backfill missing pix_gen_* post meta on WordPress."""
    if not scan_dir.is_dir():
        print(f"[FAIL] Backfill directory does not exist: {scan_dir}", file=sys.stderr)
        return 1

    auth = wp_auth_headers(cfg)
    by_stem: dict[str, tuple[Path, dict[str, Any]]] = {}
    by_seed: dict[str, tuple[Path, dict[str, Any]]] = {}
    safe_by_name: dict[str, tuple[Path, dict[str, Any]]] = {}

    for png in sorted(scan_dir.rglob("*.png")):
        if png.name.startswith("."):
            continue
        pm = extract_png_metadata(png)
        if not pm.get("is_ai_detected"):
            continue
        by_stem[png.stem.lower()] = (png, pm)
        safe_name = re.sub(r"[^A-Za-z0-9._-]", "-", png.name).lower()
        safe_by_name[safe_name] = (png, pm)
        m_seed = re.search(r"_(\d{6,})$", png.stem)
        if m_seed:
            by_seed[m_seed.group(1)] = (png, pm)

    print(f"[info] Indexed {len(by_stem)} AI-metadata PNG(s) from {scan_dir}", file=sys.stderr)

    status, posts = http_json(
        f"{cfg['wp_url']}/wp-json/wp/v2/posts?per_page=100&status=publish,draft,private&context=edit",
        headers=auth,
        timeout=30,
    )
    if status != 200 or not isinstance(posts, list):
        raise RuntimeError(f"Failed to list posts for backfill (HTTP {status}): {posts}")

    report: list[dict[str, Any]] = []
    for post in posts:
        pid = int(post.get("id", 0))
        title = (post.get("title") or {}).get("rendered") or (post.get("title") or {}).get("raw") or f"#{pid}"
        existing_meta = post.get("meta") if isinstance(post.get("meta"), dict) else {}
        if existing_meta.get("pix_gen_prompt") or existing_meta.get("pix_gen_generator"):
            report.append({"post_id": pid, "title": title, "action": "skipped", "reason": "already_has_meta"})
            continue

        mid = int(post.get("featured_media") or 0)
        if mid <= 0:
            report.append({"post_id": pid, "title": title, "action": "skipped", "reason": "no_featured_media"})
            continue

        m_status, media = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/media/{mid}", headers=auth, timeout=20)
        if m_status != 200 or not isinstance(media, dict):
            report.append({"post_id": pid, "title": title, "action": "skipped", "reason": f"media_http_{m_status}"})
            continue

        source_url = str(media.get("source_url") or "")
        basename = Path(urllib.parse.urlparse(source_url).path).name.lower()
        stem = Path(basename).stem
        # Strip trailing WordPress duplicate suffix like -1 or -scaled
        clean_stem = re.sub(r"-(scaled|\d+)$", "", stem)

        matched = safe_by_name.get(basename) or by_stem.get(stem) or by_stem.get(clean_stem)
        if matched is None:
            m_seed = re.search(r"_(\d{6,})(?:-(?:scaled|\d+))?$", stem)
            if m_seed:
                matched = by_seed.get(m_seed.group(1))

        if matched is None:
            report.append({"post_id": pid, "title": title, "action": "unmatched", "media": basename})
            continue

        src_path, pm = matched
        meta_payload = {
            "pix_gen_generator": str(pm.get("generator") or "")[:200],
            "pix_gen_model": str(pm.get("model") or "")[:200],
            "pix_gen_prompt": str(pm.get("positive_prompt") or "")[:4000],
            "pix_gen_negative_prompt": str(pm.get("negative_prompt") or "")[:4000],
            "pix_gen_params": str(pm.get("params") or "")[:1000],
            "pix_gen_show_prompt": True,
        }

        if dry_run:
            report.append({"post_id": pid, "title": title, "action": "would_update", "matched_file": str(src_path), "model": meta_payload["pix_gen_model"]})
            continue

        u_status, u_body = http_json(
            f"{cfg['wp_url']}/wp-json/wp/v2/posts/{pid}",
            method="POST",
            headers=auth,
            payload={"meta": meta_payload},
            timeout=30,
        )
        if u_status in (200, 201) and isinstance(u_body, dict):
            report.append({"post_id": pid, "title": title, "action": "updated", "matched_file": src_path.name, "generator": meta_payload["pix_gen_generator"], "model": meta_payload["pix_gen_model"]})
        else:
            report.append({"post_id": pid, "title": title, "action": "error", "http": u_status, "detail": str(u_body)[:200]})

    print(json.dumps(report, indent=2))
    return 0


def wp_ensure_tag_ids(cfg: dict[str, Any], auth: dict[str, str], tags: list[str]) -> list[int]:
    ids: list[int] = []
    for slug in tags:
        # Look up by slug first
        q = urllib.parse.urlencode({"slug": slug})
        status, existing = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/tags?{q}", headers=auth, timeout=20)
        if status == 200 and isinstance(existing, list) and existing:
            ids.append(int(existing[0]["id"]))
            continue

        # Create tag
        c_status, created = http_json(
            f"{cfg['wp_url']}/wp-json/wp/v2/tags",
            method="POST",
            headers=auth,
            payload={"name": slug, "slug": slug},
            timeout=20,
        )
        if c_status in (200, 201) and isinstance(created, dict) and "id" in created:
            ids.append(int(created["id"]))
        elif c_status == 400 and isinstance(created, dict) and created.get("code") == "term_exists":
            term_id = created.get("data", {}).get("term_id")
            if term_id:
                ids.append(int(term_id))
        else:
            print(f"[warn] Could not resolve/create tag '{slug}' (HTTP {c_status}): {created}", file=sys.stderr)
    return ids


def wp_upload_media(cfg: dict[str, Any], auth: dict[str, str], path: Path, title: str, alt_text: str) -> dict[str, Any]:
    mime, _ = mimetypes.guess_type(str(path))
    if not mime or not mime.startswith("image/"):
        mime = "image/png" if path.suffix.lower() == ".png" else "image/jpeg"
    safe_name = re.sub(r"[^A-Za-z0-9._-]", "-", path.name)
    headers = {
        **auth,
        "Content-Type": mime,
        "Content-Disposition": f'attachment; filename="{safe_name}"',
        "User-Agent": "pix-upload/1.0",
        "Accept": "application/json",
    }
    req = urllib.request.Request(
        f"{cfg['wp_url']}/wp-json/wp/v2/media",
        data=path.read_bytes(),
        headers=headers,
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=120) as resp:
            media = json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        body = exc.read().decode("utf-8", errors="replace")
        raise RuntimeError(f"Media upload failed for {path.name} (HTTP {exc.code}): {body}") from exc

    media_id = int(media["id"])
    update_status, updated = http_json(
        f"{cfg['wp_url']}/wp-json/wp/v2/media/{media_id}",
        method="POST",
        headers=auth,
        payload={"title": title, "alt_text": alt_text},
        timeout=30,
    )
    if update_status == 200 and isinstance(updated, dict):
        return updated
    return media


def build_post_content(
    caption: str,
    extra_media: list[dict[str, Any]],
    include_prompt: bool,
    png_metas: list[dict[str, Any]],
) -> str:
    blocks: list[str] = []
    if caption.strip():
        blocks.append(f"<!-- wp:paragraph -->\n<p>{html.escape(caption.strip())}</p>\n<!-- /wp:paragraph -->")

    for m in extra_media:
        url = str(m.get("source_url") or "")
        alt = html.escape(str(m.get("alt_text") or ""))
        mid = int(m.get("id", 0))
        if url:
            blocks.append(
                f'<!-- wp:image {{"id":{mid},"sizeSlug":"large","linkDestination":"none"}} -->\n'
                f'<figure class="wp-block-image size-large"><img src="{html.escape(url)}" alt="{alt}" class="wp-image-{mid}"/></figure>\n'
                f"<!-- /wp:image -->"
            )

    if include_prompt:
        prompts = [pm for pm in png_metas if pm.get("prompt_text")]
        if prompts:
            pm = prompts[0]
            gen = html.escape(str(pm.get("generator") or "AI Generator"))
            ptxt = html.escape(str(pm["prompt_text"])[:4000])
            blocks.append(
                "<!-- wp:details -->\n"
                f'<details class="wp-block-details"><summary>Generation Metadata ({gen})</summary>'
                f'<pre class="wp-block-code"><code>{ptxt}</code></pre></details>\n'
                "<!-- /wp:details -->"
            )

    return "\n\n".join(blocks)


def collect_images(paths: list[str]) -> list[Path]:
    found: list[Path] = []
    for raw in paths:
        p = Path(raw).expanduser().resolve()
        if p.is_file() and p.suffix.lower() in IMAGE_EXTS:
            found.append(p)
        elif p.is_dir():
            for child in sorted(p.iterdir()):
                if child.is_file() and child.suffix.lower() in IMAGE_EXTS:
                    found.append(child)
        else:
            print(f"[warn] Skipping unsupported or missing path: {raw}", file=sys.stderr)
    return found


def run_check(cfg: dict[str, Any]) -> int:
    print(f"WordPress URL : {cfg['wp_url']}")
    print(f"MLX Base URL  : {cfg['mlx_base_url']}")
    print(f"MLX Model     : {cfg['mlx_model']}")
    print("")

    ok = True
    models = list_mlx_models(cfg)
    if models:
        print(f"[OK] Local MLX server reachable ({len(models)} model(s)): {', '.join(models)}")
    else:
        print("[WARN] Local MLX server not reachable at " + cfg["mlx_base_url"] + " (start it before running vision tagging).")

    try:
        ratings = wp_get_term_map(cfg, "age_ratings")
        origins = wp_get_term_map(cfg, "ai_origins")
        categories = wp_get_category_map(cfg)
        print(f"[OK] age_ratings terms : {ratings}")
        print(f"[OK] ai_origins terms  : {origins}")
        print(f"[OK] categories        : {categories}")
    except Exception as exc:
        print(f"[FAIL] WordPress taxonomy check failed: {exc}")
        ok = False

    if cfg["wp_user"] and cfg["wp_app_password"]:
        auth = wp_auth_headers(cfg)
        status, me = http_json(f"{cfg['wp_url']}/wp-json/wp/v2/users/me", headers=auth, timeout=15)
        if status == 200 and isinstance(me, dict):
            print(f"[OK] WordPress auth verified as: {me.get('name')} (id={me.get('id')})")
        else:
            print(f"[FAIL] WordPress auth failed (HTTP {status}): {me}")
            ok = False
    else:
        print(f"[INFO] WordPress credentials not configured yet. Create {DEFAULT_CONFIG_PATH} or set PIX_WP_USER / PIX_WP_APP_PASSWORD.")

    return 0 if ok else 1


def main() -> int:
    parser = argparse.ArgumentParser(description="Analyze, age-rate, tag, and upload artwork to pix.bherville.com using local MLX.")
    parser.add_argument("paths", nargs="*", help="Image files or directories to process")
    parser.add_argument("--check", action="store_true", help="Check local MLX server, WP REST taxonomies, and auth")
    parser.add_argument("--dry-run", action="store_true", help="Analyze locally and print JSON without uploading")
    parser.add_argument("--publish", action="store_true", help="Publish posts immediately (default is pending review)")
    parser.add_argument("--draft", action="store_true", help="Create posts as private drafts instead of pending review")
    parser.add_argument("--group-as-set", action="store_true", help="Combine multiple images into a single post")
    parser.add_argument("--include-prompt", action="store_true", help="Append extracted PNG AI metadata in a collapsible Gutenberg block")
    parser.add_argument("--hide-prompt", action="store_true", help="Store generation metadata in post meta but hide the public Generation Details card on this post")
    parser.add_argument("--rating", choices=VALID_RATINGS, help="Override age rating")
    parser.add_argument("--origin", choices=VALID_ORIGINS, help="Override AI origin")
    parser.add_argument("--category", help="Override comma-separated category slugs/names")
    parser.add_argument("--series", help="Optional comma-separated series slugs/names to assign (creates if missing)")
    parser.add_argument("--tags", help="Override comma-separated tags (no # needed)")
    parser.add_argument("--backfill-meta", metavar="DIR", help="Scan DIR recursively for PNGs and backfill missing pix_gen_* post meta on matching WordPress posts")
    parser.add_argument("--title", help="Override post title")
    parser.add_argument("--model", help="Override local MLX model ID")
    parser.add_argument("--no-vision", action="store_true", help="Skip local LLM; rely on PNG metadata and flags")
    parser.add_argument("--text-only", action="store_true", help="Skip base64 image upload and analyze embedded positive prompt text via local MLX")
    parser.add_argument("--inbox-dir", help="Scan staging inbox (loose files = single posts, subfolders = multi-image sets)")
    parser.add_argument("--archive-dir", help="Move successfully uploaded files into <archive-dir>/YYYY-MM/")
    parser.add_argument("--auto-server", action="store_true", help="Auto-start local-vision if down and auto-stop when finished")
    args = parser.parse_args()

    cfg = load_config(args)

    if args.check:
        return run_check(cfg)

    if args.backfill_meta:
        return run_backfill_meta(cfg, Path(args.backfill_meta).expanduser().resolve(), dry_run=args.dry_run)

    groups_info: list[dict[str, Any]] = []
    if args.inbox_dir:
        inbox_path = Path(args.inbox_dir).expanduser().resolve()
        groups_info = collect_inbox_groups(inbox_path)
        if not groups_info:
            print(f"[info] Inbox is empty: {inbox_path}", file=sys.stderr)
            print("[]")
            return 0
    else:
        images = collect_images(args.paths)
        if not images:
            parser.error("Provide at least one image file or directory, --inbox-dir, or --check.")
        if args.group_as_set:
            groups_info = [{"files": images, "title_hint": "", "set_dir": None}]
        else:
            groups_info = [{"files": [img], "title_hint": "", "set_dir": None} for img in images]

    auth: dict[str, str] = {}
    rating_map: dict[str, int] = {}
    origin_map: dict[str, int] = {}
    category_map: dict[str, int] = wp_get_category_map(cfg)
    available_categories = sorted(category_map.keys())
    if not args.dry_run:
        auth = wp_auth_headers(cfg)
        rating_map = wp_get_term_map(cfg, "age_ratings")
        origin_map = wp_get_term_map(cfg, "ai_origins")

    existing_tags: list[str] = []
    if not args.no_vision:
        existing_tags = wp_get_existing_tags(cfg, limit=60)

    archive_root: Path | None = None
    if args.archive_dir and not args.dry_run:
        archive_root = Path(args.archive_dir).expanduser().resolve()

    started_server = False
    results: list[dict[str, Any]] = []
    try:
        if args.auto_server and not args.no_vision:
            started_server = ensure_local_vision_server(cfg)

        for group_info in groups_info:
            group = group_info["files"]
            title_hint = group_info.get("title_hint", "")
            primary = group[0]
            png_metas = [extract_png_metadata(p) for p in group]
            any_ai_meta = any(pm["is_ai_detected"] for pm in png_metas)

            if args.no_vision:
                meta = {
                    "title": title_hint or humanize_filename(primary),
                    "alt_text": title_hint or humanize_filename(primary),
                    "caption": "",
                    "age_rating": "pg-13",
                    "ai_origin": "ai-generated" if any_ai_meta else "human",
                    "categories": [],
                    "tags": [],
                    "model_used": None,
                    "analysis_mode": "metadata-only",
                }
            else:
                meta = analyze_image_local(
                    primary,
                    cfg,
                    png_metas[0],
                    text_only=args.text_only,
                    existing_tags=existing_tags,
                    available_categories=available_categories,
                    title_hint=title_hint,
                )

            # Lock origin to ai-generated if embedded PNG metadata proves it (unless explicitly overridden).
            if args.origin:
                meta["ai_origin"] = args.origin
            elif any_ai_meta:
                meta["ai_origin"] = "ai-generated"

            if args.rating:
                meta["age_rating"] = args.rating
            elif has_scat_signal(png_metas, meta.get("tags") or []):
                meta["age_rating"] = "ma-scat"
            if args.title:
                meta["title"] = args.title
            if args.category:
                forced_cats = []
                for raw_c in args.category.split(","):
                    slug = re.sub(r"\s+", "-", raw_c.strip().lower())
                    slug = re.sub(r"[^a-z0-9\-_]", "", slug).strip("-_")
                    if slug and slug in category_map and slug not in forced_cats:
                        forced_cats.append(slug)
                meta["categories"] = forced_cats
            if args.tags:
                meta["tags"] = sanitize_tags([t.strip() for t in args.tags.split(",")])

            primary_ai_meta = next((pm for pm in png_metas if pm.get("is_ai_detected")), png_metas[0])
            gen_meta_payload: dict[str, Any] = {}
            if any_ai_meta:
                candidate_meta = {
                    "pix_gen_generator": str(primary_ai_meta.get("generator") or "")[:200],
                    "pix_gen_model": str(primary_ai_meta.get("model") or "")[:200],
                    "pix_gen_prompt": str(primary_ai_meta.get("positive_prompt") or "")[:4000],
                    "pix_gen_negative_prompt": str(primary_ai_meta.get("negative_prompt") or "")[:4000],
                    "pix_gen_params": str(primary_ai_meta.get("params") or "")[:1000],
                    "pix_gen_show_prompt": not args.hide_prompt,
                }
                if any(v for k, v in candidate_meta.items() if k != "pix_gen_show_prompt"):
                    gen_meta_payload = candidate_meta

            target_status = "publish" if args.publish else ("draft" if args.draft else "pending")

            plan_entry = {
                "files": [str(p) for p in group],
                "status": target_status,
                "png_ai_detected": any_ai_meta,
                "generator": next((pm["generator"] for pm in png_metas if pm["generator"]), ""),
                "ai_model": next((pm["model"] for pm in png_metas if pm.get("model")), ""),
                "gen_meta_saved": bool(gen_meta_payload),
                "gen_meta_visible": (not args.hide_prompt) if gen_meta_payload else False,
                **meta,
            }

            if args.dry_run:
                results.append(plan_entry)
                continue

            uploaded_media = []
            for idx, img_path in enumerate(group):
                img_title = meta["title"] if len(group) == 1 else f"{meta['title']} ({idx + 1})"
                uploaded_media.append(wp_upload_media(cfg, auth, img_path, img_title, meta["alt_text"] or meta["title"]))

            featured_id = int(uploaded_media[0]["id"])
            extra_media = uploaded_media[1:]
            content = build_post_content(meta["caption"], extra_media, args.include_prompt, png_metas)

            tag_ids = wp_ensure_tag_ids(cfg, auth, meta["tags"])
            cat_ids = [category_map[c] for c in meta.get("categories", []) if c in category_map]
            rating_id = rating_map.get(meta["age_rating"])
            origin_id = origin_map.get(meta["ai_origin"])

            post_payload: dict[str, Any] = {
                "title": meta["title"],
                "content": content,
                "status": target_status,
                "featured_media": featured_id,
                "tags": tag_ids,
            }
            if cat_ids:
                post_payload["categories"] = cat_ids
            if rating_id:
                post_payload["age_ratings"] = [rating_id]
            if origin_id:
                post_payload["ai_origins"] = [origin_id]
            if gen_meta_payload:
                post_payload["meta"] = gen_meta_payload
            if args.series:
                series_ids = wp_ensure_series_ids(cfg, auth, [s.strip() for s in args.series.split(",") if s.strip()])
                if series_ids:
                    post_payload["series"] = series_ids

            p_status, created_post = http_json(
                f"{cfg['wp_url']}/wp-json/wp/v2/posts",
                method="POST",
                headers=auth,
                payload=post_payload,
                timeout=60,
            )
            if p_status not in (200, 201) or not isinstance(created_post, dict):
                raise RuntimeError(f"Failed to create post for {primary.name} (HTTP {p_status}): {created_post}")

            post_id = int(created_post["id"])
            plan_entry["post_id"] = post_id
            plan_entry["link"] = created_post.get("link")
            plan_entry["edit_url"] = f"{cfg['wp_url']}/wp-admin/post.php?post={post_id}&action=edit"

            if archive_root is not None:
                plan_entry["archived_to"] = archive_uploaded_group(group_info, archive_root)

            results.append(plan_entry)
    finally:
        if started_server:
            stop_local_vision_server(cfg)

    if not args.dry_run and not args.publish and results:
        if args.draft:
            print(
                f"[info] Uploaded {len(results)} draft(s). Edit drafts: {cfg['wp_url']}/wp-admin/edit.php?post_status=draft",
                file=sys.stderr,
            )
        else:
            print(
                f"[info] Uploaded {len(results)} post(s) pending review. Review & approve: {cfg['wp_url']}/review/",
                file=sys.stderr,
            )

    print(json.dumps(results, indent=2))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
