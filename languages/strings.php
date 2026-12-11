<?php

/**
 * 三语文案映射：原简体中文字符串 => ['en' => 英文源串, 'zh_TW' => 繁体中文]。
 *
 * 仅作为构建脚本的输入，不参与运行时加载。
 *
 * @package AlexBlair\AiFailoverConnector
 */

return array(
	'API Key 加密' => array(
		'en'    => 'API Key encryption',
		'zh_TW' => 'API Key 加密',
	),
	'API 基础地址' => array(
		'en'    => 'API base URL',
		'zh_TW' => 'API 基礎位址',
	),
	'wp-config.php 中的 WP_SECRETS_KEY 无效（为空、占位符或与其它密钥相同），请手动修正。' => array(
		'en'    => 'The WP_SECRETS_KEY in wp-config.php is invalid (empty, a placeholder, or the same as another key). Please fix it manually.',
		'zh_TW' => 'wp-config.php 中的 WP_SECRETS_KEY 無效（空白、預留值或與其他金鑰相同），請手動修正。',
	),
	'wp-config.php 中的 WP_SECRETS_KEY 无效（为空、占位符或与其它密钥相同），请手动修正后再保存。' => array(
		'en'    => 'The WP_SECRETS_KEY in wp-config.php is invalid (empty, a placeholder, or the same as another key). Please fix it manually before saving.',
		'zh_TW' => 'wp-config.php 中的 WP_SECRETS_KEY 無效（空白、預留值或與其他金鑰相同），請手動修正後再儲存。',
	),
	'· 无视觉' => array(
		'en'    => '· No vision',
		'zh_TW' => '· 無視覺',
	),
	'· 视觉支持（text+image）' => array(
		'en'    => '· Vision supported (text+image)',
		'zh_TW' => '· 支援視覺（text+image）',
	),
	'「测试连接」与「检测可用模型」会先保存上面的连接设置，确保检测到的地址与 WordPress AI 实际使用的地址一致。「初始化模型参数」会重新读取接口并清除所有人工修改（包括启用/禁用状态），全部以接口返回的数据为唯一依据。' => array(
		'en'    => '「Test connection」and「Detect available models」save the current connection settings first, so the endpoint you test is the one the AI Client uses.「Initialize model parameters」re-reads the endpoint and discards all manual changes (including enabled/disabled states); the catalog is rebuilt from the endpoint data only.',
		'zh_TW' => '「測試連線」與「偵測可用模型」會先儲存上方的連線設定，確保偵測的網址與 WordPress AI 實際使用的網址一致。「初始化模型參數」會重新讀取端點並清除所有人工修改（包括啟用/停用狀態），目錄完全以端點資料為依據。',
	),
	'上下文窗口' => array(
		'en'    => 'Context window',
		'zh_TW' => '上下文視窗',
	),
	'丢弃全部人工修改，按接口返回数据重建模型目录' => array(
		'en'    => 'Discard all manual changes and rebuild the model catalog from the endpoint',
		'zh_TW' => '捨棄所有人工修改，並依端點資料重建模型目錄',
	),
	'临时文件内容校验失败' => array(
		'en'    => 'Temporary file content check failed',
		'zh_TW' => '暫存檔案內容驗證失敗',
	),
	'从未检测' => array(
		'en'    => 'Never detected',
		'zh_TW' => '從未偵測',
	),
	'使用哪个模型由 WordPress AI 插件决定：进入「设置 → AI」，点右上角「Developer Tools」扳手图标，勾选「Model selection」，然后每个功能下会出现 Provider / Model 选择器。想让本连接器生效，Provider 请选择「opencodego」并选定上方启用的模型。' => array(
		'en'    => 'Model selection is controlled by the WordPress AI plugin: open Settings → AI, click the Developer Tools icon, enable「Model selection」, then choose a provider and model for each feature. To use this connector, select it as the provider and pick an enabled model above.',
		'zh_TW' => '使用哪個模型由 WordPress AI 外掛決定：進入「設定 → AI」，點右上角「Developer Tools」扳手圖示，勾選「Model selection」，接著每個功能下會出現 Provider / Model 選擇器。若要讓本連接器生效，Provider 請選擇「opencodego」並選定上方啟用的模型。',
	),
	'保存模型配置' => array(
		'en'    => 'Save model settings',
		'zh_TW' => '儲存模型設定',
	),
	'保存设置' => array(
		'en'    => 'Save settings',
		'zh_TW' => '儲存設定',
	),
	'全不选' => array(
		'en'    => 'Select none',
		'zh_TW' => '全不選',
	),
	'全选' => array(
		'en'    => 'Select all',
		'zh_TW' => '全選',
	),
	'兼容 OpenAI 的根地址，通常包含 /v1。会自动拼接 /models、/chat/completions 等路径。' => array(
		'en'    => 'OpenAI-compatible root URL, usually ending in /v1. /models and /chat/completions are appended automatically.',
		'zh_TW' => 'OpenAI 相容的根網址，通常以 /v1 結尾。會自動附加 /models、/chat/completions 等路徑。',
	),
	"写入 wp-config.php 失败：%s。请手动在 salts 下方添加 define( 'WP_SECRETS_KEY', '...' );" => array(
		'en'    => "Failed to write wp-config.php: %s. Please manually add define( 'WP_SECRETS_KEY', '...' ); below the salts.",
		'zh_TW' => "寫入 wp-config.php 失敗：%s。請手動在 salts 下方加入 define( 'WP_SECRETS_KEY', '...' );",
	),
	'初始化模型参数' => array(
		'en'    => 'Initialize model parameters',
		'zh_TW' => '初始化模型參數',
	),
	'启用' => array(
		'en'    => 'Enabled',
		'zh_TW' => '啟用',
	),
	'启用（允许在 wp-config.php 中写入 WP_SECRETS_KEY）' => array(
		'en'    => 'Enable (allow writing WP_SECRETS_KEY to wp-config.php)',
		'zh_TW' => '啟用（允許在 wp-config.php 寫入 WP_SECRETS_KEY）',
	),
	'国内直连' => array(
		'en'    => 'Chinese providers',
		'zh_TW' => '國內直連',
	),
	'国际服务' => array(
		'en'    => 'Global services',
		'zh_TW' => '國際服務',
	),
	'图像生成' => array(
		'en'    => 'Image generation',
		'zh_TW' => '圖像生成',
	),
	'图片' => array(
		'en'    => 'Image',
		'zh_TW' => '圖片',
	),
	'多轮对话' => array(
		'en'    => 'Chat history',
		'zh_TW' => '多輪對話',
	),
	'实际请求：' => array(
		'en'    => 'Actual request:',
		'zh_TW' => '實際請求：',
	),
	'展示名称' => array(
		'en'    => 'Display name',
		'zh_TW' => '顯示名稱',
	),
	'嵌入' => array(
		'en'    => 'Embeddings',
		'zh_TW' => '嵌入',
	),
	'工具调用' => array(
		'en'    => 'Tool calling',
		'zh_TW' => '工具呼叫',
	),
	'已启用 %1$d / 共 %2$d 个' => array(
		'en'    => '%1$d of %2$d enabled',
		'zh_TW' => '已啟用 %1$d / 共 %2$d 個',
	),
	'已自动生成 WP_SECRETS_KEY 并写入 wp-config.php。下次页面加载时，AI 插件会把 API Key 加密存储（数据库中不再明文保存）。' => array(
		'en'    => 'WP_SECRETS_KEY has been generated and written to wp-config.php. On the next page load the AI plugin will store API keys encrypted (no longer in plain text in the database).',
		'zh_TW' => '已自動產生 WP_SECRETS_KEY 並寫入 wp-config.php。下次頁面載入時，AI 外掛會將 API Key 加密儲存（資料庫中不再以明文保存）。',
	),
	'当前加密主密钥已失效，旧 Key 无法解密。请重新输入 API Key 后再保存。' => array(
		'en'    => 'The current encryption master key is invalid and old keys cannot be decrypted. Please re-enter the API key and save again.',
		'zh_TW' => '目前的加密主金鑰已失效，舊 Key 無法解密。請重新輸入 API Key 後再儲存。',
	),
	'找不到 wp-config.php，未能启用密钥加密。' => array(
		'en'    => 'wp-config.php not found; key encryption could not be enabled.',
		'zh_TW' => '找不到 wp-config.php，無法啟用金鑰加密。',
	),
	'按模型 ID / 名称筛选' => array(
		'en'    => 'Filter by model ID / name',
		'zh_TW' => '依模型 ID / 名稱篩選',
	),
	'按模型 ID 或名称筛选' => array(
		'en'    => 'Filter by model ID or name',
		'zh_TW' => '依模型 ID 或名稱篩選',
	),
	'推理' => array(
		'en'    => 'Reasoning',
		'zh_TW' => '推理',
	),
	'支持 text+image 图片输入' => array(
		'en'    => 'Supports text+image input',
		'zh_TW' => '支援 text+image 圖片輸入',
	),
	'文本' => array(
		'en'    => 'Text',
		'zh_TW' => '文字',
	),
	'文本生成' => array(
		'en'    => 'Text generation',
		'zh_TW' => '文字生成',
	),
	'文本转语音' => array(
		'en'    => 'Text-to-speech',
		'zh_TW' => '文字轉語音',
	),
	'文档' => array(
		'en'    => 'Document',
		'zh_TW' => '文件',
	),
	'新 API Key 连通性测试失败：%s。配置与已有数据均未改动。' => array(
		'en'    => 'Connectivity test with the new API key failed: %s. No settings or data were changed.',
		'zh_TW' => '新 API Key 連線測試失敗：%s。設定與既有資料均未變動。',
	),
	'无法初始化 WP_Filesystem，未能写入 wp-config.php。' => array(
		'en'    => 'Could not initialize WP_Filesystem; wp-config.php was not written.',
		'zh_TW' => '無法初始化 WP_Filesystem，未能寫入 wp-config.php。',
	),
	'无法定位 wp-config.php 中安全的插入位置，未改动文件。' => array(
		'en'    => 'Could not find a safe insertion point in wp-config.php; the file was not changed.',
		'zh_TW' => '無法在 wp-config.php 找到安全的插入位置，未變動檔案。',
	),
	'无法替换 wp-config.php' => array(
		'en'    => 'Could not replace wp-config.php',
		'zh_TW' => '無法取代 wp-config.php',
	),
	'无视觉' => array(
		'en'    => 'No vision',
		'zh_TW' => '無視覺',
	),
	'旧加密凭证仍无法解密。请在设置页重新输入 API Key 以重建加密。' => array(
		'en'    => 'Old encrypted credentials can no longer be decrypted. Please re-enter the API key on the settings page to rebuild encryption.',
		'zh_TW' => '舊加密憑證仍無法解密。請在設定頁重新輸入 API Key 以重建加密。',
	),
	'旧加密凭证已无法解密，已用通过连通性测试的新 Key 重建加密（发现 %d 个模型）。其它设置未变；新 Key 将在下次页面加载后加密存储。' => array(
		'en'    => 'Old encrypted credentials could not be decrypted; encryption was rebuilt with the new key that passed the connectivity test (%d models found). Other settings are unchanged; the new key will be stored encrypted on the next page load.',
		'zh_TW' => '舊加密憑證已無法解密，已用通過連線測試的新 Key 重建加密（發現 %d 個模型）。其他設定未變；新 Key 將在下次頁面載入後加密儲存。',
	),
	'显示名称' => array(
		'en'    => 'Display name',
		'zh_TW' => '顯示名稱',
	),
	'显示在 WordPress AI 界面中的服务商名称。' => array(
		'en'    => 'The provider name shown in the WordPress AI interface.',
		'zh_TW' => '顯示在 WordPress AI 介面中的服務商名稱。',
	),
	'最大输出' => array(
		'en'    => 'Max output',
		'zh_TW' => '最大輸出',
	),
	'最近一次检测：%s。每个模型一张卡片，全量展示上游提供的 8 种能力、5 种输入/输出模态与全部特性标记；窄屏自动改为单列，可用工具栏筛选并勾选启用、人工修正。「图像」专指图像生成；能否读取图片看「视觉」标识或「输入模态 → 图片」（WordPress 按 text+image 判定视觉）。重新检测只保留你改过的项，未改动的字段会自动刷新。' => array(
		'en'    => 'Last detection: %s. Each model is a card showing all 8 capabilities, 5 input/output modalities and every feature flag from the endpoint; narrow screens use one column. Use the toolbar to filter, enable models and correct values.「Image」means image generation; image input is shown by the「Vision」badge or「Input modalities → Image」(WordPress requires text+image for vision). Re-detection keeps only fields you changed and refreshes the rest.',
		'zh_TW' => '最近一次偵測：%s。每個模型一張卡片，完整呈現端點提供的 8 種能力、5 種輸入/輸出模態與所有特性標記；窄螢幕自動改為單欄，可用工具列篩選並勾選啟用、人工修正。「圖像」專指圖像生成；能否讀取圖片請看「視覺」標記或「輸入模態 → 圖片」（WordPress 以 text+image 判定視覺）。重新偵測只保留你改過的項目，未變動的欄位會自動更新。',
	),
	'服务商预设' => array(
		'en'    => 'Provider preset',
		'zh_TW' => '服務商預設',
	),
	'权限不足，未修改 wp-config.php。' => array(
		'en'    => 'Insufficient permissions; wp-config.php was not changed.',
		'zh_TW' => '權限不足，未變動 wp-config.php。',
	),
	'权限不足，未修改任何配置。' => array(
		'en'    => 'Insufficient permissions; no settings were changed.',
		'zh_TW' => '權限不足，未變動任何設定。',
	),
	'来源' => array(
		'en'    => 'Source',
		'zh_TW' => '來源',
	),
	'校验 SSL 证书' => array(
		'en'    => 'Verify SSL certificate',
		'zh_TW' => '驗證 SSL 憑證',
	),
	'检测可用模型' => array(
		'en'    => 'Detect available models',
		'zh_TW' => '偵測可用模型',
	),
	'模型与能力' => array(
		'en'    => 'Models and capabilities',
		'zh_TW' => '模型與能力',
	),
	'模型列表' => array(
		'en'    => 'Model list',
		'zh_TW' => '模型列表',
	),
	'每行一个「Header: Value」，可覆盖默认的 Authorization / Content-Type，用于适配 x-api-key 等方言。' => array(
		'en'    => 'One「Header: Value」per line. Can override the default Authorization / Content-Type for x-api-key style services.',
		'zh_TW' => '每行一個「Header: Value」，可覆寫預設的 Authorization / Content-Type，用於相容 x-api-key 等方言。',
	),
	'注意：当前地址没有路径（如 /v1）。多数 OpenAI 兼容服务需要带 /v1，否则会请求到错误路径。' => array(
		'en'    => 'Note: the current URL has no path (such as /v1). Most OpenAI-compatible services need /v1, otherwise requests go to the wrong path.',
		'zh_TW' => '注意：目前網址沒有路徑（如 /v1）。多數 OpenAI 相容服務需要 /v1，否則請求會導向錯誤路徑。',
	),
	'流式' => array(
		'en'    => 'Streaming',
		'zh_TW' => '串流',
	),
	'测试连接' => array(
		'en'    => 'Test connection',
		'zh_TW' => '測試連線',
	),
	'温度' => array(
		'en'    => 'Temperature',
		'zh_TW' => '溫度',
	),
	'特性标记' => array(
		'en'    => 'Feature flags',
		'zh_TW' => '特性標記',
	),
	'生成随机密钥失败（random_bytes 不可用）。' => array(
		'en'    => 'Failed to generate a random key (random_bytes unavailable).',
		'zh_TW' => '產生隨機金鑰失敗（random_bytes 不可用）。',
	),
	'留空表示不修改已保存的 Key。保存后与「设置 → 连接器」共用同一个 option，并受密钥加密实验保护。' => array(
		'en'    => 'Leave blank to keep the saved key. It uses the same option as Settings → Connectors and is protected by the key encryption experiment.',
		'zh_TW' => '留空表示不修改已儲存的 Key。儲存後與「設定 → 連接器」共用同一個 option，並受金鑰加密實驗保護。',
	),
	'目录不可写或临时文件写入失败' => array(
		'en'    => 'Directory is not writable or the temporary file could not be written',
		'zh_TW' => '目錄不可寫入或暫存檔案寫入失敗',
	),
	'结构化输出' => array(
		'en'    => 'Structured output',
		'zh_TW' => '結構化輸出',
	),
	'缓存' => array(
		'en'    => 'Caching',
		'zh_TW' => '快取',
	),
	'联网搜索' => array(
		'en'    => 'Web search',
		'zh_TW' => '網路搜尋',
	),
	'聚合 / 网关' => array(
		'en'    => 'Aggregators / gateways',
		'zh_TW' => '聚合 / 閘道',
	),
	'能力' => array(
		'en'    => 'Capabilities',
		'zh_TW' => '能力',
	),
	'自定义 / 手动填写' => array(
		'en'    => 'Custom / enter manually',
		'zh_TW' => '自訂 / 手動填寫',
	),
	'自定义请求头' => array(
		'en'    => 'Custom request headers',
		'zh_TW' => '自訂請求標頭',
	),
	'视觉' => array(
		'en'    => 'Vision',
		'zh_TW' => '視覺',
	),
	'视频' => array(
		'en'    => 'Video',
		'zh_TW' => '影片',
	),
	'视频生成' => array(
		'en'    => 'Video generation',
		'zh_TW' => '影片生成',
	),
	'设置已保存。' => array(
		'en'    => 'Settings saved.',
		'zh_TW' => '設定已儲存。',
	),
	'语音生成' => array(
		'en'    => 'Speech generation',
		'zh_TW' => '語音生成',
	),
	'读取 wp-config.php 失败，请检查文件权限。' => array(
		'en'    => 'Could not read wp-config.php; check file permissions.',
		'zh_TW' => '讀取 wp-config.php 失敗，請檢查檔案權限。',
	),
	'超时（秒）' => array(
		'en'    => 'Timeout (seconds)',
		'zh_TW' => '逾時（秒）',
	),
	'输入模态' => array(
		'en'    => 'Input modalities',
		'zh_TW' => '輸入模態',
	),
	'输出模态' => array(
		'en'    => 'Output modalities',
		'zh_TW' => '輸出模態',
	),
	'还没有模型数据，点击「检测可用模型」开始。' => array(
		'en'    => 'No model data yet. Click「Detect available models」to start.',
		'zh_TW' => '尚無模型資料，請點擊「偵測可用模型」開始。',
	),
	'连接设置' => array(
		'en'    => 'Connection settings',
		'zh_TW' => '連線設定',
	),
	'选择预设会自动填入基础地址、展示名称与推荐模型；之后只需填 API Key 并点击「检测可用模型」。数据源：models.dev（MIT）。' => array(
		'en'    => 'Selecting a preset fills in the base URL, display name and recommended models; then just enter the API key and click「Detect available models」。Source: models.dev (MIT).',
		'zh_TW' => '選擇預設會自動填入基礎網址、顯示名稱與推薦模型；之後只需填入 API Key 並點擊「偵測可用模型」。資料來源：models.dev（MIT）。',
	),
	'音乐生成' => array(
		'en'    => 'Music generation',
		'zh_TW' => '音樂生成',
	),
	'音频' => array(
		'en'    => 'Audio',
		'zh_TW' => '音訊',
	),
	'默认关闭。只有勾选后，保存设置时才会按官方格式在 wp-config.php 中生成 WP_SECRETS_KEY，供 AI 插件加密存储 API Key；未勾选时插件绝不改动 wp-config.php。已有密钥不会被删除或覆盖。' => array(
		'en'    => 'Off by default. Only when checked will saving settings generate WP_SECRETS_KEY in wp-config.php in the official format, so the AI plugin can store API keys encrypted; when unchecked the plugin never touches wp-config.php. Existing keys are neither deleted nor overwritten.',
		'zh_TW' => '預設關閉。只有勾選後，儲存設定時才會依官方格式在 wp-config.php 中產生 WP_SECRETS_KEY，供 AI 外掛加密儲存 API Key；未勾選時外掛绝不變動 wp-config.php。既有金鑰不會被刪除或覆寫。',
	),
	'（全量，图像=图像生成）' => array(
		'en'    => '(full list; Image = image generation)',
		'zh_TW' => '（完整清單，圖像=圖像生成）',
	),
	'/models 未返回合法模型列表。' => array(
		'en'    => 'The /models endpoint did not return a valid model list.',
		'zh_TW' => '/models 未回傳有效的模型清單。',
	),
	'OpenAI 兼容 provider 未配置 API 基础地址。' => array(
		'en'    => 'The OpenAI-compatible provider has no API base URL configured.',
		'zh_TW' => 'OpenAI 相容 provider 未設定 API 基礎位址。',
	),
	'响应中未找到模型列表（data 字段）：' => array(
		'en'    => 'No model list found in the response (data field): ',
		'zh_TW' => '回應中找不到模型清單（data 欄位）：',
	),
	'基础地址必须使用 http 或 https。' => array(
		'en'    => 'The base URL must use http or https.',
		'zh_TW' => '基礎網址必須使用 http 或 https。',
	),
	'已按接口返回数据初始化 %d 个模型，所有人工修改已清除。' => array(
		'en'    => 'Initialized %d models from the endpoint; all manual changes were cleared.',
		'zh_TW' => '已依端點資料初始化 %d 個模型，所有人工修改已清除。',
	),
	'接口返回 HTTP %d：%s' => array(
		'en'    => 'Endpoint returned HTTP %d: %s',
		'zh_TW' => '端點回傳 HTTP %d：%s',
	),
	'接口返回的不是合法 JSON：' => array(
		'en'    => 'The endpoint did not return valid JSON: ',
		'zh_TW' => '端點回傳的不是有效 JSON：',
	),
	'接口返回的模型列表为空。' => array(
		'en'    => 'The endpoint returned an empty model list.',
		'zh_TW' => '端點回傳的模型清單為空。',
	),
	'无权限。' => array(
		'en'    => 'Permission denied.',
		'zh_TW' => '權限不足。',
	),
	'服务端返回 HTTP %d。' => array(
		'en'    => 'The server returned HTTP %d.',
		'zh_TW' => '伺服器回傳 HTTP %d。',
	),
	'检测完成，共 %d 个模型。' => array(
		'en'    => 'Detection complete: %d models found.',
		'zh_TW' => '偵測完成，共 %d 個模型。',
	),
	'请先填写 API 基础地址。' => array(
		'en'    => 'Please enter the API base URL first.',
		'zh_TW' => '請先填寫 API 基礎網址。',
	),
	'请填写 API 基础地址。' => array(
		'en'    => 'Please enter the API base URL.',
		'zh_TW' => '請填寫 API 基礎網址。',
	),
	'请求失败：' => array(
		'en'    => 'Request failed: ',
		'zh_TW' => '請求失敗：',
	),
	'连接成功，发现 %d 个模型。连接设置已一并保存。' => array(
		'en'    => 'Connected: %d models found. Connection settings were saved as well.',
		'zh_TW' => '連線成功，發現 %d 個模型。連線設定已一併儲存。',
	),
	'Interface language' => array(
		'en'    => 'Interface language',
		'zh_CN' => '界面语言',
		'zh_TW' => '介面語言',
	),
	'Follow WordPress' => array(
		'en'    => 'Follow WordPress',
		'zh_CN' => '跟随 WordPress',
		'zh_TW' => '跟隨 WordPress',
	),
	'Simplified Chinese' => array(
		'en'    => 'Simplified Chinese',
		'zh_CN' => '简体中文',
		'zh_TW' => '簡體中文',
	),
	'Traditional Chinese' => array(
		'en'    => 'Traditional Chinese',
		'zh_CN' => '繁体中文',
		'zh_TW' => '繁體中文',
	),
	'English' => array(
		'en'    => 'English',
		'zh_CN' => '英语',
		'zh_TW' => '英語',
	),
	'Changes take effect after saving and reloading the page.' => array(
		'en'    => 'Changes take effect after saving and reloading the page.',
		'zh_CN' => '保存并刷新页面后生效。',
		'zh_TW' => '儲存並重新載入頁面後生效。',
	),
	'Anthropic protocol' => array(
		'en'    => 'Anthropic protocol',
		'zh_CN' => 'Anthropic 协议',
		'zh_TW' => 'Anthropic 協定',
	),
	'Compatibility patch modules' => array(
		'en'    => 'Compatibility patch modules',
		'zh_CN' => '兼容性补丁模块',
		'zh_TW' => '相容性 Patch 模組',
	),
	'Patches are optional and can be disabled per module or per preset.' => array(
		'en'    => 'Patches are optional and can be disabled per module or per preset.',
		'zh_CN' => '补丁是可选功能，可按模块或按预设分别关闭。',
		'zh_TW' => 'Patch 為選用功能，可依模組或依預設分別關閉。',
	),
	'Disabled presets (comma-separated)' => array(
		'en'    => 'Disabled presets (comma-separated)',
		'zh_CN' => '禁用该模块的预设 ID（逗号分隔）',
		'zh_TW' => '停用此模組的預設 ID（以逗號分隔）',
	),
	'Enable patch debug log (keys are never recorded)' => array(
		'en'    => 'Enable patch debug log (keys are never recorded)',
		'zh_CN' => '启用补丁调试记录（不会记录密钥）',
		'zh_TW' => '啟用 Patch 偵錯記錄（不會記錄金鑰）',
	),
	'Clear log' => array( 'en' => 'Clear log', 'zh_CN' => '清空记录', 'zh_TW' => '清空記錄' ),
	'No patch activity recorded.' => array(
		'en'    => 'No patch activity recorded.',
		'zh_CN' => '暂无补丁活动记录。',
		'zh_TW' => '尚無 Patch 活動記錄。',
	),
	'Recent patch activity' => array(
		'en'    => 'Recent patch activity',
		'zh_CN' => '最近的补丁活动',
		'zh_TW' => '最近的 Patch 活動',
	),
	'Module' => array( 'en' => 'Module', 'zh_CN' => '模块', 'zh_TW' => '模組' ),
	'Enable' => array( 'en' => 'Enable', 'zh_CN' => '启用', 'zh_TW' => '啟用' ),

	/* ===== AI Pool（2.1.0） ===== */
	'AI Pool' => array( 'en' => 'AI Pool', 'zh_CN' => 'AI Pool', 'zh_TW' => 'AI Pool' ),
	'AI Pool — routing and failover' => array(
		'en'    => 'AI Pool — routing and failover',
		'zh_CN' => 'AI Pool — 路由与故障转移',
		'zh_TW' => 'AI Pool — 路由與故障轉移',
	),
	'配置多个账号。列表顺序就是优先级：启用账号从上到下依次尝试，请求失败且错误可重试时自动使用下一个候选。' => array(
		'en'    => 'Configure multiple accounts. The list order is the priority: enabled accounts are tried from top to bottom, and the next candidate is used when a request fails with a retryable error.',
		'zh_TW' => '配置多個帳號。列表順序就是優先級：啟用帳號從上到下依次嘗試，請求失敗且錯誤可重試時自動使用下一個候選。',
	),
	'账号' => array( 'en' => 'Accounts', 'zh_TW' => '帳號' ),
	'账号（越靠上优先级越高）' => array( 'en' => 'Accounts (top = highest priority)', 'zh_TW' => '帳號（越靠上優先級越高）' ),
	'越靠上的账号优先级越高。停用账号会保留设置但不参与路由。点击「保存池设置」后生效。' => array(
		'en'    => 'Higher rows have higher priority. Disable an account to keep its settings without using it. Changes are saved when you click「Save pool settings」.',
		'zh_TW' => '越靠上的帳號優先級越高。停用帳號會保留設定但不參與路由。點擊「儲存池設定」後生效。',
	),
	'卡片顺序就是优先级。第一个启用账号是主账号，并同步到核心连接器卡片。请求按此顺序尝试；失败账号会进入冷却并被移到候选链末尾。' => array(
		'en'    => 'Priority is the order of these cards. The first enabled account is the primary account and is mirrored to the core Connectors card. Requests are tried in this order; failed accounts enter a cooldown and are moved to the end of the fallback chain.',
		'zh_TW' => '卡片順序就是優先級。第一個啟用帳號是主帳號，並同步到核心連接器卡片。請求按此順序嘗試；失敗帳號會進入冷卻並被移到候選鏈末尾。',
	),
	'添加账号' => array( 'en' => '+ Add account', 'zh_TW' => '新增帳號' ),
	'选择策略' => array( 'en' => 'Selection strategy', 'zh_TW' => '選擇策略' ),
	'优先级（总是先试最上面的账号）' => array( 'en' => 'Priority (top account first)', 'zh_TW' => '優先級（總是先試最上面的帳號）' ),
	'轮询（在账号之间分摊请求）' => array( 'en' => 'Round-robin (spread requests across accounts)', 'zh_TW' => '輪詢（在帳號之間分攤請求）' ),
	'轮询会在请求之间轮换起始账号；它不会把同一个提示词并行发给多个模型。' => array(
		'en'    => 'Round-robin rotates the starting account between requests; it never sends one prompt to multiple models in parallel.',
		'zh_TW' => '輪詢會在請求之間輪換起始帳號；它不會把同一個提示詞並行發給多個模型。',
	),
	'单次请求最大尝试次数' => array( 'en' => 'Max attempts per request', 'zh_TW' => '單次請求最大嘗試次數' ),
	'一次请求最多尝试几个候选（1–5），包含主候选。' => array(
		'en'    => 'How many candidates may be tried for one request (1–5). Includes the primary candidate.',
		'zh_TW' => '一次請求最多嘗試幾個候選（1–5），包含主候選。',
	),
	'失败后的冷却时间（秒）' => array( 'en' => 'Cooldown after failure (seconds)', 'zh_TW' => '失敗後的冷卻時間（秒）' ),
	'失败账号在这段时间内会被排到候选链末尾。401/403 至少冷却 10 分钟；429 至少冷却 60 秒。' => array(
		'en'    => 'Failed accounts are moved to the back of the chain for this long. 401/403 always cool down for at least 10 minutes; 429 for at least 60 seconds.',
		'zh_TW' => '失敗帳號在這段時間內會被排到候選鏈末尾。401/403 至少冷卻 10 分鐘；429 至少冷卻 60 秒。',
	),
	'重试行为' => array( 'en' => 'Retry behaviour', 'zh_TW' => '重試行為' ),
	'网络错误/超时时切换账号' => array( 'en' => 'Switch account on network errors / timeouts', 'zh_TW' => '網路錯誤/逾時時切換帳號' ),
	'400/422 也切换（通常是提示词或参数问题）' => array(
		'en'    => 'Also switch on 400/422 (usually a prompt or parameter problem)',
		'zh_TW' => '400/422 也切換（通常是提示詞或參數問題）',
	),
	'触发故障转移的 HTTP 状态码' => array( 'en' => 'Failover HTTP statuses', 'zh_TW' => '觸發故障轉移的 HTTP 狀態碼' ),
	'逗号分隔。5xx 始终会重试。常用值：401, 402, 403, 404, 408, 409, 429, 500, 502, 503, 504。' => array(
		'en'    => 'Comma-separated. 5xx are always retried. Common values: 401, 402, 403, 404, 408, 409, 429, 500, 502, 503, 504.',
		'zh_TW' => '逗號分隔。5xx 始終會重試。常用值：401, 402, 403, 404, 408, 409, 429, 500, 502, 503, 504。',
	),
	'最近路由活动' => array( 'en' => 'Recent routing activity', 'zh_TW' => '最近路由活動' ),
	'最近 20 次尝试，最新在前。不会记录 API Key、请求体或响应正文。' => array(
		'en'    => 'The last 20 attempts, newest first. API keys and request/response bodies are never logged.',
		'zh_TW' => '最近 20 次嘗試，最新在前。不會記錄 API Key、請求體或回應正文。',
	),
	'暂无路由活动。' => array( 'en' => 'No routing activity yet.', 'zh_TW' => '暫無路由活動。' ),
	'时间' => array( 'en' => 'Time', 'zh_TW' => '時間' ),
	'模型' => array( 'en' => 'Model', 'zh_TW' => '模型' ),
	'尝试' => array( 'en' => 'Attempt', 'zh_TW' => '嘗試' ),
	'状态' => array( 'en' => 'Status', 'zh_TW' => '狀態' ),
	'耗时（毫秒）' => array( 'en' => 'Time (ms)', 'zh_TW' => '耗時（毫秒）' ),
	'错误' => array( 'en' => 'Error', 'zh_TW' => '錯誤' ),
	'保存时清空日志' => array( 'en' => 'Clear the log when saving', 'zh_TW' => '儲存時清空日誌' ),
	'保存池设置' => array( 'en' => 'Save pool settings', 'zh_TW' => '儲存池設定' ),
	'池设置已保存。' => array( 'en' => 'Pool settings saved.', 'zh_TW' => '池設定已儲存。' ),
	'主账号' => array( 'en' => 'Primary', 'zh_TW' => '主帳號' ),
	'服务商预设' => array( 'en' => 'Provider preset', 'zh_TW' => '服務商預設' ),
	'协议' => array( 'en' => 'Protocol', 'zh_TW' => '協議' ),
	'OpenAI 兼容' => array( 'en' => 'OpenAI compatible', 'zh_TW' => 'OpenAI 相容' ),
	'Anthropic messages' => array( 'en' => 'Anthropic messages', 'zh_TW' => 'Anthropic messages' ),
	'超时（秒）' => array( 'en' => 'Timeout (seconds)', 'zh_TW' => '逾時（秒）' ),
	'校验 SSL 证书' => array( 'en' => 'Verify SSL certificate', 'zh_TW' => '校驗 SSL 憑證' ),
	'手动模型（仅手动模型模式使用）' => array(
		'en'    => 'Manual models (only in manual model mode)',
		'zh_TW' => '手動模型（僅手動模型模式使用）',
	),
	'自定义请求头' => array( 'en' => 'Custom request headers', 'zh_TW' => '自訂請求標頭' ),
	'测试连接' => array( 'en' => 'Test connection', 'zh_TW' => '測試連線' ),
	'检测模型' => array( 'en' => 'Detect models', 'zh_TW' => '偵測模型' ),
	'账号模型：%1$d 个。最近检测：%2$s。' => array(
		'en'    => 'Account models: %1$d. Last detection: %2$s.',
		'zh_TW' => '帳號模型：%1$d 個。最近偵測：%2$s。',
	),
	'从未' => array( 'en' => 'never', 'zh_TW' => '從未' ),
	'冷却中，剩余 %d 秒。' => array( 'en' => 'Cooling down for %d seconds.', 'zh_TW' => '冷卻中，剩餘 %d 秒。' ),
	'最近错误：%s' => array( 'en' => 'Last error: %s', 'zh_TW' => '最近錯誤：%s' ),
	'最近成功：%s' => array( 'en' => 'Last success: %s', 'zh_TW' => '最近成功：%s' ),
	'已保存的 Key 无法解密（WP_SECRETS_KEY 变过？），请重新输入。' => array(
		'en'    => 'The saved key cannot be decrypted (WP_SECRETS_KEY changed?). Re-enter it.',
		'zh_TW' => '已儲存的 Key 無法解密（WP_SECRETS_KEY 變過？），請重新輸入。',
	),
	'已保存：%s（留空保持不变）' => array( 'en' => 'Saved key: %s (leave blank to keep)', 'zh_TW' => '已儲存：%s（留空保持不變）' ),
	'粘贴 API Key' => array( 'en' => 'Paste the API key', 'zh_TW' => '貼上 API Key' ),
	'粘贴 API Key，例如 sk-...' => array( 'en' => 'Paste the API key, e.g. sk-...', 'zh_TW' => '貼上 API Key，例如 sk-...' ),
	'账号名称' => array( 'en' => 'Account name', 'zh_TW' => '帳號名稱' ),
	'自定义 / 手动填写' => array( 'en' => 'Custom / enter manually', 'zh_TW' => '自訂 / 手動填寫' ),
	'处理中…' => array( 'en' => 'Working…', 'zh_TW' => '處理中…' ),
	'请求失败。' => array( 'en' => 'Request failed.', 'zh_TW' => '請求失敗。' ),
	'删除这个账号？' => array( 'en' => 'Remove this account?', 'zh_TW' => '刪除這個帳號？' ),
	'这是最后一个账号，删除后连接器将断开。继续？' => array(
		'en'    => 'This is the last account. Removing it disconnects the connector. Continue?',
		'zh_TW' => '這是最後一個帳號，刪除後連接器將斷開。繼續？',
	),
	'删除这个账号？它检测到的模型和健康记录也会删除。' => array(
		'en'    => 'Remove this account? Its detected models and health history will be deleted.',
		'zh_TW' => '刪除這個帳號？它偵測到的模型和健康記錄也會刪除。',
	),
	'这是最后一个账号，删除后插件将与 WordPress AI 断开。继续？' => array(
		'en'    => 'This is the last account. Removing it disconnects the plugin from WordPress AI. Continue?',
		'zh_TW' => '這是最後一個帳號，刪除後外掛將與 WordPress AI 斷開。繼續？',
	),
	'保存并测试…' => array( 'en' => 'Saving and testing…', 'zh_TW' => '儲存並測試…' ),
	'检测模型中…' => array( 'en' => 'Detecting models…', 'zh_TW' => '偵測模型中…' ),
	'未知错误' => array( 'en' => 'Unknown error', 'zh_TW' => '未知錯誤' ),
	'已按预设填充协议。' => array( 'en' => 'Protocol filled from the preset.', 'zh_TW' => '已按預設填充協議。' ),
	'连接成功：找到 %d 个模型。' => array( 'en' => 'Connected: %d models found.', 'zh_TW' => '連線成功：找到 %d 個模型。' ),
	'检测完成：该账号找到 %d 个模型。' => array(
		'en'    => 'Detection complete: %d models found for this account.',
		'zh_TW' => '偵測完成：該帳號找到 %d 個模型。',
	),
	'无法保存该账号。' => array( 'en' => 'Could not save this account.', 'zh_TW' => '無法儲存該帳號。' ),
	'权限不足。' => array( 'en' => 'Permission denied.', 'zh_TW' => '權限不足。' ),
	'主账号连接' => array( 'en' => 'Primary account connection', 'zh_TW' => '主帳號連線' ),
	'这里编辑主账号（第一个启用账号）。要添加更多账号、调整顺序或配置故障转移，请打开 AI Pool 页面。' => array(
		'en'    => 'These fields edit the primary (first enabled) account. To add more accounts, reorder them, or configure failover, open the AI Pool page.',
		'zh_TW' => '這裡編輯主帳號（第一個啟用帳號）。要新增更多帳號、調整順序或配置故障轉移，請開啟 AI Pool 頁面。',
	),
	'AI Pool：账号、优先级与故障转移' => array(
		'en'    => 'AI Pool: accounts, priority & failover',
		'zh_TW' => 'AI Pool：帳號、優先級與故障轉移',
	),
	'已配置 %1$d 个账号，启用 %2$d 个。下方是主账号（第一个启用账号）；更多账号与路由策略在 AI Pool 页面管理。' => array(
		'en'    => '%1$d account(s) configured, %2$d enabled. The primary account below is the first enabled account; additional accounts and the routing strategy are managed on the AI Pool page.',
		'zh_TW' => '已配置 %1$d 個帳號，啟用 %2$d 個。下方是主帳號（第一個啟用帳號）；更多帳號與路由策略在 AI Pool 頁面管理。',
	),
	'替补模型' => array( 'en' => 'Fallback models', 'zh_TW' => '替補模型' ),
	'如果该模型遇到可重试错误，接下来尝试这些模型 ID。可用「account-id:model-id」指定账号。提供同一模型的账号总是优先尝试。' => array(
		'en'    => 'If this model fails with a retryable error, try these model IDs next. Use「account-id:model-id」to pin a specific account. The accounts that provide the same model are always tried first.',
		'zh_TW' => '如果該模型遇到可重試錯誤，接下來嘗試這些模型 ID。可用「account-id:model-id」指定帳號。提供同一模型的帳號總是優先嘗試。',
	),
	'该账号提供此模型' => array( 'en' => 'This account provides the model', 'zh_TW' => '該帳號提供此模型' ),
	'还没有账号检测到此模型；将使用主账号。' => array(
		'en'    => 'No detected account provides this model yet; the primary account is used.',
		'zh_TW' => '還沒有帳號偵測到此模型；將使用主帳號。',
	),
	'仅主账号' => array( 'en' => 'Primary only', 'zh_TW' => '僅主帳號' ),
	'上移' => array( 'en' => 'Move up', 'zh_TW' => '上移' ),
	'下移' => array( 'en' => 'Move down', 'zh_TW' => '下移' ),
	'删除' => array( 'en' => 'Remove', 'zh_TW' => '刪除' ),
	'未定义 WP_SECRETS_KEY，因此额外账号的 Key 以明文存储（与未启用 Key 加密实验的 WordPress 连接器一致）。可在主设置页启用「API Key 加密」。' => array(
		'en'    => 'WP_SECRETS_KEY is not defined, so additional account keys are stored in plain text (the same as WordPress connectors without the key-encryption experiment). Enable「API Key encryption」on the main settings page to encrypt them.',
		'zh_TW' => '未定義 WP_SECRETS_KEY，因此額外帳號的 Key 以明文儲存（與未啟用 Key 加密實驗的 WordPress 連接器一致）。可在主設定頁啟用「API Key 加密」。',
	),
	'AI Pool 设置已保存。' => array( 'en' => 'AI Pool settings saved.', 'zh_TW' => 'AI Pool 設定已儲存。' ),

	/* ===== AI Pool v2.2 ===== */
	'权重（轮询）' => array( 'en' => 'Weight (round-robin)', 'zh_TW' => '權重（輪詢）' ),
	'首选账号' => array( 'en' => 'Preferred account', 'zh_TW' => '首選帳號' ),
	'自动（优先级 / 轮询）' => array(
		'en'    => 'Automatic (priority / round-robin)',
		'zh_TW' => '自動（優先級 / 輪詢）',
	),
	'清除冷却' => array( 'en' => 'Clear cooldown', 'zh_TW' => '清除冷卻' ),
	'冷却已清除。' => array( 'en' => 'Cooldown cleared.', 'zh_TW' => '冷卻已清除。' ),
	'路由诊断（不发送网络请求）' => array(
		'en'    => 'Route diagnostics (no network)',
		'zh_TW' => '路由診斷（不傳送網路請求）',
	),
	'预览候选链而不发送任何请求。勾选「模拟失败」中的账号，看看它们不可用时会怎样。' => array(
		'en'    => 'Preview the candidate chain without sending any request. Tick accounts under「Simulate failures」to see what happens when they are unavailable.',
		'zh_TW' => '預覽候選鏈而不傳送任何請求。勾選「模擬失敗」中的帳號，看看它們不可用時會怎樣。',
	),
	'选择模型…' => array( 'en' => 'Choose a model…', 'zh_TW' => '選擇模型…' ),
	'运行诊断' => array( 'en' => 'Run diagnostic', 'zh_TW' => '執行診斷' ),
	'测试全部账号' => array( 'en' => 'Test all accounts', 'zh_TW' => '測試全部帳號' ),
	'模拟失败' => array( 'en' => 'Simulate failures', 'zh_TW' => '模擬失敗' ),
	'正在生成候选链…' => array( 'en' => 'Building the candidate chain…', 'zh_TW' => '正在產生候選鏈…' ),
	'没有候选。请检查模型和账号是否已启用。' => array(
		'en'    => 'No candidates. Check that the model and its accounts are enabled.',
		'zh_TW' => '沒有候選。請檢查模型和帳號是否已啟用。',
	),
	'正在测试账号…' => array( 'en' => 'Testing accounts…', 'zh_TW' => '正在測試帳號…' ),
	'健康' => array( 'en' => 'healthy', 'zh_TW' => '健康' ),
	'冷却中 %d 秒' => array( 'en' => 'cooling %d s', 'zh_TW' => '冷卻中 %d 秒' ),
	'候选链' => array( 'en' => 'Candidate chain', 'zh_TW' => '候選鏈' ),
	'账号测试结果' => array( 'en' => 'Account test results', 'zh_TW' => '帳號測試結果' ),
	'模拟失败：' => array( 'en' => 'Simulated failures: ', 'zh_TW' => '模擬失敗：' ),
	'已停用' => array( 'en' => 'disabled', 'zh_TW' => '已停用' ),
	'%s：目录中尚未检测到。' => array(
		'en'    => '%s: not detected in the catalog yet.',
		'zh_TW' => '%s：目錄中尚未偵測到。',
	),
	'%1$s 缺少 %2$s。' => array(
		'en'    => '%1$s is missing %2$s.',
		'zh_TW' => '%1$s 缺少 %2$s。',
	),
	'首选账号当前未提供此模型（或已停用），因此该 pin 会被忽略。' => array(
		'en'    => 'The preferred account does not currently provide this model (or is disabled), so the pin is ignored.',
		'zh_TW' => '首選帳號目前未提供此模型（或已停用），因此該 pin 會被忽略。',
	),
	'%s 使用不同协议，将被跳过。' => array(
		'en'    => '%s uses a different protocol and will be skipped.',
		'zh_TW' => '%s 使用不同協議，將被跳過。',
	),
	'相对成本' => array( 'en' => 'Relative cost', 'zh_TW' => '相對成本' ),
	'费用优先（最便宜的账号先试）' => array(
		'en'    => 'Cost (cheapest account first)',
		'zh_TW' => '費用優先（最便宜的帳號先試）',
	),
	'对冲超时（秒）' => array( 'en' => 'Hedge timeout (seconds)', 'zh_TW' => '對沖逾時（秒）' ),
	'0 = 关闭。首个候选只给这个超时；如果没响应，立刻开始下一个候选。这是基于超时的对冲，不是并行竞速。' => array(
		'en'    => '0 = off. The first candidate is given this timeout; if it does not answer, the next candidate starts immediately. This is a timeout-based hedge, not parallel racing.',
		'zh_TW' => '0 = 關閉。首個候選只給這個逾時；如果沒回應，立刻開始下一個候選。這是基於逾時的對沖，不是並行競速。',
	),
	'功能池' => array( 'en' => 'Feature pools', 'zh_TW' => '功能池' ),
	'一个池会暴露一个虚拟模型（alexblair_ai_failover_pool_<id>），把路由限制到选定账号，并映射到一个真实模型。在 WordPress AI 的开发者工具里为每个功能选择对应的虚拟模型，就能让不同功能使用不同池。' => array(
		'en'    => 'A pool exposes a virtual model (alexblair_ai_failover_pool_<id>) that limits routing to the selected accounts and maps to one real model. Pick the virtual model per feature in the WordPress AI Developer Tools to give each feature its own pool.',
		'zh_TW' => '一個池會暴露一個虛擬模型（alexblair_ai_failover_pool_<id>），把路由限制到選定帳號，並映射到一個真實模型。在 WordPress AI 的開發者工具裡為每個功能選擇對應的虛擬模型，就能讓不同功能使用不同池。',
	),
	'+ 添加池' => array( 'en' => '+ Add pool', 'zh_TW' => '+ 新增池' ),
	'池名称' => array( 'en' => 'Pool name', 'zh_TW' => '池名稱' ),
	'真实模型' => array( 'en' => 'Real model', 'zh_TW' => '真實模型' ),
	'账号（留空 = 所有启用账号）' => array(
		'en'    => 'Accounts (empty = all enabled)',
		'zh_TW' => '帳號（留空 = 所有啟用帳號）',
	),
);
