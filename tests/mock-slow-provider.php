<?php

/**
 * 慢速 mock provider：用于测试 hedge_timeout / 网络超时切换。
 *
 * 由 tests/run-integration.sh 在第二个端口启动；除 /__health 外，
 * 所有请求先 sleep 3 秒再返回一个正常的 OpenAI chat completion。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

$path = (string) ( parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) ?: '/' );

if ( '/__health' === $path ) {
	http_response_code( 200 );
	header( 'Content-Type: application/json' );
	echo '{"ok":true}';
	exit;
}

// 模型目录探测保持快速返回，避免测试结束阶段被慢响应拖住。
if ( '/models' === substr( $path, -7 ) ) {
	http_response_code( 200 );
	header( 'Content-Type: application/json' );
	echo (string) json_encode(
		array(
			'data' => array(
				array( 'id' => 'slow-model', 'object' => 'model' ),
			),
		)
	);
	exit;
}

usleep( 3000000 );

$body  = (string) file_get_contents( 'php://input' );
$data  = json_decode( $body, true );
$model = is_array( $data ) && isset( $data['model'] ) ? (string) $data['model'] : 'slow-model';

http_response_code( 200 );
header( 'Content-Type: application/json' );
echo (string) json_encode(
	array(
		'id'      => 'slow-' . uniqid(),
		'object'  => 'chat.completion',
		'created' => time(),
		'model'   => $model,
		'choices' => array(
			array(
				'index'         => 0,
				'message'       => array(
					'role'    => 'assistant',
					'content' => 'ok from slow',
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
