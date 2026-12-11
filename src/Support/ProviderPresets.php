<?php

/**
 * 服务商预设加载器。
 *
 * 数据来自 models.dev（MIT），由 scripts/update-presets.php 从 OpenCode
 * 缓存的 models.json 精简生成，只保留 OpenAI 兼容且有真实 base URL 的服务。
 *
 * @since 1.7.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 预设读取（全部静态方法，结果在请求内缓存）。
 */
final class ProviderPresets {

	/** @var array<int,array<string,mixed>>|null 请求内缓存。 */
	private static $cache = null;

	/**
	 * 返回全部预设。
	 *
	 * @return array<int,array<string,mixed>> 预设列表。
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$file   = dirname( __DIR__, 2 ) . '/data/presets.json';
		$raw    = is_file( $file ) ? (string) file_get_contents( $file ) : '';
		$decoded = '' !== $raw ? json_decode( $raw, true ) : null;

		if ( ! is_array( $decoded ) || ! isset( $decoded['presets'] ) || ! is_array( $decoded['presets'] ) ) {
			self::$cache = array();

			return self::$cache;
		}

		$clean = array();
		foreach ( $decoded['presets'] as $preset ) {
			if ( ! is_array( $preset ) || ! isset( $preset['id'], $preset['name'], $preset['base_url'] ) ) {
				continue;
			}
			if ( ! is_string( $preset['id'] ) || '' === $preset['id'] ) {
				continue;
			}
			if ( ! is_string( $preset['base_url'] ) || '' === $preset['base_url'] ) {
				continue;
			}

			$clean[] = array(
				'id'       => (string) $preset['id'],
				'name'     => (string) $preset['name'],
				'group'    => isset( $preset['group'] ) ? (string) $preset['group'] : 'other',
				'protocol' => isset( $preset['protocol'] ) && 'anthropic' === $preset['protocol'] ? 'anthropic' : 'openai',
				'base_url' => rtrim( (string) $preset['base_url'], '/' ),
				'env'      => isset( $preset['env'] ) && is_array( $preset['env'] ) ? array_values( $preset['env'] ) : array(),
				'doc'      => isset( $preset['doc'] ) ? (string) $preset['doc'] : '',
				'models'   => isset( $preset['models'] ) && is_array( $preset['models'] ) ? array_values( $preset['models'] ) : array(),
				'headers'  => self::stringMap( $preset['headers'] ?? array() ),
				'options'  => is_array( $preset['options'] ?? null ) ? $preset['options'] : array(),
				'notes'    => isset( $preset['notes'] ) ? (string) $preset['notes'] : '',
				'model_patches' => is_array( $preset['model_patches'] ?? null ) ? $preset['model_patches'] : array(),
			);
		}

		self::$cache = $clean;

		return self::$cache;
	}

	/**
	 * 清洗字符串映射（请求头等）。
	 *
	 * @param mixed $value 原始值。
	 * @return array<string,string> 清洗后的映射。
	 */
	private static function stringMap( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $key => $item ) {
			if ( ! is_string( $key ) || '' === $key || ! is_scalar( $item ) ) {
				continue;
			}
			$result[ $key ] = (string) $item;
		}

		return $result;
	}

	/**
	 * 按 ID 取一个预设。
	 *
	 * @param string $id 预设 ID。
	 * @return array<string,mixed>|null 预设，不存在返回 null。
	 */
	public static function get( string $id ): ?array {
		foreach ( self::all() as $preset ) {
			if ( $preset['id'] === $id ) {
				return $preset;
			}
		}

		return null;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
