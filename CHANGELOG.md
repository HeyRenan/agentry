# Changelog

All notable changes to this project will be documented in this file.

## [1.0.0] - 2026-12-01

### Added
- HTTP content negotiation (`Accept: text/markdown` + `Vary: Accept`) and URL fallbacks (`.md` suffix, `?format=md`).
- Pure PHP `DOMDocument` HTML-to-Markdown converter with YAML frontmatter, GFM tables, nested lists, fenced code blocks, and hidden-element stripping.
- Progressive views (`?view=outline`, `?section=<slug>`) and `X-Markdown-Tokens` estimation header.
- Dynamic `/llms.txt` and optional `/llms-full.txt` site guide respecting SEO `noindex` metadata and per-post exclusions.
- Conflict-free `Content-Signal` (`ai-train`, `search`, `ai-input`), RFC 8288 `Link`, and `<link rel="alternate" type="text/markdown">` discovery headers.
- Per-post exclusion meta box and live admin Health Check detecting cache-poisoning and stripped headers.
- Non-technical WordPress settings UI in **Settings -> Site to Agents** with live previews, Copy buttons, presets, JSON export/import, and `pt_BR` translation.
