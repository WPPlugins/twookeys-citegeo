=== CiteGEO — AI Search Optimization, GEO & Topical Authority ===
Contributors: twookeys
Tags: geo, ai search, seo, topical authority, openai
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit content gaps, generate citation-ready summaries, fix missing image alt tags, and improve content structure — using your own AI API key with zero monthly credit fees.

== Description ==

**CiteGEO** by **AetherPress** is an editorial engineering toolkit for WordPress publishers, content teams, agencies, and SaaS blogs. Audit content gaps, generate citation-ready summaries, fix missing image alt tags, and improve content structure — using your own AI API key with zero monthly credit fees.

Instead of generic keyword stuffing or opaque SaaS credits, CiteGEO evaluates semantic depth, topical coverage gaps, structural clarity, and image accessibility directly inside your WordPress workflow, automatically adapting its output to your site's configured locale (`get_locale()`).

= Free (Lite) Features =
* **Single Post & Page AI GEO Analysis (0–100 Score):** Evaluate your draft or published content inside the Gutenberg or Classic Editor sidebar with an objective score and concise editorial summary.
* **Topical Authority Map:** Discover strong core concepts already covered and pinpoint missing subtopics or blind spots needed to strengthen topical depth.
* **Image `alt` Attribute Audit:** Automatically detects images with missing, empty, single-word, or duplicate `alt` attributes for better accessibility and visual search indexing.
* **SEO Title & Meta Description Suggestions:** Generate clear, non-clickbait SEO titles and character-calibrated meta descriptions with one-click copy buttons.
* **Universal SEO Bridge (Detection):** Automatically detects Rank Math, Yoast SEO, or All in One SEO (AIOSEO). If no third-party SEO plugin is active, CiteGEO includes a lightweight standalone `<title>`, `<meta name="description">`, and OpenGraph output bridge.
* **Live API Model Discovery:** Automatically fetches the latest supported text models directly from Google Gemini, OpenAI, Anthropic, or OpenRouter with a single **Verify & Fetch Models** action (cached via WordPress Transients for 12 hours).
* **Smart Site Context & Dynamic Category Awareness:** Automatically reads your WordPress Site Title, Tagline, and each post's active category/subcategory hierarchy, with an optional single **Site Niche & Brand Voice** definition layered on top.
* **Encrypted Multi-Provider BYOK Storage:** Supports Bring-Your-Own-Key (BYOK) for Google Gemini (Default), OpenAI (GPT-4.1 / GPT-3+), Anthropic (Claude), and OpenRouter (100+ models). Every provider API key is encrypted at rest using OpenSSL (`AES-256-CBC`) tied to your site's `AUTH_SALT` and masked in the admin UI.

= Pro Features =
* **Resumable Bulk Archive Queue with Rate-Limit Auto-Backoff:** Select multiple posts from the CiteGEO Dashboard and run a persistent, browser-driven sequential queue that saves progress in WordPress, lets you resume or discard interrupted runs, and automatically waits and retries on `HTTP 429` rate limits.
* **1-Click GEO Block Injection:** Insert AI-recommended encyclopedic H2/H3 summaries directly into the Gutenberg Block Editor (`core/heading` + `core/paragraph`) or Classic Editor with one click.
* **1-Click SEO Bridge Sync:** Push generated SEO titles and meta descriptions directly into Rank Math, Yoast SEO, AIOSEO, or CiteGEO Standalone meta fields and sync the live editor UI.
* **`FAQPage` JSON-LD for visible FAQs:** Review the AI-generated FAQ, insert the questions you approve into your post, and CiteGEO outputs matching `FAQPage` JSON-LD in `<head>` only for questions that are actually visible in the post content. Off by default.

== Installation ==

1. Upload the `citegeo` folder to the `/wp-content/plugins/` directory, or install the ZIP file via **Plugins > Add New > Upload Plugin**.
2. Activate **CiteGEO** through the **Plugins** menu in WordPress.
3. Obtain an API key from your preferred AI provider: [Google AI Studio](https://aistudio.google.com/) (free tier available), [OpenAI](https://platform.openai.com/), [Anthropic](https://console.anthropic.com/), or [OpenRouter](https://openrouter.ai/).
4. Navigate to **CiteGEO > Settings**, select your **AI Provider**, paste your API key, and click **Verify & Fetch Models** to verify connectivity and load the latest available models.
5. Optionally refine your **Site Niche & Brand Voice (Optional)** if you want custom editorial instructions layered on top of your automatic WordPress Site Title, Tagline, and Post Categories, then click **Save Settings**.

== External Services ==

This plugin connects to the AI provider selected by the site administrator (**Google Gemini**, **OpenAI**, **Anthropic**, or **OpenRouter**) via Bring-Your-Own-Key (BYOK) to fetch available models and perform AI-powered content analysis, Topical Authority mapping, SEO metadata generation, and GEO citation-readiness scoring. Only the single provider explicitly chosen in **CiteGEO > Settings** is contacted.

* **What data is sent:** When an editor clicks **Analyze Post** (or runs a queued analysis in Pro), CiteGEO sends the post title, active category/subcategory path, H2/H3 headings, plain-text body content, image `alt` audit summary, focus keyword (if present), up to 15 internal post titles/permalinks from your own site for internal link matching, your WordPress site identity / optional Site Niche & Brand Voice, and your WordPress site locale (`get_locale()`). When clicking **Verify & Fetch Models**, a model-listing GET request (and minimal connection check) is sent to verify the selected provider's API key and retrieve supported models.
* **When data is sent:** Data is transmitted **only** when an authenticated user with post-editing or admin permissions explicitly triggers an analysis or connection test. CiteGEO never transmits data passively in the background or from frontend visitor traffic.
* **Supported Service Providers & Policies:**
  * **Google Gemini API** (`https://generativelanguage.googleapis.com/`) — [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy), and [Gemini API Terms](https://ai.google.dev/gemini-api/terms).
  * **OpenAI API** (`https://api.openai.com/`) — [OpenAI Terms of Use](https://openai.com/policies/terms-of-use) and [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy).
  * **Anthropic API** (`https://api.anthropic.com/`) — [Anthropic Terms of Service](https://www.anthropic.com/legal/consumer-terms) and [Anthropic Privacy Policy](https://www.anthropic.com/legal/privacy).
  * **OpenRouter API** (`https://openrouter.ai/`) — [OpenRouter Terms of Service](https://openrouter.ai/terms) and [OpenRouter Privacy Policy](https://openrouter.ai/privacy).

== Frequently Asked Questions ==

= Do I need Rank Math, Yoast SEO, or AIOSEO installed? =
No. CiteGEO automatically detects Rank Math, Yoast SEO, and All in One SEO when installed. If none of them is active, CiteGEO acts as a lightweight SEO fallback for `<title>`, `<meta name="description">`, and OpenGraph tags.

= What languages does CiteGEO support? =
The admin interface is in English (fully translation-ready via the `twookeys-citegeo` text domain). The AI analysis reports, SEO titles, meta descriptions, and GEO blocks automatically match your WordPress site language (`get_locale()`).

= How are my AI API keys stored? =
Each provider's API key is encrypted separately on your server with `AES-256-CBC` and `HMAC-SHA256` using your site's `AUTH_SALT` before being saved to WordPress options, and keys are never exposed in plaintext in HTML forms or frontend scripts.

= Will deleting the plugin clean up its database entries? =
Yes. Deleting CiteGEO from the WordPress Plugins screen runs a cleanup routine that removes all CiteGEO options and `_citegeo_*` post meta entries.

== Changelog ==

= 1.1.0 =
* First WordPress.org release (plugin slug `twookeys-citegeo`; text domain updated to `twookeys-citegeo`).
* Changed: `FAQPage` JSON-LD (Pro) is now off by default and is output only for FAQ questions that appear in the visible post content. Added an "Insert into post" button to review and insert each AI-generated FAQ item.
* Changed: Pro bulk queue is now stored per user, so editors no longer overwrite each other's queues.
* Hardened JSON-LD output with `JSON_HEX_TAG` / `JSON_HEX_AMP`.
* Removed the manual `load_plugin_textdomain()` call (handled by WordPress.org translations).
* Tested up to WordPress 7.2.

= 1.0.6 =
* Added **Resumable Bulk Archive Queue**: remaining post IDs and total count are persisted in `citegeo_active_bulk_queue` while running, updated after each post, and cleared on completion or discard.
* Added an Authority Cockpit **Resume Queue / Discard** banner whenever an interrupted Pro bulk queue exists, allowing editors to pick up exactly where they left off after a page reload or closed tab.
* Added automatic **`HTTP 429` Rate Limit Backoff**: when a provider returns HTTP 429 during bulk analysis, the queue pauses with a live 15-second countdown and automatically retries the same post up to 3 times before skipping to the next item.
* Refined product and upgrade copy across `readme.txt` and admin screens to focus on concrete editorial engineering deliverables (content gap audits, citation-ready summaries, image alt hygiene, valid JSON-LD, and zero monthly credit fees with BYOK).
* Added `citegeo_active_bulk_queue` cleanup to `uninstall.php`.

= 1.0.5 =
* Fixed **Verify & Fetch Models** verification order: the plugin now calls the provider's live model-listing endpoint (`GET /models`) first, automatically falls back to the first active model when a previously selected/default model is retired, and then runs the live generation check using that verified model.
* Removed deprecated `gemini-2.5-flash` and `gemini-2.5-pro` fallback defaults and updated Google Gemini defaults to `gemini-3.5-flash-lite` (Default) and `gemini-3.5-flash` (with automatic migration in `get_settings()` for upgrading sites).
* Returned `selected_model` alongside `models` in the verification AJAX response so the UI dropdown immediately replaces stale options and activates the verified live model.

= 1.0.4 =
* Updated default fallback model lists for Google Gemini (`gemini-2.5-flash`, `gemini-2.5-pro`), OpenAI (`gpt-4.1-mini`, `gpt-4.1`, `gpt-4o-mini`), Anthropic (`claude-sonnet-4-20250514`, `claude-3-7-sonnet-latest`, `claude-3-5-haiku-latest`), and OpenRouter.
* Improved **Verify & Fetch Models** so it fetches live models first, clears all stale `<option>` items, writes the live API models directly into the dropdown, and selects the first suitable active model.
* Increased AI Model dropdown minimum width (`340px`) and enforced clean text wrapping (`white-space: normal`) for settings descriptions so labels never clip or overflow.

= 1.0.3 =
* Streamlined Settings UI: shortened provider dropdown label (`Google Gemini (Recommended)`), added top spacing above the AI Provider & Model Configuration heading, and unified connection testing & live model discovery into a single **Verify & Fetch Models** button.
* Simplified Site Context settings from 3 fields down to 1 optional **Site Niche & Brand Voice (Optional)** field—when left blank, CiteGEO automatically derives context from WordPress `Site Title`, `Tagline`, and the post's active `Category`; when filled, it layers the user's custom definition on top.

= 1.0.2 =
* Added Live API Model Discovery for Google Gemini, OpenAI, Anthropic, and OpenRouter using `wp_remote_get()` with 12-hour WordPress Transient caching and a dedicated "Refresh Models" action alongside "Test & Fetch Models".
* Added Smart Site Context architecture: `Auto-Detect from Site & Post Category (Recommended)` mode combining `get_bloginfo('name')`, `get_bloginfo('description')`, and live post category/subcategory hierarchy (`get_the_category()`).
* Added single-line `Primary Topic / Niche` field and converted Site Context Presets into non-destructive quick-fill starter templates (plus `Custom / Niche Site` mode).
* Added a gentle Editor tip when analyzing or editing an `Uncategorized` post so editors remember to assign a specific category for stronger Topical Authority and internal linking.

= 1.0.1 =
* Added Multi-AI Provider BYOK support: Google Gemini (Default), OpenAI (GPT-4.1 / GPT-4.1 Mini), Anthropic (Claude Sonnet 4 / Haiku 3.5), and OpenRouter (100+ models + custom model ID).
* Added per-provider AES-256-CBC encrypted API key storage with seamless upgrade compatibility for existing Gemini keys.
* Fixed Authority Cockpit table column layout (`table-layout: fixed`) so post titles and headers render cleanly without vertical wrapping or overlapping.
* Added a friendly empty-state guide on the Authority Cockpit when no published or draft posts exist yet.
* Updated Settings, Dashboard, and Editor banners to reflect the currently selected AI provider dynamically.

= 1.0.0 =
* Initial public release by AetherPress.
* Added Google Gemini 2.5 Flash / 2.5 Pro GEO & Topical Authority engine with locale-aware prompts.
* Added AES-256-CBC API key encryption, connection tester, and Universal SEO Bridge (Rank Math, Yoast, AIOSEO, Standalone).
* Added Image `alt` Attribute Auditor and Freemius Lite/Pro gating for Bulk Archive Queue, 1-Click Block Injection, 1-Click SEO Sync, and `FAQPage` JSON-LD Schema.
