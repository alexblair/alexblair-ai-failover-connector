<?php

/**
 * 真实环境故障转移测试：真账号 + 假账号。
 *
 * 用法（在插件目录）：
 *   bash tests/run-live-failover.sh
 * 或：
 *   wp --allow-root --path=<site> eval-file tests/live-failover.php
 *
 * 它做四件事：
 * 1. 找到带真实 Key 的账号，确保存在一个假 Key 测试账号；
 * 2. 临时把测试模型的首选账号指向假账号（只改 model_pins，不改账号顺序）；
 * 3. 发起一次真实的 AI 请求，验证「假账号先失败 → 真账号成功」；
 * 4. 恢复 model_pins 与健康状态，保留路由日志作为证据。
 *
 * 不会打印任何 Key。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "SKIP: run this with `bash tests/run-live-failover.sh` (it needs WordPress).\n" );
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

$fakeId = 'acct_fake_pool_test';

// 1) 找一个带真实 Key 的账号（排除测试假账号）。
$real = null;
$fake = null;
foreach ( Accounts::all() as $account ) {
	if ( $fakeId === (string) $account['id'] ) {
		$fake = $account;
		continue;
	}
	if ( null === $real && '' !== (string) $account['api_key'] ) {
		$real = $account;
	}
}

if ( null === $real ) {
	$fail( 'No account with a real API key was found. Enter the real key on the main settings page first.' );
}

// 2) 没有假账号就补一个（与真账号同 endpoint，仅 Key 是假的）。
if ( null === $fake ) {
	$fake = Accounts::upsertFromInput(
		array(
			'id'            => $fakeId,
			'label'         => 'Fake test account (invalid key)',
			'preset'        => (string) $real['preset'],
			'protocol'      => (string) $real['protocol'],
			'base_url'      => (string) $real['base_url'],
			'api_key'       => 'sk-fake-pool-test-invalid',
			'headers'       => is_array( $real['headers'] ) ? $real['headers'] : array(),
			'timeout'       => (string) $real['timeout'],
			'sslverify'     => ! empty( $real['sslverify'] ) ? '1' : '0',
			'enabled'       => '1',
			'weight'        => '1',
			'manual_models' => (string) $real['manual_models'],
		)
	);
	if ( null === $fake ) {
		$fail( 'Could not create the fake test account.' );
	}
}

// 3) 确保假账号提供真账号的全部模型，这样它才会成为候选。
$realModels = Accounts::modelIdsForAccount( (string) $real['id'] );
if ( empty( $realModels ) ) {
	$fail( 'The real account has no detected models. Run「Detect models」first.' );
}
Accounts::saveAccountModels( (string) $fake['id'], $realModels );

// 4) 选一个已启用的模型，优先使用当前 opcode 模型。
$catalog  = Settings::getModels();
$modelId  = '';
foreach ( array( 'opencode-go/hy4-flash' ) as $preferred ) {
	if ( isset( $catalog[ $preferred ] ) && ! empty( $catalog[ $preferred ]['enabled'] ) ) {
		$modelId = $preferred;
		break;
	}
}
if ( '' === $modelId ) {
	foreach ( $catalog as $id => $record ) {
		if ( ! empty( $record['enabled'] ) ) {
			$modelId = (string) $id;
			break;
		}
	}
}
if ( '' === $modelId ) {
	$fail( 'No enabled model found. Enable at least one model first.' );
}

// 5) 保存并临时设置首选账号：假账号第一，真账号第二。
$oldPins   = Router::pins();
$oldHealth = get_option( Accounts::HEALTH_OPTION, array() );

Router::savePins( array( $modelId => $fakeId ) );
Accounts::resetHealth();
RouterLog::clear();

echo 'Model: ' . $modelId . "\n";
echo 'Attempt order: ' . $fakeId . ' -> ' . $real['id'] . "\n";

$passed = false;
$error  = '';

try {
	$model  = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', $modelId );
	$result = AiClient::prompt( 'Respond with exactly: OK' )->usingModel( $model )->generateTextResult();
	$text   = '';
	$cands  = $result->getCandidates();
	if ( ! empty( $cands ) ) {
		$parts = $cands[0]->getMessage()->getParts();
		$text  = isset( $parts[0] ) ? (string) $parts[0]->getText() : '';
	}

	$log      = RouterLog::all();
	$attempts = array();
	$fakeFail = false;
	$realOk   = false;
	foreach ( $log as $event ) {
		if ( (string) ( $event['model'] ?? '' ) !== $modelId ) {
			continue;
		}
		$attempts[] = $event;
		if ( (string) ( $event['account'] ?? '' ) === $fakeId && empty( $event['ok'] ) ) {
			$fakeFail = true;
		}
		if ( (string) ( $event['account'] ?? '' ) === $real['id'] && ! empty( $event['ok'] ) ) {
			$realOk = true;
		}
	}

	$first     = isset( $attempts[0] ) ? $attempts[0] : array();
	$second    = isset( $attempts[1] ) ? $attempts[1] : array();
	$orderOk   = (string) ( $first['account'] ?? '' ) === $fakeId
		&& (string) ( $second['account'] ?? '' ) === (string) $real['id'];

	$passed = $orderOk && $fakeFail && $realOk && '' !== trim( $text );
	if ( ! $passed ) {
		$error = 'Expected order fake -> real was not observed, or the result text is empty.';
	}

	echo 'Result text: ' . ( '' !== $text ? substr( $text, 0, 120 ) : '(empty)' ) . "\n";
	echo "Attempts:\n";
	foreach ( $log as $event ) {
		if ( (string) ( $event['model'] ?? '' ) !== $modelId ) {
			continue;
		}
		echo '  - ' . ( $event['label'] ?? $event['account'] ?? '' )
			. ' attempt=' . ( $event['attempt'] ?? '' )
			. ' status=' . ( (int) ( $event['status'] ?? 0 ) === 0 ? 'network' : (int) $event['status'] )
			. ' ok=' . ( ! empty( $event['ok'] ) ? 'yes' : 'no' )
			. ' ms=' . ( $event['ms'] ?? 0 ) . "\n";
	}
} catch ( \Throwable $e ) {
	$error = $e->getMessage();
	echo "Exception: " . substr( $error, 0, 300 ) . "\n";
} finally {
	Router::savePins( $oldPins );
	if ( is_array( $oldHealth ) && ! empty( $oldHealth ) ) {
		update_option( Accounts::HEALTH_OPTION, $oldHealth );
	} else {
		delete_option( Accounts::HEALTH_OPTION );
	}
	Accounts::resetCache();
}

if ( $passed ) {
	echo "PASS: fake account failed first, real account succeeded.\n";
	exit( 0 );
}

echo "FAIL: " . $error . "\n";
fwrite( STDERR, "Hint: check the AI connector approval page (Tools → Connector Approvals) if the error mentions approval.\n" );
exit( 1 );
