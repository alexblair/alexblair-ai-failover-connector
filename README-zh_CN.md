<div align="center">

<img src=".wordpress-org-assets/icon-256x256.png" alt="AlexBlair AI Failover Connector 图标" width="120" />

# AlexBlair AI Failover Connector

**WordPress AI Client 之下的路由与兼容性数据层。**

[English](README.md) · [WordPress.org 页面](https://wordpress.org/plugins/alexblair-ai-failover-connector/) · [中文 readme](readme-zh_CN.txt)

</div>

![AlexBlair AI Failover Connector banner](.wordpress-org-assets/banners/banner-1544x500-concept-1-routing.png)

> 本页图片与英文版共用（界面截图为英文界面）。

## 为什么需要它

WordPress 核心 AI 每个功能只能选一个 provider 和一个模型；这个端点挂了，功能就全挂。多数连接器把所有模型当成同一套能力，视觉、工具调用、结构化输出只能靠猜。官方连接器也覆盖不到自建网关、国产模型与聚合服务。

本插件在核心 AI Client 与你配置的端点之间加一层路由与兼容性数据，让 AI 功能持续可用。

## 三根支柱

### Pool —— 不依赖单一账号

每个端点最多 20 个账号，支持优先级、权重与相对成本；失败时切换到下一个健康账号，带熔断冷却、模型替补链、按功能虚拟池与顺序超时对冲。路由日志只记录状态、延迟与错误摘要，不记录 Key 或正文。

![AI Pool 账号池](.wordpress-org-assets/screenshot-4.jpg)

### Inspection —— 知道模型真正能做什么

从 `/models` 解析能力与模态，来源标为 `api` 或 `heuristic`；逐模型人工修正在重新检测后仍保留；检测到的上下文窗口作为 `maxTokens` 暴露；文本、图像、嵌入适配器按模型选择。

![逐模型能力卡片](.wordpress-org-assets/screenshot-2.jpg)

### Coverage —— 一个连接器，多家服务商

195 个预设，跨 OpenAI 兼容与 Anthropic 双协议；原生 Connectors 卡片支持输入即探测；私网端点只对管理员配置的 host 放行；超时可配置；提供简体中文、繁体中文与英文界面。

![原生 Connectors 卡片](.wordpress-org-assets/screenshot-3.jpg)

## 截图

| | |
|---|---|
| ![连接设置](.wordpress-org-assets/screenshot-1.jpg) | ![模型能力](.wordpress-org-assets/screenshot-2.jpg) |
| ![Connectors 卡片](.wordpress-org-assets/screenshot-3.jpg) | ![AI Pool 账号](.wordpress-org-assets/screenshot-4.jpg) |
| ![路由诊断与策略](.wordpress-org-assets/screenshot-5.jpg) | |

## 快速开始

1. 安装并启用插件。
2. 进入 **设置 → AlexBlair AI Failover Connector**，选预设或填写 base URL 与 API Key，点「测试连接」「检测可用模型」。
3. 打开 **设置 → AI Pool** 添加更多账号，配置优先级/权重/成本与故障转移。
4. 在 WordPress AI 插件的 Developer Tools 里为每个功能选择本 provider 与模型（或 `alexblair_ai_failover_pool_<id>` 虚拟模型）。

完整安装说明、FAQ 与外部服务声明见 [readme-zh_CN.txt](readme-zh_CN.txt)。

## 边界

这是一个完整的运维工具——设置页、AI Pool 页、Connectors 卡片、路由日志与 WP-CLI 命令——**不是库或框架**。请求只发往你自己配置的端点，不会回传作者服务器；后台 JS/CSS 全部本地加载；输出为已转义文本或区块内容，不生成在站点执行的代码。

## 环境要求

- WordPress 7.0+（已测至 7.2）
- PHP 7.4+
- GPL-2.0-or-later

## 其他 banner 方案

<details>
<summary>更多 banner 备选</summary>

![多账号池 banner](.wordpress-org-assets/banners/banner-1544x500-concept-2-pool.png)

![兼容性数据 banner](.wordpress-org-assets/banners/banner-1544x500-concept-3-compat.png)

</details>

---

[English](README.md) · [WordPress.org 页面](https://wordpress.org/plugins/alexblair-ai-failover-connector/)
