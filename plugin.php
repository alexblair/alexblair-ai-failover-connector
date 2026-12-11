<?php

/**
 * Plugin Name:       AlexBlair AI Failover Connector
 * Plugin URI:        https://github.com/alexblair/alexblair-ai-failover-connector
 * Description:       Connect any OpenAI-compatible or Anthropic API to the WordPress AI Client: 195 presets, per-model capability detection, and multi-account failover. Adds cost-aware routing, feature pools and a per-model compatibility inspector.
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Version:           2.4.0
 * Author:            AlexBlair
 * License:           GPL-2.0-or-later
 * License URI:       https://spdx.org/licenses/GPL-2.0-or-later.html
 * Text Domain:       alexblair-ai-failover-connector
 * Domain Path:       /languages
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector;

use WordPress\AiClient\AiClient;
use AlexBlair\AiFailoverConnector\Admin\ConnectorSettings;
use AlexBlair\AiFailoverConnector\Admin\PoolPage;
use AlexBlair\AiFailoverConnector\Admin\SettingsPage;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Provider\AiFailoverProvider;
use AlexBlair\AiFailoverConnector\Support\Locale;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/*
 * 保留插件目录真实路径：WordPress 通过符号链接加载插件时，plugin_basename() 可能失真。
 */
if ( ! defined( 'ALEXBLAIR_AI_FAILOVER_PLUGIN_DIR' ) ) {
	define(
		'ALEXBLAIR_AI_FAILOVER_PLUGIN_DIR',
		WP_PLUGIN_DIR . '/' . dirname( plugin_basename( __FILE__ ) )
	);
}

if ( ! defined( 'ALEXBLAIR_AI_FAILOVER_VERSION' ) ) {
	define( 'ALEXBLAIR_AI_FAILOVER_VERSION', '2.4.0' );
}

/*
 * 名称与描述的唯一代码来源：插件头、设置页、连接器卡片都使用它们，
 * 避免列表页与插件内部文案不一致。修改时请同步文件头的 Plugin Name / Description。
 */
if ( ! defined( 'ALEXBLAIR_AI_FAILOVER_NAME' ) ) {
	define( 'ALEXBLAIR_AI_FAILOVER_NAME', 'AlexBlair AI Failover Connector' );
}
if ( ! defined( 'ALEXBLAIR_AI_FAILOVER_DESCRIPTION' ) ) {
	define(
		'ALEXBLAIR_AI_FAILOVER_DESCRIPTION',
		'Connect any OpenAI-compatible or Anthropic API to the WordPress AI Client: 195 presets, per-model capability detection, and multi-account failover. Adds cost-aware routing, feature pools and a per-model compatibility inspector.'
	);
}

require_once __DIR__ . '/src/autoload.php';

// WP-CLI 诊断命令（仅 CLI 环境注册）。
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	\AlexBlair\AiFailoverConnector\CLI\PoolCommand::register();
}

// 界面语言：先加载用户覆盖或 WordPress 当前语种对应的翻译文件。
add_action( 'plugins_loaded', array( Locale::class, 'load' ), 20 );

/*
 * 多账号/路由池：注册与旧 option 的同步过滤器，并尽早完成旧配置迁移。
 * 迁移是惰性的，但这里主动触发一次，保证核心连接器卡片写入时已有主账号可更新。
 */
add_action(
	'plugins_loaded',
	static function (): void {
		Accounts::registerHooks();
		Accounts::all();
	},
	5
);

/**
 * 把本插件的 provider 注册进 WordPress 核心 PHP AI Client 注册表。
 *
 * 注册成功后，核心 wp-includes/connectors.php 会自动生成对应的 Connector，
 * 并把用户在「设置 → 连接器」中填写的 API Key 绑定给本 provider（init 20）。
 * 这里使用 init 5，早于核心的连接器初始化（init 15）与 Key 注入（init 20）。
 *
 * @since 1.0.0
 *
 * @return void
 */
function register_provider(): void {
	if ( ! class_exists( AiClient::class ) ) {
		return;
	}

	$registry = AiClient::defaultRegistry();

	if ( $registry->hasProvider( AiFailoverProvider::class ) ) {
		return;
	}

	$registry->registerProvider( AiFailoverProvider::class );
}
add_action( 'init', __NAMESPACE__ . '\\register_provider', 5 );

/*
 * 管理界面与 AJAX 接口。SettingsPage 全部方法均为 static，不需要实例化即可挂载。
 */
add_action( 'admin_menu', array( SettingsPage::class, 'addMenu' ) );
add_action( 'admin_enqueue_scripts', array( SettingsPage::class, 'enqueueAssets' ) );
add_action( 'wp_ajax_alexblair_ai_failover_test', array( SettingsPage::class, 'ajaxTest' ) );
add_action( 'wp_ajax_alexblair_ai_failover_detect', array( SettingsPage::class, 'ajaxDetect' ) );
add_action( 'wp_ajax_alexblair_ai_failover_reset', array( SettingsPage::class, 'ajaxReset' ) );

// AI Pool：多账号、优先级、故障转移、日志。
add_action( 'admin_menu', array( PoolPage::class, 'addMenu' ) );
add_action( 'admin_enqueue_scripts', array( PoolPage::class, 'enqueueAssets' ) );
add_action( 'wp_ajax_alexblair_ai_failover_pool_test', array( PoolPage::class, 'ajaxTest' ) );
add_action( 'wp_ajax_alexblair_ai_failover_pool_detect', array( PoolPage::class, 'ajaxDetect' ) );
add_action( 'wp_ajax_alexblair_ai_failover_pool_plan', array( PoolPage::class, 'ajaxPlan' ) );
add_action( 'wp_ajax_alexblair_ai_failover_pool_test_all', array( PoolPage::class, 'ajaxTestAll' ) );

/**
 * 在插件列表行内添加「设置」与「连接器」快捷入口。
 *
 * 与官方 AI 插件（wp-content/plugins/ai）的做法一致：使用
 * plugin_action_links_<basename> 过滤器，basename 由当前文件动态计算，
 * 因此插件目录改名后仍然准确。
 *
 * @param array<string> $links 现有操作链接。
 * @return array<string> 处理后的链接。
 */
function plugin_action_links( array $links ): array {
	$settings = sprintf(
		'<a href="%1$s">%2$s</a>',
		admin_url( 'options-general.php?page=' . SettingsPage::MENU_SLUG ),
		esc_html__( 'Settings', 'alexblair-ai-failover-connector' )
	);

	$connectors = sprintf(
		'<a href="%1$s">%2$s</a>',
		admin_url( 'options-connectors.php' ),
		esc_html__( 'Connectors', 'alexblair-ai-failover-connector' )
	);

	$pool = sprintf(
		'<a href="%1$s">%2$s</a>',
		admin_url( 'options-general.php?page=' . PoolPage::MENU_SLUG ),
		esc_html__( 'AI Pool', 'alexblair-ai-failover-connector' )
	);

	array_unshift( $links, $connectors, $settings, $pool );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), __NAMESPACE__ . '\\plugin_action_links' );

/*
 * 核心「设置 → 连接器」卡片：设置项开放 REST、探测接口、卡片脚本。
 */
add_action( 'init', array( ConnectorSettings::class, 'registerSettings' ), 10 );
add_action( 'rest_api_init', array( ConnectorSettings::class, 'registerRestRoute' ) );
add_action( 'admin_enqueue_scripts', array( ConnectorSettings::class, 'enqueueScripts' ) );
add_filter( 'http_request_args', array( ConnectorSettings::class, 'allowConfiguredOrigin' ), 10, 2 );

/*
 * 核心 PHP AI Client 通过 wp_safe_remote_request() 发请求，它会拒绝 127.0.0.1
 * 等私网地址（SSRF 防护），表现为「URL 无效」。这里只放行管理员在插件设置中
 * 明确配置的那一个 host，不开放其他内网地址。
 */
add_filter( 'http_request_host_is_external', __NAMESPACE__ . '\\allowConfiguredEndpointHost', 10, 3 );
add_filter( 'http_allowed_safe_ports', __NAMESPACE__ . '\\allowConfiguredEndpointPort', 10, 3 );

/*
 * 连接超时：通过 Requests 的 before_request 钩子给“已配置账号的 origin”
 * 设置 connect_timeout。这个钩子仍在 WordPress HTTP 栈内部执行，SSRF、
 * Connector Approval、代理、TLS 等过滤器都已经生效。
 */
add_action( 'requests-requests.before_request', __NAMESPACE__ . '\\applyConnectTimeout', 10, 5 );

/**
 * 允许访问本插件配置端点所在的主机。
 *
 * @param bool   $external 是否视为外部主机。
 * @param string $host     请求的主机名。
 * @param string $url      完整请求 URL。
 * @return bool 匹配配置主机时返回 true，否则保持原值。
 */
function allowConfiguredEndpointHost( $external, $host, $url ): bool {
	if ( $external ) {
		return true;
	}

	// 多账号：任一已配置账号的 host 都放行；仍然只放行用户明确配置过的地址。
	return Accounts::allowsHost( (string) $host ) ? true : (bool) $external;
}

/**
 * 允许访问本插件配置端点所使用的端口（核心默认只放行 80/443/8080）。
 *
 * @param int[]  $allowedPorts 允许端口列表。
 * @param string $host         请求的主机名。
 * @param string $url          完整请求 URL。
 * @return int[] 允许端口列表。
 */
function allowConfiguredEndpointPort( $allowedPorts, $host, $url ): array {
	$ports = is_array( $allowedPorts ) ? $allowedPorts : array( 80, 443, 8080 );

	$host = strtolower( (string) $host );
	foreach ( Accounts::all() as $account ) {
		$parts = wp_parse_url( (string) $account['base_url'] );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['port'] ) ) {
			continue;
		}
		if ( strtolower( (string) $parts['host'] ) !== $host ) {
			continue;
		}
		$port = (int) $parts['port'];
		if ( ! in_array( $port, $ports, true ) ) {
			$ports[] = $port;
		}
	}

	return $ports;
}

/**
 * 给已配置账号的出站请求设置连接超时。
 *
 * WordPress HTTP API 没有把 RequestOptions 的 connectTimeout 传给 Requests，
 * 所以这里用 Requests 自己的 before_request 钩子补上（WordPress 映射为
 * `requests-requests.before_request`，只传 5 个引用参数）。该钩子发生在
 * WP_Http::request() 内部：pre_http_request（审批）、http_request_args
 * （代理/TLS/源站）、SSRF 校验都已经执行完毕，因此没有绕过任何安全链。
 *
 * 0 表示不设置，保持 Requests 默认（通常 10 秒）。只对管理员明确配置过的
 * origin 生效；不会全局放开，也不会把值发给未配置的主机。
 *
 * @param string              $url          请求 URL（引用，由 Requests 传入）。
 * @param array<string,mixed> $headers      请求头（引用）。
 * @param mixed               $data         请求体（引用）。
 * @param string              $type         请求方法（引用）。
 * @param array<string,mixed> $options      Requests 选项（引用）。
 * @return void
 */
function applyConnectTimeout( &$url, &$headers, &$data, &$type, &$options ): void {
	if ( ! is_array( $options ) ) {
		return;
	}

	$account = Accounts::accountForUrl( is_string( $url ) ? $url : '' );
	if ( null === $account ) {
		return;
	}

	$connectTimeout = min( 120, max( 0, (int) ( $account['connect_timeout'] ?? 0 ) ) );
	if ( 0 === $connectTimeout ) {
		return;
	}

	// cURL 支持毫秒精度；Requests 的 Fsockopen 传输会 ceil() 成秒。
	$options['connect_timeout'] = $connectTimeout;
}
