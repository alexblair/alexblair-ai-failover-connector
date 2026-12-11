<?php

/**
 * 模型能力 / 上下文限制探测。
 *
 * 上游 /models 常见两种能力格式：
 * 1) 字符串列表（部分中转）：capabilities: ['chat', 'tools']
 * 2) 对象映射（opencode 网关）：capabilities: { tools:{supported:true}, reasoning:true, ... }
 *    并用 modalities.input 描述输入模态（image/png、audio/mpeg、application/pdf 等）。
 *
 * 这里两种都解析；同时把「图片输入」与「图像生成」严格区分——前者是 inputModalities
 * 选项，后者才是 image_generation 能力，不能混为一谈。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 模型元数据推断器。
 */
final class ModelInspector {

	/** 可能承载上下文窗口的字段路径（按优先级）。 */
	private const CONTEXT_KEYS = array(
		'context_window',
		'context_length',
		'max_context',
		'max_context_length',
		'max_input_tokens',
		'max_prompt_tokens',
		'input_token_limit',
		'context',
		'limit.context',
		'limits.context',
		'top_provider.context_length',
		'meta.context_window',
	);

	/** 可能承载最大输出 token 的字段路径（按优先级）。 */
	private const OUTPUT_KEYS = array(
		'max_output_tokens',
		'max_completion_tokens',
		'output_token_limit',
		'limit.output',
		'limits.output',
		'top_provider.max_completion_tokens',
		'meta.max_output_tokens',
	);

	/**
	 * 解析一个 /models 条目为标准化记录。
	 *
	 * @param array<string,mixed> $raw 接口原始条目。
	 * @return array<string,mixed> 标准化记录。
	 */
	public static function inspect( array $raw ): array {
		$id      = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
		$lower   = strtolower( $id );
		$name    = isset( $raw['name'] ) && is_string( $raw['name'] ) && '' !== $raw['name'] ? $raw['name'] : $id;
		$ownedBy = isset( $raw['owned_by'] ) && is_string( $raw['owned_by'] ) ? $raw['owned_by'] : '';
		$type    = isset( $raw['type'] ) && is_string( $raw['type'] ) ? strtolower( $raw['type'] ) : '';

		$context    = self::pickInt( $raw, self::CONTEXT_KEYS );
		$maxOutput  = self::pickInt( $raw, self::OUTPUT_KEYS );
		$sourceHint = array();

		if ( $context > 0 ) {
			$sourceHint[] = 'context:api';
		} else {
			$context      = self::guessContext( $lower );
			$sourceHint[] = 'context:guess';
		}
		if ( $maxOutput <= 0 ) {
			$maxOutput    = min( $context, 4096 );
			$sourceHint[] = 'output:default';
		} else {
			$sourceHint[] = 'output:api';
		}

		// 输入/输出模态：image/png 归一为 image，audio/mpeg 归一为 audio，PDF 归一为 document。
		$inputModalities  = self::modalitiesFromRaw( $raw, 'input' );
		$outputModalities = self::modalitiesFromRaw( $raw, 'output' );

		// 解析能力对象/列表，拿到能力枚举值 + 布尔特性标记。
		$declared     = self::capabilitiesFromRaw( $raw );
		$capabilities = $declared['capabilities'];
		$flags        = $declared['flags'];
		$sourceHint[] = empty( $capabilities ) ? 'caps:id' : 'caps:api';

		if ( empty( $capabilities ) ) {
			$capabilities = self::fromModelId( $lower, $type, $inputModalities );
			if ( empty( $capabilities ) ) {
				$capabilities = array( 'text_generation', 'chat_history' );
				$sourceHint[] = 'caps:fallback';
			}
		}
		$capabilities = array_values( array_unique( $capabilities ) );

		// 工具调用：API 显式给了就以 API 为准，否则按能力推断。
		$supportsTools = $flags['tools'] ?? ! in_array( 'embedding_generation', $capabilities, true );
		$inputHasImage = in_array( 'image', $inputModalities, true );

		return array(
			'id'                      => $id,
			'name'                    => $name,
			'model_type'              => $type,
			'capabilities'            => $capabilities,
			'context_window'          => $context,
			'max_output'              => $maxOutput,
			'input_modalities'        => $inputModalities,
			'output_modalities'       => $outputModalities,
			'supports_tools'          => $supportsTools ? 1 : 0,
			'supports_reasoning'      => empty( $flags['reasoning'] ) ? 0 : 1,
			'supports_structured_output' => empty( $flags['structured_output'] ) ? 0 : 1,
			'supports_temperature'    => array_key_exists( 'temperature', $flags ) ? ( $flags['temperature'] ? 1 : 0 ) : 1,
			'supports_top_p'          => array_key_exists( 'top_p', $flags ) ? ( $flags['top_p'] ? 1 : 0 ) : 1,
			'enabled'                 => 1,
			'source'                  => empty( $declared['capabilities'] ) && empty( $inputModalities ) ? 'heuristic' : 'api',
			'owned_by'                => $ownedBy,
			'hints'                   => implode( ',', $sourceHint ),
			'multimodal'              => $inputHasImage || in_array( 'audio', $inputModalities, true ),
			// WordPress AI 的「视觉」判定要求 inputModalities 同时含 text 与 image。
			'vision'                  => in_array( 'text', $inputModalities, true ) && $inputHasImage ? 1 : 0,
			'raw'                     => $raw,
			'flags'                   => array_keys( array_filter( $flags ) ),
		);
	}

	/**
	 * 解析能力字段，兼容字符串列表与对象映射两种格式，并做全量检测。
	 *
	 * 全量原则：WordPress 的 CapabilityEnum 有 8 个值、OptionEnum 会随核心版本
	 * 动态增加（反射 ModelConfig 的 KEY_* 常量）。因此这里不维护「只认识几个键」
	 * 的白名单 —— 上游 capabilities 里任何 supported 为真的键都会记录成 flag，
	 * 未来新增的上游属性也能在设置页看到，不会被静默丢弃。
	 *
	 * @param array<string,mixed> $raw 原始条目。
	 * @return array{capabilities:list<string>,flags:array<string,bool>} 能力值 + 特性标记。
	 */
	private static function capabilitiesFromRaw( array $raw ): array {
		$declared = self::pick( $raw, array( 'capabilities', 'supported_capabilities', 'model_capabilities' ) );

		$capabilities = array();
		$flags        = array();

		if ( ! is_array( $declared ) || empty( $declared ) ) {
			return array( 'capabilities' => $capabilities, 'flags' => $flags );
		}

		// 上游键名 → WordPress CapabilityEnum 值（覆盖全部 8 个能力）。
		$capabilityMap = array(
			'text'                       => 'text_generation',
			'text_generation'            => 'text_generation',
			'chat'                       => 'text_generation',
			'chat_completion'            => 'text_generation',
			'image'                      => 'image_generation',
			'image_generation'           => 'image_generation',
			'embedding'                  => 'embedding_generation',
			'embeddings'                 => 'embedding_generation',
			'text_to_speech'             => 'text_to_speech_conversion',
			'text_to_speech_conversion'  => 'text_to_speech_conversion',
			'tts'                        => 'text_to_speech_conversion',
			'speech'                     => 'speech_generation',
			'speech_generation'          => 'speech_generation',
			'music'                      => 'music_generation',
			'music_generation'           => 'music_generation',
			'video'                      => 'video_generation',
			'video_generation'           => 'video_generation',
			'chat_history'               => 'chat_history',
		);

		// 已知别名归一到规范 flag 名；未知键按原名保留（全量可见）。
		$flagAliases = array(
			'tool_calling'     => 'tools',
			'function_calling' => 'tools',
			'functioncalling'  => 'tools',
			'toolcall'         => 'tools',
			'topk'             => 'top_k',
			'topp'             => 'top_p',
			'structuredoutput' => 'structured_output',
			'websearch'        => 'web_search',
		);

		$addCapability = static function ( string $name ) use ( &$capabilities, $capabilityMap ): void {
			if ( isset( $capabilityMap[ $name ] ) ) {
				$capabilities[] = $capabilityMap[ $name ];
				if ( 'text_generation' === $capabilityMap[ $name ] ) {
					$capabilities[] = 'chat_history';
				}
			}
		};

		$isList = array_is_list( $declared );
		foreach ( $declared as $key => $item ) {
			if ( $isList ) {
				// 字符串列表格式：['chat', 'tools', ...]
				$value = is_array( $item ) ? ( $item['name'] ?? $item['type'] ?? $item['id'] ?? '' ) : $item;
				if ( ! is_string( $value ) ) {
					continue;
				}
				$name = strtolower( str_replace( array( ' ', '-' ), '_', trim( $value ) ) );
				$addCapability( $name );
				$flags[ $flagAliases[ $name ] ?? $name ] = true;
				continue;
			}

			// 对象映射格式：{ tools:{supported:true}, reasoning:true, ... }
			$name      = strtolower( str_replace( array( ' ', '-' ), '_', (string) $key ) );
			$supported = is_array( $item ) ? (bool) ( $item['supported'] ?? true ) : (bool) $item;
			if ( ! $supported ) {
				continue;
			}

			$addCapability( $name );
			$flags[ $flagAliases[ $name ] ?? $name ] = true;
		}

		return array(
			'capabilities' => array_values( array_unique( $capabilities ) ),
			'flags'        => $flags,
		);
	}

	/**
	 * 按模型 ID / type / 输入模态保守推断能力（仅当 API 没给能力时）。
	 *
	 * @param string        $id             小写模型 ID。
	 * @param string        $type           上游 type 字段。
	 * @param list<string>  $inputModalities 输入模态。
	 * @return list<string> 能力值列表。
	 */
	private static function fromModelId( string $id, string $type, array $inputModalities ): array {
		// 嵌入模型必须最先判断，避免 "text-embedding" 被当成文本生成。
		if ( 'embedding' === $type || preg_match( '/(embed|bge|gte|e5-|jina|text-similarity|sentence-transformer)/', $id ) ) {
			return array( 'embedding_generation' );
		}

		// 图像生成类（注意：仅有 image 输入不代表能生成图像）。
		if ( 'image' === $type || preg_match( '/(dall[-_]?e|gpt[-_]?image|stable[-_]?diffusion|imagen|seedream|ideogram|recraft)/', $id ) ) {
			return array( 'image_generation' );
		}

		// 视频 / 音乐生成类：与图像同理，必须有明确的生成类标识才判定。
		if ( 'video' === $type || preg_match( '/(veo|sora|runway|kling|video[-_]?gen|text[-_]?to[-_]?video)/', $id ) ) {
			return array( 'video_generation' );
		}
		if ( 'music' === $type || preg_match( '/(music[-_]?gen|text[-_]?to[-_]?music|suno|udio)/', $id ) ) {
			return array( 'music_generation' );
		}

		// 语音 / 音频生成类（原实现直接返回空数组，会让这类模型彻底消失）。
		if ( 'tts' === $type || preg_match( '/(tts|text[-_]?to[-_]?speech|speech[-_]?gen)/', $id ) ) {
			return array( 'text_to_speech_conversion' );
		}
		if ( 'audio' === $type || preg_match( '/(audio[-_]?gen|speech[-_]?gen)/', $id ) ) {
			return array( 'speech_generation' );
		}

		// 纯转写/识别模型（whisper 等）本插件没有适配器，保守跳过，避免调用时报错。
		if ( preg_match( '/(whisper|transcribe|speech[-_]?recognition)/', $id ) ) {
			return array();
		}

		if ( 'chat' === $type || in_array( 'text', $inputModalities, true ) || '' === $type ) {
			return array( 'text_generation', 'chat_history' );
		}

		return array( 'text_generation', 'chat_history' );
	}

	/**
	 * 读取并归一化输入/输出模态。
	 *
	 * @param array<string,mixed> $raw       原始条目。
	 * @param string              $direction 'input' 或 'output'。
	 * @return list<string> 归一化后的模态列表。
	 */
	private static function modalitiesFromRaw( array $raw, string $direction ): array {
		$keys = 'input' === $direction
			? array( 'modalities.input', 'input_modalities', 'inputModalities' )
			: array( 'modalities.output', 'output_modalities', 'outputModalities' );

		$values = self::pick( $raw, $keys );
		if ( ! is_array( $values ) ) {
			return array();
		}

		$result = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}
			$value = strtolower( trim( $value ) );

			if ( 'text' === $value ) {
				$modality = 'text';
			} elseif ( 0 === strpos( $value, 'image/' ) || 'image' === $value ) {
				$modality = 'image';
			} elseif ( 0 === strpos( $value, 'audio/' ) || 'audio' === $value ) {
				$modality = 'audio';
			} elseif ( 0 === strpos( $value, 'video/' ) || 'video' === $value ) {
				$modality = 'video';
			} elseif ( 'application/pdf' === $value || 'document' === $value ) {
				$modality = 'document';
			} else {
				continue;
			}

			if ( ! in_array( $modality, $result, true ) ) {
				$result[] = $modality;
			}
		}

		return $result;
	}

	/**
	 * 根据模型家族猜测上下文窗口。
	 *
	 * @param string $id 小写模型 ID。
	 * @return int 上下文长度，未知时返回 8192。
	 */
	private static function guessContext( string $id ): int {
		$rules = array(
			'/(gpt-5|gpt-4\.1|o3|o4|codex)/' => 128000,
			'/gpt-4o/'                        => 128000,
			'/claude/'                        => 200000,
			'/gemini/'                        => 1000000,
			'/deepseek/'                      => 65536,
			'/qwen/'                          => 32768,
			'/llama|mistral|mixtral/'         => 8192,
		);

		foreach ( $rules as $pattern => $value ) {
			if ( preg_match( $pattern, $id ) ) {
				return $value;
			}
		}

		return 8192;
	}

	/**
	 * 按字段路径读取整数值（键名大小写不敏感）。
	 *
	 * @param array<string,mixed> $data 原始数据。
	 * @param list<string>        $keys 字段路径列表。
	 * @return int 找到的正整数，未找到返回 0。
	 */
	private static function pickInt( array $data, array $keys ): int {
		$value = self::pick( $data, $keys );

		return is_numeric( $value ) && (int) $value > 0 ? (int) $value : 0;
	}

	/**
	 * 按字段路径读取值（键名大小写不敏感）。
	 *
	 * @param array<string,mixed> $data 原始数据。
	 * @param list<string>        $keys 字段路径列表，如 top_provider.context_length。
	 * @return mixed 找到的值，未找到返回 null。
	 */
	private static function pick( array $data, array $keys ) {
		foreach ( $keys as $path ) {
			$node     = $data;
			$segments = explode( '.', $path );
			$last     = count( $segments ) - 1;
			$failed   = false;

			foreach ( $segments as $index => $segment ) {
				$matched = false;
				foreach ( $node as $key => $value ) {
					if ( strtolower( (string) $key ) !== strtolower( $segment ) ) {
						continue;
					}

					if ( $index === $last ) {
						return $value;
					}
					if ( ! is_array( $value ) ) {
						$failed = true;
						break;
					}
					$node    = $value;
					$matched = true;
					break;
				}

				if ( ! $matched || $failed ) {
					$failed = true;
					break;
				}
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
