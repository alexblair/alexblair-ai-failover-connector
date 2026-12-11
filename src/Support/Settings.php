<?php

/**
 * 插件配置读写与清洗。
 *
 * 设计要点：API Key 不重复存一份。WordPress 核心的 Connector 机制已经为
 * provider id "alexblair_ai_failover" 提供了 option
 * "connectors_ai_alexblair_ai_failover_api_key"，本插件直接复用它：
 * 1) 与「设置 → 连接器」保持单一数据源；
 * 2) AI 插件的「Key Encryption」实验会自动为该 option 挂上加密 filter。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

use AlexBlair\AiFailoverConnector\Patches\Registry;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Support\Locale;
use AlexBlair\AiFailoverConnector\Support\PatchContext;
use AlexBlair\AiFailoverConnector\Support\PresetHeaders;

/**
 * 配置项访问器（全部静态方法，无状态）。
 */
final class Settings {

	/** 核心 Connector 存放本 provider API Key 的 option 名称。 */
	public const API_KEY_OPTION = 'connectors_ai_alexblair_ai_failover_api_key';

	/** API 基础地址，例如 https://api.example.com/v1 */
	public const BASE_URL_OPTION = 'alexblair_ai_failover_base_url';

	/** 显示在 WordPress AI 界面中的服务商名称。 */
	public const NAME_OPTION = 'alexblair_ai_failover_display_name';

	/** 自定义请求头，array<string,string>。 */
	public const HEADERS_OPTION = 'alexblair_ai_failover_headers';

	/** HTTP 超时秒数。 */
	public const TIMEOUT_OPTION = 'alexblair_ai_failover_timeout';

	/** 是否校验 SSL 证书。 */
	public const SSL_VERIFY_OPTION = 'alexblair_ai_failover_sslverify';

	/** 探测到的模型目录，array<string,array<string,mixed>>。 */
	public const MODELS_OPTION = 'alexblair_ai_failover_models';

	/** 最近一次探测时间。 */
	public const LAST_DETECT_OPTION = 'alexblair_ai_failover_last_detect';

	/** 是否允许用户授权的 WP_SECRETS_KEY 自动写入（默认关闭）。 */
	public const SECRETS_KEY_OPTION = 'alexblair_ai_failover_secrets_key_enabled';

	/** 当前选中的服务商预设 ID。 */
	public const PRESET_OPTION = 'alexblair_ai_failover_preset';

	/** 手工指定模型列表（逗号分隔）。 */
	public const MANUAL_MODELS_OPTION = 'alexblair_ai_failover_manual_models';

	/** 默认展示名称（与插件列表名称一致）。 */
	public const DEFAULT_NAME = 'AlexBlair AI Failover Connector';

	/** 默认超时。 */
	public const DEFAULT_TIMEOUT = 20;

	/**
	 * 读取 API 基础地址（已去掉尾部斜杠）。
	 *
	 * @return string 基础地址，未配置时为空字符串。
	 */
	public static function getBaseUrl(): string {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return rtrim( (string) $primary['base_url'], '/' );
		}

		$value = get_option( self::BASE_URL_OPTION, '' );

		return is_string( $value ) ? rtrim( $value, '/' ) : '';
	}

	/**
	 * 读取服务商展示名称。
	 *
	 * @return string 名称。
	 */
	public static function getDisplayName(): string {
		$primary = Accounts::primary();
		if ( null !== $primary && '' !== (string) $primary['label'] ) {
			return (string) $primary['label'];
		}

		$value = get_option( self::NAME_OPTION, '' );

		return is_string( $value ) && '' !== $value ? $value : self::DEFAULT_NAME;
	}

	/**
	 * 读取 API Key（与核心 Connector 共用）。
	 *
	 * @return string API Key，未配置时为空字符串。
	 */
	public static function getApiKey(): string {
		$primary = Accounts::primary();
		if ( null !== $primary && '' !== (string) $primary['api_key'] ) {
			return (string) $primary['api_key'];
		}

		$value = get_option( self::API_KEY_OPTION, '' );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * 读取自定义请求头。
	 *
	 * @return array<string,string> 请求头映射。
	 */
	public static function getHeaders(): array {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return Accounts::headers( $primary );
		}

		$value  = get_option( self::HEADERS_OPTION, array() );
		$custom = is_array( $value ) ? $value : array();
		$preset_id = self::getPreset();

		return Registry::applyHeaders(
			PresetHeaders::forPreset( $preset_id, $custom ),
			PatchContext::for( $preset_id )
		);
	}

	/**
	 * 读取 HTTP 超时秒数。
	 *
	 * @return int 秒数。
	 */
	public static function getTimeout(): int {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return min( 120, max( 5, absint( $primary['timeout'] ) ) );
		}

		$value = absint( get_option( self::TIMEOUT_OPTION, self::DEFAULT_TIMEOUT ) );

		return $value > 0 ? $value : self::DEFAULT_TIMEOUT;
	}

	/**
	 * 是否校验 SSL 证书。
	 *
	 * @return bool 校验时返回 true。
	 */
	public static function isSslVerify(): bool {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return ! empty( $primary['sslverify'] );
		}

		return '0' !== (string) get_option( self::SSL_VERIFY_OPTION, '1' );
	}

	/**
	 * 读取全部模型目录。
	 *
	 * @return array<string,array<string,mixed>> 以模型 ID 为键的记录。
	 */
	public static function getModels(): array {
		$value = get_option( self::MODELS_OPTION, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * 某个模型由哪些账号提供。
	 *
	 * @param string $modelId 模型 ID。
	 * @param bool   $enabledOnly 只算启用账号。
	 * @return list<string> 账号 ID。
	 */
	public static function getModelAccounts( string $modelId, bool $enabledOnly = false ): array {
		return Accounts::accountIdsForModel( $modelId, $enabledOnly );
	}

	/**
	 * 读取单个模型记录。
	 *
	 * @param string $id 模型 ID。
	 * @return array<string,mixed>|null 记录，不存在时返回 null。
	 */
	public static function getModel( string $id ): ?array {
		$models = self::getModels();

		return isset( $models[ $id ] ) && is_array( $models[ $id ] ) ? $models[ $id ] : null;
	}

	/**
	 * 当前选中的预设 ID。
	 *
	 * @return string 预设 ID，未选择返回空字符串。
	 */
	public static function getPreset(): string {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return (string) $primary['preset'];
		}

		$value = get_option( self::PRESET_OPTION, '' );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * 手工指定的模型 ID 列表。
	 *
	 * @return string 逗号分隔的模型 ID。
	 */
	public static function getManualModels(): string {
		$primary = Accounts::primary();
		if ( null !== $primary ) {
			return (string) $primary['manual_models'];
		}

		$value = get_option( self::MANUAL_MODELS_OPTION, '' );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * 用户是否显式授权写入 WP_SECRETS_KEY。
	 *
	 * 默认关闭：未经勾选，插件不会改动 wp-config.php。
	 *
	 * @return bool 已勾选返回 true。
	 */
	public static function isSecretsKeyEnabled(): bool {
		return '1' === (string) get_option( self::SECRETS_KEY_OPTION, '0' );
	}

	/**
	 * 读取最近探测时间。
	 *
	 * @return int Unix 时间戳，从未探测返回 0。
	 */
	public static function getLastDetect(): int {
		return absint( get_option( self::LAST_DETECT_OPTION, 0 ) );
	}

	/**
	 * 组装请求所需的全部连接参数。
	 *
	 * @return array{base_url:string,api_key:string,headers:array<string,string>,timeout:int,sslverify:bool,protocol:string}
	 */
	public static function getConnectionArgs(): array {
		$primary  = Accounts::primary();
		$protocol = null !== $primary ? Accounts::protocol( $primary ) : 'openai';

		return array(
			'base_url'  => self::getBaseUrl(),
			'api_key'   => self::getApiKey(),
			'headers'   => self::getHeaders(),
			'timeout'   => self::getTimeout(),
			'sslverify' => self::isSslVerify(),
			'protocol'  => $protocol,
		);
	}

	/**
	 * 清洗并保存基本设置。
	 *
	 * @param array<string,mixed> $input 未清洗的表单输入。
	 * @return \WP_Error|null 加密自愈失败时返回错误（调用方须中止保存），正常为 null。
	 */
	public static function save( array $input ) {
		// 写不写 wp-config.php 完全由用户决定；默认关闭，不勾选就绝不改动配置文件。
		$enable_secrets = ! empty( $input['enable_secrets_key'] );
		update_option( self::SECRETS_KEY_OPTION, $enable_secrets ? '1' : '0' );

		if ( $enable_secrets ) {
			// 主密钥失效时先自愈：必须输入可用新 Key 并通过连通性测试，否则不写任何数据。
			$prepared = SecretsKey::prepare( $input );
			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}
		}

		// 服务商预设与手工模型列表只在表单确实提交时才更新，避免 AJAX 探测误清空。
		if ( array_key_exists( 'preset', $input ) ) {
			$preset = sanitize_key( (string) wp_unslash( (string) $input['preset'] ) );
			update_option( self::PRESET_OPTION, $preset );
			Accounts::updatePrimaryField( 'preset', $preset );
		}
		if ( array_key_exists( 'manual_models', $input ) ) {
			$manual = sanitize_text_field( (string) wp_unslash( (string) $input['manual_models'] ) );
			update_option( self::MANUAL_MODELS_OPTION, $manual );
			Accounts::updatePrimaryField( 'manual_models', $manual );
		}
		if ( array_key_exists( 'locale', $input ) ) {
			// sanitize_key() 会把 en_US / zh_TW 小写化，必须改用 Locale::normalize() 保留大小写并按白名单校验。
			update_option( Locale::OPTION, Locale::normalize( (string) wp_unslash( (string) $input['locale'] ) ) );
		}

		// 补丁模块设置：只在设置页表单确实提交时才更新，AJAX 探测不会误关模块。
		if ( array_key_exists( 'patch_modules', $input ) && is_array( $input['patch_modules'] ) ) {
			foreach ( Registry::modules() as $module_id => $module ) {
				$row = isset( $input['patch_modules'][ $module_id ] ) && is_array( $input['patch_modules'][ $module_id ] )
					? $input['patch_modules'][ $module_id ]
					: array();
				Registry::saveSetting(
					$module_id,
					array(
						'enabled'         => ! empty( $row['enabled'] ),
						'disabled_presets' => sanitize_text_field( (string) wp_unslash( (string) ( $row['disabled_presets'] ?? '' ) ) ),
					)
				);
			}
		}
		if ( array_key_exists( 'patch_debug', $input ) ) {
			update_option( Registry::DEBUG_OPTION, ! empty( $input['patch_debug'] ) ? '1' : '0' );
		}
		if ( ! empty( $input['patch_clear'] ) ) {
			Registry::clearTrace();
		}

		$baseUrl = isset( $input['base_url'] ) ? (string) $input['base_url'] : '';
		$baseUrl = esc_url_raw( trim( wp_unslash( $baseUrl ) ) );
		$baseUrl = rtrim( $baseUrl, '/' );
		if ( '' !== $baseUrl && ! preg_match( '#^https?://#i', $baseUrl ) ) {
			$baseUrl = '';
		}
		if ( array_key_exists( 'base_url', $input ) ) {
			update_option( self::BASE_URL_OPTION, $baseUrl );
			Accounts::updatePrimaryField( 'base_url', $baseUrl );
		}

		// AJAX 测试/检测不会提交展示名，此时保留原值，避免被重置为默认值。
		if ( array_key_exists( 'display_name', $input ) ) {
			$name = sanitize_text_field( wp_unslash( (string) $input['display_name'] ) );
			$name = '' !== $name ? $name : self::DEFAULT_NAME;
			update_option( self::NAME_OPTION, $name );
			Accounts::updatePrimaryField( 'label', $name );
		}

		// API Key 走核心 Connector option，从而复用密钥加密机制。
		if ( array_key_exists( 'api_key', $input ) ) {
			$apiKey = trim( (string) wp_unslash( (string) $input['api_key'] ) );
			// 留空表示沿用已保存的 Key，避免脱敏输入框把密钥清空。
			if ( '' !== $apiKey ) {
				update_option( self::API_KEY_OPTION, $apiKey );
				Accounts::updatePrimaryField( 'api_key', $apiKey );
			}
		}

		if ( array_key_exists( 'headers', $input ) ) {
			$headers = self::sanitizeHeaders( (string) $input['headers'] );
			update_option( self::HEADERS_OPTION, $headers );
			Accounts::updatePrimaryField( 'headers', $headers );
		}

		if ( array_key_exists( 'timeout', $input ) ) {
			$timeout = min( 120, max( 5, absint( $input['timeout'] ) ) );
			update_option( self::TIMEOUT_OPTION, $timeout );
			Accounts::updatePrimaryField( 'timeout', $timeout );
		}

		if ( array_key_exists( 'sslverify', $input ) ) {
			$sslverify = ! empty( $input['sslverify'] );
			update_option( self::SSL_VERIFY_OPTION, $sslverify ? '1' : '0' );
			Accounts::updatePrimaryField( 'sslverify', $sslverify );
		}

		// 池级设置与每模型回退链只在对应表单确实提交时更新。
		if ( isset( $input['pool'] ) && is_array( $input['pool'] ) ) {
			Router::saveSettings( $input['pool'] );
		}
		if ( isset( $input['model_fallbacks'] ) && is_array( $input['model_fallbacks'] ) ) {
			Router::saveFallbacks( $input['model_fallbacks'] );
		}
		if ( isset( $input['model_pins'] ) && is_array( $input['model_pins'] ) ) {
			Router::savePins( $input['model_pins'] );
		}

		// 只有用户显式勾选时才检查/生成 wp-config.php 里的 WP_SECRETS_KEY。
		// 已有定义绝不覆盖；已有密钥也不会因为取消勾选而被删除。
		if ( $enable_secrets ) {
			SecretsKey::ensure();
		}

		return null;
	}

	/**
	 * 把多行 "Header: value" 文本清洗成请求头数组。
	 *
	 * @param string $text 每行一个请求头。
	 * @return array<string,string> 请求头映射。
	 */
	public static function sanitizeHeaders( string $text ): array {
		$headers = array();
		$lines   = explode( "\n", wp_unslash( $text ) );

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $key, $value ) = explode( ':', $line, 2 );
			$key                 = strtolower( trim( $key ) );
			$value               = sanitize_text_field( trim( $value ) );

			// 只接受合法 HTTP 头字段名。
			if ( '' === $key || '' === $value || ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
				continue;
			}

			$headers[ $key ] = $value;
		}

		return $headers;
	}

	/**
	 * 保存模型目录（探测结果 + 用户覆盖）。
	 *
	 * @param array<string,array<string,mixed>> $models                模型记录。
	 * @param bool                              $updatePrimaryMembership 是否把主账号成员表更新为整份目录。
	 * @return void
	 */
	public static function saveModels( array $models, bool $updatePrimaryMembership = true ): void {
		$clean = array();

		foreach ( $models as $id => $model ) {
			if ( ! is_array( $model ) || ! is_string( $id ) || '' === $id ) {
				continue;
			}

			$inputModes = self::sanitizeStringList( $model['input_modalities'] ?? array() );

			$clean[ sanitize_text_field( $id ) ] = array(
				'id'                 => sanitize_text_field( (string) ( $model['id'] ?? $id ) ),
				'name'               => sanitize_text_field( (string) ( $model['name'] ?? $id ) ),
				'model_type'         => sanitize_key( (string) ( $model['model_type'] ?? '' ) ),
				'capabilities'       => self::sanitizeStringList( $model['capabilities'] ?? array() ),
				'context_window'     => absint( $model['context_window'] ?? 0 ),
				'max_output'         => absint( $model['max_output'] ?? 0 ),
				'input_modalities'   => $inputModes,
				'output_modalities'  => self::sanitizeStringList( $model['output_modalities'] ?? array() ),
				'supports_tools'     => empty( $model['supports_tools'] ) ? 0 : 1,
				'supports_reasoning' => empty( $model['supports_reasoning'] ) ? 0 : 1,
				'supports_structured_output' => empty( $model['supports_structured_output'] ) ? 0 : 1,
				'supports_temperature'       => empty( $model['supports_temperature'] ) ? 0 : 1,
				'supports_top_p'     => empty( $model['supports_top_p'] ) ? 0 : 1,
				'enabled'            => empty( $model['enabled'] ) ? 0 : 1,
				'source'             => sanitize_key( (string) ( $model['source'] ?? 'heuristic' ) ),
				'owned_by'           => sanitize_text_field( (string) ( $model['owned_by'] ?? '' ) ),
				'hints'              => sanitize_text_field( (string) ( $model['hints'] ?? '' ) ),
				'flags'              => self::sanitizeStringList( $model['flags'] ?? array() ),
				// 视觉标记由输入模态派生，供设置页直接展示（与 WordPress 的 [text,image] 判定一致）。
				'vision'             => ( in_array( 'text', $inputModes, true ) && in_array( 'image', $inputModes, true ) ) ? 1 : 0,
				'raw'                => is_array( $model['raw'] ?? null ) ? $model['raw'] : array(),
				// 只记用户真正改过的字段，重新检测时其余字段全部刷新。
				Overrides::FIELD     => Overrides::detect( $model ),
			);
		}

		update_option( self::MODELS_OPTION, $clean );
		update_option( self::LAST_DETECT_OPTION, time() );

		// 主账号的模型成员表与全局目录保持一致；其它账号仍由各自的检测维护。
		if ( $updatePrimaryMembership ) {
			$primary = Accounts::primary();
			if ( null !== $primary ) {
				Accounts::saveAccountModels( (string) $primary['id'], array_keys( $clean ) );
			}
		}

		self::invalidateModelCache();
	}

	/**
	 * 清掉模型目录的 24 小时缓存，让新检测立即生效。
	 *
	 * @return void
	 */
	public static function invalidateModelCache(): void {
		if ( ! class_exists( \AlexBlair\AiFailoverConnector\Provider\AiFailoverProvider::class ) ) {
			return;
		}

		try {
			$directory = \AlexBlair\AiFailoverConnector\Provider\AiFailoverProvider::modelMetadataDirectory();
			if ( method_exists( $directory, 'invalidateCaches' ) ) {
				$directory->invalidateCaches();
			}
		} catch ( \Throwable $e ) {
			// 没有注册 provider 时忽略；下一次请求会重新构建目录。
		}
	}

	/**
	 * 合并新发现的模型（只新增，不覆盖已有用户修正）。
	 *
	 * 供模型目录聚合多账号 /models 时使用，避免必须先在后台点「检测」。
	 *
	 * @param array<string,array<string,mixed>> $records 新记录。
	 * @return void
	 */
	public static function mergeDiscoveredModels( array $records ): void {
		$existing = self::getModels();
		$changed  = false;

		foreach ( $records as $id => $record ) {
			if ( ! is_string( $id ) || '' === $id || ! is_array( $record ) || isset( $existing[ $id ] ) ) {
				continue;
			}
			$existing[ $id ] = $record;
			$changed         = true;
		}

		if ( $changed ) {
			update_option( self::MODELS_OPTION, $existing );
		}
	}

	/**
	 * 清洗字符串列表（用于 capabilities）。
	 *
	 * @param mixed $value 输入值。
	 * @return list<string> 清洗后的列表。
	 */
	private static function sanitizeStringList( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $item ) {
			if ( is_string( $item ) && '' !== $item ) {
				$result[] = sanitize_key( $item );
			}
		}

		return array_values( array_unique( $result ) );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
