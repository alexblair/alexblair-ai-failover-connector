<?php

/**
 * 通过 WordPress HTTP API 调用 OpenAI 兼容的 /models 接口。
 *
 * 不直接裸用 curl / mysqli：全部走 wp_remote_*，便于代理、超时与证书校验统一配置。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

use WP_Error;

/**
 * 模型列表接口客户端。
 */
final class ModelsApi {

	/**
	 * 拼接 /models 完整地址。
	 *
	 * @param string $baseUrl API 基础地址。
	 * @return string 完整地址。
	 */
	public static function modelsUrl( string $baseUrl ): string {
		return rtrim( $baseUrl, '/' ) . '/models';
	}

	/**
	 * 请求模型列表。
	 *
	 * @param array<string,mixed> $args Settings::getConnectionArgs() 的返回值。
	 * @return list<array<string,mixed>>|WP_Error 原始模型数组列表，或错误对象。
	 */
	public static function listModels( array $args ) {
		$baseUrl = isset( $args['base_url'] ) ? (string) $args['base_url'] : '';
		if ( '' === $baseUrl ) {
			return new WP_Error( 'alexblair_ai_failover_no_base_url', __('Please enter the API base URL first.', 'alexblair-ai-failover-connector') );
		}

		$apiKey  = isset( $args['api_key'] ) ? (string) $args['api_key'] : '';
		$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$protocol = isset( $args['protocol'] ) ? (string) $args['protocol'] : 'openai';

		// 默认头先放，自定义头后放，允许用户覆盖 Authorization 以适配 x-api-key 等方言。
		$defaults = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);

		// 自定义头一律小写；若包含 authorization 则用它覆盖默认的 Bearer 头。
		$custom       = array();
		$customAuth   = null;
		foreach ( $headers as $key => $value ) {
			$key = strtolower( (string) $key );
			if ( 'authorization' === $key ) {
				$customAuth = $value;
				continue;
			}
			$custom[ $key ] = $value;
		}

		$headers = array_merge( $defaults, $custom );

		if ( 'anthropic' === $protocol ) {
			// Anthropic 原生接口用 x-api-key，并且必须有 anthropic-version。
			$headers['x-api-key']         = '' !== (string) ( $headers['x-api-key'] ?? '' ) ? (string) $headers['x-api-key'] : $apiKey;
			$headers['anthropic-version'] = isset( $headers['anthropic-version'] ) ? (string) $headers['anthropic-version'] : '2023-06-01';
			unset( $headers['Authorization'] );
		} else {
			$headers['Authorization'] = null !== $customAuth ? $customAuth : 'Bearer ' . $apiKey;
		}

		$response = wp_remote_get(
			self::modelsUrl( $baseUrl ),
			array(
				'headers'   => $headers,
				'timeout'   => isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 20,
				'redirection' => 3,
				'sslverify' => ! empty( $args['sslverify'] ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'alexblair_ai_failover_http_error', __('Request failed: ', 'alexblair-ai-failover-connector') . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'alexblair_ai_failover_http_status',
				/* translators: %1$d: HTTP status code; %2$s: short excerpt of the response body. */
				sprintf( __( 'Endpoint returned HTTP %1$d: %2$s', 'alexblair-ai-failover-connector' ), $code, self::excerpt( $body ) )
			);
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'alexblair_ai_failover_invalid_json', __('The endpoint did not return valid JSON: ', 'alexblair-ai-failover-connector') . self::excerpt( $body ) );
		}

		// 主流实现用 data；少数实现用 models / object list。
		$list = $data['data'] ?? $data['models'] ?? null;
		if ( ! is_array( $list ) ) {
			return new WP_Error( 'alexblair_ai_failover_no_models', __('No model list found in the response (data field): ', 'alexblair-ai-failover-connector') . self::excerpt( $body ) );
		}

		$models = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$id = $item['id'] ?? $item['name'] ?? '';
			if ( ! is_string( $id ) || '' === trim( $id ) ) {
				continue;
			}

			$item['id'] = $id;
			$models[]   = $item;
		}

		if ( empty( $models ) ) {
			return new WP_Error( 'alexblair_ai_failover_empty_models', __('The endpoint returned an empty model list.', 'alexblair-ai-failover-connector') );
		}

		return $models;
	}

	/**
	 * 截断错误正文，避免把整页 HTML 塞进后台提示。
	 *
	 * @param string $text 原始正文。
	 * @return string 截断后的文本。
	 */
	private static function excerpt( string $text ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? '' );

		return strlen( $text ) > 300 ? substr( $text, 0, 300 ) . '…' : $text;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
