<?php

/**
 * 离线测试：服务商预设数据文件与加载器。
 *
 * 用法：php tests/presets.php
 */

$pluginDir = dirname( __DIR__ );
require $pluginDir . '/src/Support/ProviderPresets.php';

use AlexBlair\AiFailoverConnector\Support\ProviderPresets;

$failures = array();
$check = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $label;
	}
};

$presets = ProviderPresets::all();
$check( count( $presets ) >= 100, '预设数量过少' );

$anthropic = 0;
foreach ( $presets as $preset ) {
	if ( 'anthropic' === $preset['protocol'] ) {
		$anthropic++;
	}
}
$check( $anthropic >= 5, 'Anthropic 协议预设过少' );

$ids = array();
foreach ( $presets as $preset ) {
	$check( isset( $preset['id'], $preset['name'], $preset['base_url'] ), '预设缺少必要字段' );
	$ids[] = $preset['id'];
	$check( 0 === strpos( (string) $preset['base_url'], 'http' ), 'base_url 不是 http(s)：' . $preset['id'] );
	$check( false === strpos( (string) $preset['base_url'], '${' ), 'base_url 含未解析占位符：' . $preset['id'] );
	$check( is_array( $preset['models'] ), 'models 不是数组：' . $preset['id'] );
	$check( in_array( $preset['group'], array( 'domestic', 'plan', 'anthropic', 'aggregator', 'global' ), true ), '未知分组：' . $preset['id'] );
	$check( in_array( $preset['protocol'], array( 'openai', 'anthropic' ), true ), '未知协议：' . $preset['id'] );
}
$check( count( $ids ) === count( array_unique( $ids ) ), '存在重复预设 ID' );

$deepseek = ProviderPresets::get( 'deepseek' );
$check( null !== $deepseek, '找不到 DeepSeek 预设' );
if ( null !== $deepseek ) {
	$check( 'https://api.deepseek.com' === $deepseek['base_url'], 'DeepSeek base_url 不正确' );
	$check( ! empty( $deepseek['models'] ), 'DeepSeek 推荐模型为空' );
}
$check( null === ProviderPresets::get( 'not-a-real-provider' ), '不存在的预设应返回 null' );

if ( ! empty( $failures ) ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

printf( "OK: %d presets loaded, all URLs valid\n", count( $presets ) );
echo "PRESETS_OK\n";
