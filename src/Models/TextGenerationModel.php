<?php

/**
 * 文本生成模型适配器（OpenAI chat/completions 方言）。
 *
 * 除了把请求路由到用户配置的端点，还内置三类兼容性修复：
 * 1) response_format.json_schema 的 OpenAI 规范包装（见 RequestPayload）；
 * 2) 推理模型关闭 thinking 块；
 * 3) DeepSeek-R1 风格的系统提示折叠。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Models
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Models;

use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleTextGenerationModel;
use AlexBlair\AiFailoverConnector\Patches\Registry;
use AlexBlair\AiFailoverConnector\Support\RequestPayload;

/**
 * 把请求路由到用户配置的兼容端点。
 */
final class TextGenerationModel extends AbstractOpenAiCompatibleTextGenerationModel {

	use PooledModelTrait;


	/**
	 * 创建带认证、自定义头与兼容性修复的请求。
	 *
	 * @param HttpMethodEnum      $method  HTTP 方法。
	 * @param string              $path    相对路径。
	 * @param array<string,string> $headers 请求头。
	 * @param string|array|null   $data    请求体。
	 * @return Request 请求对象。
	 */
	protected function createRequest(
		HttpMethodEnum $method,
		string $path,
		array $headers = array(),
		$data = null
	): Request {
		$base = $this->poolBaseUrl();
		if ( '' === $base ) {
			throw new RuntimeException( esc_html__( 'The OpenAI-compatible provider has no API base URL configured.', 'alexblair-ai-failover-connector' ) );
		}

		$url     = rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
		$headers = array_merge(
			array( 'Content-Type' => 'application/json' ),
			$this->poolHeaders(),
			$headers
		);

		// 允许其他插件扩展请求头；回调忘了 return 时保持原值。
		$filtered_headers = apply_filters(
			'alexblair_ai_failover_request_headers',
			$headers,
			$path,
			$method->value
		);
		if ( is_array( $filtered_headers ) ) {
			$headers = $filtered_headers;
		}

		// 模型级补丁模块（可单独关闭、单独调试）。
		$context = $this->poolPlan()->patchContext( $this->metadata()->getId() );
		$headers = Registry::applyHeaders( $headers, $context );

		if ( 'chat/completions' === $path && is_array( $data ) ) {
			// 核心发出的裸 JSON Schema 在这里包装成 OpenAI 规范形状。
			$data = RequestPayload::normalizeJsonSchema( $data );

			// 推理模型：按配置关闭 thinking 块。
			$data = RequestPayload::applyDisableThinking(
				$data,
				(bool) get_option( 'alexblair_ai_failover_disable_thinking', false )
			);

			// catalog 模型级请求体补丁（如 service_tier），同样受模块开关控制。
			$data = Registry::applyBody( $data, $context );

			/**
			 * 过滤发往兼容端点的请求体。
			 *
			 * 返回数组，或非空字符串表示已预编码的原始 body；其他值被忽略。
			 *
			 * @param array<string,mixed> $data    请求体。
			 * @param string              $modelId 当前模型 ID。
			 */
			$filtered = apply_filters(
				'alexblair_ai_failover_request_data',
				$data,
				$this->metadata()->getId()
			);
			if ( is_array( $filtered ) || ( is_string( $filtered ) && '' !== $filtered ) ) {
				$data = $filtered;
			}
		}

		// 本地模型推理可能很慢，核心默认 30 秒不够；至少放宽到 120 秒。
		$options = $this->getRequestOptions();
		if ( null === $options ) {
			$options = new RequestOptions();
			$options->setTimeout( 120.0 );
			$this->setRequestOptions( $options );
		} else {
			$timeout = $options->getTimeout();
			if ( null === $timeout || $timeout < 120.0 ) {
				$options->setTimeout( 120.0 );
			}
		}

		return new Request( $method, $url, $headers, $data, $options );
	}

	/**
	 * DeepSeek-R1 兼容：把系统提示折叠进第一条用户消息。
	 *
	 * R1 不接受独立的 system role，直接发送会被上游拒绝或忽略。
	 * 只有显式开启选项且确实存在系统提示时才改写。
	 *
	 * @param list<Message> $messages          消息列表。
	 * @param string|null   $systemInstruction 系统提示。
	 * @return list<Message> 处理后的消息列表。
	 */
	protected function prepareMessagesParam( array $messages, ?string $systemInstruction = null ): array {
		$enable_r1 = (bool) get_option( 'alexblair_ai_failover_enable_r1_format', false );
		if ( $enable_r1 && $systemInstruction ) {
			if ( ! empty( $messages ) ) {
				$first_message = $messages[0];
				$parts         = $first_message->getParts();
				if ( ! empty( $parts ) && $parts[0]->getType()->isText() ) {
					$original_text = $parts[0]->getText();
					$new_text      = $systemInstruction . "\n\n" . $original_text;

					$new_part = new MessagePart( $new_text );
					$new_parts = array_merge( array( $new_part ), array_slice( $parts, 1 ) );
					$messages[0] = new Message( $first_message->getRole(), $new_parts );
				}
			}
			$systemInstruction = null;
		}

		return parent::prepareMessagesParam( $messages, $systemInstruction );
	}
}
