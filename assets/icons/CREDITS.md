# Provider icons

`*.svg` files in this directory are copied verbatim from official upstream sources. No image was resized, recolored or otherwise modified.

- **181 icons** from [models.dev](https://models.dev) (`providers/<id>/logo.svg`), MIT License, Copyright (c) 2025 models.dev.
- **1 icon** (`morph.svg`) from [OpenCode](https://github.com/anomalyco/opencode) (`services/site/public/providers/morph.svg`), MIT License.

models.dev and the OpenCode source trees do not ship PNG provider icons, so SVG was chosen. SVG is transparent by default and resolution-independent; `manifest.json` records the original `width`, `height`, `viewBox` and computed `aspect` so the connector UI can size each icon proportionally without editing the file.

13 presets had no upstream icon and were intentionally skipped: `ai21`, `chutes`, `clarifai`, `cline-pass`, `cortecs`, `gmicloud`, `lilac`, `llmtech`, `requesty`, `sakana`, `synthetic`, `tempr`, `upstage`.

Regenerate with:

```bash
php scripts/install-provider-icons.php /path/to/models.dev/src /path/to/opencode/src
```
