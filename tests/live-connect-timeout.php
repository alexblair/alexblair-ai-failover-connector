<?php

/**
 * 真实环境连接超时验证（只发 1 次请求）。
 *
 * 用法：
 *   bash tests/run-live-connect-timeout.sh
 *
 * 临时把真实账号的 connect_timeout 设为 1 秒，固定首选账号并限制最多 1 次尝试，
 * 然后只发一次真实请求。通过 requests-requests.before_request 钩子记录
 * Requests 层实际使用的 connect_timeout，验证注入生效且请求仍正常成功。
 *
 * 结束后恢复所有 option；不会打印 Key。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "SKIP: run this with `bash tests/run-live-connect-timeout.sh`.\n" );
	exit( 0 );
}

use WordPress\AiClient\AiClient;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Pool\RouterLog;
use AlexBlair\AiFailoverConnector\Support\Settings;

$fail = static function ( string $message ): void {
	fwrite( STDERR, 'FAIL: ' . $message . "\n" );
	exit( 1 );
};

$backup_names = array(
	'alexblair_ai_failover_accounts',
	'alexblair_ai_failover_pool_settings',
	'alexblair_ai_failover_model_pins',
	'alexblair_ai_failover_model_fallbacks',
	'alexblair_ai_failover_account_health',
	'alexblair_ai_failover_pool_log',
	'alexblair_ai_failover_pools',
	'wpai_connector_approvals',
);

$backup = array();
foreach ( $backup_names as $name ) {
	$backup[ $name ] = get_option( $name, null );
}

$restore = static function () use ( $backup ): void {
	foreach ( $backup as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	Accounts::resetCache();
	Settings::invalidateModelCache();
};

// 记录 Requests 层最终使用的选项（优先级 20，晚于插件注入）。
$requests_hits = array();
add_action(
	'requests-requests.before_request',
	static function ( &$url, &$headers, &$data, &$type, &$options ) use ( &$requests_hits ) {
		if ( is_string( $url ) && false !== strpos( $url, '/chat/completions' ) ) {
			$requests_hits[] = array(
				'url'             => $url,
				'connect_timeout' => isset( $options['connect_timeout'] ) ? $options['connect_timeout'] : null,
			);
		}
	},
	20,
	5
);

// 确保调用方已获审批；脚本退出时随 option 一起恢复。
$approvals = get_option( 'wpai_connector_approvals', array() );
$approvals = is_array( $approvals ) ? $approvals : array();
$approvals['ai-json-schema-shim/ai-json-schema-shim.php']['alexblair_ai_failover'] = true;
$approvals['ai/ai.php']['alexblair_ai_failover'] = true;
update_option( 'wpai_connector_approvals', $approvals, false );

// 找一个有真实 Key 的账号，并给它 1 秒连接超时。
$rows      = get_option( 'alexblair_ai_failover_accounts', array() );
$rows      = is_array( $rows ) ? $rows : array();
$realId    = '';
$realLabel = '';
foreach ( $rows as &$row ) {
	if ( '' === $realId && '' !== (string) ( $row['api_key'] ?? '' ) ) {
		$row['connect_timeout'] = 1;
		$realId                 = (string) $row['id'];
		$realLabel              = (string) $row['label'];
		break;
	}
}
unset( $row );
if ( '' === $realId ) {
	$restore();
	$fail( 'No account with an API key was found.' );
}
update_option( 'alexblair_ai_failover_accounts', array_values( $rows ) );

// 只发一次请求：固定首选账号、关闭对冲、最多 1 次尝试。
update_option( 'alexblair_ai_failover_model_pins', array( 'opencode-go/hy4-flash' => $realId ) );
update_option(
	'alexblair_ai_failover_pool_settings',
	array_merge(
		Router::settings(),
		array(
			'strategy'      => 'priority',
			'max_attempts'  => 1,
			'hedge_timeout' => 0,
		)
	)
);
Accounts::resetCache();
RouterLog::clear();

$catalog = Settings::getModels();
if ( ! isset( $catalog['opencode-go/hy4-flash'] ) || empty( $catalog['opencode-go/hy4-flash']['enabled'] ) ) {
	$restore();
	$fail( 'opencode-go/hy4-flash is not enabled.' );
}

echo 'Account: ' . $realLabel . ' (' . $realId . ")\n";
echo "Model: opencode-go/hy4-flash\n";
echo "Temporary connect_timeout: 1s\n";
echo "Only one real API request will be sent.\n";

$passed = false;
$error  = '';
$text   = '';

try {
	$model  = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', 'opencode-go/hy4-flash' );
	$result = AiClient::prompt( 'Respond with exactly: OK' )->usingModel( $model )->generateTextResult();
	$cands  = $result->getCandidates();
	if ( ! empty( $cands ) ) {
		$parts = $cands[0]->getMessage()->getParts();
		$text  = isset( $parts[0] ) ? (string) $parts[0]->getText() : '';
	}

	$events = RouterLog::all();
	$passed = 1 === count( $requests_hits )
		&& 1 === (int) ( $requests_hits[0]['connect_timeout'] ?? 0 )
		&& '' !== trim( $text )
		&& 1 === count( $events )
		&& ! empty( $events[0]['ok'] );

	if ( ! $passed ) {
		$error = 'Connect-timeout injection or the single request did not behave as expected.';
	}

	echo 'Requests connect_timeout: ' . ( $requests_hits[0]['connect_timeout'] ?? 'unset' ) . "\n";
	echo 'Result text: ' . ( '' !== $text ? substr( $text, 0, 120 ) : '(empty)' ) . "\n";
	echo 'Router attempts: ' . count( $events ) . "\n";
} catch ( \Throwable $e ) {
	$error = $e->getMessage();
	echo 'Exception: ' . substr( $error, 0, 300 ) . "\n";
} finally {
	$restore();
}

if ( $passed ) {
	echo "PASS: connect_timeout=1 was injected at the Requests layer; the single real request succeeded.\n";
	exit( 0 );
}

echo 'FAIL: ' . $error . "\n";
exit( 1 );
