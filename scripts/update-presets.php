<?php

/**
 * 从 models.dev 快照（OpenCode 缓存的 models.json）生成精简预设文件。
 *
 * 用法：php scripts/update-presets.php [path/to/models.json]
 * 默认读取 ~/.cache/opencode/models.json，输出到 data/presets.json。
 *
 * 收录标准（真正「只填 Key 就能用」）：
 * 1) npm 为 @ai-sdk/openai-compatible，或经过核实的 OpenAI 兼容端点（openrouter、github-copilot）；
 * 2) base URL 是真实 http(s) 地址，不含 ${...} 占位符，也不是 localhost / 私网地址；
 * 3) 每个服务只保留前 4 个非 embedding / 语音 / 图像 / 视频的文本模型。
 *
 * @package AlexBlair\AiFailoverConnector
 */


// 本地构建脚本：Web 环境直接访问时立即退出；CLI 构建时由 PHP_SAPI 判断跳过。
if ( PHP_SAPI !== 'cli' ) {
	defined( 'ABSPATH' ) || exit;
}

function alexblair_update_presets_build( array $argv ): void {
	$home    = getenv( 'HOME' ) ?: '/root';
	$source  = $argv[1] ?? ( $home . '/.cache/opencode/models.json' );
	$target  = dirname( __DIR__ ) . '/data/presets.json';
	$catalog = $argv[2] ?? '';

	/**
	 * 需要额外请求头/说明的服务商（从 OpenCode 逆向得到）。
	 *
	 * 值里只允许占位符，不允许出现任何真实密钥。占位符在运行时解析：
	 * {SESSION_ID}、{PROJECT_ID}、{API_KEY}、{SITE_URL}。
	 */
	$extra_fields = array(
		'opencode'    => array(
			'options' => array( 'setCacheKey' => true ),
			'notes'   => 'OpenCode 网关需要会话与项目标识；由可关闭的补丁模块 opencode_session_headers 自动生成，无需手工填写。若账号还需要 x-opencode-org-id，请在自定义请求头里补上。',
		),
		'opencode-go' => array(
			'options' => array( 'setCacheKey' => true ),
			'notes'   => 'OpenCode Go 需要 oc_sk_ 开头的 Key 以及会话/项目标识；由可关闭的补丁模块 opencode_session_headers 自动生成。',
		),
	);

	// 可选的 OpenCode 内置 catalog：用于提取每个模型的 headers/body/compatibility 补丁。
	$patches = array();
	if ( '' !== $catalog && is_file( $catalog ) ) {
		$raw_catalog = json_decode( (string) file_get_contents( $catalog ), true );
		if ( is_array( $raw_catalog ) ) {
			foreach ( $raw_catalog as $provider ) {
				$pid = isset( $provider['info']['id'] ) ? (string) $provider['info']['id'] : '';
				if ( '' === $pid ) {
					continue;
				}
				foreach ( (array) ( $provider['models'] ?? array() ) as $model ) {
					$mid  = isset( $model['id'] ) ? (string) $model['id'] : '';
					$data = array();
					foreach ( array( 'headers', 'body', 'compatibility' ) as $field ) {
						if ( ! empty( $model[ $field ] ) && is_array( $model[ $field ] ) ) {
							$data[ $field ] = $model[ $field ];
						}
					}
					if ( '' !== $mid && ! empty( $data ) ) {
						$patches[ $pid ][ $mid ] = $data;
					}
				}
			}
		}
	}

	if ( ! is_file( $source ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- 本地构建脚本写入 stderr，不随插件分发。
		fwrite( STDERR, "找不到源数据：{$source}\n" );
		exit( 1 );
	}

	$data = json_decode( (string) file_get_contents( $source ), true );
	if ( ! is_array( $data ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- 本地构建脚本写入 stderr，不随插件分发。
		fwrite( STDERR, "源数据不是合法 JSON\n" );
		exit( 1 );
	}

	/**
	 * 非 @ai-sdk/openai-compatible、但已核实提供 OpenAI 兼容 HTTP 端点的服务商。
	 */
	$extra_compatible = array( 'openrouter', 'github-copilot' );

	/**
	 * 已知国内服务商的中文名；其余服务商沿用 models.dev 的英文 name。
	 */
	$chinese_names = array(
		'deepseek'               => 'DeepSeek 深度求索',
		'moonshotai-cn'          => '月之暗面 Kimi（中国）',
		'moonshotai'             => '月之暗面 Kimi（国际）',
		'kimi-code-plan-cn'      => 'Kimi For Coding（中国）',
		'zhipuai'                => '智谱 GLM',
		'zai-coding-plan'        => '智谱 Z.AI Coding Plan',
		'alibaba-cn'             => '阿里云百炼（通义千问）',
		'alibaba-coding-plan-cn' => '阿里云百炼 Coding Plan',
		'volcengine'             => '火山引擎方舟（豆包）',
		'volcengine-coding-plan' => '火山引擎方舟 Coding Plan',
		'siliconflow-cn'         => '硅基流动 SiliconFlow（中国）',
		'siliconflow'            => '硅基流动 SiliconFlow（国际）',
		'sensenova'              => '商汤 SenseNova',
		'stepfun'                => '阶跃星辰 StepFun',
		'qiniu-ai'               => '七牛云 AI',
		'modelscope'             => '魔搭 ModelScope',
		'xiaomi-token-plan-cn'   => '小米 MiMo（中国）',
		'tencent-coding-plan'    => '腾讯云 Coding Plan',
		'tencent-token-plan'     => '腾讯云 Token Plan',
		'scnet-token-plan'       => '国家超算互联网 SCNet',
		'qihang-ai'              => '启航 QiHang',
		'drun'                   => 'D.Run',
		'ebcloud'                => 'EBCloud',
	);

	$exclude = '/(embed|whisper|transcribe|tts|speech|audio|image|video|ocr|reward|rerank)/i';
	$presets = array();

	foreach ( $data as $id => $provider ) {
		if ( ! is_array( $provider ) ) {
			continue;
		}

		$npm = (string) ( $provider['npm'] ?? '' );
		$api = (string) ( $provider['api'] ?? '' );

		$is_openai    = false !== strpos( $npm, 'openai-compatible' ) || in_array( $id, $extra_compatible, true );
		$is_anthropic = false !== strpos( $npm, 'anthropic' );
		if ( ( ! $is_openai && ! $is_anthropic ) || '' === $api || 0 !== strpos( $api, 'http' ) ) {
			continue;
		}

		// 占位符或本地/私网地址不是「只填 Key 就能用」，交给用户手填。
		if ( preg_match( '#\$\{|localhost|127\.0\.0\.1|0\.0\.0\.0|::1#i', $api ) ) {
			continue;
		}

		$protocol = $is_anthropic ? 'anthropic' : 'openai';
		$name = (string) ( $provider['name'] ?? $id );
		$search = strtolower( $id . ' ' . $name );

		// Anthropic 协议单独分组；其余按 Plan / 国内 / 聚合 / 国际分组。
		if ( $is_anthropic ) {
			$group = 'anthropic';
		} elseif ( preg_match( '/(plan|coding|token)/', $id ) ) {
			$group = 'plan';
		} elseif ( preg_match( '/(cn|china|zhipu|moonshot|kimi|alibaba|tencent|volcengine|doubao|qwen|baidu|sensenova|stepfun|siliconflow|qiniu|modelscope|xiaomi|mimo|qihang|drun|ebcloud|zai|scnet|hunyuan|glm|deepseek)/', $search ) ) {
			$group = 'domestic';
		} elseif ( preg_match( '/(router|gateway|relay|proxy|hub|gate|inference|inference-)/', $id ) ) {
			$group = 'aggregator';
		} else {
			$group = 'global';
		}

		$models = array();
		foreach ( (array) ( $provider['models'] ?? array() ) as $model_id => $model ) {
			if ( ! is_string( $model_id ) || preg_match( $exclude, $model_id ) ) {
				continue;
			}
			$models[] = $model_id;
			if ( count( $models ) >= 4 ) {
				break;
			}
		}

		$entry = array(
			'id'       => (string) $id,
			'name'     => isset( $chinese_names[ $id ] ) ? $chinese_names[ $id ] : $name,
			'group'    => $group,
			'protocol' => $protocol,
			'base_url' => rtrim( $api, '/' ),
			'env'      => array_values( (array) ( $provider['env'] ?? array() ) ),
			'doc'      => (string) ( $provider['doc'] ?? '' ),
			'models'   => $models,
		);

		if ( isset( $extra_fields[ $id ] ) ) {
			$entry = array_merge( $entry, $extra_fields[ $id ] );
		}

		$model_patches = array();
		foreach ( $models as $model_id ) {
			if ( isset( $patches[ $id ][ $model_id ] ) ) {
				$model_patches[ $model_id ] = $patches[ $id ][ $model_id ];
			}
		}
		if ( ! empty( $model_patches ) ) {
			$entry['model_patches'] = $model_patches;
		}

		$presets[] = $entry;
	}

	usort(
		$presets,
		static function ( $a, $b ): int {
			$order = array( 'domestic' => 0, 'plan' => 1, 'anthropic' => 2, 'aggregator' => 3, 'global' => 4 );
			$ga    = $order[ $a['group'] ] ?? 9;
			$gb    = $order[ $b['group'] ] ?? 9;

			return $ga === $gb ? strcmp( $a['id'], $b['id'] ) : $ga <=> $gb;
		}
	);

	$output = array(
		'version' => gmdate( 'Y-m-d' ),
		'source'  => 'models.dev (MIT), snapshot from OpenCode models.json',
		'presets' => $presets,
	);

	if ( ! is_dir( dirname( $target ) ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- 本地构建脚本创建源码目录，不随插件分发。
		mkdir( dirname( $target ), 0777, true );
	}

	// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- 本地构建脚本写生成文件，不随插件分发。
	file_put_contents( $target, (string) json_encode( $output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI 构建脚本输出为终端纯文本，非 HTML 上下文。
	echo '已生成 ', count( $presets ), " 个预设：{$target}\n";
}

alexblair_update_presets_build( $argv );
