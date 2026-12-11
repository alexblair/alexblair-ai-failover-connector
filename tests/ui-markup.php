<?php
/**
 * 离线校验模型卡片渲染：布局改造后不能丢任何表单字段。
 *
 * 只打桩设置页用到的 WP 转义/国际化函数，不加载整个 WordPress；
 * 用反射调用私有 modelsTable()，检查每张卡片仍提交原有全部 name 与真实值。
 *
 * 运行：php tests/ui-markup.php
 */

declare(strict_types=1);

use AlexBlair\AiFailoverConnector\Admin\SettingsPage;
use AlexBlair\AiFailoverConnector\Pool\Accounts;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . '/' );
}

function __( string $s, string $domain = '' ): string { return $s; }
function esc_html__( string $s, string $domain = '' ): string { return $s; }
function esc_attr__( string $s, string $domain = '' ): string { return $s; }
function esc_html_e( string $s, string $domain = '' ): void { echo $s; }
function esc_html( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function absint( $n ): int { return abs( (int) $n ); }
function esc_url_raw( $v ): string { return (string) $v; }
function sanitize_key( $v ): string { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ): string { return trim( strip_tags( (string) $v ) ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function home_url(): string { return 'https://site.test'; }
$GLOBALS['ui_options'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['ui_options'] ) ? $GLOBALS['ui_options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { return true; }
function delete_option( $k ) { return true; }
function apply_filters( $tag, $value ) { return $value; }
function add_filter() { return true; }
function checked( $checked, $current = true, bool $echo = true ): string {
	$result = (string) $checked === (string) $current ? ' checked="checked"' : '';
	if ( $echo ) {
		echo $result;
	}
	return $result;
}

require_once __DIR__ . '/../src/autoload.php';

/** 简易断言：失败即抛异常。 */
function ui_assert( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'FAIL: ' . $message );
	}
}

$models = array(
	'opencode-free/deepseek-v4.1-flash-free' => array(
		'name'                 => 'DeepSeek V4.1 Flash Free',
		'capabilities'         => array( 'text_generation', 'chat_history' ),
		'input_modalities'     => array( 'text', 'image' ),
		'output_modalities'    => array( 'text', 'image' ),
		'flags'                => array( 'reasoning', 'tools', 'unknown_future_flag' ),
		'context_window'       => 200000,
		'max_output'           => 32000,
		'source'               => 'api',
		'hints'                => '来自 /v1/models',
		'enabled'              => 1,
		'supports_tools'       => 1,
		'supports_reasoning'   => 1,
	),
	'opencode-free/big-pickle' => array(
		'name'              => 'Big Pickle',
		'capabilities'      => array( 'text_generation' ),
		'input_modalities'  => array( 'text' ),
		'output_modalities' => array( 'text' ),
		'flags'             => array(),
		'context_window'    => 10485,
		'max_output'        => 65536,
		'source'            => 'heuristic',
		'hints'             => '',
		'enabled'           => 0,
	),
);

$method = new ReflectionMethod( SettingsPage::class, 'modelsTable' );
$method->setAccessible( true );
$html = (string) $method->invoke( null, $models );

ui_assert( 2 === substr_count( $html, '<article class="alexblair-ai-failover-card' ), '应有 2 张模型卡片' );
ui_assert( false !== strpos( $html, 'id="alexblair_ai_failover_all"' ) && false !== strpos( $html, 'id="alexblair_ai_failover_none"' ), '全选/全不选按钮必须保留' );
ui_assert( false !== strpos( $html, 'id="alexblair_ai_failover_search"' ) && false !== strpos( $html, 'id="alexblair_ai_failover_count"' ), '筛选与计数控件必须存在' );

$key = 'models[opencode-free/deepseek-v4.1-flash-free]';
foreach ( array(
	'[source]',
	'[enabled]',
	'[name]',
	'[capabilities][]',
	'[supports_tools]',
	'[input_modalities][]',
	'[output_modalities][]',
	'[context_window]',
	'[max_output]',
) as $field ) {
	ui_assert( false !== strpos( $html, 'name="' . $key . $field . '"' ), '缺少表单字段：' . $field );
}

// 关键值不被裁切/丢失：长 ID、显示名称、未知特性标记、6 位数字上下文。
ui_assert( false !== strpos( $html, '>opencode-free/deepseek-v4.1-flash-free<' ), '完整模型 ID 必须可见' );
ui_assert( false !== strpos( $html, 'value="DeepSeek V4.1 Flash Free"' ), '显示名称必须完整保留' );
ui_assert( false !== strpos( $html, 'unknown_future_flag' ), '未知特性标记不能丢失' );
ui_assert( false !== strpos( $html, 'value="200000"' ) && false !== strpos( $html, 'value="32000"' ), '上下文/最大输出数值必须保留' );
ui_assert( false !== strpos( $html, 'value="65536"' ), '第二张卡片的数值也必须保留' );
ui_assert( false !== strpos( $html, 'data-search="opencode-free/deepseek-v4.1-flash-free DeepSeek V4.1 Flash Free"' ), '筛选索引必须包含 ID 与名称' );

$GLOBALS['ui_options'] = array(
	'alexblair_ai_failover_accounts' => array(
		array( 'id' => 'default', 'label' => 'Default', 'enabled' => true, 'base_url' => 'https://d/v1', 'api_key' => 'k', 'headers' => array(), 'timeout' => 20, 'sslverify' => true, 'preset' => '', 'protocol' => 'openai', 'weight' => 1, 'manual_models' => '' ),
		array( 'id' => 'a2', 'label' => 'A2', 'enabled' => true, 'base_url' => 'https://a2/v1', 'api_key' => 'k2', 'headers' => array(), 'timeout' => 20, 'sslverify' => true, 'preset' => '', 'protocol' => 'openai', 'weight' => 1, 'manual_models' => '' ),
	),
	'alexblair_ai_failover_account_models' => array(
		'default' => array( 'models' => array( 'm1' => 1 ), 'detected_at' => 1 ),
		'a2' => array( 'models' => array( 'm2' => 1 ), 'detected_at' => 1 ),
	),
);
Accounts::resetCache();
$merge = new ReflectionMethod( SettingsPage::class, 'mergeWithOtherAccounts' );
$merge->setAccessible( true );
$merged = $merge->invoke( null, array( 'm1' => array( 'id' => 'm1' ) ), array( 'm1' => array( 'id' => 'm1' ), 'm2' => array( 'id' => 'm2' ), 'orphan' => array( 'id' => 'orphan' ) ) );
ui_assert( isset( $merged['m1'] ) && isset( $merged['m2'] ) && ! isset( $merged['orphan'] ), 'merge keeps other accounts models and drops orphans' );

echo "UI_MARKUP_OK\n";
