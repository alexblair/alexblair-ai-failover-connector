<?php

/**
 * 路由事件日志。
 *
 * 只记录路由决策与错误摘要，不记录 API Key、请求体或响应正文。
 * 保存最近 50 条，供设置页排查“为什么换了账号 / 为什么全失败”。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

/**
 * 环形日志（全部静态方法）。
 */
final class RouterLog {

	/** option 名称。 */
	public const OPTION = 'alexblair_ai_failover_pool_log';

	/** 最多保留条数。 */
	public const MAX = 50;

	/**
	 * 追加一条事件。
	 *
	 * @param array<string,mixed> $event 事件字段。
	 * @return void
	 */
	public static function add( array $event ): void {
		$log = self::all();

		$log[] = array(
			'time'    => time(),
			'model'   => self::text( $event['model'] ?? '' ),
			'account' => self::text( $event['account'] ?? '' ),
			'label'   => self::text( $event['label'] ?? '' ),
			'attempt' => absint( $event['attempt'] ?? 0 ),
			'status'  => absint( $event['status'] ?? 0 ),
			'ms'      => absint( $event['ms'] ?? 0 ),
			'error'   => self::text( $event['error'] ?? '' ),
			'ok'      => ! empty( $event['ok'] ),
		);

		if ( count( $log ) > self::MAX ) {
			$log = array_slice( $log, -self::MAX );
		}

		update_option( self::OPTION, $log, false );
	}

	/**
	 * 读取全部事件（旧到新）。
	 *
	 * @return array<int,array<string,mixed>> 事件列表。
	 */
	public static function all(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}

		$result = array();
		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				$result[] = $item;
			}
		}

		return $result;
	}

	/**
	 * 清空日志。
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * 截断并清洗单行文本。
	 *
	 * @param mixed $value 原始值。
	 * @return string 文本。
	 */
	private static function text( $value ): string {
		$text = trim( preg_replace( '/\s+/', ' ', (string) $value ) ?? '' );

		return strlen( $text ) > 200 ? substr( $text, 0, 200 ) . '…' : $text;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
