<?php

/**
 * 并行对冲安全扫描（不依赖 WordPress，可单独运行）。
 *
 * 用法：php tests/hedge-safety.php
 *
 * 目的：把“当前只做顺序超时对冲、不做并行双发”的决定固化成可执行断言，
 * 防止后续改动无意中引入直连 curl_multi / Requests::request_multiple 等
 * 绕过 WordPress HTTP 安全链的代码。
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

$plugin_dir = dirname( __DIR__ );
$failures   = 0;

/**
 * 断言。
 *
 * @param bool   $ok    是否通过。
 * @param string $label 说明。
 * @return void
 */
$check = static function ( bool $ok, string $label ) use ( &$failures ): void {
	if ( $ok ) {
		echo 'ok: ' . $label . "\n";
		return;
	}

	++$failures;
	fwrite( STDERR, 'FAIL: ' . $label . "\n" );
};

/**
 * 递归收集 PHP 文件。
 *
 * @param string $dir 目录。
 * @return list<string> 文件路径。
 */
$php_files = static function ( string $dir ): array {
	$files    = array();
	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( $file instanceof SplFileInfo && $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
			$files[] = $file->getPathname();
		}
	}

	sort( $files );

	return $files;
};

$source_files   = $php_files( $plugin_dir . '/src' );
$source_files[] = $plugin_dir . '/plugin.php';
$source_files[] = $plugin_dir . '/uninstall.php';

$source = '';
foreach ( $source_files as $file ) {
	if ( is_file( $file ) ) {
		$source .= "\n/* " . $file . " */\n" . (string) file_get_contents( $file );
	}
}

// 1) 禁止绕过 WordPress HTTP 栈的直连/并发 API。
$banned = array(
	'curl_multi_'         => 'curl_multi_*（绕过 WP HTTP 栈的并发）',
	'curl_init('          => 'curl_init()（直连 cURL）',
	'Requests::request_multiple' => 'Requests::request_multiple()（绕过 WP_Http）',
	'request_multiple('   => 'request_multiple()（绕过 WP_Http）',
	'fsockopen('          => 'fsockopen()（直连 socket）',
	'stream_socket_client(' => 'stream_socket_client()（直连 socket）',
);

foreach ( $banned as $needle => $label ) {
	$check( false === strpos( $source, $needle ), '禁止 ' . $label );
}

// 2) 故障转移必须通过内部传输器（最终会到 wp_safe_remote_request）。
$transporter = (string) file_get_contents( $plugin_dir . '/src/Pool/FailoverTransporter.php' );
$check(
	false !== strpos( $transporter, '$this->inner->send(' ),
	'FailoverTransporter 只通过 inner transporter 发送请求'
);
$check(
	false === strpos( $transporter, 'wp_remote_' ),
	'FailoverTransporter 不直接调用 wp_remote_*'
);

// 3) 没有并行/竞速配置项。
$check( false === strpos( $source, 'alexblair_ai_failover_parallel' ), '没有 alexblair_ai_failover_parallel 配置项' );
$check( false === strpos( $source, 'alexblair_ai_failover_race' ), '没有 alexblair_ai_failover_race 配置项' );

// 4) 后台文案必须明确“不是并行竞速”。
$pool_page = (string) file_get_contents( $plugin_dir . '/src/Admin/PoolPage.php' );
$check(
	false !== strpos( $pool_page, 'not parallel racing' ),
	'AI Pool 后台文案明确说明不是并行竞速'
);

// 5) hedge_timeout 的 0–120 秒夹紧必须同时存在于 Router 与 RoutePlan。
$router    = (string) file_get_contents( $plugin_dir . '/src/Pool/Router.php' );
$routeplan = (string) file_get_contents( $plugin_dir . '/src/Pool/RoutePlan.php' );
$check(
	false !== strpos( $router, 'min( 120, max( 0' ),
	'Router 把 hedge_timeout 夹紧到 0–120 秒'
);
$check(
	false !== strpos( $routeplan, 'max( 0, min( 120' ),
	'RoutePlan 把 hedge_timeout 夹紧到 0–120 秒'
);

// 6) 连接超时必须走 Requests 原生钩子，不能另开直连通道。
$plugin_source = (string) file_get_contents( $plugin_dir . '/plugin.php' );
$check(
	false !== strpos( $plugin_source, "add_action( 'requests-requests.before_request'" ),
	'连接超时挂在 WordPress 映射的 Requests before_request 钩子上'
);
$check(
	false !== strpos( $plugin_source, 'function applyConnectTimeout(' ),
	'连接超时注入函数存在'
);
$check(
	false !== strpos( $plugin_source, "\$options['connect_timeout'] =" ),
	'连接超时写入 Requests 选项而不是另发请求'
);
$check(
	false === strpos( $plugin_source, 'curl.before_send' ),
	'连接超时不依赖 curl 专用钩子（Fsockopen 同样生效）'
);
$check(
	false !== strpos( (string) file_get_contents( $plugin_dir . '/src/Pool/Accounts.php' ), "'connect_timeout'" ),
	'账号 schema 包含 connect_timeout'
);
$check(
	false !== strpos( (string) file_get_contents( $plugin_dir . '/src/Admin/PoolPage.php' ), '[connect_timeout]' ),
	'AI Pool 表单包含 connect_timeout'
);

// 7) 安全结论由上面的静态扫描与运行时测试保证；评估文档属于本地开发文档，
//    不随 GitHub 代码仓库分发，因此这里不依赖 docs/ 目录是否存在。

if ( $failures > 0 ) {
	fwrite( STDERR, "\n{$failures} hedge safety check(s) failed.\n" );
	exit( 1 );
}

echo "\nHEDGE_SAFETY_OK\n";
