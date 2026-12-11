<?php

/**
 * 离线测试：AI Pool 数据层、路由决策、故障转移与请求重写。
 *
 * 用法：php tests/pool.php
 *
 * 不连接真实 API；用一个记录请求的假传输器验证：
 * - 旧单账号配置迁移；
 * - KeyVault 加解密；
 * - 同模型跨账号的顺序、替补链、轮询与冷却；
 * - FailoverTransporter 的 URL / 认证 / model 字段重写；
 * - Settings 写入主账号。
 *
 * @package AlexBlair\AiFailoverConnector
 */

$pluginDir = dirname( __DIR__ );
$wpRoot    = dirname( $pluginDir, 3 );

// 让 KeyVault 走加密路径。
if ( ! defined( 'WP_SECRETS_KEY' ) ) {
	define( 'WP_SECRETS_KEY', 'pool-test-master-key' );
}

// 最小 WordPress 桩。
$GLOBALS['alexblair_ai_failover_test_options'] = array();

function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function esc_url_raw( $v ) { return (string) $v; }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function __( $s, $d = '' ) { return $s; }
function home_url() { return 'https://site.test'; }
function add_filter() { return true; }
function apply_filters( $tag, $value ) { return $value; }
function wp_date( $format, $timestamp ) { return gmdate( $format, (int) $timestamp ); }
function get_option( $k, $default = false ) {
	return array_key_exists( $k, $GLOBALS['alexblair_ai_failover_test_options'] ) ? $GLOBALS['alexblair_ai_failover_test_options'][ $k ] : $default;
}
function update_option( $k, $v, $autoload = null ) {
	$GLOBALS['alexblair_ai_failover_test_options'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['alexblair_ai_failover_test_options'][ $k ] );
	return true;
}

define( 'ABSPATH', $wpRoot . '/' );

require $wpRoot . '/wp-includes/php-ai-client/autoload.php';
require $pluginDir . '/src/autoload.php';

use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\FailoverTransporter;
use AlexBlair\AiFailoverConnector\Pool\KeyVault;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Pool\RoutePlan;
use AlexBlair\AiFailoverConnector\Support\Settings;

$failures = 0;
$check    = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( ! $ok ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$label}\n" );
	} else {
		echo "ok: {$label}\n";
	}
};

/**
 * 重置测试环境。
 *
 * @return void
 */
function pool_reset(): void {
	$GLOBALS['alexblair_ai_failover_test_options'] = array();
	Accounts::resetCache();
}

/**
 * 保存两个测试账号。
 *
 * @return void
 */
function pool_seed_accounts(): void {
	Accounts::saveFromInput(
		array(
			array(
				'id'        => 'a1',
				'label'     => 'Account A',
				'preset'    => '',
				'protocol'  => 'openai',
				'base_url'  => 'https://a1.example/v1',
				'api_key'   => 'sk-a1',
				'headers'   => '',
				'timeout'   => '20',
				'sslverify' => '1',
				'enabled'   => '1',
			),
			array(
				'id'        => 'a2',
				'label'     => 'Account B',
				'preset'    => '',
				'protocol'  => 'openai',
				'base_url'  => 'https://a2.example/v1',
				'api_key'   => 'sk-a2',
				'headers'   => '',
				'timeout'   => '30',
				'sslverify' => '1',
				'enabled'   => '1',
			),
		)
	);

	Accounts::saveAccountModels( 'a1', array( 'shared', 'm1' ) );
	Accounts::saveAccountModels( 'a2', array( 'shared', 'm2' ) );
}

/**
 * 假传输器：记录请求，按队列返回响应。
 */
final class PoolFakeTransporter implements HttpTransporterInterface {

	/** @var Request[] */
	public $requests = array();

	/** @var array<int,Response> */
	public $responses = array();

	/** @var list<array<string,mixed>> 每次发送使用的传输选项。 */
	public $options = array();

	/**
	 * 构造。
	 *
	 * @param array<int,Response> $responses 响应队列。
	 */
	public function __construct( array $responses ) {
		$this->responses = $responses;
	}

	/**
	 * 发送并记录。
	 *
	 * @param Request             $request 请求。
	 * @param RequestOptions|null $options 选项。
	 * @return Response 响应。
	 */
	public function send( Request $request, ?RequestOptions $options = null ): Response {
		$this->requests[] = $request;
		$this->options[]  = null !== $options ? $options->toArray() : array();

		$response = array_shift( $this->responses );
		if ( ! $response instanceof Response ) {
			$response = new Response( 200, array(), '{}' );
		}

		return $response;
	}
}

// 1) 迁移旧单账号配置。
pool_reset();
$GLOBALS['alexblair_ai_failover_test_options'] = array(
	'alexblair_ai_failover_base_url'                        => 'https://legacy.example/v1',
	'alexblair_ai_failover_display_name'                    => 'Legacy',
	'connectors_ai_alexblair_ai_failover_api_key' => 'sk-legacy',
	'alexblair_ai_failover_timeout'                         => 25,
);
$accounts = Accounts::all();
$check( 1 === count( $accounts ), '旧配置迁移出 1 个账号' );
$check( 'default' === $accounts[0]['id'], '迁移账号 ID 为 default' );
$check( 'https://legacy.example/v1' === $accounts[0]['base_url'], '迁移保留 base URL' );
$check( 'sk-legacy' === $accounts[0]['api_key'], '迁移保留 API Key' );
$check( 'https://legacy.example/v1' === Settings::getBaseUrl(), 'Settings::getBaseUrl 读取主账号' );

// 2) KeyVault 加解密。
$encrypted = KeyVault::encrypt( 'sk-secret' );
$check( KeyVault::isEncrypted( $encrypted ), 'KeyVault 输出带前缀的密文' );
$check( 'sk-secret' === KeyVault::decrypt( $encrypted ), 'KeyVault 可解密' );
$check( 'sk-secret' !== $encrypted, '密文不等于明文' );

// 3) 同模型跨账号 + 顺序。
pool_reset();
pool_seed_accounts();
$plan = Router::plan( 'shared' );
$check( 2 === count( $plan->candidates() ), 'shared 有两个账号候选' );
$check( 'a1' === $plan->candidates()[0]['account']['id'], '优先级顺序：a1 在前' );
$check( 'a2' === $plan->candidates()[1]['account']['id'], '优先级顺序：a2 在后' );

// 4) 模型替补链。
Router::saveFallbacks( array( 'shared' => 'm2' ) );
$plan = Router::plan( 'shared' );
$check( 3 === count( $plan->candidates() ), '替补链追加 m2 候选' );
$check( 'm2' === $plan->candidates()[2]['model'], '第三个候选是 m2' );
$check( 'a2' === $plan->candidates()[2]['account']['id'], 'm2 展开到提供它的 a2' );

// 5) 冷却降级。
Accounts::markFailure( 'a1', 500, 'server error', 60 );
$plan = Router::plan( 'shared' );
$check( 'a2' === $plan->candidates()[0]['account']['id'], 'a1 冷却后排到 a2 后面' );
Accounts::markSuccess( 'a1' );

// 6) 轮询。
Router::saveSettings( array( 'strategy' => 'round_robin', 'max_attempts' => 3 ) );
$first = Router::plan( 'shared' )->candidates()[0]['account']['id'];
$second = Router::plan( 'shared' )->candidates()[0]['account']['id'];
$check( $first !== $second, 'round_robin 轮换起始账号' );
Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3 ) );

// 7) FailoverTransporter 重写 URL/认证/model。
pool_reset();
pool_seed_accounts();
$fake = new PoolFakeTransporter(
	array(
		new Response( 500, array(), '{"error":{"message":"boom"}}' ),
		new Response( 200, array(), '{"id":"ok","choices":[{"message":{"content":"hi"}}]}' ),
	)
);

$plan    = Router::plan( 'shared' );
$body    = array( 'model' => 'shared', 'messages' => array() );
$request = new Request(
	HttpMethodEnum::POST(),
	'https://a1.example/v1/chat/completions',
	array( 'authorization' => 'Bearer sk-a1', 'content-type' => 'application/json' ),
	$body
);

$transporter = new FailoverTransporter( $fake, $plan );
$response    = $transporter->send( $request );

$check( 200 === $response->getStatusCode(), '故障转移后返回 200' );
$check( 2 === count( $fake->requests ), '实际发送 2 次请求' );
$check( 'https://a1.example/v1/chat/completions' === $fake->requests[0]->getUri(), '第一次使用 a1 URL' );
$check( 'https://a2.example/v1/chat/completions' === $fake->requests[1]->getUri(), '第二次切换到 a2 URL' );
$check( 'Bearer sk-a2' === $fake->requests[1]->getHeaderAsString( 'authorization' ), '第二次使用 a2 的 Key' );
$check( 'shared' === $fake->requests[1]->getData()['model'], '第二次保留 model 字段' );

// 8) Settings 写入主账号。
pool_reset();
$GLOBALS['alexblair_ai_failover_test_options'] = array(
	'alexblair_ai_failover_base_url'                        => 'https://old.example/v1',
	'connectors_ai_alexblair_ai_failover_api_key' => 'sk-old',
);
Accounts::all();
Settings::save(
	array(
		'base_url'     => 'https://new.example/v1',
		'display_name' => 'New Name',
		'api_key'      => 'sk-new',
		'headers'      => "X-Test: 1\n",
		'timeout'      => '42',
		'sslverify'    => '1',
		'preset'       => '',
	)
);
$primary = Accounts::primary();
$check( 'https://new.example/v1' === $primary['base_url'], 'Settings::save 更新主账号 base URL' );
$check( 'sk-new' === $primary['api_key'], 'Settings::save 更新主账号 Key' );
$check( 'New Name' === $primary['label'], 'Settings::save 更新主账号名称' );
$check( 42 === $primary['timeout'], 'Settings::save 更新主账号超时' );
$check( '1' === (string) $primary['headers']['x-test'], 'Settings::save 更新主账号请求头' );

// 9) 修改 Key 后清除冷却，立即重新参与路由。
Accounts::markFailure( 'default', 401, 'bad key', 600 );
$check( ! empty( Accounts::health( 'default' ) ), '失败后存在健康状态' );
Settings::save( array( 'api_key' => 'sk-new-2' ) );
$check( empty( Accounts::health( 'default' ) ), '修改 Key 后清除健康状态' );

// 9.1) Settings::save 保存每模型首选账号与替补链。
Settings::save(
	array(
		'model_pins'      => array( 'x' => 'a1' ),
		'model_fallbacks' => array( 'x' => 'y' ),
	)
);
$check( 'a1' === Router::pinFor( 'x' ), 'Settings::save 保存 model_pins' );
$check( 'y' === Router::fallbacksFor( 'x' ), 'Settings::save 保存 model_fallbacks' );
Router::savePins( array() );
Router::saveFallbacks( array() );

// 9.2) saveModels(false) 不改变成员表（主设置页保存元数据时使用）。
$before = Accounts::modelsMap();
Settings::saveModels(
	array(
		'z' => array(
			'id' => 'z', 'name' => 'Z', 'capabilities' => array( 'text_generation' ),
			'context_window' => 1, 'max_output' => 1, 'input_modalities' => array( 'text' ),
			'output_modalities' => array( 'text' ), 'supports_tools' => 1, 'enabled' => 1,
			'source' => 'manual', 'flags' => array(),
		),
	),
	false
);
$after = Accounts::modelsMap();
$check( $before === $after, 'saveModels(false) 不改变成员表' );

// 10) 权重轮询 + 每模型首选账号 + 模拟失败。
pool_reset();
Accounts::saveFromInput(
	array(
		array(
			'id'        => 'a1',
			'label'     => 'Account A',
			'preset'    => '',
			'protocol'  => 'openai',
			'base_url'  => 'https://a1.example/v1',
			'api_key'   => 'sk-a1',
			'headers'   => '',
			'timeout'   => '20',
			'sslverify' => '1',
			'enabled'   => '1',
			'weight'    => '1',
		),
		array(
			'id'        => 'a2',
			'label'     => 'Account B',
			'preset'    => '',
			'protocol'  => 'openai',
			'base_url'  => 'https://a2.example/v1',
			'api_key'   => 'sk-a2',
			'headers'   => '',
			'timeout'   => '20',
			'sslverify' => '1',
			'enabled'   => '1',
			'weight'    => '3',
		),
	)
);
Accounts::saveAccountModels( 'a1', array( 'shared' ) );
Accounts::saveAccountModels( 'a2', array( 'shared' ) );
delete_option( Router::RR_OPTION );
Router::saveSettings( array( 'strategy' => 'round_robin', 'max_attempts' => 3 ) );

$starts = array();
for ( $i = 0; $i < 4; $i++ ) {
	$starts[] = Router::plan( 'shared' )->candidates()[0]['account']['id'];
}
$check( 3 === count( array_keys( $starts, 'a2', true ) ), '权重 3:1 的轮询起点偏向 a2' );

Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3 ) );
Router::savePins( array( 'shared' => 'a2' ) );
$plan = Router::plan( 'shared' );
$check( 'a2' === $plan->candidates()[0]['account']['id'], '每模型首选账号置顶' );

Router::savePins( array() );
$plan = Router::plan( 'shared', array( 'a1' ) );
$check( 'a2' === $plan->candidates()[0]['account']['id'], '模拟 a1 失败后从 a2 开始' );
$check( 0 === count( array_filter( $plan->candidates(), static function ( $c ) {
	return 'a1' === $c['account']['id'];
} ) ), '模拟失败的 a1 不在候选链' );

// 10.1) 费用优先：a2 成本 1，a1 成本 2，先试 a2。
$accounts = get_option( 'alexblair_ai_failover_accounts', array() );
foreach ( $accounts as &$account ) {
	if ( 'a1' === $account['id'] ) { $account['cost'] = 2.0; }
	if ( 'a2' === $account['id'] ) { $account['cost'] = 1.0; }
}
unset( $account );
update_option( 'alexblair_ai_failover_accounts', $accounts );
Accounts::resetCache();
Router::saveSettings( array( 'strategy' => 'cost', 'max_attempts' => 3, 'hedge_timeout' => 0 ) );
$plan = Router::plan( 'shared' );
$check( 'a2' === $plan->candidates()[0]['account']['id'], '费用策略先试成本更低的 a2' );

// 10.2) 功能池：虚拟模型只走池内账号，候选模型是真实模型。
Router::savePools(
	array(
		array(
			'id'       => 'p1',
			'label'    => 'Pool 1',
			'model'    => 'shared',
			'accounts' => array( 'a2' ),
			'enabled'  => '1',
		),
	)
);
$check( null !== Router::poolForModel( 'alexblair_ai_failover_pool_p1' ), '功能池虚拟模型可解析' );
$check( 'shared' === Router::underlyingModelId( 'alexblair_ai_failover_pool_p1' ), '功能池映射到真实模型' );
$poolPlan = Router::plan( 'alexblair_ai_failover_pool_p1' );
$check( 'alexblair_ai_failover_pool_p1' === $poolPlan->modelId(), '功能池计划保留虚拟模型 ID' );
$check( 'a2' === $poolPlan->candidates()[0]['account']['id'], '功能池只使用池内账号 a2' );
$check( 'shared' === $poolPlan->candidates()[0]['model'], '功能池候选使用真实模型 ID' );

// 10.3) 超时对冲参数。
Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3, 'hedge_timeout' => 7 ) );
$check( 7 === Router::plan( 'shared' )->hedgeTimeout(), '没有功能池时读取 hedge_timeout' );
$check( 7 === Router::plan( 'alexblair_ai_failover_pool_p1' )->hedgeTimeout(), '功能池也继承 hedge_timeout' );

// 10.4) 对冲参数夹紧：只允许 0–120 秒，负数归零。
Router::saveSettings( array( 'hedge_timeout' => 999 ) );
$check( 120 === (int) Router::settings()['hedge_timeout'], 'hedge_timeout 上限夹紧到 120 秒' );
Router::saveSettings( array( 'hedge_timeout' => -5 ) );
$check( 0 === (int) Router::settings()['hedge_timeout'], 'hedge_timeout 负数夹紧到 0' );

// 10.5) 只有第一个候选使用对冲超时，后续候选恢复账号超时。
Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3, 'hedge_timeout' => 5 ) );
$hedge_fake = new PoolFakeTransporter(
	array(
		new Response( 500, array(), '{"error":{"message":"boom"}}' ),
		new Response( 200, array(), '{"ok":true}' ),
	)
);
$hedge_plan = Router::plan( 'shared' );
$hedge      = new FailoverTransporter( $hedge_fake, $hedge_plan );
$hedge->send( $request );
$check( 2 === count( $hedge_fake->options ), '对冲测试实际发送 2 次请求' );
$check( 5.0 === ( $hedge_fake->options[0]['timeout'] ?? null ), '第一个候选使用 hedge_timeout' );
$check( 20.0 === ( $hedge_fake->options[1]['timeout'] ?? null ), '第二个候选恢复账号超时' );

Router::savePools( array() );
Router::saveSettings( array( 'strategy' => 'priority', 'max_attempts' => 3, 'hedge_timeout' => 0 ) );

// 11) v1 -> v2 只修复一次成员表；v2 不再自动回填。
pool_reset();
$GLOBALS['alexblair_ai_failover_test_options'] = array(
	'alexblair_ai_failover_accounts_version' => '1',
	'alexblair_ai_failover_accounts'         => array(
		array(
			'id' => 'default', 'label' => 'Default', 'preset' => '', 'protocol' => 'openai',
			'base_url' => 'https://d/v1', 'api_key' => 'k', 'headers' => array(),
			'timeout' => 20, 'sslverify' => true, 'enabled' => true, 'weight' => 1, 'manual_models' => '',
		),
	),
	'alexblair_ai_failover_models'           => array( 'm' => array( 'id' => 'm' ) ),
	'alexblair_ai_failover_account_models'   => array(),
);
Accounts::resetCache();
Accounts::all();
$members = Accounts::modelsMap();
$check( isset( $members['default']['models']['m'] ), 'v1 升级时用模型目录修复成员表' );

update_option( 'alexblair_ai_failover_account_models', array() );
Accounts::resetCache();
Accounts::all();
$members = Accounts::modelsMap();
$check( empty( $members ), 'v2 不再自动回填空成员表' );

// 12) 连接超时字段：0=默认，范围 0–120 秒。
pool_reset();
$ct_row = array(
	'id'        => 'ct',
	'label'     => 'Connect Timeout',
	'preset'    => '',
	'protocol'  => 'openai',
	'base_url'  => 'https://ct.example/v1',
	'api_key'   => 'k',
	'headers'   => '',
	'timeout'   => '20',
	'sslverify' => '1',
	'enabled'   => '1',
	'weight'    => '1',
);
Accounts::saveFromInput( array( $ct_row ) );
$check( 0 === Accounts::all()[0]['connect_timeout'], '连接超时缺省为 0（保持 Requests 默认）' );

$ct_row['connect_timeout'] = '3';
Accounts::saveFromInput( array( $ct_row ) );
$check( 3 === Accounts::all()[0]['connect_timeout'], '连接超时按表单值保存' );

$ct_row['connect_timeout'] = '-5';
Accounts::saveFromInput( array( $ct_row ) );
$check( 0 === Accounts::all()[0]['connect_timeout'], '连接超时负数夹紧到 0' );

$ct_row['connect_timeout'] = '999';
Accounts::saveFromInput( array( $ct_row ) );
$check( 120 === Accounts::all()[0]['connect_timeout'], '连接超时上限夹紧到 120 秒' );

if ( $failures > 0 ) {
	fwrite( STDERR, "\n{$failures} test(s) failed.\n" );
	exit( 1 );
}

echo "\nAll AI Pool tests passed.\n";
