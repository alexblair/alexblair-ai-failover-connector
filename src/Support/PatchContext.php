<?php

/**
 * 补丁模块运行时上下文。
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 上下文构建器。
 */
final class PatchContext {

	/**
	 * 构建当前请求的补丁上下文。
	 *
	 * @param string      $preset_id 预设 ID。
	 * @param string      $model_id  模型 ID。
	 * @param string|null $base_url  指定 Base URL；null 表示读取当前主账号。
	 * @param string|null $api_key   指定 API Key；null 表示读取当前主账号。
	 * @return array<string,mixed> 上下文。
	 */
	public static function for( string $preset_id, string $model_id = '', ?string $base_url = null, ?string $api_key = null ): array {
		$preset = ProviderPresets::get( $preset_id );

		return array_merge(
			PresetHeaders::context( $preset_id, $api_key ),
			array(
				'preset_id' => $preset_id,
				'protocol'  => null !== $preset ? $preset['protocol'] : 'openai',
				'model_id'  => $model_id,
				'base_url'  => null !== $base_url ? $base_url : Settings::getBaseUrl(),
			)
		);
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
