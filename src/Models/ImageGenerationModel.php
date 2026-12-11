<?php

/**
 * 图像生成模型适配器（OpenAI images/generations 方言）。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Models
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Models;

use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleImageGenerationModel;

/**
 * 把图像生成请求路由到用户配置的兼容端点。
 *
 * 与文本适配器一样复用 PooledModelTrait：主账号负责生成初始请求，
 * 真正的候选切换由 FailoverTransporter 完成。
 */
final class ImageGenerationModel extends AbstractOpenAiCompatibleImageGenerationModel {

	use PooledModelTrait;

	/**
	 * 创建带认证与自定义头的请求。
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
		$base = $this->poolPlan()->baseUrl();
		if ( '' === $base ) {
			throw new RuntimeException( esc_html__( 'The OpenAI-compatible provider has no API base URL configured.', 'alexblair-ai-failover-connector' ) );
		}

		$url     = rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
		$headers = array_merge(
			array( 'Content-Type' => 'application/json' ),
			$this->poolPlan()->headers(),
			$headers
		);

		return new Request( $method, $url, $headers, $data, $this->getRequestOptions() );
	}
}
