<?php

/**
 * 集成测试用的本地 mock provider（PHP 内置服务器路由脚本）。
 *
 * 启动（由 tests/run-integration.sh 负责）：
 *   AB_OAIC_MOCK_STATE=/tmp/state.json php -S 127.0.0.1:PORT tests/mock-provider.php
 *
 * 支持：
 *   POST /__reset     写入场景
 *   GET  /__health    健康检查
 *   GET  /__requests  返回已记录的请求
 *   GET  /a/v1/models /b/v1/models
 *   POST /a/v1/chat/completions /b/v1/chat/completions
 *   POST /a/v1/messages /b/v1/messages
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

$state_file = getenv( 'AB_OAIC_MOCK_STATE' );
if ( ! is_string( $state_file ) || '' === $state_file ) {
	$state_file = sys_get_temp_dir() . '/alexblair_ai_failover_mock_state.json';
}

$defaults = array(
	'requests'         => array(),
	'a_count'          => 0,
	'a_fail_first'     => true,
	'a_status'         => 500,
	'a_status_after'   => 200,
	'b_status'         => 200,
	'anthropic_status' => 200,
);

/**
 * 读取状态。
 *
 * @param string              $file     状态文件。
 * @param array<string,mixed> $defaults 默认值。
 * @return array<string,mixed> 状态。
 */
function alexblair_ai_failover_mock_load( string $file, array $defaults ): array {
	if ( ! is_file( $file ) ) {
		return $defaults;
	}

	$json = json_decode( (string) file_get_contents( $file ), true );

	return is_array( $json ) ? array_merge( $defaults, $json ) : $defaults;
}

/**
 * 写入状态。
 *
 * @param string              $file  状态文件。
 * @param array<string,mixed> $state 状态。
 * @return void
 */
function alexblair_ai_failover_mock_save( string $file, array $state ): void {
	file_put_contents( $file, (string) json_encode( $state ), LOCK_EX );
}

/**
 * 读取请求头（兼容内置服务器）。
 *
 * @return array<string,string> 请求头。
 */
function alexblair_ai_failover_mock_headers(): array {
	$headers = array();
	if ( function_exists( 'getallheaders' ) ) {
		foreach ( (array) getallheaders() as $name => $value ) {
			$headers[ strtolower( (string) $name ) ] = (string) $value;
		}
		return $headers;
	}

	foreach ( $_SERVER as $key => $value ) {
		if ( 0 === strpos( (string) $key, 'HTTP_' ) ) {
			$name = strtolower( str_replace( '_', '-', substr( (string) $key, 5 ) ) );
			$headers[ $name ] = (string) $value;
		}
	}
	if ( isset( $_SERVER['CONTENT_TYPE'] ) ) {
		$headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
	}

	return $headers;
}

/**
 * 输出 JSON 并结束。
 *
 * @param int                 $status HTTP 状态。
 * @param array<string,mixed> $data   数据。
 * @return void
 */
function alexblair_ai_failover_mock_json( int $status, array $data ): void {
	http_response_code( $status );
	header( 'Content-Type: application/json' );
	echo (string) json_encode( $data );
	exit;
}

$state   = alexblair_ai_failover_mock_load( $state_file, $defaults );
$method  = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
$path    = (string) ( parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) ?: '/' );
$body    = (string) file_get_contents( 'php://input' );
$headers = alexblair_ai_failover_mock_headers();

if ( '/__health' === $path ) {
	alexblair_ai_failover_mock_json( 200, array( 'ok' => true ) );
}

if ( '/__reset' === $path ) {
	$scenario = json_decode( $body, true );
	$state    = array_merge( $defaults, is_array( $scenario ) ? $scenario : array() );
	$state['requests'] = array();
	alexblair_ai_failover_mock_save( $state_file, $state );
	alexblair_ai_failover_mock_json( 200, array( 'ok' => true ) );
}

if ( '/__requests' === $path ) {
	alexblair_ai_failover_mock_json( 200, array( 'requests' => $state['requests'] ) );
}

// 记录真实请求（不记录控制端点）。
$state['requests'][] = array(
	'method'  => $method,
	'path'    => $path,
	'headers' => $headers,
	'body'    => json_decode( $body, true ),
	'time'    => time(),
);

// /models：给目录探测用。
if ( '/models' === substr( $path, -7 ) ) {
	alexblair_ai_failover_mock_save( $state_file, $state );
	alexblair_ai_failover_mock_json(
		200,
		array(
			'data' => array(
				array( 'id' => 'test-model', 'object' => 'model' ),
				array( 'id' => 'fallback-model', 'object' => 'model' ),
				array( 'id' => 'claude-test', 'object' => 'model' ),
				array( 'id' => 'shared-model', 'object' => 'model' ),
			),
		)
	);
}

// OpenAI chat/completions。
if ( '/a/v1/chat/completions' === $path || '/b/v1/chat/completions' === $path ) {
	$requestData  = json_decode( $body, true );
	$requestModel = is_array( $requestData ) && isset( $requestData['model'] ) ? (string) $requestData['model'] : '';

	// 模拟“模型不存在”的真实上游错误，用于测试同 Key/API 的账号切换。
	if ( 'broken-model' === $requestModel ) {
		alexblair_ai_failover_mock_save( $state_file, $state );
		alexblair_ai_failover_mock_json(
			404,
			array(
				'error' => array(
					'message' => 'model not found: broken-model',
					'type'    => 'mock_model_not_found',
				),
			)
		);
	}

	$is_a = 0 === strpos( $path, '/a/' );
	if ( $is_a ) {
		++$state['a_count'];
	}

	$fail   = $is_a && ! empty( $state['a_fail_first'] ) && (int) $state['a_count'] <= 1;
	$status = $fail
		? (int) $state['a_status']
		: ( $is_a ? (int) $state['a_status_after'] : (int) $state['b_status'] );

	if ( $status >= 400 ) {
		alexblair_ai_failover_mock_save( $state_file, $state );
		alexblair_ai_failover_mock_json(
			$status,
			array(
				'error' => array(
					'message' => 'mock upstream failure',
					'type'    => 'mock_error',
				),
			)
		);
	}

	$data  = json_decode( $body, true );
	$model = is_array( $data ) && isset( $data['model'] ) ? (string) $data['model'] : 'test-model';

	alexblair_ai_failover_mock_save( $state_file, $state );
	alexblair_ai_failover_mock_json(
		200,
		array(
			'id'      => 'mock-' . uniqid(),
			'object'  => 'chat.completion',
			'created' => time(),
			'model'   => $model,
			'choices' => array(
				array(
					'index'         => 0,
					'message'       => array(
						'role'    => 'assistant',
						'content' => 'ok from ' . ( $is_a ? 'a' : 'b' ),
					),
					'finish_reason' => 'stop',
				),
			),
			'usage'   => array(
				'prompt_tokens'     => 1,
				'completion_tokens' => 1,
				'total_tokens'      => 2,
			),
		)
	);
}

// Anthropic messages。
if ( '/a/v1/messages' === $path || '/b/v1/messages' === $path ) {
	$is_a   = 0 === strpos( $path, '/a/' );
	$status = (int) $state['anthropic_status'];

	if ( $status >= 400 ) {
		alexblair_ai_failover_mock_save( $state_file, $state );
		alexblair_ai_failover_mock_json(
			$status,
			array(
				'type'  => 'error',
				'error' => array(
					'type'    => 'mock_error',
					'message' => 'mock anthropic failure',
				),
			)
		);
	}

	$data  = json_decode( $body, true );
	$model = is_array( $data ) && isset( $data['model'] ) ? (string) $data['model'] : 'claude-test';

	alexblair_ai_failover_mock_save( $state_file, $state );
	alexblair_ai_failover_mock_json(
		200,
		array(
			'id'          => 'msg_' . uniqid(),
			'type'        => 'message',
			'role'        => 'assistant',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => 'ok from anthropic ' . ( $is_a ? 'a' : 'b' ),
				),
			),
			'model'       => $model,
			'stop_reason' => 'end_turn',
			'usage'       => array(
				'input_tokens'  => 1,
				'output_tokens' => 1,
			),
		)
	);
}

alexblair_ai_failover_mock_save( $state_file, $state );
alexblair_ai_failover_mock_json( 404, array( 'error' => 'not found' ) );
