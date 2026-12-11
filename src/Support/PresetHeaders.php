<?php

/**
 * 预设请求头：占位符解析与用户自定义头合并。
 *
 * 预设里只保存占位符，绝不保存真实密钥；密钥在运行时从核心连接器 option 读取。
 *
 * 支持占位符：
 * - {API_KEY}    当前 API Key
 * - {SESSION_ID} 由站点 URL + 预设 ID 派生的稳定会话 ID
 * - {PROJECT_ID} 由站点 URL + 预设 ID 派生的 64 位十六进制项目 ID
 * - {SITE_URL}   站点首页 URL
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 请求头合并器。
 */
final class PresetHeaders {

	/**
	 * 解析占位符（纯函数，便于离线测试）。
	 *
	 * @param array<string,string> $headers 原始请求头。
	 * @param array<string,string> $context 占位符上下文。
	 * @return array<string,string> 解析后的请求头。
	 */
	public static function resolve( array $headers, array $context ): array {
		$result = array();
		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) || '' === $name || ! is_string( $value ) ) {
				continue;
			}
			if ( ! preg_match( '/^[A-Za-z0-9-]+$/', $name ) ) {
				continue;
			}
			$result[ $name ] = strtr(
				$value,
				array(
					'{API_KEY}'    => isset( $context['api_key'] ) ? (string) $context['api_key'] : '',
					'{SESSION_ID}' => isset( $context['session_id'] ) ? (string) $context['session_id'] : '',
					'{PROJECT_ID}' => isset( $context['project_id'] ) ? (string) $context['project_id'] : '',
					'{SITE_URL}'   => isset( $context['site_url'] ) ? (string) $context['site_url'] : '',
				)
			);
		}

		return $result;
	}

	/**
	 * 组装当前预设的请求头上下文。
	 *
	 * @param string      $preset_id 预设 ID。
	 * @param string|null $api_key   指定 API Key；null 表示读取当前主账号。
	 * @return array<string,string> 上下文。
	 */
	public static function context( string $preset_id, ?string $api_key = null ): array {
		$site_url = function_exists( 'home_url' ) ? (string) home_url() : '';
		$seed     = $site_url . '|' . $preset_id;

		return array(
			'api_key'    => null !== $api_key ? $api_key : Settings::getApiKey(),
			'session_id' => 'ses_' . substr( hash( 'sha256', $seed ), 0, 24 ),
			'project_id' => hash( 'sha256', $seed . '|project' ),
			'site_url'   => $site_url,
		);
	}

	/**
	 * 合并预设头与用户自定义头（用户头优先级更高）。
	 *
	 * @param string               $preset_id 预设 ID。
	 * @param array<string,string> $custom    用户自定义头。
	 * @param string|null          $api_key   指定 API Key；null 表示读取当前主账号。
	 * @return array<string,string> 合并后的请求头。
	 */
	public static function forPreset( string $preset_id, array $custom, ?string $api_key = null ): array {
		$preset  = ProviderPresets::get( $preset_id );
		$headers = null !== $preset ? $preset['headers'] : array();

		return array_merge( self::resolve( $headers, self::context( $preset_id, $api_key ) ), $custom );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
