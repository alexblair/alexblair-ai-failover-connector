<?php

/**
 * 请求体归一化离线测试：验证结构化输出修复与 thinking 开关。
 *
 * 用法：php tests/request-payload.php
 *
 * @package AlexBlair\AiFailoverConnector
 */

$pluginDir = dirname( __DIR__ );
require $pluginDir . '/src/Support/RequestPayload.php';

use AlexBlair\AiFailoverConnector\Support\RequestPayload;

$failures = array();

$check = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $label;
	}
};

// 1. 裸 schema 被包装成 name + schema。
$raw = array(
	'model'            => 'gpt-4o',
	'response_format' => array(
		'type'         => 'json_schema',
		'json_schema' => array(
			'type'       => 'object',
			'properties' => array( 'title' => array( 'type' => 'string' ) ),
		),
	),
);
$out = RequestPayload::normalizeJsonSchema( $raw );
$check( isset( $out['response_format']['json_schema']['name'] ), '裸 schema 缺少 name' );
$check( 'response_schema' === $out['response_format']['json_schema']['name'], '默认 name 不正确' );
$check( isset( $out['response_format']['json_schema']['schema']['type'] ), 'schema 层丢失' );
$check( ! isset( $out['response_format']['json_schema']['schema']['name'] ), '内层 schema 残留 name' );

// 2. 已包装的请求不应被二次包装。
$wrapped = array(
	'response_format' => array(
		'type'         => 'json_schema',
		'json_schema' => array(
			'name'   => 'already_wrapped',
			'schema' => array( 'type' => 'object' ),
		),
	),
);
$check( $wrapped === RequestPayload::normalizeJsonSchema( $wrapped ), '已包装请求被错误改写' );

// 3. name 清洗与截断，strict/description 保留。
$named = array(
	'response_format' => array(
		'type'         => 'json_schema',
		'json_schema' => array(
			'name'        => 'bad name! ' . str_repeat( 'x', 70 ),
			'type'        => 'object',
			'strict'      => true,
			'description' => 'test',
		),
	),
);
$out = RequestPayload::normalizeJsonSchema( $named );
$js  = $out['response_format']['json_schema'];
$check( 64 === strlen( $js['name'] ), 'name 未截断到 64 字符' );
$check( 1 === preg_match( '/^[a-zA-Z0-9_-]+$/', $js['name'] ), 'name 含非法字符' );
$check( true === $js['strict'], 'strict 未保留' );
$check( 'test' === $js['description'], 'description 未保留' );

// 4. 非 json_schema 的响应格式原样返回。
$text = array( 'response_format' => array( 'type' => 'text' ) );
$check( $text === RequestPayload::normalizeJsonSchema( $text ), '非 json_schema 被改写' );

// 5. thinking 开关。
$on = RequestPayload::applyDisableThinking( array( 'model' => 'qwen' ), true );
$check( false === $on['thinking'], 'thinking 未关闭' );
$check( 'low' === $on['reasoning_effort'], 'reasoning_effort 未设置' );
$check( false === $on['chat_template_kwargs']['enable_thinking'], 'chat_template_kwargs 未设置' );
$check( ! isset( $on['max_thinking_tokens'] ), '不应发送 max_thinking_tokens' );
$check( array( 'model' => 'qwen' ) === RequestPayload::applyDisableThinking( array( 'model' => 'qwen' ), false ), '关闭开关时不应改动请求体' );

if ( ! empty( $failures ) ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

echo "OK: json_schema normalization + disable thinking\n";
echo "REQUEST_PAYLOAD_OK\n";
