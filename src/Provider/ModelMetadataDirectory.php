<?php

/**
 * 模型元数据目录：把 /models 响应与用户在设置页保存的模型配置转成 ModelMetadata。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Provider
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Provider;

use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Support\ModelInspector;
use AlexBlair\AiFailoverConnector\Support\ModelsApi;
use AlexBlair\AiFailoverConnector\Support\Overrides;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 读取模型列表并构建能力/配额元数据。
 */
final class ModelMetadataDirectory extends AbstractOpenAiCompatibleModelMetadataDirectory {

	/**
	 * 构造指向用户配置端点的请求。
	 *
	 * @param HttpMethodEnum           $method  HTTP 方法。
	 * @param string                   $path    相对路径。
	 * @param array<string,string>     $headers 请求头。
	 * @param string|array|null        $data    请求体。
	 * @return Request 请求对象。
	 */
	protected function createRequest(
		HttpMethodEnum $method,
		string $path,
		array $headers = array(),
		$data = null
	): Request {
		$base = Settings::getBaseUrl();
		if ( '' === $base ) {
			throw new RuntimeException( esc_html__( 'The OpenAI-compatible provider has no API base URL configured.', 'alexblair-ai-failover-connector' ) );
		}

		$url     = rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
		$headers = array_merge( Settings::getHeaders(), $headers );

		return new Request( $method, $url, $headers, $data );
	}

	/**
	 * 拉取模型目录。
	 *
	 * 多账号模式下逐个账号请求 /models，按模型 ID 合并；同时记录“哪个账号提供哪些模型”，
	 * 供路由层在请求失败时切换。单个账号失败不会拖垮整个 provider，只要还有一个账号成功。
	 *
	 * @return array<string,ModelMetadata> 模型 ID 到元数据的映射。
	 */
	protected function sendListModelsRequest(): array {
		$accounts = Accounts::enabled();

		// 没有账号时保持旧行为（单端点直连 / 手动模式）。
		if ( empty( $accounts ) ) {
			return parent::sendListModelsRequest();
		}

		$manualMode = 'manual' === (string) get_option( 'alexblair_ai_failover_model_mode', 'api' );

		if ( $manualMode ) {
			return $this->sendManualListRequest( $accounts );
		}

		$stored = Settings::getModels();
		$map    = array();
		$members = array();
		$errors  = array();
		$settings = Router::settings();

		foreach ( $accounts as $account ) {
			$args            = Accounts::connectionArgs( $account );
			$args['timeout'] = min( 6, max( 3, (int) $args['timeout'] ) );

			$result = ModelsApi::listModels( $args );
			if ( is_wp_error( $result ) ) {
				$message  = $result->get_error_message();
				$errors[] = $account['label'] . ': ' . $message;
				Accounts::markFailure( (string) $account['id'], 0, $message, (int) $settings['cooldown'] );
				continue;
			}

			$ids = array();
			foreach ( $result as $raw ) {
				$id = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
				if ( '' === $id ) {
					continue;
				}
				$ids[] = $id;

				if ( isset( $map[ $id ] ) ) {
					continue;
				}

				$record = ModelInspector::inspect( $raw );
				if ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
					$record = Overrides::apply( $record, $stored[ $id ] );
				}
				$map[ $id ] = $record;
			}

			$members[ (string) $account['id'] ] = $ids;
			Accounts::markSuccess( (string) $account['id'], 200 );
		}

		if ( empty( $map ) ) {
			// 全部账号失败：有历史目录就继续用（显式选择模型仍可工作），否则抛出汇总错误。
			if ( ! empty( $stored ) ) {
				$map = $stored;
			} else {
				throw new RuntimeException(
					esc_html__( 'No configured account returned a model list. ', 'alexblair-ai-failover-connector' ) . esc_html( implode( ' | ', $errors ) )
				);
			}
		} else {
			$this->syncMembers( $members );
			// 把新发现的模型补进后台目录，用户不必先手动点“检测”。
			Settings::mergeDiscoveredModels( $map );
		}

		$map = self::appendPoolModels( $map, $stored );

		$result = array();
		foreach ( $map as $id => $record ) {
			if ( empty( $record['enabled'] ) ) {
				continue;
			}
			$metadata = self::toModelMetadata( $record );
			if ( null !== $metadata ) {
				$result[ $id ] = $metadata;
			}
		}

		return $result;
	}

	/**
	 * 把「功能池」虚拟模型追加到目录。
	 *
	 * @param array<string,array<string,mixed>> $map    当前模型记录。
	 * @param array<string,array<string,mixed>> $stored 已保存目录。
	 * @return array<string,array<string,mixed>> 追加后的记录。
	 */
	private static function appendPoolModels( array $map, array $stored ): array {
		foreach ( Router::pools() as $poolId => $pool ) {
			if ( empty( $pool['enabled'] ) || '' === (string) $pool['model'] ) {
				continue;
			}

			$base = $map[ (string) $pool['model'] ] ?? $stored[ (string) $pool['model'] ] ?? null;
			if ( ! is_array( $base ) ) {
				continue;
			}

			$record             = $base;
			$record['id']       = Router::poolModelId( (string) $poolId );
			$record['name']     = (string) $pool['label'];
			$record['enabled']  = 1;
			$record['source']   = 'pool';
			$map[ $record['id'] ] = $record;
		}

		return $map;
	}

	/**
	 * 手动模型模式：把每个账号手动声明的模型 ID 合并成目录。
	 *
	 * @param array<int,array<string,mixed>> $accounts 启用账号。
	 * @return array<string,ModelMetadata> 模型元数据。
	 */
	private function sendManualListRequest( array $accounts ): array {
		$stored  = Settings::getModels();
		$map     = array();
		$members = array();

		foreach ( $accounts as $account ) {
			$ids = array();
			$raw = (string) ( $account['manual_models'] ?? '' );
			if ( '' === $raw && (string) $account['id'] === Accounts::primaryId() ) {
				$raw = (string) get_option( 'alexblair_ai_failover_manual_models', '' );
			}
			if ( '' !== $raw ) {
				foreach ( explode( ',', $raw ) as $id ) {
					$id = trim( $id );
					if ( '' !== $id ) {
						$ids[] = $id;
					}
				}
			}

			$members[ (string) $account['id'] ] = $ids;

			foreach ( $ids as $id ) {
				if ( isset( $map[ $id ] ) ) {
					continue;
				}
				$record = array(
					'id'                => $id,
					'name'              => $id,
					'capabilities'      => array( 'text_generation', 'chat_history' ),
					'context_window'    => 0,
					'max_output'        => 0,
					'input_modalities'  => array( 'text' ),
					'output_modalities' => array( 'text' ),
					'supports_tools'    => 1,
					'enabled'           => 1,
					'source'            => 'manual',
					'flags'             => array(),
				);
				if ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
					$record = Overrides::apply( $record, $stored[ $id ] );
				}
				$map[ $id ] = $record;
			}
		}

		$this->syncMembers( $members );
		Settings::mergeDiscoveredModels( $map );
		$map = self::appendPoolModels( $map, $stored );

		$result = array();
		foreach ( $map as $id => $record ) {
			if ( empty( $record['enabled'] ) ) {
				continue;
			}
			$metadata = self::toModelMetadata( $record );
			if ( null !== $metadata ) {
				$result[ $id ] = $metadata;
			}
		}

		return $result;
	}

	/**
	 * 同步账号模型成员表（只在真的变化时写 option）。
	 *
	 * @param array<string,list<string>> $members 账号 => 模型 ID 列表。
	 * @return void
	 */
	private function syncMembers( array $members ): void {
		$existing = Accounts::modelsMap();
		$changed  = false;

		foreach ( $members as $id => $ids ) {
			$old = isset( $existing[ $id ]['models'] ) && is_array( $existing[ $id ]['models'] )
				? array_keys( $existing[ $id ]['models'] )
				: array();
			sort( $old );
			$new = $ids;
			sort( $new );
			if ( $old !== $new ) {
				$changed = true;
				break;
			}
		}

		if ( ! $changed && count( $members ) === count( $existing ) ) {
			return;
		}

		foreach ( $members as $id => $ids ) {
			Accounts::saveAccountModels( (string) $id, $ids );
		}
	}

	/**
	 * 构造手工指定模型的标准化记录。
	 *
	 * @return array<string,array<string,mixed>> 模型 ID 到记录。
	 */
	private static function manualRecords(): array {
		if ( 'manual' !== (string) get_option( 'alexblair_ai_failover_model_mode', 'api' ) ) {
			return array();
		}

		$ids = array();
		foreach ( Accounts::enabled() as $account ) {
			$raw = (string) ( $account['manual_models'] ?? '' );
			if ( '' === $raw && (string) $account['id'] === Accounts::primaryId() ) {
				$raw = (string) get_option( 'alexblair_ai_failover_manual_models', '' );
			}
			foreach ( explode( ',', $raw ) as $id ) {
				$id = trim( $id );
				if ( '' !== $id ) {
					$ids[ $id ] = true;
				}
			}
		}

		// 兼容只有旧全局手动列表、尚未迁移到账号的站点。
		$raw = (string) get_option( 'alexblair_ai_failover_manual_models', '' );
		foreach ( explode( ',', $raw ) as $id ) {
			$id = trim( $id );
			if ( '' !== $id ) {
				$ids[ $id ] = true;
			}
		}

		if ( empty( $ids ) ) {
			return array();
		}

		$supports_images = (bool) get_option( 'alexblair_ai_failover_supports_images', false );
		$stored          = Settings::getModels();
		$records         = array();

		foreach ( array_keys( $ids ) as $id ) {
			$record = array(
				'id'                => $id,
				'name'              => $id,
				'capabilities'      => array( 'text_generation', 'chat_history' ),
				'context_window'    => 0,
				'max_output'        => 0,
				'input_modalities'  => $supports_images ? array( 'text', 'image' ) : array( 'text' ),
				'output_modalities' => array( 'text' ),
				'supports_tools'    => 1,
				'enabled'           => 1,
				'source'            => 'manual',
				'flags'             => array(),
			);
			if ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
				$record = Overrides::apply( $record, $stored[ $id ] );
			}
			$records[ $id ] = $record;
		}

		return $records;
	}

	/**
	 * 把 /models 响应转成模型元数据列表。
	 *
	 * @param Response $response HTTP 响应。
	 * @return list<ModelMetadata> 模型元数据。
	 */
	protected function parseResponseToModelMetadataList( Response $response ): array {
		$body = $response->getData();
		$list = is_array( $body ) ? ( $body['data'] ?? $body['models'] ?? null ) : null;
		if ( ! is_array( $list ) ) {
			throw ResponseException::fromMissingData( 'OpenAI-compatible', 'data' );
		}

		$stored = Settings::getModels();
		$result = array();

		foreach ( $list as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$id = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
			if ( '' === $id ) {
				continue;
			}

			$record = ModelInspector::inspect( $raw );
			if ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
				// 只合并显式人工修正；未被用户改过的字段一律用本次探测的新值。
				$record = Overrides::apply( $record, $stored[ $id ] );
			}
			if ( empty( $record['enabled'] ) ) {
				continue;
			}

			$metadata = self::toModelMetadata( $record );
			if ( null !== $metadata ) {
				$result[] = $metadata;
			}
		}

		return $result;
	}

	/**
	 * 已知模型 ID 直接读本地配置，避免每次实例化都请求 /models。
	 *
	 * @param list<string> $modelIds 模型 ID 列表。
	 * @return array<string,ModelMetadata> 模型 ID 到元数据的映射。
	 */
	protected function createModelMetadataForExplicitModelIds( array $modelIds ): array {
		$stored = Settings::getModels();
		$manual = self::manualRecords();
		$map    = array();

		foreach ( $modelIds as $id ) {
			if ( ! is_string( $id ) ) {
				continue;
			}

			$pool = Router::poolForModel( $id );
			if ( null !== $pool && '' !== (string) $pool['model'] && isset( $stored[ (string) $pool['model'] ] ) && is_array( $stored[ (string) $pool['model'] ] ) ) {
				$record           = $stored[ (string) $pool['model'] ];
				$record['id']     = $id;
				$record['name']   = (string) $pool['label'];
				$record['enabled'] = 1;
			} elseif ( isset( $manual[ $id ] ) ) {
				$record = $manual[ $id ];
			} elseif ( isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ) {
				$record = Overrides::apply( $stored[ $id ], $stored[ $id ] );
			} else {
				continue;
			}

			if ( empty( $record['enabled'] ) ) {
				continue;
			}
			$metadata = self::toModelMetadata( $record );
			if ( null !== $metadata ) {
				$map[ $id ] = $metadata;
			}
		}

		return $map;
	}

	/**
	 * 缓存键包含端点与凭据指纹，换服务/换 Key 后自动失效。
	 *
	 * @return string 缓存键。
	 */
	protected function getBaseCacheKey(): string {
		$mode  = (string) get_option( 'alexblair_ai_failover_model_mode', 'api' );
		$pools = Router::pools();

		return 'alexblair_ai_failover_' . md5( Accounts::fingerprint() . '|' . $mode . '|' . md5( (string) json_encode( $pools ) ) );
	}

	/**
	 * 把归一化模态名转换为 SupportedOption 支持的组合列表。
	 *
	 * @param list<string> $modes 归一化模态名（text/image/audio/video/document）。
	 * @return list<list<ModalityEnum>> 模态组合列表，至少包含 text。
	 */
	private static function modalityOptionValues( array $modes ): array {
		$map = array(
			'text'     => ModalityEnum::text(),
			'image'    => ModalityEnum::image(),
			'audio'    => ModalityEnum::audio(),
			'video'    => ModalityEnum::video(),
			'document' => ModalityEnum::document(),
		);

		$values  = array();
		$present = array();
		foreach ( $modes as $mode ) {
			if ( isset( $map[ $mode ] ) ) {
				$values[]  = array( $map[ $mode ] );
				$present[] = $mode;
			}
		}

		/*
		 * 多模态组合全覆盖：WordPress 用 [text, image] 精确判定「视觉」能力，
		 * embedding 等能力则按单模态集合判定。SupportedOption 比较数组时会排序，
		 * 所以组合顺序无关紧要。此前漏掉 video 会让视频输入模型被误判。
		 */
		$count = count( $present );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$values[] = array( $map[ $present[ $i ] ], $map[ $present[ $j ] ] );
			}
		}

		return empty( $values ) ? array( array( ModalityEnum::text() ) ) : $values;
	}

	/**
	 * 把标准化记录转换成 AI Client 的 ModelMetadata。
	 *
	 * @param array<string,mixed> $record 标准化记录。
	 * @return ModelMetadata|null 元数据；无有效能力时返回 null。
	 */
	private static function toModelMetadata( array $record ): ?ModelMetadata {
		$capabilities = array();
		foreach ( (array) ( $record['capabilities'] ?? array() ) as $value ) {
			$capability = CapabilityEnum::tryFrom( (string) $value );
			if ( null !== $capability ) {
				$capabilities[] = $capability;
			}
		}
		if ( empty( $capabilities ) ) {
			return null;
		}

		$has = static function ( string $value ) use ( $capabilities ): bool {
			foreach ( $capabilities as $capability ) {
				if ( $capability->value === $value ) {
					return true;
				}
			}
			return false;
		};

		$context = absint( $record['context_window'] ?? 0 );

		// 输入/输出模态来自上游 modalities 字段（如 image/png → image），而非固定写死 text。
		$inputModalities  = self::modalityOptionValues( (array) ( $record['input_modalities'] ?? array() ) );
		$outputModalities = self::modalityOptionValues( (array) ( $record['output_modalities'] ?? array() ) );

		/*
		 * 全量声明 OptionEnum：它反射 ModelConfig 的 KEY_* 常量动态生成，
		 * 核心以后新增选项会自动进入 getValues()，本插件无需改代码即可声明，
		 * 避免 WordPress 因「模型未声明该选项」误判功能不可用。
		 * 已探测到具体取值/上限的选项给精确值，其余给 null（任意值均支持）。
		 */
		$knownValues = array(
			'inputModalities'  => $inputModalities,
			'outputModalities' => $outputModalities,
			'maxTokens'        => $context > 0 ? array( $context ) : null,
			'outputMimeType'   => $has( 'text_generation' ) ? array( 'text/plain', 'application/json' ) : null,
		);

		$options = array();
		foreach ( OptionEnum::getValues() as $name ) {
			// 工具调用必须如实声明：AI Workspace 正是靠这个选项判断有无可用模型。
			if ( 'functionDeclarations' === $name && empty( $record['supports_tools'] ) ) {
				continue;
			}
			$options[] = new SupportedOption( OptionEnum::from( $name ), $knownValues[ $name ] ?? null );
		}

		return new ModelMetadata(
			(string) ( $record['id'] ?? '' ),
			(string) ( $record['name'] ?? $record['id'] ?? '' ),
			$capabilities,
			$options
		);
	}
}
