<?php

/**
 * 嵌入生成模型适配器（OpenAI /embeddings 方言）。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Models
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Models;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Embedding;
use WordPress\AiClient\Results\DTO\EmbeddingResult;
use WordPress\AiClient\Results\DTO\TokenUsage;

/**
 * 调用 /embeddings 并返回 EmbeddingResult。
 */
final class EmbeddingGenerationModel extends AbstractApiBasedModel implements EmbeddingGenerationModelInterface {

	use PooledModelTrait;


	/**
	 * 生成嵌入向量。
	 *
	 * @param list<MessagePart> $inputs 输入片段，每段一个向量。
	 * @return EmbeddingResult 嵌入结果。
	 */
	public function generateEmbeddingResult( array $inputs ): EmbeddingResult {
		$params  = $this->prepareGenerateEmbeddingsParams( $inputs );
		$request = $this->createRequest(
			HttpMethodEnum::POST(),
			'embeddings',
			array( 'Content-Type' => 'application/json' ),
			$params
		);

		$request  = $this->getRequestAuthentication()->authenticateRequest( $request );
		$response = $this->getHttpTransporter()->send( $request );
		ResponseUtil::throwIfNotSuccessful( $response );

		return $this->parseResponseToEmbeddingResult( $response );
	}

	/**
	 * 准备 /embeddings 请求参数。
	 *
	 * @param list<MessagePart> $inputs 输入片段。
	 * @return array<string,mixed> 请求参数。
	 */
	private function prepareGenerateEmbeddingsParams( array $inputs ): array {
		if ( ! array_is_list( $inputs ) || empty( $inputs ) ) {
			throw new InvalidArgumentException( 'Embedding input must be a non-empty list of message parts.' );
		}

		$texts = array();
		foreach ( $inputs as $index => $part ) {
			if ( ! $part instanceof MessagePart || ! $part->getType()->isText() ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'Embedding input at index %d must be a text part.', $index ) ) );
			}
			$text = $part->getText();
			if ( null === $text || '' === trim( $text ) ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'Embedding input at index %d must contain non-empty text.', $index ) ) );
			}
			$texts[] = $text;
		}

		$params = array(
			'model' => $this->metadata()->getId(),
			'input' => $texts,
		);

		$dimensions = $this->getConfig()->getDimensions();
		if ( null !== $dimensions ) {
			$params['dimensions'] = $dimensions;
		}

		foreach ( $this->getConfig()->getCustomOptions() as $key => $value ) {
			if ( isset( $params[ $key ] ) ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'The custom option "%s" conflicts with an existing parameter.', $key ) ) );
			}
			$params[ $key ] = $value;
		}

		return $params;
	}

	/**
	 * 创建请求。
	 *
	 * @param HttpMethodEnum      $method  HTTP 方法。
	 * @param string              $path    相对路径。
	 * @param array<string,string> $headers 请求头。
	 * @param string|array|null   $data    请求体。
	 * @return Request 请求对象。
	 */
	private function createRequest(
		HttpMethodEnum $method,
		string $path,
		array $headers = array(),
		$data = null
	): Request {
		$base = $this->poolPlan()->baseUrl();
		if ( '' === $base ) {
			throw new RuntimeException( esc_html__( 'The OpenAI-compatible provider has no API base URL configured.', 'alexblair-ai-failover-connector' ) );
		}

		$url     = rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
		$headers = array_merge( $this->poolPlan()->headers(), $headers );

		return new Request( $method, $url, $headers, $data, $this->getRequestOptions() );
	}

	/**
	 * 解析 /embeddings 响应。
	 *
	 * @param Response $response HTTP 响应。
	 * @return EmbeddingResult 嵌入结果。
	 */
	private function parseResponseToEmbeddingResult( Response $response ): EmbeddingResult {
		$data = $response->getData();

		if ( ! is_array( $data ) || ! isset( $data['data'] ) || ! is_array( $data['data'] ) || ! array_is_list( $data['data'] ) ) {
			throw ResponseException::fromMissingData( esc_html( $this->providerMetadata()->getName() ), 'data' );
		}

		$embeddings = array();
		foreach ( $data['data'] as $index => $embeddingData ) {
			if ( ! is_array( $embeddingData ) || ! isset( $embeddingData['embedding'] ) || ! is_array( $embeddingData['embedding'] ) ) {
				throw ResponseException::fromInvalidData(
					esc_html( $this->providerMetadata()->getName() ),
					esc_html( "data[{$index}].embedding" ),
					'The value must be an embedding vector.'
				);
			}
			$embeddings[] = new Embedding( $embeddingData['embedding'], count( $embeddingData['embedding'] ) );
		}

		$usage     = isset( $data['usage'] ) && is_array( $data['usage'] ) ? $data['usage'] : array();
		$tokenUsage = new TokenUsage(
			$usage['prompt_tokens'] ?? 0,
			0,
			$usage['total_tokens'] ?? ( $usage['prompt_tokens'] ?? 0 )
		);

		return new EmbeddingResult(
			isset( $data['id'] ) && is_string( $data['id'] ) ? $data['id'] : '',
			$embeddings,
			count( $embeddings[0]->getValues() ),
			$tokenUsage,
			$this->providerMetadata(),
			$this->metadata(),
			$data
		);
	}
}
