<?php

/**
 * 多账号路由的离线集成测试（真实 WP + 本地 mock provider）。
 *
 * 由 tests/run-integration.sh 用 `wp eval-file` 运行；需要环境变量
 * AB_OAIC_MOCK_URL 指向 tests/mock-provider.php。
 *
 * 不连接任何真实 AI 服务，也不需要真实 Key；结束后恢复站点原有 option。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "SKIP: run through tests/run-integration.sh\n" );
	exit( 0 );
}

use WordPress\AiClient\AiClient;
use AlexBlair\AiFailoverConnector\Models\TextGenerationModel;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Pool\RouterLog;
use AlexBlair\AiFailoverConnector\Protocols\Anthropic\Models\AnthropicTextGenerationModel;
use AlexBlair\AiFailoverConnector\Support\Settings;

$mock_base = getenv( 'AB_OAIC_MOCK_URL' );
if ( ! is_string( $mock_base ) || '' === $mock_base ) {
	fwrite( STDERR, "SKIP: AB_OAIC_MOCK_URL is not set.\n" );
	exit( 0 );
}
$mock_base = rtrim( $mock_base, '/' );

$slow_base = getenv( 'AB_OAIC_MOCK_SLOW_URL' );
$slow_base = is_string( $slow_base ) && '' !== $slow_base ? rtrim( $slow_base, '/' ) : '';

$failures = 0;
$check    = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( $ok ) {
		echo 'ok: ' . $label . "\n";
		return;
	}
	++$failures;
	fwrite( STDERR, 'FAIL: ' . $label . "\n" );
};

/*
 * 记录真正进入 WordPress HTTP 栈的 AI 请求时间。
 * pre_http_request 同时是 Connector Approval / SSRF / 代理过滤器的入口；
 * 用两次请求的时间差证明“顺序超时对冲”，而不是并行双发。
 */
$http_hits = array();
add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) use ( &$http_hits ) {
		if ( is_string( $url ) && false !== strpos( $url, '/chat/completions' ) ) {
			$http_hits[] = array(
				'url'  => $url,
				'time' => microtime( true ),
			);
		}

		return $preempt;
	},
	20,
	3
);

/*
 * 记录 Requests 层最终使用的选项（优先级 20，晚于插件的 connect_timeout 注入）。
 * 用来验证连接超时只作用于已配置的账号 origin，且没有绕过 WordPress HTTP 栈。
 */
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

/**
 * 备份 option。
 *
 * @param list<string> $names 名称。
 * @return array<string,mixed|null> 备份。
 */
function it_backup( array $names ): array {
	$result = array();
	foreach ( $names as $name ) {
		$result[ $name ] = get_option( $name, null );
	}
	return $result;
}

/**
 * 恢复 option。
 *
 * @param array<string,mixed|null> $backup 备份。
 * @return void
 */
function it_restore( array $backup ): void {
	foreach ( $backup as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	Accounts::resetCache();
	Settings::invalidateModelCache();
}

/**
 * 调用 mock 控制端点。
 *
 * @param string              $base     mock base。
 * @param string              $path     路径。
 * @param array<string,mixed> $data     数据。
 * @param string              $method   HTTP 方法。
 * @return array<string,mixed> 响应。
 */
function it_mock_call( string $base, string $path, array $data = array(), string $method = 'GET' ): array {
	$url  = $base . $path;
	$args = array(
		'method'  => $method,
		'headers' => array( 'Content-Type' => 'application/json' ),
		'body'    => 'POST' === $method ? (string) json_encode( $data ) : null,
		'timeout' => 5,
	);

	$response = 'GET' === $method ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args );
	if ( is_wp_error( $response ) ) {
		// 兜底：直接 file_get_contents（控制端点不携带 connector 凭据）。
		$context = stream_context_create(
			array(
				'http' => array(
					'method'  => $method,
					'header'  => "Content-Type: application/json\r\n",
					'content' => 'POST' === $method ? (string) json_encode( $data ) : '',
					'timeout' => 5,
				),
			)
		);
		$raw = @file_get_contents( $url, false, $context );
		$json = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $json ) ? $json : array();
	}

	$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );

	return is_array( $json ) ? $json : array();
}

/**
 * 重置 mock 场景。
 *
 * @param string              $base     mock base。
 * @param array<string,mixed> $scenario 场景。
 * @return void
 */
function it_mock_reset( string $base, array $scenario ): void {
	it_mock_call( $base, '/__reset', $scenario, 'POST' );
}

/**
 * 取 mock 记录的请求。
 *
 * @param string $base mock base。
 * @return list<array<string,mixed>> 请求。
 */
function it_requests( string $base ): array {
	$data = it_mock_call( $base, '/__requests' );

	return isset( $data['requests'] ) && is_array( $data['requests'] ) ? $data['requests'] : array();
}

/**
 * 大小写不敏感地取请求头。
 *
 * @param array<string,mixed> $request 请求。
 * @param string              $name    头名。
 * @return string 值。
 */
function it_header( array $request, string $name ): string {
	$headers = isset( $request['headers'] ) && is_array( $request['headers'] ) ? $request['headers'] : array();
	$name    = strtolower( $name );
	foreach ( $headers as $key => $value ) {
		if ( strtolower( (string) $key ) === $name ) {
			return (string) $value;
		}
	}

	return '';
}

/**
 * 取请求体字段。
 *
 * @param array<string,mixed> $request 请求。
 * @param string              $key     字段。
 * @return mixed 值。
 */
function it_body( array $request, string $key ) {
	$body = isset( $request['body'] ) && is_array( $request['body'] ) ? $request['body'] : array();

	return $body[ $key ] ?? null;
}

/**
 * 发起一次真实的 AI Client 调用（走本地 mock）。
 *
 * @param string $model_id 模型 ID。
 * @return string 结果文本。
 */
function it_call( string $model_id ): string {
	$model  = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', $model_id );
	$result = AiClient::prompt( 'Respond with exactly: OK' )->usingModel( $model )->generateTextResult();
	$cands  = $result->getCandidates();
	if ( empty( $cands ) ) {
		return '';
	}
	$parts = $cands[0]->getMessage()->getParts();

	return isset( $parts[0] ) ? (string) $parts[0]->getText() : '';
}

/**
 * 写入测试账号与模型目录。
 *
 * @param string $base mock base。
 * @return void
 */
function it_apply_fixture( string $base, string $slow_base = '' ): void {
	$mock_key = 'it-mock-key';

	$account = static function ( string $id, string $label, string $url, string $preset, string $protocol, int $weight ) use ( $mock_key ): array {
		return array(
			'id'            => $id,
			'label'         => $label,
			'preset'        => $preset,
			'protocol'      => $protocol,
			'base_url'      => $url,
			'api_key'       => $mock_key,
			'headers'       => array(),
			'timeout'       => 20,
			'connect_timeout' => 0,
			'sslverify'     => true,
			'enabled'       => true,
			'weight'        => $weight,
			'manual_models' => '',
			'last_detect'   => 0,
		);
	};

	update_option(
		'alexblair_ai_failover_accounts',
		array(
			$account( 'a1', 'Mock A', $base . '/a/v1', '', 'openai', 1 ),
			$account( 'a2', 'Mock B', $base . '/b/v1', '', 'openai', 1 ),
			$account( 'a3', 'Mock Anthropic', $base . '/a/v1', 'minimax', 'anthropic', 1 ),
			$account( 'a4', 'Mock Slow', '' !== $slow_base ? $slow_base . '/slow/v1' : $base . '/slow/v1', '', 'openai', 1 ),
		)
	);

	$model = static function ( string $id, string $name ): array {
		return array(
			'id'                => $id,
			'name'              => $name,
			'model_type'        => 'chat',
			'capabilities'      => array( 'text_generation', 'chat_history' ),
			'context_window'    => 100000,
			'max_output'        => 4096,
			'input_modalities'  => array( 'text' ),
			'output_modalities' => array( 'text' ),
			'supports_tools'    => 1,
			'supports_temperature' => 1,
			'enabled'           => 1,
			'source'            => 'manual',
			'flags'             => array(),
		);
	};

	update_option(
		'alexblair_ai_failover_models',
		array(
			'test-model'     => $model( 'test-model', 'Test Model' ),
			'broken-model'   => $model( 'broken-model', 'Broken Model' ),
			'fallback-model' => $model( 'fallback-model', 'Fallback Model' ),
			'claude-test'    => $model( 'claude-test', 'Claude Test' ),
			'shared-model'   => $model( 'shared-model', 'Shared Model' ),
			'slow-model'     => $model( 'slow-model', 'Slow Model' ),
		)
	);

	update_option(
		'alexblair_ai_failover_account_models',
		array(
			'a1' => array(
				'models'      => array( 'test-model' => 1, 'broken-model' => 1, 'fallback-model' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
			'a2' => array(
				'models'      => array( 'test-model' => 1 ),
				'detected_at' => time(),
			),
			'a3' => array(
				'models'      => array( 'claude-test' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
			'a4' => array(
				'models'      => array( 'slow-model' => 1 ),
				'detected_at' => time(),
			),
		)
	);

	// 慢账号单独设置 1 秒连接超时，用于验证按账号注入。
	$fixture_accounts = get_option( 'alexblair_ai_failover_accounts', array() );
	foreach ( $fixture_accounts as &$fixture_account ) {
		if ( 'a4' === $fixture_account['id'] ) {
			$fixture_account['connect_timeout'] = 1;
		}
	}
	unset( $fixture_account );
	update_option( 'alexblair_ai_failover_accounts', array_values( $fixture_accounts ) );

	update_option( 'alexblair_ai_failover_model_mode', 'manual' );
	update_option(
		'alexblair_ai_failover_pool_settings',
		array(
			'strategy'          => 'priority',
			'max_attempts'      => 3,
			'cooldown'          => 0,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
		)
	);
	update_option( 'alexblair_ai_failover_model_fallbacks', array() );
	update_option( 'alexblair_ai_failover_model_pins', array() );
	update_option( 'alexblair_ai_failover_pools', array() );
	update_option( 'alexblair_ai_failover_account_health', array() );
	delete_option( Router::RR_OPTION );

	RouterLog::clear();
	Accounts::resetCache();
	Settings::invalidateModelCache();
}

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

$backup = it_backup( $backup_names );

// 临时批准 shim（有些站点把 AI 请求归因到 shim；没有该插件时无影响）。
$approvals = get_option( 'wpai_connector_approvals', array() );
$approvals = is_array( $approvals ) ? $approvals : array();
$approvals['ai-json-schema-shim/ai-json-schema-shim.php']['alexblair_ai_failover'] = true;
$approvals['ai/ai.php']['alexblair_ai_failover'] = true;
update_option( 'wpai_connector_approvals', $approvals, false );

try {
	it_apply_fixture( $mock_base, $slow_base );

	// 1) OpenAI 同模型故障转移。
	it_mock_reset( $mock_base, array( 'a_fail_first' => true, 'a_status' => 500, 'b_status' => 200 ) );
	$text  = it_call( 'test-model' );
	$reqs  = it_requests( $mock_base );
	$check( 'ok from b' === $text, 'OpenAI failover returns fallback text' );
	$check( 2 === count( $reqs ), 'OpenAI failover makes 2 requests' );
	$check( '/a/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'first request goes to A' );
	$check( '/b/v1/chat/completions' === ( $reqs[1]['path'] ?? '' ), 'second request goes to B' );
	$check( 'Bearer it-mock-key' === it_header( $reqs[1], 'authorization' ), 'second request uses B key' );
	$check( 'test-model' === it_body( $reqs[1], 'model' ), 'second request keeps model id' );

	// 2) 模型替补（同一账号换模型）。
	update_option(
		'alexblair_ai_failover_account_models',
		array(
			'a1' => array(
				'models'      => array( 'test-model' => 1, 'broken-model' => 1, 'fallback-model' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
			'a2' => array(
				'models'      => array(),
				'detected_at' => time(),
			),
			'a3' => array(
				'models'      => array( 'claude-test' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
		)
	);
	update_option( 'alexblair_ai_failover_model_fallbacks', array( 'test-model' => 'fallback-model' ) );
	Accounts::resetCache();
	it_mock_reset( $mock_base, array( 'a_fail_first' => true, 'a_status' => 500 ) );
	$text = it_call( 'test-model' );
	$reqs = it_requests( $mock_base );
	$check( 'ok from a' === $text, 'model fallback returns fallback model text' );
	$check( 2 === count( $reqs ), 'model fallback makes 2 requests' );
	$check( 'fallback-model' === it_body( $reqs[1], 'model' ), 'second request swaps the model id' );

	// 恢复成员表与替补。
	update_option(
		'alexblair_ai_failover_account_models',
		array(
			'a1' => array(
				'models'      => array( 'test-model' => 1, 'broken-model' => 1, 'fallback-model' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
			'a2' => array(
				'models'      => array( 'test-model' => 1 ),
				'detected_at' => time(),
			),
			'a3' => array(
				'models'      => array( 'claude-test' => 1, 'shared-model' => 1 ),
				'detected_at' => time(),
			),
			'a4' => array(
				'models'      => array( 'slow-model' => 1 ),
				'detected_at' => time(),
			),
		)
	);
	update_option( 'alexblair_ai_failover_model_fallbacks', array() );
	Accounts::resetCache();

	// 2.1) 同一 Key/API 的两个账号：A 用坏模型，B 用真模型。
	update_option( 'alexblair_ai_failover_model_fallbacks', array( 'broken-model' => 'a2:test-model' ) );
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	$text = it_call( 'broken-model' );
	$reqs = it_requests( $mock_base );
	$check( 'ok from b' === $text, 'same-key provider switch returns the B model text' );
	$check( 2 === count( $reqs ), 'same-key provider switch makes 2 requests' );
	$check( '/a/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'first same-key request goes to A' );
	$check( 'broken-model' === it_body( $reqs[0], 'model' ), 'A sends its own (broken) model id' );
	$check( '/b/v1/chat/completions' === ( $reqs[1]['path'] ?? '' ), 'second same-key request goes to B' );
	$check( 'test-model' === it_body( $reqs[1], 'model' ), 'B sends its own model id' );
	$check( it_header( $reqs[0], 'authorization' ) === it_header( $reqs[1], 'authorization' ), 'A and B use the same key' );
	update_option( 'alexblair_ai_failover_model_fallbacks', array() );

	// 3) 每模型首选账号。
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	Router::savePins( array( 'test-model' => 'a2' ) );
	$text = it_call( 'test-model' );
	$reqs = it_requests( $mock_base );
	$check( 'ok from b' === $text, 'pin sends the request to B' );
	$check( '/b/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'pin makes B the first request' );
	Router::savePins( array() );

	// 4) 加权轮询。
	$accounts = get_option( 'alexblair_ai_failover_accounts', array() );
	foreach ( $accounts as &$account ) {
		if ( 'a1' === $account['id'] ) {
			$account['weight'] = 1;
		}
		if ( 'a2' === $account['id'] ) {
			$account['weight'] = 3;
		}
	}
	unset( $account );
	update_option( 'alexblair_ai_failover_accounts', $accounts );
	update_option(
		'alexblair_ai_failover_pool_settings',
		array(
			'strategy'          => 'round_robin',
			'max_attempts'      => 3,
			'cooldown'          => 0,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
		)
	);
	delete_option( Router::RR_OPTION );
	Accounts::resetCache();
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	for ( $i = 0; $i < 4; $i++ ) {
		it_call( 'test-model' );
	}
	$reqs = it_requests( $mock_base );
	$starts = array();
	foreach ( $reqs as $request ) {
		$path = (string) ( $request['path'] ?? '' );
		if ( '/a/v1/chat/completions' === $path ) {
			$starts[] = 'a';
		} elseif ( '/b/v1/chat/completions' === $path ) {
			$starts[] = 'b';
		}
	}
	$check( 4 === count( $starts ), 'weighted round-robin makes 4 requests' );
	$check( 1 === count( array_keys( $starts, 'a', true ) ), 'weight 1/3 gives A one start' );
	$check( 3 === count( array_keys( $starts, 'b', true ) ), 'weight 1/3 gives B three starts' );

	// 恢复策略。
	update_option(
		'alexblair_ai_failover_pool_settings',
		array(
			'strategy'          => 'priority',
			'max_attempts'      => 3,
			'cooldown'          => 0,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
		)
	);

	// 5) Anthropic 适配器。
	it_mock_reset( $mock_base, array( 'anthropic_status' => 200 ) );
	$model = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', 'claude-test' );
	$check( $model instanceof AnthropicTextGenerationModel, 'claude-test uses the Anthropic adapter' );
	$text = it_call( 'claude-test' );
	$reqs = it_requests( $mock_base );
	$check( 'ok from anthropic a' === $text, 'Anthropic adapter parses the response' );
	$check( '/a/v1/messages' === ( $reqs[0]['path'] ?? '' ), 'Anthropic request uses /messages' );
	$check( 'it-mock-key' === it_header( $reqs[0], 'x-api-key' ), 'Anthropic request uses x-api-key' );

	// 6) 协议隔离：shared-model 的 OpenAI 提供方优先，Anthropic 账号被过滤。
	$plan = Router::plan( 'shared-model' );
	$ids  = array();
	foreach ( $plan->candidates() as $candidate ) {
		$ids[] = (string) $candidate['account']['id'];
	}
	$check( array( 'a1' ) === $ids, 'protocol isolation keeps only the OpenAI provider' );
	$shared_model = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', 'shared-model' );
	$check( $shared_model instanceof TextGenerationModel, 'shared-model uses the OpenAI adapter' );

	// 7) 诊断跳过。
	$plan = Router::plan( 'test-model', array( 'a1' ) );
	$ids  = array();
	foreach ( $plan->candidates() as $candidate ) {
		$ids[] = (string) $candidate['account']['id'];
	}
	$check( array( 'a2' ) === $ids, 'simulated failure removes A from the chain' );

	// 8) 跨协议 pin / fallback 必须被忽略。
	Router::savePins( array( 'shared-model' => 'a3' ) );
	$plan = Router::plan( 'shared-model' );
	$ids  = array();
	foreach ( $plan->candidates() as $candidate ) {
		$ids[] = (string) $candidate['account']['id'];
	}
	$check( array( 'a1' ) === $ids, 'cross-protocol pin is ignored' );
	Router::savePins( array() );

	update_option( 'alexblair_ai_failover_model_fallbacks', array( 'shared-model' => 'claude-test' ) );
	$plan = Router::plan( 'shared-model' );
	$ids  = array();
	foreach ( $plan->candidates() as $candidate ) {
		$ids[] = (string) $candidate['account']['id'];
	}
	$check( array( 'a1' ) === $ids, 'cross-protocol fallback is skipped' );
	update_option( 'alexblair_ai_failover_model_fallbacks', array() );

	// 9) 费用优先：a2 成本 1，a1 成本 5，先试 a2。
	$accounts = get_option( 'alexblair_ai_failover_accounts', array() );
	foreach ( $accounts as &$account ) {
		if ( 'a1' === $account['id'] ) { $account['cost'] = 5.0; }
		if ( 'a2' === $account['id'] ) { $account['cost'] = 1.0; }
	}
	unset( $account );
	update_option( 'alexblair_ai_failover_accounts', $accounts );
	update_option(
		'alexblair_ai_failover_pool_settings',
		array(
			'strategy'          => 'cost',
			'max_attempts'      => 3,
			'cooldown'          => 0,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
			'hedge_timeout'     => 0,
		)
	);
	Accounts::resetCache();
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	it_call( 'test-model' );
	$reqs = it_requests( $mock_base );
	$check( '/b/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'cost strategy sends to the cheaper account' );

	// 10) 功能池：虚拟模型只走池内账号，body 使用真实模型。
	update_option(
		'alexblair_ai_failover_pool_settings',
		array(
			'strategy'          => 'priority',
			'max_attempts'      => 3,
			'cooldown'          => 0,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
			'hedge_timeout'     => 0,
		)
	);
	Router::savePools(
		array(
			array(
				'id'       => 'p1',
				'label'    => 'Pool 1',
				'model'    => 'test-model',
				'accounts' => array( 'a1', 'a2' ),
				'enabled'  => '1',
			),
		)
	);
	$poolPlan = Router::plan( 'alexblair_ai_failover_pool_p1' );
	$check( 'alexblair_ai_failover_pool_p1' === $poolPlan->modelId(), 'pool plan keeps the virtual model id' );
	$check( 'test-model' === ( $poolPlan->candidates()[0]['model'] ?? '' ), 'pool plan uses the real model id' );
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	$poolText = it_call( 'alexblair_ai_failover_pool_p1' );
	$poolReqs = it_requests( $mock_base );
	$check( 'ok from a' === $poolText, 'pool virtual model returns a response' );
	$check( 'test-model' === it_body( $poolReqs[0], 'model' ), 'pool rewrites the body to the real model id' );
	$poolModel = AiClient::defaultRegistry()->getProviderModel( 'alexblair_ai_failover', 'alexblair_ai_failover_pool_p1' );
	$check( $poolModel instanceof TextGenerationModel, 'pool model uses the OpenAI adapter' );
	Router::savePools( array() );

	// 11) 可重试状态：429 / 503 都会切到下一个账号。
	foreach ( array( 429, 503 ) as $status ) {
		update_option( 'alexblair_ai_failover_account_health', array() );
		RouterLog::clear();
		it_mock_reset( $mock_base, array( 'a_fail_first' => true, 'a_status' => $status, 'b_status' => 200 ) );
		$result = it_call( 'test-model' );
		$reqs   = it_requests( $mock_base );
		$check( 'ok from b' === $result, 'HTTP ' . $status . ' fails over to the next account' );
		$check( 2 === count( $reqs ), 'HTTP ' . $status . ' makes exactly 2 requests' );
		$check(
			(int) ( RouterLog::all()[0]['status'] ?? 0 ) === $status,
			'HTTP ' . $status . ' is recorded as the first failure'
		);
	}

	// 12) 不可重试的 400：只发一次，不把坏请求打给所有账号。
	update_option( 'alexblair_ai_failover_account_health', array() );
	RouterLog::clear();
	it_mock_reset( $mock_base, array( 'a_fail_first' => true, 'a_status' => 400, 'b_status' => 200 ) );
	$caught = '';
	try {
		it_call( 'test-model' );
	} catch ( \Throwable $e ) {
		$caught = $e->getMessage();
	}
	$reqs = it_requests( $mock_base );
	$check( 1 === count( $reqs ), 'non-retryable 400 is not replayed to other accounts' );
	$check( '/a/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'non-retryable 400 stays on the first account' );
	$check( '' !== $caught, 'non-retryable 400 surfaces an error' );

	// 13) 超时对冲：首个慢账号 1 秒超时后切到 B。
	Router::saveSettings(
		array(
			'strategy'          => 'priority',
			'max_attempts'      => 3,
			'retry_network'     => 1,
			'retry_bad_request' => 0,
			'retry_status'      => array( 401, 403, 404, 429, 500, 502, 503 ),
			'hedge_timeout'     => 1,
		)
	);
	update_option( 'alexblair_ai_failover_model_fallbacks', array( 'slow-model' => 'a2:test-model' ) );
	update_option( 'alexblair_ai_failover_model_pins', array( 'slow-model' => 'a4' ) );
	Accounts::resetCache();
	RouterLog::clear();
	it_mock_reset( $mock_base, array( 'a_fail_first' => false, 'b_status' => 200 ) );
	$http_hits     = array();
	$requests_hits = array();
	$started       = microtime( true );
	$hedged    = it_call( 'slow-model' );
	$elapsed   = microtime( true ) - $started;
	$reqs      = it_requests( $mock_base );
	$events    = RouterLog::all();
	$check( 'ok from b' === $hedged, 'hedge timeout falls back to the next account' );
	$check( 1 === count( $reqs ), 'hedge timeout sends the retry to the mock B only' );
	$check( '/b/v1/chat/completions' === ( $reqs[0]['path'] ?? '' ), 'hedged retry goes to account B' );
	$check( $elapsed < 2.5, 'hedge returns before the slow upstream finishes (elapsed=' . round( $elapsed, 2 ) . 's)' );
	$check(
		2 === count( $requests_hits ),
		'both hedge attempts pass through the Requests layer (WordPress HTTP stack intact)'
	);
	$check(
		1 === ( $requests_hits[0]['connect_timeout'] ?? null ),
		'slow account injects its 1s connect_timeout at the Requests layer'
	);
	$check(
		10 === (int) ( $requests_hits[1]['connect_timeout'] ?? 0 ),
		'account B keeps the Requests default connect timeout (10s)'
	);
	$check(
		isset( $requests_hits[0]['url'] ) && false !== strpos( (string) $requests_hits[0]['url'], '/slow/' ),
		'connect_timeout is applied only to the configured slow origin'
	);
	$check(
		2 === count( $http_hits ),
		'both hedge attempts pass through pre_http_request (WP HTTP safety chain)'
	);
	$check(
		isset( $http_hits[0]['url'] ) && false !== strpos( (string) $http_hits[0]['url'], '/slow/' ),
		'first hedge attempt goes through the WordPress HTTP stack to the slow account'
	);
	$check(
		isset( $http_hits[1]['url'] ) && false !== strpos( (string) $http_hits[1]['url'], '/b/' ),
		'second hedge attempt goes through the WordPress HTTP stack to account B'
	);
	$hedge_gap = isset( $http_hits[0]['time'], $http_hits[1]['time'] )
		? (float) $http_hits[1]['time'] - (float) $http_hits[0]['time']
		: 0.0;
	$check( $hedge_gap >= 0.9, 'hedge is sequential, not parallel (gap=' . round( $hedge_gap, 2 ) . 's)' );
	$check( $elapsed >= 0.9, 'hedge waits for the first timeout before switching (elapsed=' . round( $elapsed, 2 ) . 's)' );
	$check( 0 === (int) ( $events[0]['status'] ?? -1 ), 'first hedge attempt is logged as a network timeout' );
	$check( ! empty( $events[1]['ok'] ), 'second hedge attempt is logged as successful' );
	update_option( 'alexblair_ai_failover_model_fallbacks', array() );
	update_option( 'alexblair_ai_failover_model_pins', array() );
	Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3, 'hedge_timeout' => 0 ) );
	Accounts::resetCache();

	// 14) 模型目录聚合：清空目录后从 mock /models 重新聚合。
	update_option( 'alexblair_ai_failover_model_mode', 'api' );
	delete_option( 'alexblair_ai_failover_models' );
	delete_option( 'alexblair_ai_failover_account_models' );
	Accounts::resetCache();
	Settings::invalidateModelCache();

	$directory = \AlexBlair\AiFailoverConnector\Provider\AiFailoverProvider::modelMetadataDirectory();
	if ( method_exists( $directory, 'invalidateCaches' ) ) {
		$directory->invalidateCaches();
	}
	$listed = $directory->listModelMetadata();
	$listed_ids = array();
	foreach ( $listed as $metadata ) {
		$listed_ids[] = $metadata->getId();
	}
	sort( $listed_ids );
	$check( in_array( 'test-model', $listed_ids, true ) && in_array( 'claude-test', $listed_ids, true ), 'directory aggregates /models across accounts' );

	$members = Accounts::modelsMap();
	$check( isset( $members['a1']['models']['test-model'] ), 'directory writes A memberships' );
	$check( isset( $members['a3']['models']['claude-test'] ), 'directory writes Anthropic memberships' );
} catch ( \Throwable $e ) {
	fwrite( STDERR, 'FAIL: exception: ' . $e->getMessage() . "\n" );
	++$failures;
} finally {
	it_restore( $backup );
	RouterLog::clear();
}

if ( $failures > 0 ) {
	fwrite( STDERR, "\n{$failures} integration test(s) failed.\n" );
	exit( 1 );
}

echo "\nAll AI Pool integration tests passed.\n";
exit( 0 );
