=== AlexBlair AI Failover Connector ===
Contributors: alexblair
Tags: ai, connector, openai, llm, model-detection
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPL-2.0-or-later
License URI: https://spdx.org/licenses/GPL-2.0-or-later.html

Connect any OpenAI-compatible or Anthropic API to the WordPress AI Client: 195 presets, per-model capability detection, and multi-account failover.

== Description ==

= Why this exists =

WordPress core lets you pick one provider and one model per AI feature. When that endpoint fails, the feature fails. Most connectors assume every model has the same abilities, so vision, tools and structured output are guesswork. Official connectors do not cover self-hosted gateways, domestic models or aggregators.

AlexBlair AI Failover Connector is the routing and compatibility layer underneath the core AI Client. It turns any OpenAI-compatible or Anthropic endpoint into real models and keeps them available when one account goes down.

= Three pillars =

* **Pool** — up to 20 accounts with priority, weight and relative cost; failover to the next healthy account; circuit-breaker cooldowns, model fallback chains, per-feature virtual pools (`alexblair_ai_failover_pool_<id>`) and a timeout-based hedge. The routing log records status, latency and error excerpts, never keys or bodies.
* **Inspection** — parse each model's capabilities and modalities from `/models`, label each value `api` or `heuristic`, keep manual per-model corrections across re-detection, and expose the detected context window as `maxTokens`. Text, image and embedding adapters are selected per model.
* **Coverage** — 195 presets (188 OpenAI-compatible + 7 Anthropic), a native Connectors card with type-to-probe detection, private-endpoint allow-listing limited to hosts you configure, configurable timeouts, and Simplified/Traditional Chinese and English interfaces.

= Boundaries =

This is a complete operations tool (settings page, AI Pool page, Connectors card, routing log and WP-CLI), not a library or framework. It sends prompts to the endpoint you configure and returns escaped text/block content; it does not generate code to be executed on your site. It complements the official AI plugin, which supplies the AI features, and does not compete with chatbots or page builders.

== Installation ==

1. Install the plugin and activate it. WordPress 7.0 or newer is required because it uses the core PHP AI Client.
2. Go to Settings → OpenAI Compatible AI and enter the base URL (usually ending in `/v1`) and an API key if needed.
3. Click "Test connection", then "Detect available models".
4. Open Settings → AI and enable the features you want. To pick an exact model, open Developer Tools in the AI settings, enable "Model selection", and choose this connector and a model for each feature.

== Frequently Asked Questions ==

= How is this different from other OpenAI-compatible provider plugins? =

Other connectors generally auto-detect the model ID list and then apply one fixed set of capabilities and options to every model. This plugin parses the capability and modality data from the endpoint, labels the source of each value, keeps per-model manual corrections across re-detection, and provides text, image and embedding adapters.

= Which services work? =

Anything exposing an OpenAI-style `/v1/models` and `/v1/chat/completions` API, including self-hosted servers, gateways and relays.

= Does it send my content to the plugin author? =

No. Requests go only to the base URL you configure. See "External services" below.

= What is WP_SECRETS_KEY? =

It is an encryption master key used by the WordPress AI plugin to store API keys encrypted rather than in plain text. Writing it is **opt-in**: the "API Key encryption" checkbox on the settings page is off by default, and the plugin never touches `wp-config.php` until you enable it and save. When enabled, the key is generated only if none exists; existing definitions are never overwritten and are not removed if you turn the option off later. If the key is lost, re-entering a working API key and passing a connectivity test rebuilds the encryption without touching other settings.

== External services ==

This plugin is a service interface to endpoints you configure yourself; it is not a library or framework. When an AI feature runs, the prompt, model ID and API key are sent over HTTP(S) to the base URL you entered (or to a preset's documented base URL). Requests are made only when an AI feature or an explicit "Test connection" / "Detect models" action runs. Nothing is sent to the plugin author's servers: there is no telemetry, tracking or remote code loading.

The endpoint is a third-party service whose terms of use and privacy policy govern how it handles your data. Representative terms: OpenAI (https://openai.com/policies/terms-of-use/, https://openai.com/policies/privacy-policy/) and Anthropic (https://www.anthropic.com/legal/terms, https://www.anthropic.com/legal/privacy-center). For every other preset, review the provider's own terms before use. All admin JS/CSS are bundled locally; no CDN or remote executable code is loaded.

== Screenshots ==

1. Connection settings, preset picker, and one-click test / detect.
2. Per-model capability cards with `api` / `heuristic` provenance and manual overrides.
3. Native Connectors card with type-to-probe detection and a masked API key.
4. AI Pool: accounts, priority / weight / cost, circuit breaker and fallback chains.
5. AI Pool routing policy and no-network route diagnostics: priority, cooldown, retries and the candidate-chain preview.

== Developer notes ==

No build step is required. Run `php -l` on the PHP files, then the bundled offline checks: `php tests/smoke.php`, `php tests/ui-markup.php`, `php tests/secrets-key-write.php`, `php tests/request-payload.php`, `php tests/opt-in.php`, `php tests/presets.php` and `php tests/locale.php`. Source code is available at https://github.com/alexblair/alexblair-ai-failover-connector. A code review and manual verification pass was performed on all AI-assisted code.

The preset list can be regenerated from a models.dev snapshot with `php scripts/update-presets.php /path/to/models.json`. Translation catalogs are generated with `php scripts/build-translations.php`; `scripts/convert-source-strings.php` and `scripts/convert-js-strings.php` convert Chinese source strings once when editing the mappings. To build a wordpress.org submission zip from a source checkout, run `bash scripts/build-submission-zip.sh`; it excludes test/build-only files and verifies the 10 MB limit.

== Credits ==

The Ollama, vLLM and LM Studio icons shown when a server is detected come from [LobeHub's lobe-icons](https://github.com/lobehub/lobe-icons) (MIT License). See `assets/providers/CREDITS.md`.

The provider presets are derived from [models.dev](https://models.dev) (MIT License, Copyright (c) 2025 models.dev). The full license text is included in `data/LICENSE-models.dev.txt`.

Provider icons are copied verbatim from models.dev (181 icons) and OpenCode (1 icon), both MIT licensed. They are unmodified SVG files; `assets/icons/manifest.json` records original dimensions and aspect ratios for proportional display. See `assets/icons/CREDITS.md`.

The optional Anthropic adapter is derived from [AI Provider for Anthropic](https://wordpress.org/plugins/ai-provider-for-anthropic/) by the WordPress AI Team, GPL-2.0-or-later. See `src/Protocols/Anthropic/README.md` for provenance and removal instructions.

== Patch modules ==

Non-standard compatibility fixes are isolated in `src/Patches/`. Two modules ship by default:

* `opencode_session_headers` — adds the session/project headers required by `opencode` and `opencode-go`.
* `catalog_model_patches` — applies per-model `headers`/`body` fields from the models.dev catalog (for example `service_tier`).

Each module can be switched off, and can be disabled for selected presets via a comma-separated preset list, on the plugin settings page. A debug log records module/preset/model and which keys changed — never API keys. Delete a module file to remove it entirely; the registry uses `class_exists()` so the plugin keeps working.

== Protocols ==

Presets carry a `protocol` field. OpenAI-compatible presets use the built-in adapter. Seven Anthropic-protocol presets (MiniMax global/CN and its coding plans, FreeModel, Thinking Machines and Subconscious) use the optional Anthropic adapter, which speaks `x-api-key` + `anthropic-version` and calls `/messages`.

The Anthropic adapter is a self-contained module in `src/Protocols/Anthropic/`, ported from the official GPL-licensed AI Provider for Anthropic by the WordPress AI Team. It is a soft dependency: both the provider and the metadata directory check `class_exists()` before using it. If it ever causes problems, delete that directory and the `anthropic` presets; the plugin automatically falls back to pure OpenAI-compatible mode. No database migration is required.

== Languages ==

The interface is available in Simplified Chinese, Traditional Chinese and English. By default it follows the WordPress site language; unsupported site languages fall back to English. You can override this on the plugin settings page or in the connector card with the "Interface language" selector. The choice is stored in the `alexblair_ai_failover_locale` option (empty means "follow WordPress") and is removed on uninstall.

Translation files are `languages/<textdomain>-{zh_CN,zh_TW,en_US}.po/.mo`. English source strings and the zh_CN/zh_TW mappings live in `languages/strings.php` and `languages/strings-js.php`; regenerate the catalogs with `php scripts/build-translations.php`.

== Supported provider categories ==

195 presets in five groups: Chinese providers (DeepSeek, Kimi, Zhipu GLM, Alibaba Bailian, Volcengine Ark, SiliconFlow, SenseNova, StepFun and more), Coding/Token Plans, Anthropic-protocol services, aggregators/gateways (OpenRouter, Fireworks AI and others) and global services. Select a group, enter your API key, and detection fills the rest. The full machine-readable list with base URLs, protocols and model patches ships in `data/presets.json` and can be regenerated from models.dev with `scripts/update-presets.php`.

== Changelog ==

= 2.4.0 =
* Renamed to AlexBlair AI Failover Connector (slug and text domain `alexblair-ai-failover-connector`) and unified all internal identifiers under the `alexblair` prefix: option keys, developer filters, REST namespace, provider id, CSS classes, menu slugs, CLI command and feature-pool model IDs. This is a fresh release with no legacy installations to preserve.
* Completed the pre-submission compliance pass: cleared Plugin Check findings (translator comments, placeholder order, output escaping, unslash/sanitize, nonce and direct-query annotations), shortened the readme short description and Description, rewrote "External services" and documented the feature boundary.


= 2.3.1 =
* Added a per-account `connect_timeout` (0–120 seconds, 0 = Requests default). It is injected through the WordPress-mapped Requests `before_request` hook, so SSRF validation, Connector Approval, proxy and TLS filters remain in place.
* Added scripted coverage for connect-timeout sanitization, per-origin injection and the WordPress HTTP safety chain.
* Added `tests/run-live-connect-timeout.sh`: one real request that temporarily sets `connect_timeout=1`, verifies it reaches the Requests layer, then restores everything.

= 2.3.0 =
* Added cost-aware routing: a per-account relative cost and a `cost` strategy that tries the cheapest healthy account first.
* Added feature pools: a virtual `alexblair_ai_failover_pool_<id>` model maps to one real model and a subset of accounts, so each WordPress AI feature can use its own pool.
* Added a timeout-based hedge (`hedge_timeout`): the first candidate gets a short timeout, then the next candidate starts. This is not parallel racing.
* Added `wp alexblair-ai-failover-pool pools`; account tables now include cost.
* Extended the offline integration test to cover cost routing, feature pools and the hedge setting, plus a same-key/two-account/different-model switch. It now also covers 429/503 retries, 400 non-retry and a real timeout hedge against a slow mock.
* Added `tests/run-live-multi-provider.sh`: duplicates the real key into two temporary accounts with different names/models, forces A to fail on an invalid model, and verifies B succeeds on a real model.
* Added `docs/PARALLEL-HEDGE-SAFETY.md` and `tests/run-safety.sh`: a scripted security review that keeps parallel double-send disabled and verifies the sequential hedge stays inside the WordPress HTTP safety chain.

= 2.2.0 =
* Added account weights for weighted round-robin, per-model preferred accounts, and a no-network route diagnostic with simulated failures.
* Added「Test all accounts」and「Clear cooldown」actions to the AI Pool page.
* Added fallback-model capability/modality mismatch warnings on model cards.
* Added WP-CLI commands: `wp alexblair-ai-failover-pool accounts`, `plan <model>`, `log`, `reset-health`.
* Added `tests/run-integration.sh`: a fully offline WordPress + mock-provider test covering failover, model fallback, pins, weighted round-robin, the Anthropic adapter, protocol isolation and `/models` aggregation.
* Added `tests/run-live-failover.sh`: a real-request test that pairs the real account with a fake-key account, verifies「fake 401 → real 200」, then restores pins/health.
* Added translations for the new diagnostics, weight, pin and cooldown strings.

= 2.1.0 =
* Added the AI Pool: multiple accounts with priority, runtime failover, model-level fallback chains, a circuit breaker, optional round-robin and a routing log.
* Existing single-account settings are migrated to a `default` account automatically; the first enabled account stays mirrored to the core Connectors card.
* Added per-account API key encryption via `WP_SECRETS_KEY` (sodium secretbox or AES-256-GCM) with automatic plaintext fallback when no key is defined.
* Added account-level SSL/timeout handling and multi-account SSRF/port allow-listing.
* Added account badges and per-model fallback inputs to the model cards.
* Model catalog now aggregates `/models` across enabled accounts and keeps a sparse account→model membership map.
* Added Simplified Chinese, Traditional Chinese and English strings for the new UI.
* Added `docs/AI-POOL.md` with the architecture, routing rules and limitations.

= 2.0.0 =
* Added an isolated patch-module system for non-standard compatibility fixes. Modules can be disabled globally, per module, or per preset, with an opt-in debug log that never records keys.
* Added `opencode_session_headers` and `catalog_model_patches` modules; preset data now carries optional `headers`/`options`/`notes`/`model_patches`.
* Verified provider special handling against the full opencode source from GitHub.

= 1.9.0 =
* Renamed to AlexBlair All-in-1 AI Connector for WordPress.
* Added an optional Anthropic-protocol adapter (ported from the official GPL plugin) and 7 Anthropic presets, including MiniMax. It is a soft dependency and can be removed cleanly.
* Expanded the preset catalog to 195 entries.

= 1.8.0 =
* Added Simplified Chinese, Traditional Chinese and English interfaces. The plugin follows the WordPress site language by default and can be overridden with an "Interface language" selector; the choice is stored in `alexblair_ai_failover_locale` and deleted on uninstall.

= 1.7.0 =
* Added 195 provider presets from the MIT-licensed models.dev database, with a picker on both the settings page and the native Connectors card. Every preset is OpenAI-compatible and needs only an API key; selecting one fills the base URL, display name and recommended model IDs.
* Added a REST endpoint for presets and `tests/presets.php` to validate the bundled data.

= 1.6.0 =
* Built the `response_format.json_schema` OpenAI compatibility fix into the plugin, so structured output works without a separate shim plugin.
* Added a custom card on Settings → Connectors: type-to-probe, Ollama/vLLM/LM Studio detection with brand icons, disable-thinking and R1 message folding, manual model list, custom headers, timeout and SSL options.
* Added developer filters `alexblair_ai_failover_request_headers`, `alexblair_ai_failover_request_data` and `alexblair_ai_failover_detect_provider`.
* Added `uninstall.php` to remove plugin options and model caches on uninstall.
* Made `WP_SECRETS_KEY` generation opt-in: the checkbox is off by default and the plugin never edits `wp-config.php` unless you enable it.
* Added `tests/request-payload.php` for the structured-output and reasoning fixes.

= 1.5.0 =
* Model parameters now use responsive cards (one column on phones, two on tablets, three on wide screens). Long model IDs wrap and numeric inputs are no longer clipped.
* Added model filtering, an enabled count, and select-all / select-none that keep working after re-detection.
* Added `tests/ui-markup.php` to verify card rendering keeps every form field.

= 1.4.0 =
* Added "Initialize model parameters" to discard all manual corrections and rebuild the model catalog from the endpoint, with a confirmation step.
