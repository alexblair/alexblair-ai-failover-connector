<?php

/**
 * WP-CLI：AI Pool 诊断命令。
 *
 * 用法：
 *   wp alexblair-ai-failover-pool accounts
 *   wp alexblair-ai-failover-pool plan <model> [--skip=acct_1,acct_2]
 *   wp alexblair-ai-failover-pool log [--limit=20]
 *   wp alexblair-ai-failover-pool reset-health [<account-id>]
 *
 * 这些命令只读路由/健康数据，不发送 AI 请求；plan 用于在没有真实账号时检查候选链。
 *
 * @since 2.2.0
 *
 * @package AlexBlair\AiFailoverConnector\CLI
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\CLI;

use WP_CLI;
use WP_CLI\Utils;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Pool\RouterLog;

/**
 * AI Pool CLI。
 */
final class PoolCommand {

	/**
	 * 注册命令（仅 WP-CLI 环境）。
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		WP_CLI::add_command( 'alexblair-ai-failover-pool', self::class );
	}

	/**
	 * 列出所有账号。
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table / json / csv.
	 *
	 * @param array<int,string>    $args       位置参数。
	 * @param array<string,string> $assoc_args 关联参数。
	 * @return void
	 */
	public function accounts( array $args, array $assoc_args ): void {
		$rows = array();
		foreach ( Accounts::all() as $account ) {
			$rows[] = array(
				'id'       => (string) $account['id'],
				'label'    => (string) $account['label'],
				'enabled'  => ! empty( $account['enabled'] ) ? 'yes' : 'no',
				'protocol' => Accounts::protocol( $account ),
				'base_url' => (string) $account['base_url'],
				'weight'   => (string) ( $account['weight'] ?? 1 ),
				'cost'     => (string) ( $account['cost'] ?? 1 ),
				'connect_timeout' => (string) ( $account['connect_timeout'] ?? 0 ),
				'models'   => (string) count( Accounts::modelIdsForAccount( (string) $account['id'] ) ),
				'cooldown' => (string) Accounts::cooldownRemaining( (string) $account['id'] ),
			);
		}

		if ( empty( $rows ) ) {
			WP_CLI::warning( 'No accounts configured.' );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		Utils\format_items( $format, $rows, array( 'id', 'label', 'enabled', 'protocol', 'base_url', 'weight', 'cost', 'connect_timeout', 'models', 'cooldown' ) );
	}

	/**
	 * 列出功能池。
	 *
	 * @param array<int,string>    $args       位置参数。
	 * @param array<string,string> $assoc_args 关联参数。
	 * @return void
	 */
	public function pools( array $args, array $assoc_args ): void {
		$rows = array();
		foreach ( Router::pools() as $poolId => $pool ) {
			$rows[] = array(
				'id'       => (string) $poolId,
				'virtual'  => Router::poolModelId( (string) $poolId ),
				'label'    => (string) $pool['label'],
				'model'    => (string) $pool['model'],
				'accounts' => implode( ',', (array) $pool['accounts'] ),
				'enabled'  => ! empty( $pool['enabled'] ) ? 'yes' : 'no',
			);
		}

		if ( empty( $rows ) ) {
			WP_CLI::warning( 'No feature pools configured.' );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		Utils\format_items( $format, $rows, array( 'id', 'virtual', 'label', 'model', 'accounts', 'enabled' ) );
	}

	/**
	 * 显示某个模型的候选链（不发送网络请求）。
	 *
	 * ## OPTIONS
	 *
	 * <model>
	 * : 模型 ID。
	 *
	 * [--skip=<ids>]
	 * : 逗号分隔的账号 ID，模拟它们失败。
	 *
	 * @param array<int,string>    $args       位置参数。
	 * @param array<string,string> $assoc_args 关联参数。
	 * @return void
	 */
	public function plan( array $args, array $assoc_args ): void {
		$model = isset( $args[0] ) ? trim( (string) $args[0] ) : '';
		if ( '' === $model ) {
			WP_CLI::error( 'Usage: wp alexblair-ai-failover-pool plan <model> [--skip=acct_1,acct_2]' );
		}

		$skip = array();
		if ( ! empty( $assoc_args['skip'] ) ) {
			foreach ( explode( ',', (string) $assoc_args['skip'] ) as $id ) {
				$id = sanitize_key( trim( $id ) );
				if ( '' !== $id ) {
					$skip[] = $id;
				}
			}
		}

		$plan     = Router::plan( $model, $skip );
		$settings = Router::settings();
		$rows     = array();

		foreach ( $plan->candidates() as $index => $candidate ) {
			$account  = $candidate['account'];
			$cooldown = Accounts::cooldownRemaining( (string) $account['id'] );
			$rows[]   = array(
				'order'    => (string) ( $index + 1 ),
				'account'  => (string) $account['id'],
				'label'    => (string) $account['label'],
				'model'    => (string) $candidate['model'],
				'source'   => (string) $candidate['source'],
				'protocol' => Accounts::protocol( $account ),
				'cooldown' => $cooldown > 0 ? (string) $cooldown : '-',
			);
		}

		WP_CLI::line(
			sprintf(
				'model=%s strategy=%s max_attempts=%d attempt_limit=%d protocol=%s pin=%s skipped=%s',
				$model,
				(string) $settings['strategy'],
				(int) $settings['max_attempts'],
				$plan->attemptLimit(),
				$plan->protocol(),
				Router::pinFor( $model ) ?: '-',
				! empty( $skip ) ? implode( ',', $skip ) : '-'
			)
		);

		if ( empty( $rows ) ) {
			WP_CLI::warning( 'No candidates. Check that the model and its accounts are enabled.' );
			return;
		}

		Utils\format_items( 'table', $rows, array( 'order', 'account', 'label', 'model', 'source', 'protocol', 'cooldown' ) );
	}

	/**
	 * 显示最近路由日志。
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : 显示条数，默认 20。
	 *
	 * @param array<int,string>    $args       位置参数。
	 * @param array<string,string> $assoc_args 关联参数。
	 * @return void
	 */
	public function log( array $args, array $assoc_args ): void {
		$limit = isset( $assoc_args['limit'] ) ? max( 1, absint( $assoc_args['limit'] ) ) : 20;
		$all   = RouterLog::all();
		$all   = array_slice( array_reverse( $all ), 0, $limit );
		$rows  = array();

		foreach ( $all as $event ) {
			$rows[] = array(
				'time'    => (int) ( $event['time'] ?? 0 ) > 0 ? (string) wp_date( 'Y-m-d H:i:s', (int) $event['time'] ) : '',
				'model'   => (string) ( $event['model'] ?? '' ),
				'account' => (string) ( $event['label'] ?? $event['account'] ?? '' ),
				'attempt' => (string) ( $event['attempt'] ?? '' ),
				'status'  => 0 === (int) ( $event['status'] ?? 0 ) ? 'network' : (string) (int) $event['status'],
				'ms'      => (string) ( $event['ms'] ?? 0 ),
				'ok'      => ! empty( $event['ok'] ) ? 'yes' : 'no',
				'error'   => (string) ( $event['error'] ?? '' ),
			);
		}

		if ( empty( $rows ) ) {
			WP_CLI::warning( 'No routing activity yet.' );
			return;
		}

		Utils\format_items( 'table', $rows, array( 'time', 'model', 'account', 'attempt', 'status', 'ms', 'ok', 'error' ) );
	}

	/**
	 * 清除冷却状态。
	 *
	 * @alias reset-health
	 *
	 * ## OPTIONS
	 *
	 * [<account-id>]
	 * : 只清某个账号；省略则清全部。
	 *
	 * @param array<int,string>    $args       位置参数。
	 * @param array<string,string> $assoc_args 关联参数。
	 * @return void
	 */
	public function reset_health( array $args, array $assoc_args ): void {
		$id = isset( $args[0] ) ? sanitize_key( (string) $args[0] ) : '';
		Accounts::resetHealth( '' !== $id ? $id : null );

		if ( '' !== $id ) {
			WP_CLI::success( sprintf( 'Cooldown cleared for %s.', $id ) );
			return;
		}

		WP_CLI::success( 'All cooldown states cleared.' );
	}
}
