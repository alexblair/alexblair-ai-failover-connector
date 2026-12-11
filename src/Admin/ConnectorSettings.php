<?php

/**
 * 核心「设置 → 连接器」卡片所需的后端支持：
 * - 把本插件配置项注册进 connectors 组并开放 REST 读写；
 * - 提供输入即探测用的 REST 接口；
 * - 尽力识别 Ollama / vLLM / LM Studio；
 * - 在「设置 → 连接器」页面加载自定义卡片脚本模块。
 *
 * @since 1.6.0
 *
 * @package AlexBlair\AiFailoverConnector\Admin
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Admin;

use WP_REST_Request;
use WP_REST_Response;
use AlexBlair\AiFailoverConnector\Support\Locale;
use AlexBlair\AiFailoverConnector\Patches\Registry;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Support\PatchContext;
use AlexBlair\AiFailoverConnector\Support\PresetHeaders;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 连接器卡片后端（全部静态方法）。
 */
final class ConnectorSettings {

	/** REST 命名空间。 */
	public const REST_NAMESPACE = 'alexblair-ai-failover-connector/v1';

	/**
	 * 注册可由连接器页面读写的设置。
	 *
	 * @return void
	 */
	public static function registerSettings(): void {
		$text = array(
			'type'              => 'string',
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_text_field',
		);

		register_setting( 'connectors', 'alexblair_ai_failover_base_url', array_merge( $text, array( 'default' => '' ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_display_name', array_merge( $text, array( 'default' => Settings::DEFAULT_NAME ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_model_mode', array_merge( $text, array( 'default' => 'api' ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_manual_models', array_merge( $text, array( 'default' => '' ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_detected_provider', array_merge( $text, array( 'default' => '' ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_preset', array_merge( $text, array( 'default' => '' ) ) );
		register_setting( 'connectors', Locale::OPTION, array_merge( $text, array( 'default' => '' ) ) );

		register_setting(
			'connectors',
			'alexblair_ai_failover_headers',
			array(
				'type'              => 'object',
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'string' ),
					),
				),
				'default'           => array(),
				'sanitize_callback' => array( self::class, 'sanitizeHeaders' ),
			)
		);

		$boolean = array(
			'type'              => 'boolean',
			'show_in_rest'      => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false,
		);
		register_setting( 'connectors', 'alexblair_ai_failover_sslverify', array_merge( $boolean, array( 'default' => true ) ) );
		register_setting( 'connectors', 'alexblair_ai_failover_disable_thinking', $boolean );
		register_setting( 'connectors', 'alexblair_ai_failover_enable_r1_format', $boolean );
		register_setting( 'connectors', 'alexblair_ai_failover_supports_images', $boolean );

		register_setting(
			'connectors',
			'alexblair_ai_failover_timeout',
			array(
				'type'              => 'integer',
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'default'           => Settings::DEFAULT_TIMEOUT,
			)
		);
	}

	/**
	 * 清洗 REST 传来的请求头映射。
	 *
	 * @param mixed $value 原始值。
	 * @return array<string,string> 合法请求头映射。
	 */
	public static function sanitizeHeaders( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$headers = array();
		foreach ( $value as $key => $item ) {
			$name  = strtolower( trim( (string) $key ) );
			$value = is_scalar( $item ) ? trim( (string) $item ) : '';
			if ( '' === $name || '' === $value || ! preg_match( '/^[a-z0-9-]+$/', $name ) ) {
				continue;
			}
			$headers[ $name ] = $value;
		}

		return $headers;
	}

	/**
	 * 注册 REST 路由。
	 *
	 * @return void
	 */
	public static function registerRestRoute(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/presets',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'getPresets' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/test-connection',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'testConnection' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * 判断请求 URL 与配置的基础地址是否同 origin（scheme + host + port）。
	 *
	 * @param string $url      请求 URL。
	 * @param string $base_url 配置的基础地址。
	 * @return bool 同 origin 返回 true。
	 */
	public static function isSameOrigin( string $url, string $base_url ): bool {
		$parts = wp_parse_url( $url );
		$base  = wp_parse_url( $base_url );
		if ( ! is_array( $parts ) || ! is_array( $base ) || empty( $parts['host'] ) || empty( $base['host'] ) ) {
			return false;
		}

		$scheme      = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$base_scheme = strtolower( (string) ( $base['scheme'] ?? '' ) );
		$port        = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
		$base_port   = (int) ( $base['port'] ?? ( 'https' === $base_scheme ? 443 : 80 ) );

		return $scheme === $base_scheme
			&& strtolower( (string) $parts['host'] ) === strtolower( (string) $base['host'] )
			&& $port === $base_port;
	}

	/**
	 * 只对本插件配置的 origin 关闭 reject_unsafe_urls，放行本地/内网端点。
	 *
	 * @param array<string,mixed> $args 请求参数。
	 * @param string              $url  请求 URL。
	 * @return array<string,mixed> 处理后的参数。
	 */
	public static function allowConfiguredOrigin( array $args, string $url ): array {
		// 多账号：只要 URL 的 origin 与任一已配置账号一致，就只对该 origin 关闭 SSRF 校验。
		if ( null !== Accounts::accountForUrl( $url ) ) {
			$args['reject_unsafe_urls'] = false;
		}

		return $args;
	}

	/**
	 * 尽力识别端点背后的推理服务。
	 *
	 * 这些信号都不是 OpenAI 兼容规范的一部分，识别不到是正常结果。
	 *
	 * @param string              $base_url 基础地址。
	 * @param array<string,string> $headers  探测请求头。
	 * @return string|null ollama / vllm / lmstudio 或 null。
	 */
	public static function detectProviderType( string $base_url, array $headers ): ?string {
		$parts = wp_parse_url( $base_url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$origin = (string) ( $parts['scheme'] ?? 'http' ) . '://' . (string) $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}

		$probe_args = array(
			'headers'     => $headers,
			'timeout'     => 3,
			'redirection' => 0,
		);

		$ollama = wp_remote_get( $origin . '/', $probe_args );
		if (
			! is_wp_error( $ollama )
			&& 200 === wp_remote_retrieve_response_code( $ollama )
			&& 'Ollama is running' === trim( wp_remote_retrieve_body( $ollama ) )
		) {
			return 'ollama';
		}

		$vllm = wp_remote_get( $origin . '/version', $probe_args );
		if ( ! is_wp_error( $vllm ) && 200 === wp_remote_retrieve_response_code( $vllm ) ) {
			$data = json_decode( wp_remote_retrieve_body( $vllm ), true );
			if ( is_array( $data ) && isset( $data['version'] ) && is_string( $data['version'] ) ) {
				return 'vllm';
			}
		}

		$lmstudio = wp_remote_get( $origin . '/api/v0/models', $probe_args );
		if ( ! is_wp_error( $lmstudio ) && 200 === wp_remote_retrieve_response_code( $lmstudio ) ) {
			$data = json_decode( wp_remote_retrieve_body( $lmstudio ), true );
			if ( is_array( $data ) && isset( $data['data'] ) && is_array( $data['data'] ) ) {
				return 'lmstudio';
			}
		}

		/**
		 * 过滤识别到的后端类型。
		 *
		 * @param string|null $detected 识别结果，未识别为 null。
		 * @param string      $base_url 配置的基础地址。
		 * @param array       $headers  探测请求头。
		 */
		$detected = apply_filters( 'alexblair_ai_failover_detect_provider', null, $base_url, $headers );

		return is_string( $detected ) && '' !== $detected ? $detected : null;
	}

	/**
	 * 返回服务商预设列表，供连接器卡片填充表单。
	 *
	 * @return WP_REST_Response 预设响应。
	 */
	public static function getPresets(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success' => true,
				'presets' => ProviderPresets::all(),
			),
			200
		);
	}

	/**
	 * 连接测试：探测 /models 并识别后端类型。
	 *
	 * @param WP_REST_Request $request REST 请求。
	 * @return WP_REST_Response 响应。
	 */
	public static function testConnection( WP_REST_Request $request ): WP_REST_Response {
		$params   = $request->get_json_params();
		$base_url = isset( $params['base_url'] ) ? trim( sanitize_text_field( (string) $params['base_url'] ) ) : '';
		$api_key  = isset( $params['api_key'] ) ? sanitize_text_field( (string) $params['api_key'] ) : '';

		// 核心会把连接器 API Key 掩码后返回给前端（••••xxxx），此时改用已存的值。
		if ( 1 === preg_match( '/^\x{2022}/u', $api_key ) ) {
			$api_key = Settings::getApiKey();
		}

		if ( '' === $base_url ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => __('Please enter the API base URL.', 'alexblair-ai-failover-connector') ), 200 );
		}

		$scheme = strtolower( (string) wp_parse_url( $base_url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_REST_Response( array( 'success' => false, 'message' => __('The base URL must use http or https.', 'alexblair-ai-failover-connector') ), 200 );
		}

		$preset_id = isset( $params['preset'] ) ? sanitize_key( (string) $params['preset'] ) : Settings::getPreset();
		$preset    = ProviderPresets::get( $preset_id );
		$protocol  = null !== $preset ? $preset['protocol'] : 'openai';

		// 预设里的兼容头（占位符已在运行时解析，不含任何密钥）。
		$headers = null !== $preset
			? PresetHeaders::resolve( $preset['headers'], PresetHeaders::context( $preset_id ) )
			: array();
		$headers['Content-Type'] = 'application/json';

		if ( '' !== $api_key ) {
			if ( 'anthropic' === $protocol ) {
				// Anthropic 协议用 x-api-key，且必须带版本号头。
				$headers['x-api-key']        = $api_key;
				$headers['anthropic-version'] = '2023-06-01';
			} else {
				$headers['Authorization'] = 'Bearer ' . $api_key;
			}
		}

		$custom = isset( $params['headers'] ) && is_array( $params['headers'] ) ? $params['headers'] : array();
		foreach ( $custom as $header ) {
			if ( ! is_array( $header ) || ! isset( $header['key'], $header['value'] ) ) {
				continue;
			}
			$name  = trim( (string) $header['key'] );
			$value = (string) $header['value'];
			if ( '' === $name || ! preg_match( '/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/', $name ) ) {
				continue;
			}
			if ( false !== strpos( $value, "\r" ) || false !== strpos( $value, "\n" ) ) {
				continue;
			}
			$headers[ $name ] = $value;
		}

		// 用户自定义头优先，再应用可关闭的补丁模块。
		$headers = Registry::applyHeaders( $headers, PatchContext::for( $preset_id ) );

		// 探测与后端识别都发生在同一个放行窗口内。
		$allow_filter = static function ( array $args, string $url ) use ( $base_url ): array {
			if ( self::isSameOrigin( $url, $base_url ) ) {
				$args['reject_unsafe_urls'] = false;
			}

			return $args;
		};
		add_filter( 'http_request_args', $allow_filter, 10, 2 );

		try {
			$response = wp_remote_get(
				rtrim( $base_url, '/' ) . '/models',
				array(
					'headers'     => $headers,
					'timeout'     => 15,
					'redirection' => 0,
				)
			);

			if ( is_wp_error( $response ) ) {
				return new WP_REST_Response( array( 'success' => false, 'message' => $response->get_error_message() ), 200 );
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 300 ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						/* translators: %d: HTTP status code returned by the endpoint. */
						'message' => sprintf( __( 'The server returned HTTP %d.', 'alexblair-ai-failover-connector' ), $code ),
					),
					200
				);
			}

			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $data ) || ! isset( $data['data'] ) || ! is_array( $data['data'] ) ) {
				return new WP_REST_Response( array( 'success' => false, 'message' => __('The /models endpoint did not return a valid model list.', 'alexblair-ai-failover-connector') ), 200 );
			}

			return new WP_REST_Response(
				array(
					'success'  => true,
					'data'     => $data['data'],
					'provider' => self::detectProviderType( $base_url, $headers ),
				),
				200
			);
		} finally {
			remove_filter( 'http_request_args', $allow_filter, 10 );
		}
	}

	/**
	 * 在「设置 → 连接器」页面加载卡片脚本模块。
	 *
	 * @param string $hook_suffix 当前后台页面 hook。
	 * @return void
	 */
	public static function enqueueScripts( string $hook_suffix ): void {
		$screen = get_current_screen();
		$is_connectors_page = (
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读页面判断。
			( isset( $_GET['page'] ) && 'options-connectors-wp-admin' === $_GET['page'] ) ||
			( $screen && 'options-connectors' === $screen->id )
		);

		if ( ! $is_connectors_page ) {
			return;
		}

		wp_register_script_module(
			'alexblair-ai-failover-connector-ui',
			plugins_url( 'assets/connector-ui.js', dirname( __DIR__, 2 ) . '/plugin.php' ),
			array( '@wordpress/connectors' ),
			defined( 'ALEXBLAIR_AI_FAILOVER_VERSION' ) ? ALEXBLAIR_AI_FAILOVER_VERSION : false
		);
		wp_enqueue_script_module( 'alexblair-ai-failover-connector-ui' );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
