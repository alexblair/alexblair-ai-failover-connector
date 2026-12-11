<?php

/**
 * 真实环境「同一 Key/API + 两个账号 + 不同模型」切换测试。
 *
 * 用法：
 *   bash tests/run-live-multi-provider.sh
 *
 * 思路：把真实 Key 同时放进两个临时账号 A/B（同一个 base URL / API），
 * A 使用一个故意不存在的模型，B 使用一个真实模型；通过 model fallback
 * 让 A 先失败、B 再成功，验证真实上游错误下的跨账号切换。
 *
 * 结束后恢复所有相关 option；不会打印 Key。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "SKIP: run this with `bash tests/run-live-multi-provider.sh`.\n" );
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
	'alexblair_ai_failover_accounts_version',
	'alexblair_ai_failover_account_models',
	'alexblair_ai_failover_account_health',
	'alexblair_ai_failover_models',
	'alexblair_ai_failover_last_detect',
	'alexblair_ai_failover_pool_settings',
	'alexblair_ai_failover_model_fallbacks',
	'alexblair_ai_failover_model_pins',
	'alexblair_ai_failover_pools',
	'alexblair_ai_failover_pool_rr',
	'alexblair_ai_failover_pool_log',
	'alexblair_ai_failover_model_mode',
	'alexblair_ai_failover_base_url',
	'alexblair_ai_failover_display_name',
	'alexblair_ai_failover_headers',
	'alexblair_ai_failover_timeout',
	'alexblair_ai_failover_sslverify',
	'alexblair_ai_failover_preset',
	'alexblair_ai_failover_manual_models',
	'connectors_ai_alexblair_ai_failover_api_key',
	'wpai_connector_approvals',
);

$backup = array();
foreach ( $backup_names as $name ) {
	$backup[ $name ] = get_option( $name, null );
}

// 临时批准常见调用方（如果站点有 Connector Approval）。
$approvals = get_option( 'wpai_connector_approvals', array() );
$approvals = is_array( $approvals ) ? $approvals : array();
$approvals['ai-json-schema-shim/ai-json-schema-shim.php']['alexblair_ai_failover'] = true;
$approvals['ai/ai.php']['alexblair_ai_failover'] = true;
update_option( 'wpai_connector_approvals', $approvals, false );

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

// 找一个真实账号（排除测试假账号和临时账号）。
$real = null;
foreach ( Accounts::all() as $account ) {
	$id = (string) $account['id'];
	if ( in_array( $id, array( 'acct_fake_pool_test', 'acct_live_a', 'acct_live_b' ), true ) ) {
		continue;
	}
	if ( '' !== (string) $account['api_key'] ) {
		$real = $account;
		break;
	}
}
if ( null === $real ) {
	$fail( 'No real account with an API key was found.' );
}

$catalog = Settings::getModels();
$realModel = '';
foreach ( array( 'opencode-go/hy4-flash' ) as $preferred ) {
	if ( isset( $catalog[ $preferred ] ) && ! empty( $catalog[ $preferred ]['enabled'] ) ) {
		$realModel = $preferred;
		break;
	}
}
if ( '' === $realModel ) {
	foreach ( $catalog as $id => $record ) {
		if ( ! empty( $record['enabled'] ) ) {
			$realModel = (string) $id;
			break;
		}
	}
}
if ( '' === $realModel ) {
	$fail( 'No enabled model found.' );
}

$brokenModel = 'opencode-go/this-model-does-not-exist';
while ( isset( $catalog[ $brokenModel ] ) ) {
	$brokenModel .= '-x';
}

$brokenRecord             = $catalog[ $realModel ];
$brokenRecord['id']       = $brokenModel;
$brokenRecord['name']     = 'Broken Model (invalid id)';
$brokenRecord['enabled']  = 1;
$catalog[ $brokenModel ]  = $brokenRecord;
update_option( 'alexblair_ai_failover_models', $catalog );

$rows = get_option( 'alexblair_ai_failover_accounts', array() );
$rows = array_values(
	array_filter(
		(array) $rows,
		static function ( $row ) {
			return ! in_array( (string) ( $row['id'] ?? '' ), array( 'acct_live_a', 'acct_live_b' ), true );
		}
	)
);

$accountRow = static function ( string $id, string $label, array $source ) : array {
	return array(
		'id'            => $id,
		'label'         => $label,
		'preset'        => (string) $source['preset'],
		'protocol'      => (string) $source['protocol'],
		'base_url'      => (string) $source['base_url'],
		'api_key'       => (string) $source['api_key'],
		'headers'       => is_array( $source['headers'] ) ? $source['headers'] : array(),
		'timeout'       => (int) $source['timeout'],
		'sslverify'     => ! empty( $source['sslverify'] ),
		'enabled'       => true,
		'weight'        => 1,
		'cost'          => 1.0,
		'manual_models' => '',
		'last_detect'   => 0,
	);
};

$rows[] = $accountRow( 'acct_live_a', 'Live A (broken model)', $real );
$rows[] = $accountRow( 'acct_live_b', 'Live B (real model)', $real );
update_option( 'alexblair_ai_failover_accounts', array_values( $rows ) );

$members = get_option( 'alexblair_ai_failover_account_models', array() );
$members = is_array( $members ) ? $members : array();
$members['acct_live_a'] = array( 'models' => array( $brokenModel => 1 ), 'detected_at' => time() );
$members['acct_live_b'] = array( 'models' => array( $realModel => 1 ), 'detected_at' => time() );
update_option( 'alexblair_ai_failover_account_models', $members );

update_option( 'alexblair_ai_failover_model_fallbacks', array( $brokenModel => 'acct_live_b:' . $realModel ) );
update_option( 'alexblair_ai_failover_model_pins', array( $brokenModel => 'acct_live_a' ) );
update_option(
	'alexblair_ai_failover_pool_settings',
	array(
		'strategy'          => 'priority',
		'max_attempts'      => 3,
		'cooldown'          => 0,
		'retry_network'     => 1,
		'retry_bad_request' => 1,
		'retry_status'      => array( 400, 401, 403, 404, 408, 409, 429, 500, 502, 503 ),
		'hedge_timeout'     => 0,
	)
);
update_option( 'alexblair_ai_failover_account_health', array() );

RouterLog::clear();
Accounts::resetCache();
Settings::invalidateModelCache();

echo 'A (broken model): ' . $brokenModel . "\n";
echo 'B (real model): ' . $realModel . "\n";
echo "Same base URL and same API key for both accounts.\n";

$passed = false;
$error  = '';

try {
	$model  = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', $brokenModel );
	$result = AiClient::prompt( 'Respond with exactly: OK' )->usingModel( $model )->generateTextResult();
	$text   = '';
	$cands  = $result->getCandidates();
	if ( ! empty( $cands ) ) {
		$parts = $cands[0]->getMessage()->getParts();
		$text  = isset( $parts[0] ) ? (string) $parts[0]->getText() : '';
	}

	$log      = RouterLog::all();
	$aFail    = false;
	$bOk      = false;
	$attempts = array();
	foreach ( $log as $event ) {
		$accountId = (string) ( $event['account'] ?? '' );
		if ( ! in_array( $accountId, array( 'acct_live_a', 'acct_live_b' ), true ) ) {
			continue;
		}
		$attempts[] = $event;
		if ( 'acct_live_a' === $accountId && empty( $event['ok'] ) ) {
			$aFail = true;
		}
		if ( 'acct_live_b' === $accountId && ! empty( $event['ok'] ) ) {
			$bOk = true;
		}
	}

	$orderOk = isset( $attempts[0], $attempts[1] )
		&& 'acct_live_a' === (string) ( $attempts[0]['account'] ?? '' )
		&& 'acct_live_b' === (string) ( $attempts[1]['account'] ?? '' );

	$passed = $aFail && $bOk && $orderOk && '' !== trim( $text );
	if ( ! $passed ) {
		$error = 'Expected A failure then B success was not observed.';
	}

	echo 'Result text: ' . ( '' !== $text ? substr( $text, 0, 120 ) : '(empty)' ) . "\n";
	echo "Attempts:\n";
	foreach ( $attempts as $event ) {
		echo '  - ' . ( $event['label'] ?? $event['account'] ?? '' )
			. ' attempt=' . ( $event['attempt'] ?? '' )
			. ' status=' . ( (int) ( $event['status'] ?? 0 ) === 0 ? 'network' : (int) $event['status'] )
			. ' ok=' . ( ! empty( $event['ok'] ) ? 'yes' : 'no' )
			. ' ms=' . ( $event['ms'] ?? 0 ) . "\n";
	}
} catch ( \Throwable $e ) {
	$error = $e->getMessage();
	echo 'Exception: ' . substr( $error, 0, 300 ) . "\n";
} finally {
	$restore();
	RouterLog::clear();
}

if ( $passed ) {
	echo "PASS: same key/API, account A failed on its model, account B succeeded with its model.\n";
	exit( 0 );
}

echo 'FAIL: ' . $error . "\n";
exit( 1 );
