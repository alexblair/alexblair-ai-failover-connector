<?php

/**
 * 请求体归一化：把 WordPress 核心 PHP AI Client 发出的参数改造成
 * 严格 OpenAI 兼容网关能接受的形式。
 *
 * 背景：核心 AbstractOpenAiCompatibleTextGenerationModel 把纯 JSON Schema
 * 直接放进 response_format.json_schema，缺少 OpenAI 规范要求的
 * {"name": ..., "schema": ...} 包装层，严格网关会返回 400006。
 * 本类把这段修复内置到连接器里，独立发布的用户不再需要额外插件。
 *
 * 所有方法都是纯函数，不依赖 WordPress，便于离线测试。
 *
 * @since 1.6.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 请求体归一化工具。
 */
final class RequestPayload {

	/**
	 * 把不合规的 json_schema 包装成 OpenAI 规范要求的形状。
	 *
	 * 只处理「裸 schema 直接放在 json_schema 下」这一种情况；
	 * 已经带 schema 键的请求原样返回，避免重复包装。
	 *
	 * @param array<string,mixed> $data 请求体。
	 * @return array<string,mixed> 归一化后的请求体。
	 */
	public static function normalizeJsonSchema( array $data ): array {
		if ( ! isset( $data['response_format'] ) || ! is_array( $data['response_format'] ) ) {
			return $data;
		}

		$format = $data['response_format'];
		if ( ! isset( $format['type'] ) || 'json_schema' !== $format['type'] ) {
			return $data;
		}
		if ( ! isset( $format['json_schema'] ) || ! is_array( $format['json_schema'] ) ) {
			return $data;
		}

		$schema = $format['json_schema'];

		// 已经有 schema 层说明上游/核心已经包装过，不能再包一次。
		if ( isset( $schema['schema'] ) || ! isset( $schema['type'] ) ) {
			return $data;
		}

		$name = isset( $schema['name'] ) && is_string( $schema['name'] ) && '' !== $schema['name']
			? $schema['name']
			: 'response_schema';
		$name = (string) preg_replace( '/[^a-zA-Z0-9_-]/', '_', $name );
		if ( strlen( $name ) > 64 ) {
			$name = substr( $name, 0, 64 );
		}
		if ( '' === $name ) {
			$name = 'response_schema';
		}

		// 裸 schema 就是除 name/strict/description 之外的整个对象。
		$inner = $schema;
		unset( $inner['name'], $inner['strict'], $inner['description'] );

		$wrapped = array(
			'name'   => $name,
			'schema' => $inner,
		);
		if ( isset( $schema['strict'] ) ) {
			$wrapped['strict'] = (bool) $schema['strict'];
		}
		if ( isset( $schema['description'] ) ) {
			$wrapped['description'] = (string) $schema['description'];
		}

		$data['response_format']['json_schema'] = $wrapped;

		return $data;
	}

	/**
	 * 按配置关闭推理模型的 thinking 块。
	 *
	 * 只发送被广泛识别的三种约定，不发送最不标准的 max_thinking_tokens，
	 * 以免严格网关因未知字段拒绝请求。
	 *
	 * @param array<string,mixed> $data    请求体。
	 * @param bool                $disable 是否关闭 thinking。
	 * @return array<string,mixed> 处理后的请求体。
	 */
	public static function applyDisableThinking( array $data, bool $disable ): array {
		if ( ! $disable ) {
			return $data;
		}

		$data['thinking']             = false;
		$data['reasoning_effort']     = 'low';
		$data['chat_template_kwargs'] = array( 'enable_thinking' => false );

		return $data;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
