=== AlexBlair AI Failover Connector ===
Contributors: alexblair
Tags: ai, connector, openai, llm, model-detection
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.4.0
License: GPL-2.0-or-later
License URI: https://spdx.org/licenses/GPL-2.0-or-later.html

把任意 OpenAI 兼容或 Anthropic 接口接入 WordPress AI Client：195 个预设、逐模型能力探测与多账号故障转移。

== 描述 ==

= 为什么需要 =

WordPress 核心让每个 AI 功能只选一个服务商和一个模型；该端点一挂，功能就挂。多数连接器把所有模型当成同一套能力，视觉、工具、结构化输出全靠猜；官方连接器也不覆盖自建网关、国产模型与聚合服务。

AlexBlair AI Failover Connector 是核心 AI Client 之下的路由与兼容性数据层：把任意 OpenAI 兼容或 Anthropic 接口变成真实模型，并在某个账号失效时保持可用。

= 三根支柱 =

* **Pool（路由池）**——最多 20 个账号，支持优先级、权重与相对成本；失败自动切到下一个健康账号；含熔断冷却、模型替补链、按功能虚拟池（`alexblair_ai_failover_pool_<id>`）与超时对冲。路由日志只记录状态、耗时与错误摘要，绝不记录 Key 或正文。
* **Inspection（能力探测）**——从 `/models` 解析每个模型的能力与模态，标注来源 `api` 或 `heuristic`；人工修正跨重新探测保留；探测到的上下文作为 `maxTokens` 暴露。文本、图像、嵌入适配器按模型自动选择。
* **Coverage（覆盖）**——195 个预设（188 个 OpenAI 兼容 + 7 个 Anthropic）、输入即探测的原生连接器卡片、仅放行用户自配主机的私网接入、可配置超时，以及简中/繁中/英文三种界面。

= 边界 =

这是一个完整的运维工具（设置页、AI Pool 页、连接器卡片、路由日志与 WP-CLI），不是库或框架。它把提示词发往你配置的端点，返回转义后的文本/区块内容，不生成可在站点执行的代码；它与提供 AI 功能的官方 AI 插件是互补关系，不与聊天机器人或页面生成器竞争。

== 安装 ==

1. 安装并启用插件。需要 WordPress 7.0+，因为依赖核心 PHP AI Client。
2. 进入「设置 → OpenAI Compatible AI」，填写基础地址（通常含 `/v1`）与 API Key。
3. 点击「测试连接」，再点「检测可用模型」。
4. 进入「设置 → AI」启用需要的功能。要指定模型时，打开 Developer Tools，勾选「Model selection」，再为每个功能选择本连接器与模型。

== 常见问题 ==

= 和其他 OpenAI 兼容 provider 插件有什么不同？ =

其他连接器通常只探测模型 ID，然后给所有模型套用固定能力与选项。本插件解析端点返回的能力与模态、标注每个值的来源、在重新检测后保留逐模型人工修正，并提供文本、图像与嵌入三种适配器。

= 支持哪些服务？ =

任何提供 OpenAI 风格 `/v1/models` 与 `/v1/chat/completions` 接口的服务，包括自建服务、网关与中转。

= 会把我的内容发给插件作者吗？ =

不会。请求只发往你自己配置的基础地址。

= WP_SECRETS_KEY 是什么？ =

它是 WordPress AI 插件用来加密存储 API Key 的主密钥。写入它是**可选功能**：设置页的「API Key 加密」勾选框默认关闭，未勾选时插件绝不改动 `wp-config.php`。勾选并保存后，只有在密钥不存在时才会按官方格式生成；已有定义绝不覆盖，之后取消勾选也不会删除已有密钥。密钥失效时，重新输入可用的 API Key 并通过连通性测试，即可在不改动其他设置的前提下重建加密。

== 外部服务 ==

本插件是你自行配置的端点的服务接口，不是库或框架。AI 功能运行时，提示词、模型 ID 与 API Key 会通过 HTTP(S) 发往你填写的基础地址（或预设标注的地址）。只有 AI 功能运行，或你主动点击「测试连接 / 探测模型」时才会发起请求。数据不会发往插件作者服务器：没有遥测、追踪或远程代码加载。

端点属于第三方服务，其条款与隐私政策决定数据如何处理。代表性条款：OpenAI（https://openai.com/policies/terms-of-use/、https://openai.com/policies/privacy-policy/）、Anthropic（https://www.anthropic.com/legal/terms、https://www.anthropic.com/legal/privacy-center）。其它预设请先自行阅读对应服务商条款。后台 JS/CSS 全部本地打包，不加载 CDN 或远程可执行代码。

== 截图 ==

1. 连接设置、服务商预设，以及一键测试与检测。
2. 逐模型能力卡片，标注 `api` / `heuristic` 来源并支持人工修正。
3. 原生 Connectors 卡片：输入即探测、API Key 掩码显示。
4. AI Pool：账号、优先级 / 权重 / 成本、熔断冷却与替补链。
5. AI Pool 路由策略与无网络请求诊断：优先级、冷却时间、重试行为与候选链预览。

== 开发者说明 ==

无需构建步骤。对 PHP 文件执行 `php -l`，再运行自带的离线检查：`php tests/smoke.php`、`php tests/ui-markup.php`、`php tests/secrets-key-write.php`、`php tests/request-payload.php`、`php tests/opt-in.php`、`php tests/presets.php`、`php tests/locale.php`。源码见 https://github.com/alexblair/alexblair-ai-failover-connector。 所有由 AI 协助生成的代码均经过人工复核与验证。

预设列表可用 `php scripts/update-presets.php /path/to/models.json` 从 models.dev 快照重新生成；语言文件用 `php scripts/build-translations.php` 生成，`scripts/convert-source-strings.php` 与 `scripts/convert-js-strings.php` 用于在修改映射后一次性转换中文源串。从源码构建 wordpress.org 提交包用 `bash scripts/build-submission-zip.sh`，它会排除测试/构建专用文件并校验 10 MB 上限。

== 图标授权 ==

识别到对应服务时显示的 Ollama、vLLM、LM Studio 图标来自 [LobeHub 的 lobe-icons](https://github.com/lobehub/lobe-icons)（MIT 协议），详见 `assets/providers/CREDITS.md`。

服务商预设数据来自 [models.dev](https://models.dev)（MIT 协议，Copyright (c) 2025 models.dev），完整授权文本见 `data/LICENSE-models.dev.txt`。

服务商图标原样复制自 models.dev（181 个）与 OpenCode（1 个），均为 MIT 协议，未做任何修改。`assets/icons/manifest.json` 记录了原始尺寸与宽高比，供界面按比例显示；详见 `assets/icons/CREDITS.md`。

可选的 Anthropic 适配器移植自 WordPress AI Team 的 [AI Provider for Anthropic](https://wordpress.org/plugins/ai-provider-for-anthropic/)（GPL-2.0-or-later）。来源与删除说明见 `src/Protocols/Anthropic/README.md`。

== 补丁模块 ==

所有非标准兼容补丁都隔离在 `src/Patches/` 目录，默认包含两个模块：

* `opencode_session_headers`：为 `opencode` / `opencode-go` 补充网关要求的会话与项目标识头。
* `catalog_model_patches`：按模型应用 models.dev catalog 里的 `headers` / `body` 字段（如 `service_tier`）。

在插件设置页可按模块关闭，也可填写「禁用该模块的预设 ID」按预设关闭。调试记录只记模块、预设、模型与变更的键名，**绝不记录 API Key**。直接删除某个模块文件即可彻底移除；注册表使用 `class_exists()` 判断，插件会继续正常工作。

== 协议 ==

预设带有 `protocol` 字段。OpenAI 兼容预设使用内置适配器；7 个 Anthropic 协议预设（MiniMax 国际/中国及其 Coding Plan、FreeModel、Thinking Machines、Subconscious）使用可选的 Anthropic 适配器，采用 `x-api-key` + `anthropic-version` 鉴权并请求 `/messages`。

Anthropic 适配器是 `src/Protocols/Anthropic/` 下的独立模块，移植自 WordPress AI Team 的官方 GPL 插件 AI Provider for Anthropic。它是软依赖：provider 与元数据目录都会先用 `class_exists()` 判断。若出现问题，直接删除该目录及 `anthropic` 预设即可平滑退回纯 OpenAI 兼容模式，无需数据库迁移。

== 语言 ==

界面支持简体中文、繁体中文与英语。默认跟随 WordPress 站点语言；站点语言不在支持列表时回退英语。你也可以在插件设置页或连接器卡片里用「界面语言」选择器手动覆盖。选择保存在 `alexblair_ai_failover_locale` option 中（空值表示跟随 WordPress），卸载时一并删除。

语言文件为 `languages/<textdomain>-{zh_CN,zh_TW,en_US}.po/.mo`。英文源串与 zh_CN/zh_TW 映射在 `languages/strings.php`、`languages/strings-js.php`；用 `php scripts/build-translations.php` 重新生成。

== 支持的服务商分类 ==

195 个预设分为五组：国内直连（DeepSeek、Kimi、智谱 GLM、阿里百炼、火山方舟、硅基流动、商汤、阶跃星辰等）、Coding/Token 套餐、Anthropic 协议服务、聚合/网关（OpenRouter、Fireworks AI 等）与国际服务。选择分组、填入 API Key，其余由探测自动补全。含基础地址、协议与模型补丁的完整机器可读清单随插件提供于 `data/presets.json`，可用 `scripts/update-presets.php` 从 models.dev 重新生成。

== 更新记录 ==

= 2.4.0 =
* 更名为 AlexBlair AI Failover Connector（slug 与 text domain 为 `alexblair-ai-failover-connector`），并把所有内部标识统一为 `alexblair` 前缀：option key、开发者 filter、REST 命名空间、provider id、CSS 类名、菜单 slug、CLI 命令与功能池模型 ID。本次为全新发布，无需兼容旧安装。
* 完成上架前合规自查：清零 Plugin Check  findings（translators 注释、占位符顺序、输出转义、unslash/sanitize、nonce 与直接查询标注），精简 readme 短描述与 Description，重写「外部服务」段并声明功能边界。


= 2.3.1 =
* 新增每账号 `connect_timeout`（0–120 秒，0 = Requests 默认）。通过 WordPress 映射的 Requests `before_request` 钩子注入，SSRF 校验、Connector Approval、代理与 TLS 过滤器都保持生效。
* 新增脚本化测试：连接超时字段夹紧、按 origin 注入、WordPress HTTP 安全链验证。
* 新增 `tests/run-live-connect-timeout.sh`：只发一次真实请求，临时把 `connect_timeout` 设为 1 秒，验证值到达 Requests 层后还原。

= 2.3.0 =
* 新增费用优先路由：账号相对成本 + `cost` 策略，先试最便宜的健康账号。
* 新增功能池：虚拟模型 `alexblair_ai_failover_pool_<id>` 映射到一个真实模型和一组账号，让不同 WordPress AI 功能使用不同池。
* 新增超时对冲 `hedge_timeout`：首个候选只给一个短超时，超时后立刻试下一个；这是超时对冲，不是并行竞速。
* 新增 `wp alexblair-ai-failover-pool pools`；账号表增加成本列。
* 离线集成测试覆盖费用路由、功能池与对冲参数，并新增“同一 Key、两个账号、不同模型”的切换场景，以及 429/503 重试、400 不重试和慢 mock 的真实超时对冲。
* 新增 `tests/run-live-multi-provider.sh`：把真实 Key 复制到两个临时账号（不同名称/不同模型），A 用不存在的模型制造真实失败，验证 B 用真实模型成功切换。
* 新增 `docs/PARALLEL-HEDGE-SAFETY.md` 与 `tests/run-safety.sh`：用脚本固定“不做并行双发”的安全结论，并验证顺序对冲始终经过 WordPress HTTP 安全链。

= 2.2.0 =
* 新增账号权重（加权轮询）、每模型首选账号、无网络路由诊断（可模拟账号失败）。
* AI Pool 页面新增「测试全部账号」「清除冷却」。
* 模型卡片新增替补模型能力/模态不匹配警告。
* 新增 WP-CLI：`wp alexblair-ai-failover-pool accounts`、`plan <model>`、`log`、`reset-health`。
* 新增 `tests/run-integration.sh`：完全离线的 WordPress + mock provider 集成测试，覆盖故障转移、模型替补、首选账号、加权轮询、Anthropic 适配器、协议隔离与 `/models` 聚合。
* 新增 `tests/run-live-failover.sh`：真账号 + 假账号发一次真实请求，验证「假 401 → 真 200」，结束后恢复 pin/健康状态。
* 新增权重、首选账号、诊断与冷却相关三语文案。

= 2.1.0 =
* 新增 AI Pool：多账号 + 优先级、运行时故障转移、模型级替补链、熔断冷却、可选轮询与路由日志。
* 旧版单账号设置自动迁移成 `default` 账号；第一个启用账号继续同步到核心连接器卡片。
* 额外账号的 Key 支持用 `WP_SECRETS_KEY` 加密（sodium secretbox 或 AES-256-GCM）；未定义主密钥时退回明文并提示。
* 账号级 SSL/超时设置；SSRF/端口放行覆盖所有已配置账号。
* 模型卡片增加账号徽章与替补模型输入；模型目录聚合所有启用账号的 `/models`，并维护账号→模型成员表。
* 新增简体中文、繁体中文、英文本地化文案；新增 `docs/AI-POOL.md`。

= 2.0.0 =
* 新增独立的补丁模块体系，所有非标准兼容修复都可全局/按模块/按预设关闭，并提供不记录密钥的调试记录。
* 新增 `opencode_session_headers` 与 `catalog_model_patches` 两个模块；预设数据支持可选 `headers` / `options` / `notes` / `model_patches`。
* 基于 GitHub 完整 opencode 源码复核了接入商特殊处理。

= 1.9.0 =
* 更名为 AlexBlair All-in-1 AI Connector for WordPress。
* 新增可选 Anthropic 协议适配器（移植自官方 GPL 插件）与 7 个 Anthropic 预设（含 MiniMax）；该模块为软依赖，可安全删除。
* 预设扩充至 195 个。

= 1.8.0 =
* 新增简体中文、繁体中文与英语三语界面；默认跟随 WordPress 站点语言，也可通过「界面语言」选择器覆盖。选择保存在 `alexblair_ai_failover_locale`，卸载时删除。

= 1.7.0 =
* 新增 195 个来自 MIT 协议 models.dev 的服务商预设，设置页与核心连接器卡片都有选择器；全部为 OpenAI 兼容协议，只需填 API Key；选中后自动填入地址、展示名与推荐模型。
* 新增预设 REST 接口与 `tests/presets.php` 数据校验。

= 1.6.0 =
* 把 `response_format.json_schema` 的 OpenAI 规范包装修复内置到插件，结构化输出不再依赖额外 shim 插件。
* 在「设置 → 连接器」新增自定义卡片：输入即探测、Ollama/vLLM/LM Studio 识别与品牌图标、关闭 thinking、R1 消息折叠、手工模型列表、自定义请求头、超时与 SSL 选项。
* 新增开发者过滤器 `alexblair_ai_failover_request_headers`、`alexblair_ai_failover_request_data`、`alexblair_ai_failover_detect_provider`。
* 新增 `uninstall.php`，卸载时清理插件配置项与模型缓存。
* `WP_SECRETS_KEY` 写入改为用户主动勾选（默认关闭），未勾选时插件不改动 `wp-config.php`。
* 新增 `tests/request-payload.php` 验证结构化输出与推理修复。

= 1.5.0 =
* 模型参数界面改为响应式卡片（手机 1 列 / 平板 2 列 / 宽屏 3 列），长模型 ID 可换行，数字输入不再被裁切。
* 新增模型筛选、启用计数，全选/全不选在重新检测后仍生效。
* 新增 `tests/ui-markup.php` 离线校验卡片渲染不丢字段。

= 1.4.0 =
* 新增「初始化模型参数」：丢弃全部人工修改，完全以接口数据重建模型目录，带二次确认。
