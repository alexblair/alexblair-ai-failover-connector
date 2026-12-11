<?php

/**
 * 通用 OpenAI 兼容 provider。
 *
 * 结构上对齐官方 ai-provider-for-openai，但 base URL 来自本插件设置，
 * 因此可对接任意 OpenAI 格式的服务（自建网关、Ollama、vLLM、第三方中转等）。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Provider
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Provider;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiProvider;
use WordPress\AiClient\Providers\ApiBasedImplementation\ListModelsApiBasedProviderAvailability;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\EmbeddingGeneration\Contracts\EmbeddingGenerationModelInterface;
use AlexBlair\AiFailoverConnector\Models\EmbeddingGenerationModel;
use AlexBlair\AiFailoverConnector\Models\ImageGenerationModel;
use AlexBlair\AiFailoverConnector\Models\TextGenerationModel;
use AlexBlair\AiFailoverConnector\Protocols\Anthropic\Metadata\AnthropicModelMetadataDirectory;
use AlexBlair\AiFailoverConnector\Protocols\Anthropic\Models\AnthropicTextGenerationModel;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 注册到 PHP AI Client 的 provider 实现。
 */
final class AiFailoverProvider extends AbstractApiProvider {

	/** Provider ID，同时决定核心 Connector option 名称。 */
	public const ID = 'alexblair_ai_failover';

	/**
	 * API 基础地址，取自插件设置。
	 *
	 * @return string 基础地址，未配置时为空字符串。
	 */
	protected static function baseUrl(): string {
		return Settings::getBaseUrl();
	}

	/**
	 * 当前预设使用的协议。
	 *
	 * Anthropic 适配器是独立可选模块；模块不存在时始终回退 openai。
	 *
	 * @return string 协议标识。
	 */
	private static function protocol(): string {
		$preset = ProviderPresets::get( Settings::getPreset() );

		return null !== $preset && isset( $preset['protocol'] ) ? (string) $preset['protocol'] : 'openai';
	}

	/**
	 * 某个模型实际使用的协议。
	 *
	 * 多账号时不能按全局主账号的预设决定模型适配器：同一模型可能由
	 * Anthropic 账号提供，而全局主账号是 OpenAI。这里取“提供该模型的
	 * 最高优先级账号”的协议；找不到成员表时回退到全局主账号。
	 *
	 * @param string $modelId 模型 ID。
	 * @return string openai|anthropic。
	 */
	private static function protocolForModel( string $modelId ): string {
		$pool = Router::poolForModel( $modelId );
		if ( null !== $pool && '' !== (string) $pool['model'] ) {
			if ( ! empty( $pool['accounts'] ) ) {
				$poolAccount = Accounts::get( (string) $pool['accounts'][0] );
				if ( null !== $poolAccount ) {
					return Accounts::protocol( $poolAccount );
				}
			}
			$modelId = (string) $pool['model'];
		}

		$ids = Accounts::accountIdsForModel( $modelId, true );
		if ( ! empty( $ids ) ) {
			$account = Accounts::get( (string) $ids[0] );
			if ( null !== $account ) {
				return Accounts::protocol( $account );
			}
		}

		return self::protocol();
	}

	/**
	 * 按模型能力创建对应的模型适配器。
	 *
	 * @param ModelMetadata   $modelMetadata   模型元数据。
	 * @param ProviderMetadata $providerMetadata 服务商元数据。
	 * @return ModelInterface 模型实例。
	 */
	protected static function createModel(
		ModelMetadata $modelMetadata,
		ProviderMetadata $providerMetadata
	): ModelInterface {
		$capabilities = $modelMetadata->getSupportedCapabilities();

		// Anthropic 协议适配器为可选模块：目录被删除时自动回退到 OpenAI 适配器。
		if ( 'anthropic' === self::protocolForModel( $modelMetadata->getId() ) && class_exists( AnthropicTextGenerationModel::class ) ) {
			foreach ( $capabilities as $capability ) {
				if ( $capability->isTextGeneration() ) {
					return new AnthropicTextGenerationModel( $modelMetadata, $providerMetadata );
				}
			}
		}

		foreach ( $capabilities as $capability ) {
			if ( $capability->isEmbeddingGeneration()
				&& interface_exists( EmbeddingGenerationModelInterface::class ) ) {
				return new EmbeddingGenerationModel( $modelMetadata, $providerMetadata );
			}
			if ( $capability->isImageGeneration() ) {
				return new ImageGenerationModel( $modelMetadata, $providerMetadata );
			}
			if ( $capability->isTextGeneration() ) {
				return new TextGenerationModel( $modelMetadata, $providerMetadata );
			}
		}

		/*
		 * 全量检测后可能出现本插件没有专用适配器的能力（音乐/视频/语音生成等）。
		 * 这类模型通常仍接受文本提示，这里回退到文本适配器，避免核心实例化时
		 * 直接抛异常导致整个 provider 不可用；具体请求仍由上游端点决定成败。
		 */
		return new TextGenerationModel( $modelMetadata, $providerMetadata );
	}

	/**
	 * 创建服务商元数据。
	 *
	 * @return ProviderMetadata 服务商元数据。
	 */
	protected static function createProviderMetadata(): ProviderMetadata {
		$baseUrl = Settings::getBaseUrl();
		$args    = array(
			self::ID,
			Settings::getDisplayName(),
			ProviderTypeEnum::cloud(),
			'' !== $baseUrl ? $baseUrl : null,
			RequestAuthenticationMethod::apiKey(),
		);

		// 描述参数自 1.2.0 起支持。离线测试不加载 plugin.php，故需要回退值。
		if ( version_compare( AiClient::VERSION, '1.2.0', '>=' ) ) {
			$args[] = defined( 'ALEXBLAIR_AI_FAILOVER_DESCRIPTION' )
				? ALEXBLAIR_AI_FAILOVER_DESCRIPTION
				: 'Connect any OpenAI-compatible or Anthropic API to the WordPress AI Client: 195 presets, per-model capability detection, and multi-account failover.';
		}

		return new ProviderMetadata( ...$args );
	}

	/**
	 * 通过请求 /models 判断服务商是否可用。
	 *
	 * @return ProviderAvailabilityInterface 可用性检查器。
	 */
	protected static function createProviderAvailability(): ProviderAvailabilityInterface {
		return new ListModelsApiBasedProviderAvailability( static::modelMetadataDirectory() );
	}

	/**
	 * 创建模型元数据目录。
	 *
	 * @return ModelMetadataDirectoryInterface 模型元数据目录。
	 */
	protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface {
		if ( 'anthropic' === self::protocol() && class_exists( AnthropicModelMetadataDirectory::class ) ) {
			return new AnthropicModelMetadataDirectory();
		}

		return new ModelMetadataDirectory();
	}
}
