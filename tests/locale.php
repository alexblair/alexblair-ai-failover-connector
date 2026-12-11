<?php

/**
 * 离线测试：语言覆盖选项与语种判定。
 *
 * 用法：php tests/locale.php
 */

$pluginDir = dirname( __DIR__ );
$GLOBALS['alexblair_ai_failover_test_locale_option'] = '';
$GLOBALS['alexblair_ai_failover_test_wp_locale']     = 'zh_CN';

function get_option( $key, $default = false ) {
	return $key === 'alexblair_ai_failover_locale' ? $GLOBALS['alexblair_ai_failover_test_locale_option'] : $default;
}

function determine_locale() {
	return $GLOBALS['alexblair_ai_failover_test_wp_locale'];
}

// 记录 load_textdomain 的实参，验证译文注册时没有传入覆盖 locale。
$GLOBALS['alexblair_ai_failover_test_loaded'] = array();

function load_textdomain( $domain, $mofile, $locale = null ) {
	$GLOBALS['alexblair_ai_failover_test_loaded'][] = array( $domain, $mofile, $locale );
	return true;
}

require $pluginDir . '/src/Support/Locale.php';

use AlexBlair\AiFailoverConnector\Support\Locale;

$failures = array();
$check = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( ! $ok ) {
		$failures[] = $label;
	}
};

$check( array( 'zh_CN', 'zh_TW', 'en_US' ) === Locale::SUPPORTED, '支持语种不正确' );
$check( '' === Locale::override(), '默认应跟随 WordPress' );
$check( 'zh_CN' === Locale::active(), '默认应取 WordPress 语种' );

$GLOBALS['alexblair_ai_failover_test_wp_locale'] = 'ja';
$check( 'en_US' === Locale::active(), '未支持语种应回退英文' );

$GLOBALS['alexblair_ai_failover_test_locale_option'] = 'zh_TW';
$check( 'zh_TW' === Locale::override(), '应读取用户覆盖值' );
$check( 'zh_TW' === Locale::active(), '用户覆盖应优先于 WordPress' );

$GLOBALS['alexblair_ai_failover_test_locale_option'] = 'invalid';
$check( '' === Locale::override(), '非法覆盖值应被忽略' );

// 回归：sanitize_key() 会把 en_US / zh_TW 变成小写，必须能归一化回规范写法，
// 否则保存后严格比较必然失败，选项永远退回「跟随 WordPress」。
$check( 'en_US' === Locale::normalize( 'en_us' ), 'en_us 应归一化为 en_US' );
$check( 'zh_TW' === Locale::normalize( 'zh_tw' ), 'zh_tw 应归一化为 zh_TW' );
$check( 'zh_CN' === Locale::normalize( ' zh_CN ' ), '归一化应去除首尾空白' );
$check( '' === Locale::normalize( 'fr_FR' ), '不支持语种应返回空' );
$GLOBALS['alexblair_ai_failover_test_locale_option'] = 'en_us';
$check( 'en_US' === Locale::override(), '选项里的小写值也应归一化' );

// 回归：文件名按覆盖语种选，但注册译文时不能把覆盖值当第三个 locale 参数传入。
// WP 6.5+ 的翻译控制器以 locale 为键保存文件，WP_Translations 翻译时用控制器
// 当前 locale；核心 load_default_textdomain() 随后会把当前 locale 改回站点语种，
// 传了第三个参数会导致本域译文查不到（界面退回英文原文）。
$GLOBALS['alexblair_ai_failover_test_locale_option'] = 'zh_TW';
$GLOBALS['alexblair_ai_failover_test_wp_locale']     = 'zh_CN';
$GLOBALS['alexblair_ai_failover_test_loaded']        = array();
Locale::load();
$loaded = $GLOBALS['alexblair_ai_failover_test_loaded'];
$check( 1 === count( $loaded ), '应恰好加载一个翻译文件' );
if ( 1 === count( $loaded ) ) {
	$check( 'alexblair-ai-failover-connector' === $loaded[0][0], '加载的文本域不正确' );
	$check( 'alexblair-ai-failover-connector-zh_TW.mo' === basename( $loaded[0][1] ), '应按覆盖值选择 zh_TW 翻译文件' );
	$check( null === $loaded[0][2], '不能给 load_textdomain 传第三个 locale 参数' );
}

if ( ! empty( $failures ) ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

echo "OK: locale override defaults to WordPress and records valid choices\n";
echo "LOCALE_OK\n";
