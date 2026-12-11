# Anthropic 协议适配器（可整体删除模块）

本目录的代码移植自 WordPress 官方插件 **AI Provider for Anthropic** 1.0.6：

- 上游：`https://wordpress.org/plugins/ai-provider-for-anthropic/`
- 源码：`https://github.com/WordPress/ai-provider-for-anthropic`
- 作者：WordPress AI Team
- 许可证：GPL-2.0-or-later（与本插件一致）

移植时只做了三类改动：命名空间改为本插件的 `AlexBlair\AiFailoverConnector\Protocols\Anthropic`、把上游硬编码的 `AnthropicProvider::url()` 改为本插件 provider 的 `url()`、补充中文注释。算法与结构保持上游原样。

## 如何安全切割

如果 Anthropic 协议支持出现问题，可以**只删除本目录**，主插件会自动退回纯 OpenAI 兼容模式：

- `AiFailoverProvider::createModel()` 与 `createModelMetadataDirectory()` 都先用 `class_exists()` 判断本模块的类是否存在，不存在就走原有适配器。
- `ProviderPresets` 中的 Anthropic 预设会失去适配器，但不会导致插件致命错误；把 `data/presets.json` 里 `protocol` 为 `anthropic` 的条目删掉即可完全清理入口。
- 删除目录后无需改核心逻辑，也无需修改数据库：配置项仍由主插件管理。

本模块没有引入任何第三方依赖，也没有新增数据库表。
