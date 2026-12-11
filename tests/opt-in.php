<?php

/**
 * 离线测试：WP_SECRETS_KEY 写入必须是默认关闭的 opt-in。
 *
 * 用法：php tests/opt-in.php
 */

$pluginDir = dirname( __DIR__ );
$GLOBALS['alexblair_ai_failover_optin_options'] = array();

function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['alexblair_ai_failover_optin_options'] )
		? $GLOBALS['alexblair_ai_failover_optin_options'][ $key ]
		: $default;
}

require $pluginDir . '/src/Support/Settings.php';

$failures = array();
$check = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $label;
	}
};

$class = '\\AlexBlair\\AiFailoverConnector\\Support\\Settings';

// 未配置时必须关闭。
$check( false === $class::isSecretsKeyEnabled(), '默认应为关闭' );

// 只有显式存为 1 才开启。
$GLOBALS['alexblair_ai_failover_optin_options']['alexblair_ai_failover_secrets_key_enabled'] = '1';
$check( true === $class::isSecretsKeyEnabled(), "存为 '1' 应开启" );

$GLOBALS['alexblair_ai_failover_optin_options']['alexblair_ai_failover_secrets_key_enabled'] = '0';
$check( false === $class::isSecretsKeyEnabled(), "存为 '0' 应关闭" );

$GLOBALS['alexblair_ai_failover_optin_options']['alexblair_ai_failover_secrets_key_enabled'] = '';
$check( false === $class::isSecretsKeyEnabled(), '空值应关闭' );

if ( ! empty( $failures ) ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

echo "OK: WP_SECRETS_KEY is opt-in and off by default\n";
echo "OPT_IN_OK\n";
