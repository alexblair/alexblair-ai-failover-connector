<?php

/**
 * 路由决策器。
 *
 * 输入：用户在 WordPress AI 里选择的模型 ID。
 * 输出：RoutePlan（按优先级/轮询排序的账号+模型候选链）。
 *
 * 规则概要：
 * - 同模型跨账号：自动展开，按账号顺序；
 * - 同供应商内换模型 / 跨供应商换模型：由 per-model fallback 文本提供；
 * - 协议必须一致（openai ↔ openai，anthropic ↔ anthropic）；
 * - 冷却中的账号排在健康账号之后，但不直接删除；
 * - round_robin 只旋转起点，仍然保留完整回退链。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

/**
 * 路由决策器（全部静态方法）。
 */
final class Router {

	/** 池设置 option。 */
	public const SETTINGS_OPTION = 'alexblair_ai_failover_pool_settings';

	/** 模型回退链 option。 */
	public const FALLBACKS_OPTION = 'alexblair_ai_failover_model_fallbacks';

	/** 每模型首选账号 option。 */
	public const PINS_OPTION = 'alexblair_ai_failover_model_pins';

	/** 功能池 option。 */
	public const POOLS_OPTION = 'alexblair_ai_failover_pools';

	/** 轮询计数器 option。 */
	public const RR_OPTION = 'alexblair_ai_failover_pool_rr';

	/**
	 * 默认池设置。
	 *
	 * @return array<string,mixed> 默认值。
	 */
	public static function defaults(): array {
		return array(
			'strategy'          => 'priority',
			'max_attempts'      => 3,
			'cooldown'          => 60,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 402, 403, 404, 408, 409, 429, 500, 502, 503, 504, 529 ),
			'hedge_timeout'     => 0,
		);
	}

	/**
	 * 读取并规范化池设置。
	 *
	 * @return array<string,mixed> 设置。
	 */
	public static function settings(): array {
		$value    = get_option( self::SETTINGS_OPTION, array() );
		$value    = is_array( $value ) ? $value : array();
		$defaults = self::defaults();
		$settings = array_merge( $defaults, $value );

		$settings['strategy'] = in_array( $settings['strategy'], array( 'priority', 'round_robin', 'cost' ), true )
			? (string) $settings['strategy']
			: 'priority';
		$settings['max_attempts']      = min( 5, max( 1, absint( $settings['max_attempts'] ) ) );
		$settings['cooldown']          = min( 3600, max( 0, absint( $settings['cooldown'] ) ) );
		$settings['retry_network']     = ! empty( $settings['retry_network'] ) ? 1 : 0;
		$settings['retry_bad_request'] = ! empty( $settings['retry_bad_request'] ) ? 1 : 0;
		$settings['retry_status']      = self::sanitizeStatuses( $settings['retry_status'] );
		$settings['hedge_timeout']     = min( 120, max( 0, (int) $settings['hedge_timeout'] ) );

		return $settings;
	}

	/**
	 * 保存池设置。
	 *
	 * @param array<string,mixed> $input 表单输入。
	 * @return void
	 */
	public static function saveSettings( array $input ): void {
		$settings = self::settings();

		if ( array_key_exists( 'strategy', $input ) ) {
			$strategy = sanitize_key( (string) wp_unslash( (string) $input['strategy'] ) );
			$settings['strategy'] = in_array( $strategy, array( 'priority', 'round_robin', 'cost' ), true ) ? $strategy : 'priority';
		}
		if ( array_key_exists( 'max_attempts', $input ) ) {
			$settings['max_attempts'] = min( 5, max( 1, absint( $input['max_attempts'] ) ) );
		}
		if ( array_key_exists( 'cooldown', $input ) ) {
			$settings['cooldown'] = min( 3600, max( 0, absint( $input['cooldown'] ) ) );
		}
		if ( array_key_exists( 'retry_network', $input ) ) {
			$settings['retry_network'] = ! empty( $input['retry_network'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'retry_bad_request', $input ) ) {
			$settings['retry_bad_request'] = ! empty( $input['retry_bad_request'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'retry_status', $input ) ) {
			$settings['retry_status'] = self::sanitizeStatuses( $input['retry_status'] );
		}
		if ( array_key_exists( 'hedge_timeout', $input ) ) {
			$settings['hedge_timeout'] = min( 120, max( 0, (int) $input['hedge_timeout'] ) );
		}

		update_option( self::SETTINGS_OPTION, $settings, false );
	}

	/**
	 * 读取全部模型回退链。
	 *
	 * @return array<string,string> 主模型 => 替补模型文本。
	 */
	public static function fallbacks(): array {
		$value = get_option( self::FALLBACKS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $model => $text ) {
			if ( ! is_string( $model ) || '' === $model ) {
				continue;
			}
			$text = is_scalar( $text ) ? trim( (string) $text ) : '';
			if ( '' !== $text ) {
				$result[ $model ] = substr( $text, 0, 500 );
			}
		}

		return $result;
	}

	/**
	 * 保存模型回退链（整表替换）。
	 *
	 * @param array<string,mixed> $input 表单的 model_fallbacks 数组。
	 * @return void
	 */
	public static function saveFallbacks( array $input ): void {
		$result = array();
		foreach ( $input as $model => $text ) {
			$model = trim( sanitize_text_field( wp_unslash( (string) $model ) ) );
			$text  = trim( sanitize_text_field( wp_unslash( (string) $text ) ) );
			if ( '' === $model || '' === $text ) {
				continue;
			}
			$result[ $model ] = substr( $text, 0, 500 );
		}

		update_option( self::FALLBACKS_OPTION, $result, false );
	}

	/**
	 * 某个模型的替补文本。
	 *
	 * @param string $modelId 模型 ID。
	 * @return string 替补文本。
	 */
	public static function fallbacksFor( string $modelId ): string {
		$all = self::fallbacks();

		return isset( $all[ $modelId ] ) ? (string) $all[ $modelId ] : '';
	}

	/**
	 * 读取所有模型的首选账号。
	 *
	 * @return array<string,string> 模型 ID => 账号 ID。
	 */
	public static function pins(): array {
		$value = get_option( self::PINS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $modelId => $accountId ) {
			if ( is_string( $modelId ) && '' !== $modelId && is_string( $accountId ) && '' !== $accountId ) {
				$result[ $modelId ] = sanitize_key( $accountId );
			}
		}

		return $result;
	}

	/**
	 * 某个模型的首选账号。
	 *
	 * @param string $modelId 模型 ID。
	 * @return string 账号 ID；未设置为空字符串。
	 */
	public static function pinFor( string $modelId ): string {
		$all = self::pins();

		return isset( $all[ $modelId ] ) ? (string) $all[ $modelId ] : '';
	}

	/**
	 * 保存每模型首选账号。
	 *
	 * @param array<string,mixed> $input `model_pins` 表单数组。
	 * @return void
	 */
	public static function savePins( array $input ): void {
		$result = array();
		foreach ( $input as $modelId => $accountId ) {
			$modelId   = trim( sanitize_text_field( wp_unslash( (string) $modelId ) ) );
			$accountId = sanitize_key( (string) wp_unslash( (string) $accountId ) );
			if ( '' === $modelId || '' === $accountId ) {
				continue;
			}
			$result[ $modelId ] = $accountId;
		}

		update_option( self::PINS_OPTION, $result );
	}

	/**
	 * 虚拟池模型的 ID 前缀。
	 */
	private const POOL_MODEL_PREFIX = 'alexblair_ai_failover_pool_';

	/**
	 * 读取所有功能池。
	 *
	 * @return array<string,array<string,mixed>> 池 ID => 配置。
	 */
	public static function pools(): array {
		$value = get_option( self::POOLS_OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $poolId => $pool ) {
			$poolId = sanitize_key( (string) $poolId );
			if ( '' === $poolId || ! is_array( $pool ) ) {
				continue;
			}

			$accounts = array();
			foreach ( (array) ( $pool['accounts'] ?? array() ) as $accountId ) {
				$accountId = sanitize_key( (string) $accountId );
				if ( '' !== $accountId ) {
					$accounts[] = $accountId;
				}
			}

			$result[ $poolId ] = array(
				'label'    => isset( $pool['label'] ) && '' !== (string) $pool['label'] ? (string) $pool['label'] : $poolId,
				'model'    => isset( $pool['model'] ) ? trim( (string) $pool['model'] ) : '',
				'accounts' => array_values( array_unique( $accounts ) ),
				'enabled'  => ! isset( $pool['enabled'] ) || ! empty( $pool['enabled'] ),
			);
		}

		return $result;
	}

	/**
	 * 保存功能池。
	 *
	 * @param array<string,mixed> $input `pools` 表单数组。
	 * @return void
	 */
	public static function savePools( array $input ): void {
		$result = array();
		$index  = 0;

		foreach ( $input as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$poolId = isset( $row['id'] ) ? sanitize_key( (string) wp_unslash( (string) $row['id'] ) ) : '';
			if ( '' === $poolId ) {
				$label  = isset( $row['label'] ) ? sanitize_text_field( wp_unslash( (string) $row['label'] ) ) : '';
				$poolId = '' !== $label ? sanitize_key( $label ) : 'pool_' . ( ++$index );
			}
			if ( '' === $poolId ) {
				continue;
			}

			$model = isset( $row['model'] ) ? trim( sanitize_text_field( wp_unslash( (string) $row['model'] ) ) ) : '';
			if ( '' === $model ) {
				continue;
			}

			$accounts = array();
			if ( isset( $row['accounts'] ) && is_array( $row['accounts'] ) ) {
				foreach ( wp_unslash( $row['accounts'] ) as $accountId ) {
					$accountId = sanitize_key( (string) $accountId );
					if ( '' !== $accountId ) {
						$accounts[] = $accountId;
					}
				}
			}

			$result[ $poolId ] = array(
				'label'    => isset( $row['label'] ) ? sanitize_text_field( wp_unslash( (string) $row['label'] ) ) : $poolId,
				'model'    => $model,
				'accounts' => array_values( array_unique( $accounts ) ),
				'enabled'  => ! empty( $row['enabled'] ),
			);
		}

		update_option( self::POOLS_OPTION, $result );
	}

	/**
	 * 池 ID 对应的虚拟模型 ID。
	 *
	 * @param string $poolId 池 ID。
	 * @return string 虚拟模型 ID。
	 */
	public static function poolModelId( string $poolId ): string {
		return self::POOL_MODEL_PREFIX . sanitize_key( $poolId );
	}

	/**
	 * 虚拟模型 ID 对应的池。
	 *
	 * @param string $modelId 模型 ID。
	 * @return array<string,mixed>|null 池。
	 */
	public static function poolForModel( string $modelId ): ?array {
		if ( 0 !== strpos( $modelId, self::POOL_MODEL_PREFIX ) ) {
			return null;
		}

		$poolId = substr( $modelId, strlen( self::POOL_MODEL_PREFIX ) );
		$pools  = self::pools();

		return isset( $pools[ $poolId ] ) ? $pools[ $poolId ] : null;
	}

	/**
	 * 虚拟模型 ID 对应的真实模型 ID。
	 *
	 * @param string $modelId 模型 ID。
	 * @return string 真实模型 ID。
	 */
	public static function underlyingModelId( string $modelId ): string {
		$pool = self::poolForModel( $modelId );

		return null !== $pool && '' !== (string) $pool['model'] ? (string) $pool['model'] : $modelId;
	}

	/**
	 * 生成候选链。
	 *
	 * @param string   $modelId        模型 ID。
	 * @param string[] $skipAccountIds 诊断用：模拟这些账号失败/不可用。
	 * @return RoutePlan 候选计划。
	 */
	public static function plan( string $modelId, array $skipAccountIds = array() ): RoutePlan {
		$logicalModelId = $modelId;
		$pool           = self::poolForModel( $modelId );
		if ( null !== $pool && '' !== (string) $pool['model'] ) {
			$modelId = (string) $pool['model'];
		}

		$skip = array();
		foreach ( $skipAccountIds as $skipId ) {
			if ( is_string( $skipId ) && '' !== $skipId ) {
				$skip[ sanitize_key( $skipId ) ] = true;
			}
		}

		$accounts = Accounts::enabled();
		if ( empty( $accounts ) ) {
			// 全部停用时仍允许显式选择的模型走一遍，避免用户以为插件坏了。
			$accounts = Accounts::all();
		}

		if ( empty( $accounts ) ) {
			return new RoutePlan( $logicalModelId, array(), 'openai', 1 );
		}

		$byId         = array();
		$accountOrder = array();
		foreach ( $accounts as $index => $account ) {
			$byId[ (string) $account['id'] ]       = $account;
			$accountOrder[ (string) $account['id'] ] = $index;
		}

		$sameIds = Accounts::accountIdsForModel( $modelId, true );

		// 功能池：只允许池内账号参与；池账号没有成员表时也按显式配置尝试。
		if ( null !== $pool && ! empty( $pool['accounts'] ) ) {
			$poolIds = array_values( array_filter( $pool['accounts'], static function ( $id ) use ( $byId ) {
				return isset( $byId[ $id ] );
			} ) );
			if ( ! empty( $sameIds ) ) {
				$sameIds = array_values( array_intersect( $sameIds, $poolIds ) );
			}
			if ( empty( $sameIds ) ) {
				$sameIds = $poolIds;
			}
		}

		if ( empty( $sameIds ) ) {
			// 旧数据/手动模型/刚升级：退化为主账号直连。
			$first   = reset( $accounts );
			$sameIds = array( (string) $first['id'] );
		} else {
			$sameIds = array_values( array_filter( $sameIds, static function ( $id ) use ( $byId ) {
				return isset( $byId[ $id ] );
			} ) );
		}

		/*
		 * 协议在轮询/首选账号之前就固定：模型适配器（OpenAI chat/completions
		 * 还是 Anthropic messages）由“提供该模型的最高优先级账号”决定，
		 * 轮询/首选账号只能在同协议账号之间调整顺序。
		 */
		$protocol = ! empty( $sameIds ) ? Accounts::protocol( $byId[ $sameIds[0] ] ) : 'openai';
		if ( ! empty( $sameIds ) ) {
			$sameIds = array_values( array_filter( $sameIds, static function ( $id ) use ( $byId, $protocol ) {
				return Accounts::protocol( $byId[ $id ] ) === $protocol;
			} ) );
		}

		if ( ! empty( $skip ) ) {
			$sameIds = array_values( array_filter( $sameIds, static function ( $id ) use ( $skip ) {
				return ! isset( $skip[ $id ] );
			} ) );
		}

		$settings = self::settings();
		if ( 'round_robin' === $settings['strategy'] && count( $sameIds ) > 1 ) {
			// 加权轮询：权重只影响“谁先试”，不改变完整回退链。
			$weighted = array();
			foreach ( $sameIds as $id ) {
				$weight = isset( $byId[ $id ]['weight'] ) ? (int) $byId[ $id ]['weight'] : 1;
				$weight = min( 10, max( 1, $weight ) );
				for ( $i = 0; $i < $weight; $i++ ) {
					$weighted[] = $id;
				}
			}
			$start   = $weighted[ self::nextCounter( $logicalModelId ) % count( $weighted ) ];
			$sameIds = array_merge(
				array( $start ),
				array_values( array_filter( $sameIds, static function ( $id ) use ( $start ) {
					return $id !== $start;
				} ) )
			);
		} elseif ( 'cost' === $settings['strategy'] && count( $sameIds ) > 1 ) {
			// 费用优先：按账号相对成本升序，成本相同保持账号顺序。
			usort(
				$sameIds,
				static function ( $a, $b ) use ( $byId, $accountOrder ) {
					$costA = isset( $byId[ $a ]['cost'] ) ? (float) $byId[ $a ]['cost'] : 1.0;
					$costB = isset( $byId[ $b ]['cost'] ) ? (float) $byId[ $b ]['cost'] : 1.0;
					if ( $costA === $costB ) {
						return ( $accountOrder[ $a ] ?? 0 ) <=> ( $accountOrder[ $b ] ?? 0 );
					}
					return $costA < $costB ? -1 : 1;
				}
			);
		}

		// 每模型首选账号：优先于账号顺序与轮询起点。
		$pin = self::pinFor( $logicalModelId );
		if ( '' !== $pin && in_array( $pin, $sameIds, true ) ) {
			$sameIds = array_merge(
				array( $pin ),
				array_values( array_filter( $sameIds, static function ( $id ) use ( $pin ) {
					return $id !== $pin;
				} ) )
			);
		}

		$firstId = isset( $sameIds[0] ) ? (string) $sameIds[0] : '';
		if ( '' === $firstId || ! isset( $byId[ $firstId ] ) ) {
			$firstId = '';
			foreach ( $accounts as $candidateAccount ) {
				if ( ! isset( $skip[ (string) $candidateAccount['id'] ] ) && Accounts::protocol( $candidateAccount ) === $protocol ) {
					$firstId = (string) $candidateAccount['id'];
					break;
				}
			}
		}

		$candidates = array();
		$seen       = array();

		foreach ( $sameIds as $id ) {
			if ( ! isset( $byId[ $id ] ) || Accounts::protocol( $byId[ $id ] ) !== $protocol ) {
				continue;
			}
			self::push( $candidates, $seen, $byId[ $id ], $modelId, 'same' );
		}

		$fallbackText = self::fallbacksFor( $modelId );
		foreach ( self::parseTokens( $fallbackText ) as $token ) {
			$accountId     = '';
			$fallbackModel = $token;

			if ( false !== strpos( $token, ':' ) ) {
				list( $left, $right ) = explode( ':', $token, 2 );
				$left = sanitize_key( $left );
				if ( '' !== $left && isset( $byId[ $left ] ) && '' !== trim( $right ) ) {
					$accountId     = $left;
					$fallbackModel = trim( $right );
				}
			}

			$poolFallback = self::poolForModel( $fallbackModel );
			if ( null !== $poolFallback && '' !== (string) $poolFallback['model'] ) {
				$fallbackModel = (string) $poolFallback['model'];
			}

			if ( '' !== $accountId ) {
				$account = $byId[ $accountId ];
				if ( ! isset( $skip[ $accountId ] ) && Accounts::protocol( $account ) === $protocol ) {
					self::push( $candidates, $seen, $account, $fallbackModel, 'fallback' );
				}
				continue;
			}

			$ids = null !== $poolFallback && ! empty( $poolFallback['accounts'] )
				? array_values( array_intersect( $poolFallback['accounts'], array_keys( $byId ) ) )
				: Accounts::accountIdsForModel( $fallbackModel, true );
			if ( ! empty( $skip ) ) {
				$ids = array_values( array_filter( $ids, static function ( $id ) use ( $skip ) {
					return ! isset( $skip[ $id ] );
				} ) );
			}
			if ( empty( $ids ) ) {
				// 没检测到该替补模型时，交给当前链的第一个账号试一次。
				$ids = '' !== $firstId ? array( $firstId ) : array();
			}
			foreach ( $ids as $id ) {
				if ( isset( $byId[ $id ] ) && Accounts::protocol( $byId[ $id ] ) === $protocol ) {
					self::push( $candidates, $seen, $byId[ $id ], $fallbackModel, 'fallback' );
				}
			}
		}

		// 冷却中的账号排到健康账号后面，但不直接丢弃。
		$healthy = array();
		$cooling = array();
		foreach ( $candidates as $candidate ) {
			if ( Accounts::isCoolingDown( (string) $candidate['account']['id'] ) ) {
				$cooling[] = $candidate;
			} else {
				$healthy[] = $candidate;
			}
		}
		$candidates = array_merge( $healthy, $cooling );

		$limit = min( count( $candidates ), (int) $settings['max_attempts'] );
		$limit = max( 1, $limit );

		return new RoutePlan( $logicalModelId, $candidates, $protocol, $limit, (int) $settings['hedge_timeout'] );
	}

	/**
	 * 该 HTTP 状态/错误是否值得换下一个候选。
	 *
	 * @param int  $status  HTTP 状态码；0 表示网络错误。
	 * @param bool $network 是否网络错误。
	 * @return bool 值得重试返回 true。
	 */
	public static function shouldFailover( int $status, bool $network = false ): bool {
		$settings = self::settings();

		if ( $network ) {
			return ! empty( $settings['retry_network'] );
		}

		if ( $status >= 500 && $status < 600 ) {
			return true;
		}

		if ( 400 === $status || 422 === $status ) {
			return ! empty( $settings['retry_bad_request'] );
		}

		return in_array( $status, (array) $settings['retry_status'], true );
	}

	/**
	 * UI 展示用：状态码文本。
	 *
	 * @return string 逗号分隔的状态码。
	 */
	public static function statusesText(): string {
		$settings = self::settings();

		return implode( ', ', array_map( 'strval', (array) $settings['retry_status'] ) );
	}

	/**
	 * 清洗状态码列表。
	 *
	 * @param mixed $value 原始值。
	 * @return list<int> 状态码。
	 */
	private static function sanitizeStatuses( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			$value = array();
		}

		$result = array();
		foreach ( $value as $item ) {
			$status = absint( $item );
			if ( $status >= 100 && $status <= 599 ) {
				$result[ $status ] = $status;
			}
		}

		ksort( $result );

		return empty( $result ) ? array() : array_values( $result );
	}

	/**
	 * 拆分替补模型文本。
	 *
	 * @param string $text 文本。
	 * @return list<string> 令牌。
	 */
	public static function fallbackTokens( string $text ): array {
		return self::parseTokens( $text );
	}

	/**
	 * 拆分替补模型文本。
	 *
	 * @param string $text 文本。
	 * @return list<string> 令牌。
	 */
	private static function parseTokens( string $text ): array {
		$parts = preg_split( '/[\r\n,;]+/', $text );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		$tokens = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$tokens[] = $part;
			}
		}

		return array_values( array_unique( $tokens ) );
	}

	/**
	 * 追回候选并去重。
	 *
	 * @param array<int,array<string,mixed>> $candidates 候选列表。
	 * @param array<string,bool>             $seen       已见键。
	 * @param array<string,mixed>            $account    账号。
	 * @param string                         $model      模型 ID。
	 * @param string                         $source     来源 same|fallback。
	 * @return void
	 */
	private static function push( array &$candidates, array &$seen, array $account, string $model, string $source ): void {
		if ( '' === $model ) {
			return;
		}

		$key = (string) $account['id'] . '|' . $model;
		if ( isset( $seen[ $key ] ) ) {
			return;
		}

		$seen[ $key ] = true;
		$candidates[] = array(
			'account' => $account,
			'model'   => $model,
			'source'  => $source,
		);
	}

	/**
	 * 轮询计数器。
	 *
	 * @param string $modelId 模型 ID。
	 * @return int 本次使用的偏移量。
	 */
	private static function nextCounter( string $modelId ): int {
		$counters = get_option( self::RR_OPTION, array() );
		$counters = is_array( $counters ) ? $counters : array();

		$current = isset( $counters[ $modelId ] ) ? absint( $counters[ $modelId ] ) : 0;
		$counters[ $modelId ] = ( $current + 1 ) % 1000000;

		update_option( self::RR_OPTION, $counters, false );

		return $current;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
