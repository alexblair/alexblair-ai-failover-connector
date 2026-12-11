<?php

/**
 * 多账号存储层。
 *
 * 设计要点：
 * 1) 账号按数组顺序保存，顺序即优先级；
 * 2) 旧版本的单账号设置自动迁移成 default 账号，旧 option 继续作为主账号镜像，
 *    这样核心「设置 → 连接器」卡片与已有站点都不受影响；
 * 3) API Key 用 KeyVault 加密（有 WP_SECRETS_KEY 时），空值/掩码输入保持原值；
 * 4) 只保存“哪个账号提供哪些模型”的稀疏成员表，不复制整份模型元数据；
 * 5) 健康状态独立存放，路由时用于熔断冷却。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

use AlexBlair\AiFailoverConnector\Support\PatchContext;
use AlexBlair\AiFailoverConnector\Support\PresetHeaders;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;
use AlexBlair\AiFailoverConnector\Patches\Registry;

/**
 * 账号访问器（全部静态方法）。
 */
final class Accounts {

	/** 账号列表 option。 */
	public const OPTION = 'alexblair_ai_failover_accounts';

	/** 账号模型成员表 option。 */
	public const MODELS_OPTION = 'alexblair_ai_failover_account_models';

	/** 账号健康状态 option。 */
	public const HEALTH_OPTION = 'alexblair_ai_failover_account_health';

	/** 迁移版本 option。 */
	public const VERSION_OPTION = 'alexblair_ai_failover_accounts_version';

	/** 当前数据版本。 */
	public const VERSION = '2';

	/** 迁移生成的主账号 ID。 */
	public const DEFAULT_ID = 'default';

	/** 最多账号数，避免误操作把后台撑爆。 */
	public const MAX_ACCOUNTS = 20;

	/** 账号 ID 前缀。 */
	private const ID_PREFIX = 'acct_';

	/** 旧版单账号 option（保留为主账号镜像）。 */
	private const LEGACY_BASE_URL     = 'alexblair_ai_failover_base_url';
	private const LEGACY_HEADERS      = 'alexblair_ai_failover_headers';
	private const LEGACY_TIMEOUT      = 'alexblair_ai_failover_timeout';
	private const LEGACY_SSL          = 'alexblair_ai_failover_sslverify';
	private const LEGACY_PRESET       = 'alexblair_ai_failover_preset';
	private const LEGACY_NAME         = 'alexblair_ai_failover_display_name';
	private const LEGACY_MANUAL       = 'alexblair_ai_failover_manual_models';
	private const CONNECTOR_KEY       = 'connectors_ai_alexblair_ai_failover_api_key';
	private const LEGACY_MODEL_MODE   = 'alexblair_ai_failover_model_mode';

	/** 默认展示名（与插件名一致）。 */
	private const DEFAULT_NAME = 'AlexBlair AI Failover Connector';

	/** 请求内缓存。 */
	private static $cache = null;

	/** 防止镜像写入触发同步过滤器造成递归。 */
	private static $syncing = false;

	/** 防止重复迁移。 */
	private static $migrating = false;

	/**
	 * 返回全部账号（已解密、已规范化）。
	 *
	 * @return array<int,array<string,mixed>> 账号列表，顺序即优先级。
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		self::maybeMigrate();

		$accounts = array();
		foreach ( self::rawAll() as $row ) {
			$account = self::hydrate( $row, count( $accounts ) );
			if ( null !== $account ) {
				$accounts[] = $account;
			}
		}

		self::$cache = $accounts;

		return $accounts;
	}

	/**
	 * 立即执行旧版单账号迁移（插件加载时调用）。
	 *
	 * @return void
	 */
	public static function migrate(): void {
		self::maybeMigrate();
	}

	/**
	 * 只返回启用的账号。
	 *
	 * @return array<int,array<string,mixed>> 启用账号列表。
	 */
	public static function enabled(): array {
		$result = array();
		foreach ( self::all() as $account ) {
			if ( ! empty( $account['enabled'] ) ) {
				$result[] = $account;
			}
		}

		return $result;
	}

	/**
	 * 按 ID 读取账号。
	 *
	 * @param string $id 账号 ID。
	 * @return array<string,mixed>|null 账号；不存在返回 null。
	 */
	public static function get( string $id ): ?array {
		foreach ( self::all() as $account ) {
			if ( $id === $account['id'] ) {
				return $account;
			}
		}

		return null;
	}

	/**
	 * 账号展示名。
	 *
	 * @param string $id 账号 ID。
	 * @return string 展示名；不存在返回 ID。
	 */
	public static function label( string $id ): string {
		$account = self::get( $id );

		return null !== $account ? (string) $account['label'] : $id;
	}

	/**
	 * 主账号：第一个启用的账号；全部停用时返回第一个。
	 *
	 * @return array<string,mixed>|null 主账号；没有账号返回 null。
	 */
	public static function primary(): ?array {
		$all = self::all();
		foreach ( $all as $account ) {
			if ( ! empty( $account['enabled'] ) ) {
				return $account;
			}
		}

		return isset( $all[0] ) ? $all[0] : null;
	}

	/**
	 * 主账号 ID。
	 *
	 * @return string 主账号 ID；没有账号返回空字符串。
	 */
	public static function primaryId(): string {
		$primary = self::primary();

		return null !== $primary ? (string) $primary['id'] : '';
	}

	/**
	 * 账号使用的协议（预设优先）。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return string openai|anthropic。
	 */
	public static function protocol( array $account ): string {
		$preset = ProviderPresets::get( (string) ( $account['preset'] ?? '' ) );
		if ( null !== $preset && isset( $preset['protocol'] ) ) {
			return 'anthropic' === $preset['protocol'] ? 'anthropic' : 'openai';
		}

		return 'anthropic' === (string) ( $account['protocol'] ?? '' ) ? 'anthropic' : 'openai';
	}

	/**
	 * 该账号的原始自定义请求头（不含预设头）。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return array<string,string> 自定义头。
	 */
	public static function customHeaders( array $account ): array {
		$headers = isset( $account['headers'] ) && is_array( $account['headers'] ) ? $account['headers'] : array();

		return self::sanitizeHeaderMap( $headers );
	}

	/**
	 * 该账号最终会发送的请求头（预设头 + 自定义头 + 补丁模块）。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @param string              $modelId 当前模型 ID（补丁上下文用）。
	 * @return array<string,string> 请求头。
	 */
	public static function headers( array $account, string $modelId = '' ): array {
		$preset   = (string) ( $account['preset'] ?? '' );
		$custom   = self::customHeaders( $account );
		$apiKey   = (string) ( $account['api_key'] ?? '' );
		$baseUrl  = (string) ( $account['base_url'] ?? '' );
		$headers  = PresetHeaders::forPreset( $preset, $custom, $apiKey );
		$context  = PatchContext::for( $preset, $modelId, $baseUrl, $apiKey );

		return Registry::applyHeaders( $headers, $context );
	}

	/**
	 * 页面展示用的脱敏 Key。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return string 掩码。
	 */
	public static function maskedKey( array $account ): string {
		return KeyVault::mask( (string) ( $account['api_key'] ?? '' ) );
	}

	/**
	 * 该账号是否有 Key。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return bool 有 Key 返回 true。
	 */
	public static function hasKey( array $account ): bool {
		return '' !== (string) ( $account['api_key'] ?? '' );
	}

	/**
	 * 组装探测/请求参数。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return array{base_url:string,api_key:string,headers:array<string,string>,timeout:int,sslverify:bool,protocol:string}
	 */
	public static function connectionArgs( array $account ): array {
		return array(
			'base_url'  => (string) ( $account['base_url'] ?? '' ),
			'api_key'   => (string) ( $account['api_key'] ?? '' ),
			'headers'   => self::headers( $account ),
			'timeout'   => (int) ( $account['timeout'] ?? 20 ),
			'sslverify' => ! empty( $account['sslverify'] ),
			'protocol'  => self::protocol( $account ),
		);
	}

	/**
	 * 哪些账号提供某个模型（按优先级排序）。
	 *
	 * @param string $modelId     模型 ID。
	 * @param bool   $enabledOnly 只算启用账号。
	 * @return list<string> 账号 ID 列表。
	 */
	public static function accountIdsForModel( string $modelId, bool $enabledOnly = true ): array {
		$map  = self::modelsMap();
		$mode = (string) get_option( self::LEGACY_MODEL_MODE, 'api' );
		$ids  = array();

		foreach ( self::all() as $account ) {
			$id = (string) $account['id'];
			if ( $enabledOnly && empty( $account['enabled'] ) ) {
				continue;
			}

			$found = isset( $map[ $id ]['models'][ $modelId ] );

			// 手动模型模式：账号自己声明的模型列表优先，不必等检测。
			if ( ! $found && 'manual' === $mode ) {
				$found = in_array( $modelId, self::manualModelIds( $account ), true );
			}

			if ( $found ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * 某账号的模型 ID 列表。
	 *
	 * @param string $accountId 账号 ID。
	 * @return list<string> 模型 ID。
	 */
	public static function modelIdsForAccount( string $accountId ): array {
		$map = self::modelsMap();
		if ( ! isset( $map[ $accountId ]['models'] ) || ! is_array( $map[ $accountId ]['models'] ) ) {
			return array();
		}

		return array_keys( $map[ $accountId ]['models'] );
	}

	/**
	 * 某账号最近一次检测时间。
	 *
	 * @param string $accountId 账号 ID。
	 * @return int Unix 时间戳；未检测返回 0。
	 */
	public static function lastDetect( string $accountId ): int {
		$map = self::modelsMap();

		return isset( $map[ $accountId ]['detected_at'] ) ? absint( $map[ $accountId ]['detected_at'] ) : 0;
	}

	/**
	 * 保存某账号的模型成员表。
	 *
	 * @param string   $accountId  账号 ID。
	 * @param string[] $modelIds   模型 ID 列表。
	 * @param int|null $detectedAt 检测时间；null 表示使用当前时间。
	 * @return void
	 */
	public static function saveAccountModels( string $accountId, array $modelIds, ?int $detectedAt = null ): void {
		$map = self::modelsMap();
		$keyed = array();
		foreach ( $modelIds as $modelId ) {
			if ( is_string( $modelId ) && '' !== $modelId ) {
				$keyed[ $modelId ] = 1;
			}
		}

		$previous = isset( $map[ $accountId ]['models'] ) && is_array( $map[ $accountId ]['models'] ) ? $map[ $accountId ]['models'] : array();
		ksort( $previous );
		ksort( $keyed );

		$map[ $accountId ] = array(
			'models'      => $keyed,
			'detected_at' => $previous === $keyed && isset( $map[ $accountId ]['detected_at'] )
				? absint( $map[ $accountId ]['detected_at'] )
				: ( null === $detectedAt ? time() : $detectedAt ),
		);

		update_option( self::MODELS_OPTION, $map );
	}

	/**
	 * 整体替换成员表（模型目录聚合时使用）。
	 *
	 * @param array<string,array<string,mixed>> $map 成员表。
	 * @return void
	 */
	public static function replaceModelsMap( array $map ): void {
		$clean = array();
		foreach ( $map as $id => $row ) {
			if ( ! is_string( $id ) || '' === $id || ! is_array( $row ) ) {
				continue;
			}
			$models = isset( $row['models'] ) && is_array( $row['models'] ) ? $row['models'] : array();
			$keyed  = array();
			foreach ( array_keys( $models ) as $modelId ) {
				if ( is_string( $modelId ) && '' !== $modelId ) {
					$keyed[ $modelId ] = 1;
				}
			}
			$clean[ $id ] = array(
				'models'      => $keyed,
				'detected_at' => absint( $row['detected_at'] ?? 0 ),
			);
		}

		update_option( self::MODELS_OPTION, $clean );
	}

	/**
	 * 账号配置指纹：端点/预设/协议/Key/启用状态任一变化都会换 key。
	 *
	 * @return string 指纹。
	 */
	public static function fingerprint(): string {
		$parts = array();
		foreach ( self::all() as $account ) {
			$parts[] = array(
				'id'       => (string) $account['id'],
				'base_url' => (string) $account['base_url'],
				'preset'   => (string) $account['preset'],
				'protocol' => self::protocol( $account ),
				'enabled'  => ! empty( $account['enabled'] ),
				'key_hash' => '' !== (string) $account['api_key'] ? md5( (string) $account['api_key'] ) : '',
				'models'   => self::lastDetect( (string) $account['id'] ),
			);
		}

		return md5( (string) json_encode( $parts ) );
	}

	/**
	 * 读取成员表。
	 *
	 * @return array<string,array<string,mixed>> 成员表。
	 */
	public static function modelsMap(): array {
		$value = get_option( self::MODELS_OPTION, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * 清除健康状态（界面「清除冷却」按钮 / WP-CLI 用）。
	 *
	 * @param string|null $accountId 账号 ID；null 表示清空全部。
	 * @return void
	 */
	public static function resetHealth( ?string $accountId = null ): void {
		if ( null === $accountId ) {
			delete_option( self::HEALTH_OPTION );
			return;
		}

		$health = self::healthAll();
		if ( isset( $health[ $accountId ] ) ) {
			unset( $health[ $accountId ] );
			update_option( self::HEALTH_OPTION, $health );
		}
	}

	/**
	 * 账号健康状态。
	 *
	 * @param string $accountId 账号 ID。
	 * @return array<string,mixed> 健康状态。
	 */
	public static function health( string $accountId ): array {
		$all = get_option( self::HEALTH_OPTION, array() );

		return is_array( $all ) && isset( $all[ $accountId ] ) && is_array( $all[ $accountId ] )
			? $all[ $accountId ]
			: array();
	}

	/**
	 * 是否处于冷却期。
	 *
	 * @param string $accountId 账号 ID。
	 * @return bool 冷却中返回 true。
	 */
	public static function isCoolingDown( string $accountId ): bool {
		$health = self::health( $accountId );

		return isset( $health['fail_until'] ) && absint( $health['fail_until'] ) > time();
	}

	/**
	 * 冷却剩余秒数。
	 *
	 * @param string $accountId 账号 ID。
	 * @return int 剩余秒数；未冷却返回 0。
	 */
	public static function cooldownRemaining( string $accountId ): int {
		$health = self::health( $accountId );
		$until  = isset( $health['fail_until'] ) ? absint( $health['fail_until'] ) : 0;

		return max( 0, $until - time() );
	}

	/**
	 * 记录一次成功。
	 *
	 * @param string $accountId 账号 ID。
	 * @param int    $status    HTTP 状态码。
	 * @return void
	 */
	public static function markSuccess( string $accountId, int $status = 200 ): void {
		$all = self::healthAll();
		$all[ $accountId ] = array(
			'fail_until'    => 0,
			'last_error'    => '',
			'last_error_at' => 0,
			'last_status'   => $status,
			'last_ok'       => time(),
			'failures'      => 0,
		);

		update_option( self::HEALTH_OPTION, $all );
	}

	/**
	 * 记录一次失败，并按错误类型设置冷却时间。
	 *
	 * @param string $accountId 账号 ID。
	 * @param int    $status    HTTP 状态码；0 表示网络错误。
	 * @param string $message   错误摘要（不得包含 Key）。
	 * @param int    $cooldown  全局冷却秒数。
	 * @return void
	 */
	public static function markFailure( string $accountId, int $status, string $message, int $cooldown = 60 ): void {
		$all    = self::healthAll();
		$health = isset( $all[ $accountId ] ) && is_array( $all[ $accountId ] ) ? $all[ $accountId ] : array();

		$seconds = max( 0, $cooldown );
		if ( 401 === $status || 403 === $status ) {
			$seconds = max( $seconds, 600 );
		} elseif ( 429 === $status ) {
			$seconds = max( $seconds, 60 );
		}

		$health['fail_until']    = 0 === $seconds ? 0 : time() + $seconds;
		$health['last_error']    = self::excerpt( $message );
		$health['last_error_at'] = time();
		$health['last_status']   = $status;
		$health['failures']      = absint( $health['failures'] ?? 0 ) + 1;

		$all[ $accountId ] = $health;
		update_option( self::HEALTH_OPTION, $all );
	}

	/**
	 * 保存表单提交的账号列表（顺序即优先级）。
	 *
	 * @param array<int,array<string,mixed>> $rows 表单行。
	 * @return array<int,array<string,mixed>> 保存后的账号。
	 */
	public static function saveFromInput( array $rows ): array {
		$existing = self::rawAll();
		$byId     = array();
		foreach ( $existing as $row ) {
			if ( isset( $row['id'] ) ) {
				$byId[ (string) $row['id'] ] = $row;
			}
		}

		$saved   = array();
		$usedIds = array();
		$index   = 0;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $saved ) >= self::MAX_ACCOUNTS ) {
				continue;
			}

			$account = self::normalizeRow( $row, $index, $byId, $usedIds );
			if ( null === $account ) {
				continue;
			}

			$usedIds[ (string) $account['id'] ] = true;
			$saved[] = $account;
			++$index;
		}

		update_option( self::OPTION, $saved );
		self::$cache = null;
		self::pruneOrphans( $saved );

		// 端点/预设/协议变化的账号：旧成员表与健康状态立即失效。
		foreach ( $saved as $row ) {
			$old = isset( $byId[ (string) $row['id'] ] ) ? $byId[ (string) $row['id'] ] : array();
			if ( (string) ( $old['base_url'] ?? '' ) !== (string) $row['base_url']
				|| (string) ( $old['preset'] ?? '' ) !== (string) $row['preset']
				|| (string) ( $old['protocol'] ?? '' ) !== (string) $row['protocol'] ) {
				self::clearAccountState( (string) $row['id'] );
			} elseif ( KeyVault::decrypt( (string) ( $old['api_key'] ?? '' ) ) !== KeyVault::decrypt( (string) $row['api_key'] ) ) {
				self::clearAccountHealth( (string) $row['id'] );
			}
		}

		if ( empty( $saved ) ) {
			// 用户删除了全部账号：清空旧镜像，避免连接器卡片还显示一个不存在的连接。
			self::clearLegacy();
		} else {
			$primary = self::primary();
			if ( null !== $primary ) {
				self::mirrorLegacy( $primary );
			}
		}

		return self::all();
	}

	/**
	 * 新增或更新单个账号（AJAX 测试/检测前自动保存用）。
	 *
	 * @param array<string,mixed> $row 表单行。
	 * @return array<string,mixed>|null 保存后的账号。
	 */
	public static function upsertFromInput( array $row ): ?array {
		$existing = self::rawAll();
		$byId     = array();
		foreach ( $existing as $item ) {
			if ( isset( $item['id'] ) ) {
				$byId[ (string) $item['id'] ] = $item;
			}
		}

		$id = isset( $row['id'] ) ? sanitize_key( (string) wp_unslash( (string) $row['id'] ) ) : '';
		$account = self::normalizeRow( $row, count( $existing ), $byId, array() );
		if ( null === $account ) {
			return null;
		}

		$old             = isset( $byId[ (string) $account['id'] ] ) ? $byId[ (string) $account['id'] ] : array();
		$endpointChanged = (string) ( $old['base_url'] ?? '' ) !== (string) $account['base_url']
			|| (string) ( $old['preset'] ?? '' ) !== (string) $account['preset']
			|| (string) ( $old['protocol'] ?? '' ) !== (string) $account['protocol'];
		$keyChanged      = KeyVault::decrypt( (string) ( $old['api_key'] ?? '' ) ) !== KeyVault::decrypt( (string) $account['api_key'] );

		$found = false;
		foreach ( $existing as $index => $item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === (string) $account['id'] ) {
				$existing[ $index ] = $account;
				$found              = true;
				break;
			}
		}

		if ( ! $found ) {
			if ( count( $existing ) >= self::MAX_ACCOUNTS ) {
				return null;
			}
			$existing[] = $account;
		}

		update_option( self::OPTION, array_values( $existing ) );
		self::$cache = null;

		if ( $endpointChanged ) {
			self::clearAccountState( (string) $account['id'] );
		} elseif ( $keyChanged ) {
			self::clearAccountHealth( (string) $account['id'] );
		}

		if ( '' === $id && isset( $account['id'] ) ) {
			$id = (string) $account['id'];
		}

		$primary = self::primary();
		if ( null !== $primary && $primary['id'] === $id ) {
			self::mirrorLegacy( $primary );
		}

		return self::get( (string) $account['id'] );
	}

	/**
	 * 更新主账号的单个字段（用于核心连接器卡片同步）。
	 *
	 * @param string $field 字段名。
	 * @param mixed  $value 新值。
	 * @return void
	 */
	public static function updatePrimaryField( string $field, $value ): void {
		$rows = self::rawAll();
		if ( empty( $rows ) ) {
			return;
		}

		$index = 0;
		foreach ( $rows as $i => $row ) {
			if ( ! empty( $row['enabled'] ) ) {
				$index = $i;
				break;
			}
		}

		$row = isset( $rows[ $index ] ) && is_array( $rows[ $index ] ) ? $rows[ $index ] : array();
		$id  = (string) ( $row['id'] ?? self::DEFAULT_ID );

		$oldValue = $row[ $field ] ?? null;

		if ( 'api_key' === $field ) {
			$row[ $field ] = KeyVault::encrypt( (string) $value );
		} elseif ( 'headers' === $field ) {
			$row[ $field ] = self::sanitizeHeaderMap( is_array( $value ) ? $value : array() );
		} elseif ( 'timeout' === $field ) {
			$row[ $field ] = min( 120, max( 5, absint( $value ) ) );
		} elseif ( 'sslverify' === $field || 'enabled' === $field ) {
			$row[ $field ] = ! empty( $value );
		} elseif ( 'base_url' === $field ) {
			$row[ $field ] = rtrim( (string) $value, '/' );
		} elseif ( 'preset' === $field ) {
			$row[ $field ] = sanitize_key( (string) $value );
			$preset        = ProviderPresets::get( (string) $row[ $field ] );
			if ( null !== $preset ) {
				$row['protocol'] = 'anthropic' === $preset['protocol'] ? 'anthropic' : 'openai';
			}
		} else {
			$row[ $field ] = $value;
		}

		$rows[ $index ] = $row;
		update_option( self::OPTION, array_values( $rows ) );
		self::$cache = null;

		// Key 变更后清除健康状态，让用户修正 Key 后立即重新参与路由。
		if ( 'api_key' === $field && KeyVault::decrypt( (string) $oldValue ) !== (string) $value ) {
			self::clearAccountHealth( $id );
		}

		// 只有端点/预设/协议真的变了，旧模型成员表与健康状态才失效。
		$changed = false;
		if ( in_array( $field, array( 'base_url', 'preset', 'protocol' ), true ) ) {
			$changed = (string) $oldValue !== (string) ( $row[ $field ] ?? '' );
		}

		if ( $changed ) {
			$map = self::modelsMap();
			unset( $map[ $id ] );
			update_option( self::MODELS_OPTION, $map );

			$health = self::healthAll();
			unset( $health[ $id ] );
			update_option( self::HEALTH_OPTION, $health );
		}
	}

	/**
	 * 清除某账号的健康状态（只用于 Key 变更，不丢模型成员表）。
	 *
	 * 用户修正失效 Key 后应立即重新参与路由，而不是继续等 10 分钟冷却。
	 *
	 * @param string $accountId 账号 ID。
	 * @return void
	 */
	private static function clearAccountHealth( string $accountId ): void {
		$health = self::healthAll();
		if ( isset( $health[ $accountId ] ) ) {
			unset( $health[ $accountId ] );
			update_option( self::HEALTH_OPTION, $health );
		}
	}

	/**
	 * 清除某账号的模型成员表与健康状态。
	 *
	 * @param string $accountId 账号 ID。
	 * @return void
	 */
	private static function clearAccountState( string $accountId ): void {
		$map = self::modelsMap();
		if ( isset( $map[ $accountId ] ) ) {
			unset( $map[ $accountId ] );
			update_option( self::MODELS_OPTION, $map );
		}

		$health = self::healthAll();
		if ( isset( $health[ $accountId ] ) ) {
			unset( $health[ $accountId ] );
			update_option( self::HEALTH_OPTION, $health );
		}
	}

	/**
	 * 清空旧版单账号镜像（用户删除全部账号时）。
	 *
	 * @return void
	 */
	private static function clearLegacy(): void {
		self::$syncing = true;

		update_option( self::LEGACY_BASE_URL, '' );
		update_option( self::LEGACY_HEADERS, array() );
		update_option( self::LEGACY_TIMEOUT, 20 );
		update_option( self::LEGACY_SSL, '1' );
		update_option( self::LEGACY_PRESET, '' );
		update_option( self::LEGACY_NAME, self::DEFAULT_NAME );
		update_option( self::LEGACY_MANUAL, '' );
		update_option( self::CONNECTOR_KEY, '' );

		self::$syncing = false;
	}

	/**
	 * 把主账号镜像到旧 option，保持核心连接器卡片可用。
	 *
	 * @param array<string,mixed> $account 主账号。
	 * @return void
	 */
	public static function mirrorLegacy( array $account ): void {
		self::$syncing = true;

		update_option( self::LEGACY_BASE_URL, (string) $account['base_url'] );
		update_option( self::LEGACY_HEADERS, self::customHeaders( $account ) );
		update_option( self::LEGACY_TIMEOUT, (int) $account['timeout'] );
		update_option( self::LEGACY_SSL, ! empty( $account['sslverify'] ) ? '1' : '0' );
		update_option( self::LEGACY_PRESET, (string) $account['preset'] );
		update_option( self::LEGACY_NAME, (string) $account['label'] );
		update_option( self::LEGACY_MANUAL, (string) $account['manual_models'] );

		// Key 解密失败时不要用空值覆盖核心 Connector 里仍然可用的凭据。
		if ( empty( $account['key_unreadable'] ) ) {
			update_option( self::CONNECTOR_KEY, (string) $account['api_key'] );
		}

		self::$syncing = false;
	}

	/**
	 * 核心连接器卡片写入 base URL 时同步主账号。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值（不改变 WordPress 的保存行为）。
	 */
	public static function syncBaseUrl( $value ) {
		if ( ! self::$syncing ) {
			self::updatePrimaryField( 'base_url', esc_url_raw( (string) $value ) );
		}

		return $value;
	}

	/**
	 * 核心连接器卡片写入 API Key 时同步主账号。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncApiKey( $value ) {
		if ( ! self::$syncing && is_string( $value ) ) {
			self::updatePrimaryField( 'api_key', $value );
		}

		return $value;
	}

	/**
	 * 同步请求头。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncHeaders( $value ) {
		if ( ! self::$syncing && is_array( $value ) ) {
			self::updatePrimaryField( 'headers', $value );
		}

		return $value;
	}

	/**
	 * 同步超时。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncTimeout( $value ) {
		if ( ! self::$syncing ) {
			self::updatePrimaryField( 'timeout', absint( $value ) );
		}

		return $value;
	}

	/**
	 * 同步 SSL 校验开关。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncSslVerify( $value ) {
		if ( ! self::$syncing ) {
			self::updatePrimaryField( 'sslverify', ! empty( $value ) );
		}

		return $value;
	}

	/**
	 * 同步预设。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncPreset( $value ) {
		if ( ! self::$syncing ) {
			self::updatePrimaryField( 'preset', sanitize_key( (string) $value ) );
		}

		return $value;
	}

	/**
	 * 同步展示名。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncDisplayName( $value ) {
		if ( ! self::$syncing ) {
			$label = sanitize_text_field( (string) $value );
			self::updatePrimaryField( 'label', '' !== $label ? $label : self::DEFAULT_NAME );
		}

		return $value;
	}

	/**
	 * 同步手动模型列表。
	 *
	 * @param mixed $value 新值。
	 * @return mixed 原值。
	 */
	public static function syncManualModels( $value ) {
		if ( ! self::$syncing ) {
			self::updatePrimaryField( 'manual_models', sanitize_text_field( (string) $value ) );
		}

		return $value;
	}

	/**
	 * 按 URL 找到对应账号（用于 SSL 等请求参数）。
	 *
	 * @param string $url 请求 URL。
	 * @return array<string,mixed>|null 账号。
	 */
	public static function accountForUrl( string $url ): ?array {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? 'https' ) );
		$host   = strtolower( (string) $parts['host'] );
		$port   = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );

		foreach ( self::all() as $account ) {
			$base = wp_parse_url( (string) $account['base_url'] );
			if ( ! is_array( $base ) || empty( $base['host'] ) ) {
				continue;
			}
			$baseScheme = strtolower( (string) ( $base['scheme'] ?? 'https' ) );
			$basePort   = (int) ( $base['port'] ?? ( 'https' === $baseScheme ? 443 : 80 ) );

			if ( $baseScheme === $scheme
				&& strtolower( (string) $base['host'] ) === $host
				&& $basePort === $port ) {
				return $account;
			}
		}

		return null;
	}

	/**
	 * 是否为任一已配置账号的主机。
	 *
	 * @param string $host 主机名。
	 * @return bool 匹配返回 true。
	 */
	public static function allowsHost( string $host ): bool {
		$host = strtolower( $host );
		foreach ( self::all() as $account ) {
			$parts = wp_parse_url( (string) $account['base_url'] );
			if ( is_array( $parts ) && ! empty( $parts['host'] ) && strtolower( (string) $parts['host'] ) === $host ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 是否为任一已配置账号的主机+端口组合。
	 *
	 * @param string $host 主机名。
	 * @param int    $port 端口。
	 * @return bool 匹配返回 true。
	 */
	public static function allowsPort( string $host, int $port ): bool {
		$host = strtolower( $host );
		foreach ( self::all() as $account ) {
			$parts = wp_parse_url( (string) $account['base_url'] );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				continue;
			}
			$scheme = strtolower( (string) ( $parts['scheme'] ?? 'https' ) );
			$basePort = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
			if ( strtolower( (string) $parts['host'] ) === $host && $basePort === $port ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 按 URL 的 origin 应用账号级 SSL 设置。
	 *
	 * @param array<string,mixed> $args 请求参数。
	 * @param string              $url  请求 URL。
	 * @return array<string,mixed> 处理后的参数。
	 */
	public static function applyHttpArgs( array $args, string $url ): array {
		$account = self::accountForUrl( $url );
		if ( null !== $account ) {
			$args['sslverify'] = ! empty( $account['sslverify'] );
		}

		return $args;
	}

	/**
	 * 注册与 WordPress 核心选项的同步过滤器。
	 *
	 * @return void
	 */
	public static function registerHooks(): void {
		add_filter( 'pre_update_option_' . self::LEGACY_BASE_URL, array( self::class, 'syncBaseUrl' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::CONNECTOR_KEY, array( self::class, 'syncApiKey' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_HEADERS, array( self::class, 'syncHeaders' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_TIMEOUT, array( self::class, 'syncTimeout' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_SSL, array( self::class, 'syncSslVerify' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_PRESET, array( self::class, 'syncPreset' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_NAME, array( self::class, 'syncDisplayName' ), 5, 1 );
		add_filter( 'pre_update_option_' . self::LEGACY_MANUAL, array( self::class, 'syncManualModels' ), 5, 1 );
		add_filter( 'http_request_args', array( self::class, 'applyHttpArgs' ), 10, 2 );
	}

	/**
	 * 读取原始账号行（Key 仍为密文）。
	 *
	 * @return array<int,array<string,mixed>> 原始行。
	 */
	private static function rawAll(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}

		$rows = array();
		foreach ( $value as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) && '' !== (string) $row['id'] ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * 把原始行转成运行时账号（解密 Key、补默认值）。
	 *
	 * @param array<string,mixed> $row   原始行。
	 * @param int                 $index 序号。
	 * @return array<string,mixed>|null 账号。
	 */
	private static function hydrate( array $row, int $index ): ?array {
		$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
		if ( '' === $id ) {
			return null;
		}

		$storedKey = isset( $row['api_key'] ) ? (string) $row['api_key'] : '';
		$plainKey  = KeyVault::decrypt( $storedKey );

		return array(
			'id'            => $id,
			'label'         => isset( $row['label'] ) && '' !== (string) $row['label'] ? (string) $row['label'] : self::DEFAULT_NAME,
			'preset'        => isset( $row['preset'] ) ? sanitize_key( (string) $row['preset'] ) : '',
			'protocol'      => self::protocol( $row ),
			'base_url'      => isset( $row['base_url'] ) ? rtrim( (string) $row['base_url'], '/' ) : '',
			'api_key'       => $plainKey,
			'key_unreadable' => '' !== $storedKey && '' === $plainKey,
			'headers'       => self::sanitizeHeaderMap( isset( $row['headers'] ) && is_array( $row['headers'] ) ? $row['headers'] : array() ),
			'timeout'       => isset( $row['timeout'] ) ? min( 120, max( 5, absint( $row['timeout'] ) ) ) : 20,
			'connect_timeout' => isset( $row['connect_timeout'] ) ? min( 120, max( 0, (int) $row['connect_timeout'] ) ) : 0,
			'sslverify'     => ! isset( $row['sslverify'] ) || ! empty( $row['sslverify'] ),
			'enabled'       => ! isset( $row['enabled'] ) || ! empty( $row['enabled'] ),
			'weight'        => isset( $row['weight'] ) ? min( 10, max( 1, absint( $row['weight'] ) ) ) : 1,
			'cost'          => isset( $row['cost'] ) ? max( 0.0, (float) $row['cost'] ) : 1.0,
			'manual_models' => isset( $row['manual_models'] ) ? (string) $row['manual_models'] : '',
			'last_detect'   => absint( $row['last_detect'] ?? 0 ),
		);
	}

	/**
	 * 规范化一行表单输入。
	 *
	 * @param array<string,mixed>                 $row      表单行。
	 * @param int                                 $index    新账号序号。
	 * @param array<string,array<string,mixed>>   $existing 现有原始行，按 ID 索引。
	 * @param array<string,bool>                  $usedIds  本轮已使用的 ID。
	 * @return array<string,mixed>|null 原始行（Key 已加密）。
	 */
	private static function normalizeRow( array $row, int $index, array $existing, array $usedIds ): ?array {
		$inputId = isset( $row['id'] ) ? sanitize_key( (string) wp_unslash( (string) $row['id'] ) ) : '';
		$old     = '' !== $inputId && isset( $existing[ $inputId ] ) ? $existing[ $inputId ] : array();

		$id = $inputId;
		// 空 ID（新增）或重复 ID（同一行被提交两次）都重新生成，保证成员表与健康状态不会串号。
		if ( '' === $id || isset( $usedIds[ $id ] ) ) {
			$id = self::generateId( $usedIds );
		}
		if ( '' === $id ) {
			return null;
		}

		$preset = array_key_exists( 'preset', $row )
			? sanitize_key( (string) wp_unslash( (string) $row['preset'] ) )
			: (string) ( $old['preset'] ?? '' );

		$presetData = ProviderPresets::get( $preset );

		$label = array_key_exists( 'label', $row )
			? sanitize_text_field( wp_unslash( (string) $row['label'] ) )
			: (string) ( $old['label'] ?? '' );
		if ( '' === $label && null !== $presetData ) {
			$label = (string) $presetData['name'];
		}
		if ( '' === $label ) {
			$label = sprintf( 'Account %d', $index + 1 );
		}

		$baseUrl = array_key_exists( 'base_url', $row )
			? esc_url_raw( trim( wp_unslash( (string) $row['base_url'] ) ) )
			: (string) ( $old['base_url'] ?? '' );
		$baseUrl = rtrim( $baseUrl, '/' );
		if ( '' !== $baseUrl && ! preg_match( '#^https?://#i', $baseUrl ) ) {
			$baseUrl = '';
		}
		if ( '' === $baseUrl && null !== $presetData && '' !== (string) $presetData['base_url'] ) {
			$baseUrl = rtrim( (string) $presetData['base_url'], '/' );
		}

		$protocol = array_key_exists( 'protocol', $row )
			? sanitize_key( (string) wp_unslash( (string) $row['protocol'] ) )
			: (string) ( $old['protocol'] ?? '' );
		if ( null !== $presetData ) {
			$protocol = 'anthropic' === $presetData['protocol'] ? 'anthropic' : 'openai';
		}
		$protocol = 'anthropic' === $protocol ? 'anthropic' : 'openai';

		$storedKey = isset( $old['api_key'] ) ? (string) $old['api_key'] : '';
		$inputKey  = array_key_exists( 'api_key', $row ) ? trim( (string) wp_unslash( (string) $row['api_key'] ) ) : '';
		// 空值或掩码表示沿用旧 Key，避免密码框把密钥清空。
		$masked = '' === $inputKey || 1 === preg_match( '/^\x{2022}/u', $inputKey );
		$key    = $masked ? $storedKey : KeyVault::encrypt( $inputKey );

		$headers = array_key_exists( 'headers', $row )
			? self::sanitizeHeadersInput( $row['headers'] )
			: ( isset( $old['headers'] ) && is_array( $old['headers'] ) ? self::sanitizeHeaderMap( $old['headers'] ) : array() );

		$timeout = array_key_exists( 'timeout', $row )
			? min( 120, max( 5, absint( $row['timeout'] ) ) )
			: ( isset( $old['timeout'] ) ? min( 120, max( 5, absint( $old['timeout'] ) ) ) : 20 );

		$connectTimeout = array_key_exists( 'connect_timeout', $row )
			? min( 120, max( 0, (int) wp_unslash( (string) $row['connect_timeout'] ) ) )
			: ( isset( $old['connect_timeout'] ) ? min( 120, max( 0, (int) $old['connect_timeout'] ) ) : 0 );

		$sslverify = array_key_exists( 'sslverify', $row )
			? ! empty( $row['sslverify'] )
			: ( ! isset( $old['sslverify'] ) || ! empty( $old['sslverify'] ) );

		// enabled 缺省时保留旧值；新账号默认启用。
		$enabled = array_key_exists( 'enabled', $row )
			? ! empty( $row['enabled'] )
			: ( ! isset( $old['enabled'] ) || ! empty( $old['enabled'] ) );

		$weight = array_key_exists( 'weight', $row )
			? min( 10, max( 1, absint( $row['weight'] ) ) )
			: ( isset( $old['weight'] ) ? min( 10, max( 1, absint( $old['weight'] ) ) ) : 1 );

		$cost = array_key_exists( 'cost', $row )
			? max( 0.0, (float) $row['cost'] )
			: ( isset( $old['cost'] ) ? max( 0.0, (float) $old['cost'] ) : 1.0 );

		$manual = array_key_exists( 'manual_models', $row )
			? sanitize_text_field( wp_unslash( (string) $row['manual_models'] ) )
			: (string) ( $old['manual_models'] ?? '' );
		if ( '' === $manual && null !== $presetData && ! empty( $presetData['models'] ) && is_array( $presetData['models'] ) ) {
			$manual = implode( ', ', array_map( 'strval', $presetData['models'] ) );
		}

		return array(
			'id'            => $id,
			'label'         => $label,
			'preset'        => $preset,
			'protocol'      => $protocol,
			'base_url'      => $baseUrl,
			'api_key'       => $key,
			'headers'       => $headers,
			'timeout'       => $timeout,
			'connect_timeout' => $connectTimeout,
			'sslverify'     => $sslverify,
			'enabled'       => $enabled,
			'weight'        => $weight,
			'cost'          => $cost,
			'manual_models' => $manual,
			'last_detect'   => absint( $old['last_detect'] ?? 0 ),
		);
	}

	/**
	 * 生成不重复的账号 ID。
	 *
	 * @param array<string,bool> $usedIds 已用 ID。
	 * @return string 新 ID。
	 */
	private static function generateId( array $usedIds ): string {
		do {
			try {
				$suffix = bin2hex( random_bytes( 4 ) );
			} catch ( \Throwable $e ) {
				$suffix = substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 );
			}
			$id = self::ID_PREFIX . $suffix;
		} while ( isset( $usedIds[ $id ] ) || self::DEFAULT_ID === $id );

		return $id;
	}

	/**
	 * 清空请求内账号缓存（测试或外部直接改 option 后使用）。
	 *
	 * @return void
	 */
	public static function resetCache(): void {
		self::$cache = null;
	}

	/**
	 * 迁移旧版单账号配置。
	 *
	 * @return void
	 */
	private static function maybeMigrate(): void {
		if ( self::$migrating ) {
			return;
		}

		$version = (string) get_option( self::VERSION_OPTION, '' );
		if ( '' !== $version && version_compare( $version, self::VERSION, '>=' ) ) {
			self::maybeEncryptStoredKeys();
			return;
		}

		self::$migrating = true;

		$raw = get_option( self::OPTION, null );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			$preset     = sanitize_key( (string) get_option( self::LEGACY_PRESET, '' ) );
			$presetData = ProviderPresets::get( $preset );

			$baseUrl = esc_url_raw( (string) get_option( self::LEGACY_BASE_URL, '' ) );
			if ( '' === $baseUrl && null !== $presetData && '' !== (string) $presetData['base_url'] ) {
				$baseUrl = (string) $presetData['base_url'];
			}

			$label = sanitize_text_field( (string) get_option( self::LEGACY_NAME, '' ) );
			if ( '' === $label && null !== $presetData ) {
				$label = (string) $presetData['name'];
			}

			$timeout = absint( get_option( self::LEGACY_TIMEOUT, 20 ) );
			$manual  = (string) get_option( self::LEGACY_MANUAL, '' );
			if ( '' === $manual && null !== $presetData && ! empty( $presetData['models'] ) ) {
				$manual = implode( ', ', array_map( 'strval', $presetData['models'] ) );
			}

			$default = array(
				'id'            => self::DEFAULT_ID,
				'label'         => '' !== $label ? $label : self::DEFAULT_NAME,
				'preset'        => $preset,
				'protocol'      => null !== $presetData && 'anthropic' === $presetData['protocol'] ? 'anthropic' : 'openai',
				'base_url'      => rtrim( (string) $baseUrl, '/' ),
				'api_key'       => KeyVault::encrypt( (string) get_option( self::CONNECTOR_KEY, '' ) ),
				'headers'       => self::sanitizeHeaderMap( get_option( self::LEGACY_HEADERS, array() ) ),
				'timeout'       => min( 120, max( 5, $timeout > 0 ? $timeout : 20 ) ),
				'sslverify'     => '0' !== (string) get_option( self::LEGACY_SSL, '1' ),
				'enabled'       => true,
				'weight'        => 1,
				'cost'          => 1.0,
				'manual_models' => $manual,
				'last_detect'   => 0,
			);

			update_option( self::OPTION, array( $default ) );
		}

		// v2.2：旧站升级时用已有模型目录补齐主账号成员表（只做一次）。
		if ( version_compare( $version, '2', '<' ) ) {
			self::maybeRepairMembership();
		}

		update_option( self::VERSION_OPTION, self::VERSION );
		self::$migrating = false;
		self::$cache     = null;

		self::maybeEncryptStoredKeys();
	}

	/**
	 * 主密钥可用时，把历史明文 Key 原地升级成密文。
	 *
	 * 只在 WP_SECRETS_KEY 已定义且加密扩展可用时执行；失败时保留原值。
	 *
	 * @return void
	 */
	private static function maybeEncryptStoredKeys(): void {
		if ( ! KeyVault::isAvailable() ) {
			return;
		}

		$rows    = self::rawAll();
		$changed = false;

		foreach ( $rows as $index => $row ) {
			$key = isset( $row['api_key'] ) ? (string) $row['api_key'] : '';
			if ( '' === $key || KeyVault::isEncrypted( $key ) ) {
				continue;
			}
			$rows[ $index ]['api_key'] = KeyVault::encrypt( $key );
			$changed = true;
		}

		if ( $changed ) {
			update_option( self::OPTION, array_values( $rows ) );
			self::$cache = null;
		}
	}

	/**
	 * 旧站点升级修复：账号已存在但成员表为空时，用已保存的模型目录初始化主账号成员表。
	 *
	 * 这样升级后无需重新点“检测”，路由就能立刻按主账号工作。
	 *
	 * @return void
	 */
	private static function maybeRepairMembership(): void {
		$accounts = get_option( self::OPTION, array() );
		if ( ! is_array( $accounts ) || empty( $accounts ) ) {
			return;
		}

		$map = self::modelsMap();
		if ( ! empty( $map ) ) {
			return;
		}

		$models = get_option( 'alexblair_ai_failover_models', array() );
		if ( ! is_array( $models ) || empty( $models ) ) {
			return;
		}

		$first = isset( $accounts[0]['id'] ) ? (string) $accounts[0]['id'] : '';
		if ( '' === $first ) {
			return;
		}

		$detectedAt = absint( get_option( 'alexblair_ai_failover_last_detect', 0 ) );
		self::saveAccountModels( $first, array_keys( $models ), $detectedAt > 0 ? $detectedAt : time() );
	}

	/**
	 * 删除已移除账号的成员表与健康状态。
	 *
	 * @param array<int,array<string,mixed>> $rows 保留的原始行。
	 * @return void
	 */
	private static function pruneOrphans( array $rows ): void {
		$valid = array();
		foreach ( $rows as $row ) {
			if ( isset( $row['id'] ) ) {
				$valid[ (string) $row['id'] ] = true;
			}
		}

		$map = self::modelsMap();
		$changed = false;
		foreach ( array_keys( $map ) as $id ) {
			if ( ! isset( $valid[ $id ] ) ) {
				unset( $map[ $id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( self::MODELS_OPTION, $map );
		}

		$health = self::healthAll();
		$changed = false;
		foreach ( array_keys( $health ) as $id ) {
			if ( ! isset( $valid[ $id ] ) ) {
				unset( $health[ $id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			update_option( self::HEALTH_OPTION, $health );
		}
	}

	/**
	 * 读取全部健康状态。
	 *
	 * @return array<string,array<string,mixed>> 健康状态映射。
	 */
	private static function healthAll(): array {
		$value = get_option( self::HEALTH_OPTION, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * 账号手动声明的模型 ID。
	 *
	 * @param array<string,mixed> $account 账号。
	 * @return list<string> 模型 ID。
	 */
	private static function manualModelIds( array $account ): array {
		$raw = (string) ( $account['manual_models'] ?? '' );
		if ( '' === $raw ) {
			return array();
		}

		$ids = array_filter( array_map( 'trim', explode( ',', $raw ) ), 'strlen' );

		return array_values( array_map( 'strval', $ids ) );
	}

	/**
	 * 清洗 textarea/数组形式的请求头。
	 *
	 * @param mixed $value 原始值。
	 * @return array<string,string> 请求头。
	 */
	private static function sanitizeHeadersInput( $value ): array {
		if ( is_array( $value ) ) {
			return self::sanitizeHeaderMap( $value );
		}

		if ( ! is_string( $value ) ) {
			return array();
		}

		return self::sanitizeHeadersText( $value );
	}

	/**
	 * 把多行 "Header: value" 文本转成数组。
	 *
	 * @param string $text 原始文本。
	 * @return array<string,string> 请求头。
	 */
	private static function sanitizeHeadersText( string $text ): array {
		$headers = array();
		foreach ( explode( "\n", wp_unslash( $text ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $key, $value ) = explode( ':', $line, 2 );
			$key   = strtolower( trim( $key ) );
			$value = sanitize_text_field( trim( $value ) );

			if ( '' === $key || '' === $value || ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
				continue;
			}

			$headers[ $key ] = $value;
		}

		return $headers;
	}

	/**
	 * 清洗请求头映射。
	 *
	 * @param array<mixed,mixed> $headers 原始映射。
	 * @return array<string,string> 合法请求头。
	 */
	private static function sanitizeHeaderMap( array $headers ): array {
		$result = array();
		foreach ( $headers as $key => $value ) {
			$name  = strtolower( trim( (string) $key ) );
			$value = is_scalar( $value ) ? sanitize_text_field( trim( (string) $value ) ) : '';
			if ( '' === $name || '' === $value || ! preg_match( '/^[a-z0-9-]+$/', $name ) ) {
				continue;
			}
			$result[ $name ] = $value;
		}

		return $result;
	}

	/**
	 * 截断错误信息，避免把整页响应塞进 option。
	 *
	 * @param string $text 原始文本。
	 * @return string 摘要。
	 */
	private static function excerpt( string $text ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? '' );

		return strlen( $text ) > 200 ? substr( $text, 0, 200 ) . '…' : $text;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
