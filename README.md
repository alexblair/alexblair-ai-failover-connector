<div align="center">

<img src=".wordpress-org-assets/icon-256x256.png" alt="AlexBlair AI Failover Connector logo" width="120" />

# AlexBlair AI Failover Connector

**The routing and compatibility layer underneath the WordPress AI Client.**

[简体中文](README-zh_CN.md) · [WordPress.org listing](https://wordpress.org/plugins/alexblair-ai-failover-connector/) · [Plugin readme](readme.txt)

</div>

![AlexBlair AI Failover Connector banner](.wordpress-org-assets/banners/banner-1544x500-concept-1-routing.png)

## Why this exists

WordPress core AI lets you pick one provider and one model per AI feature. When that endpoint fails, every feature that uses it fails too. Most connectors treat every model as if it had the same abilities, so vision, tools and structured output are guesswork. And official connectors do not cover self-hosted gateways, domestic models or aggregators.

AlexBlair AI Failover Connector keeps your AI features available by adding a routing and compatibility layer between the core AI Client and the endpoints you configure.

## Three pillars

### Pool — never depend on a single account

Up to 20 accounts per endpoint with priority, weight and relative cost. Requests fail over to the next healthy account, with circuit-breaker cooldowns, model fallback chains, per-feature virtual pools and a sequential timeout hedge. The routing log records status, latency and error excerpts — never keys or request bodies.

![AI Pool: accounts, priority, weight and cost](.wordpress-org-assets/screenshot-4.jpg)

### Inspection — know what each model can really do

Capabilities and modalities are parsed from `/models`, each value is labelled `api` or `heuristic`, and manual per-model corrections survive re-detection. The detected context window is exposed as `maxTokens`. Text, image and embedding adapters are selected per model.

![Per-model capability cards](.wordpress-org-assets/screenshot-2.jpg)

### Coverage — one connector, many providers

195 presets across two protocols (OpenAI-compatible and Anthropic), a native Connectors card with type-to-probe detection, private-endpoint allow-listing limited to hosts you configure, configurable timeouts, and English, Simplified and Traditional Chinese interfaces.

![Native Connectors card](.wordpress-org-assets/screenshot-3.jpg)

## Screenshots

| | |
|---|---|
| ![Connection settings](.wordpress-org-assets/screenshot-1.jpg) | ![Model capabilities](.wordpress-org-assets/screenshot-2.jpg) |
| ![Connectors card](.wordpress-org-assets/screenshot-3.jpg) | ![AI Pool accounts](.wordpress-org-assets/screenshot-4.jpg) |
| ![Route diagnostics and policy](.wordpress-org-assets/screenshot-5.jpg) | |

## Quick start

1. Install and activate the plugin.
2. Go to **Settings → AlexBlair AI Failover Connector**, choose a preset or enter your base URL and API key, then run **Test connection** / **Detect available models**.
3. Open **Settings → AI Pool** to add more accounts, set priority / weight / cost and configure failover.
4. In the WordPress AI plugin's Developer Tools, select this provider and the model (or `alexblair_ai_failover_pool_<id>` virtual model) for each feature.

See [readme.txt](readme.txt) for the full installation guide, FAQ and External services disclosure.

## Boundaries

This is a complete operations tool — settings page, AI Pool page, Connectors card, routing log and WP-CLI command — **not a library or framework**. Requests go only to endpoints you configure; nothing is sent to the plugin author's servers. All admin JS/CSS are bundled locally. Output is escaped text or block content; it does not generate code to be executed on your site.

## Requirements

- WordPress 7.0+ (tested up to 7.2)
- PHP 7.4+
- GPL-2.0-or-later

## Alternate banners

<details>
<summary>More banner concepts</summary>

![Multi-account pool banner](.wordpress-org-assets/banners/banner-1544x500-concept-2-pool.png)

![Compatibility data banner](.wordpress-org-assets/banners/banner-1544x500-concept-3-compat.png)

</details>

---

[简体中文](README-zh_CN.md) · [WordPress.org listing](https://wordpress.org/plugins/alexblair-ai-failover-connector/)
