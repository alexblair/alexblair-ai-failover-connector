<?php

/**
 * WP_SECRETS_KEY 写入路径集成测试（沙箱）。
 *
 * 用真实的 WP_Filesystem_Direct 对一个临时 wp-config.php 副本执行写入，
 * 验证：生成 key 格式正确、插入位置正确、权限保留、重复调用是空操作。
 * 不会触碰站点的真实 wp-config.php。
 *
 * 用法：php tests/secrets-key-write.php
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

$pluginDir = dirname( __DIR__ );
$wpRoot    = dirname( $pluginDir, 3 );
$sandbox   = sys_get_temp_dir() . '/alexblair-ai-failover-secretskey-' . getmypid();

define( 'DAY_IN_SECONDS', 86400 );
// 必须在加载插件自动加载器之前定义：autoload.php 依赖它。

define( 'ABSPATH', $sandbox . '/' );

// ---------------------------------------------------------------------------
// 最小 WordPress 函数桩：只覆盖写入路径用到的函数。
// ---------------------------------------------------------------------------
function current_user_can( $capability ) { return 'manage_options' === $capability; }
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function get_site_option( $name, $default = false ) {
	return isset( $GLOBALS['alexblair_ai_failover_test_site_options'][ $name ] ) ? $GLOBALS['alexblair_ai_failover_test_site_options'][ $name ] : $default;
}
function get_transient( $name ) { return isset( $GLOBALS['alexblair_ai_failover_test_transients'][ $name ] ) ? $GLOBALS['alexblair_ai_failover_test_transients'][ $name ] : false; }
function set_transient( $name, $value, $expiration ) { $GLOBALS['alexblair_ai_failover_test_transients'][ $name ] = $value; return true; }
function delete_transient( $name ) { unset( $GLOBALS['alexblair_ai_failover_test_transients'][ $name ] ); return true; }
function WP_Filesystem() { return true; }
function mbstring_binary_safe_encoding( $reset = false ) {}
function reset_mbstring_encoding() {}
function wp_normalize_path( $path ) { return (string) $path; }
function absint( $value ) { return abs( (int) $value ); }
function esc_url_raw( $value ) { return (string) $value; }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url() { return 'https://site.test'; }
function get_option( $name, $default = false ) { return $default; }
function update_option( $name, $value, $autoload = null ) { return true; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function delete_site_option( $name ) { $GLOBALS['alexblair_ai_failover_test_deleted'][] = 'site:' . $name; return true; }
function delete_option( $name ) { $GLOBALS['alexblair_ai_failover_test_deleted'][] = 'option:' . $name; return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function wp_list_secrets( $namespace = '' ) {
	return array(
		array( 'name' => 'ai/alexblair_ai_failover_api_key' ),
		array( 'name' => 'other/secret' ),
	);
}
function wp_delete_secret( $name ) { $GLOBALS['alexblair_ai_failover_test_deleted'][] = 'secret:' . $name; return true; }
function wp_remote_get( $url, $args = array() ) {
	if ( ! empty( $GLOBALS['alexblair_ai_failover_test_http_fail'] ) ) {
		return new WP_Error( 'http_failed', '模拟上游不可达' );
	}

	return array(
		'response' => array( 'code' => 200 ),
		'body'     => '{"data":[{"id":"test-model"}]}',
	);
}
function wp_remote_retrieve_response_code( $response ) { return isset( $response['response']['code'] ) ? $response['response']['code'] : 0; }
function wp_remote_retrieve_body( $response ) { return isset( $response['body'] ) ? $response['body'] : ''; }

/** 只提供 discardOldSecrets() 需要的查询接口。 */
class FakeWpdb {
	public $options = 'wp_options';
	public function esc_like( $text ) { return $text; }
	public function prepare( $query, $arg ) { return array( $query, $arg ); }
	public function get_col( $query ) { return array( '_secret_ai/legacy' ); }
}

/** WP_Filesystem_Direct 构造失败时会用到，这里给最小实现。 */
class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

require_once $wpRoot . '/wp-admin/includes/class-wp-filesystem-base.php';
require_once $wpRoot . '/wp-admin/includes/class-wp-filesystem-direct.php';
require_once $pluginDir . '/src/autoload.php';

use AlexBlair\AiFailoverConnector\Support\SecretsKey;

// 沙箱目录：模拟 ABSPATH 下的一份 wp-config.php。
if ( ! is_dir( $sandbox ) && ! mkdir( $sandbox, 0777, true ) ) {
	fwrite( STDERR, "FAIL: cannot create sandbox directory\n" );
	exit( 1 );
}

$config = $sandbox . '/wp-config.php';
$original = "<?php\ndefine('WP_DEBUG', false);\n/**#@-*/\n\$table_prefix = 'wp_';\nrequire_once(ABSPATH . 'wp-settings.php');\n";
if ( false === file_put_contents( $config, $original ) ) {
	fwrite( STDERR, "FAIL: cannot write sandbox wp-config.php\n" );
	exit( 1 );
}
chmod( $config, 0750 );

$GLOBALS['wp_filesystem'] = new WP_Filesystem_Direct( null );

try {
	// 状态 A（无根密钥）：prepare() 不应要求重输 Key，也不改动文件。
	$pre = SecretsKey::prepare( array( 'api_key' => 'sk-new' ) );
	if ( null !== $pre || file_get_contents( $config ) !== $original ) {
		fwrite( STDERR, "FAIL: prepare() in state A changed state\n" );
		exit( 1 );
	}

	$first  = SecretsKey::ensure();
	$after  = file_get_contents( $config );
	$matched = array();
	preg_match( '/define\(\s*[\'"]WP_SECRETS_KEY[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\);/', $after, $matched );

	if ( 'added' !== $first['status'] || empty( $matched[1] ) ) {
		fwrite( STDERR, 'FAIL: first ensure() did not add a key: ' . $first['status'] . "\n" );
		exit( 1 );
	}

	$decoded = base64_decode( $matched[1], true );
	if ( false === $decoded || 32 !== strlen( $decoded ) || base64_encode( $decoded ) !== $matched[1] ) {
		fwrite( STDERR, "FAIL: written key is not canonical base64 of 32 bytes\n" );
		exit( 1 );
	}

	if ( false === strpos( $after, "\$table_prefix" ) || false === strpos( $after, 'wp-settings.php' ) ) {
		fwrite( STDERR, "FAIL: original config lines were lost\n" );
		exit( 1 );
	}
	if ( strpos( $after, '/**#@-*/' ) > strpos( $after, 'WP_SECRETS_KEY' ) ) {
		fwrite( STDERR, "FAIL: define was not inserted after the salts marker\n" );
		exit( 1 );
	}
	if ( 0750 !== ( fileperms( $config ) & 0777 ) ) {
		fwrite( STDERR, 'FAIL: file permissions not preserved: ' . decoct( fileperms( $config ) & 0777 ) . "\n" );
		exit( 1 );
	}

	// 第二次调用必须是空操作，且不能重复写入 define。
	$second = SecretsKey::ensure();
	if ( 'exists' !== $second['status'] || 1 !== preg_match( '/WP_SECRETS_KEY\s*[\'"]/i', $after ) ) {
		fwrite( STDERR, "FAIL: second ensure() is not idempotent\n" );
		exit( 1 );
	}
	if ( file_get_contents( $config ) !== $after ) {
		fwrite( STDERR, "FAIL: second ensure() modified the file\n" );
		exit( 1 );
	}

	// 配置已有 define 后 prepare() 仍是空操作。
	$pre_after = SecretsKey::prepare( array( 'api_key' => 'sk-new' ) );
	if ( null !== $pre_after || file_get_contents( $config ) !== $after ) {
		fwrite( STDERR, "FAIL: prepare() after install changed state\n" );
		exit( 1 );
	}

	// 自愈清旧凭证：只清 ai 命名空间、根密钥和旧格式行，不碰其它命名空间。
	$GLOBALS['alexblair_ai_failover_test_deleted'] = array();
	$GLOBALS['wpdb']                 = new FakeWpdb();
	$discard                         = new ReflectionMethod( SecretsKey::class, 'discardOldSecrets' );
	$discard->setAccessible( true );
	$discard->invoke( null );

	$deleted = $GLOBALS['alexblair_ai_failover_test_deleted'];
	foreach ( array(
		'secret:ai/alexblair_ai_failover_api_key',
		'site:_wp_secrets_root_key',
		'option:_secrets_master_key',
		'option:_secret_ai/legacy',
	) as $expected ) {
		if ( ! in_array( $expected, $deleted, true ) ) {
			fwrite( STDERR, "FAIL: discardOldSecrets missed {$expected}\n" );
			exit( 1 );
		}
	}
	if ( in_array( 'secret:other/secret', $deleted, true ) ) {
		fwrite( STDERR, "FAIL: discardOldSecrets touched another namespace\n" );
		exit( 1 );
	}

	// 状态 B 完整路径：根密钥还在 → 必须先测试新 Key → 清旧凭证 → 写新主密钥。
	$deleted_before = count( $GLOBALS['alexblair_ai_failover_test_deleted'] );
	file_put_contents( $config, $original );
	chmod( $config, 0750 );
	$GLOBALS['alexblair_ai_failover_test_site_options']['_wp_secrets_root_key'] = 'old-wrapped-root-key';
	$GLOBALS['alexblair_ai_failover_test_http_fail'] = false;

	$healed = SecretsKey::prepare( array(
		'base_url'  => 'http://127.0.0.1:8787/v1',
		'api_key'   => 'sk-replacement',
		'headers'   => '',
		'timeout'   => 20,
		'sslverify' => '1',
	) );
	$healed_config = file_get_contents( $config );
	if ( null !== $healed || false === strpos( $healed_config, "define( 'WP_SECRETS_KEY'" ) ) {
		fwrite( STDERR, "FAIL: state B self-heal did not install a new key\n" );
		exit( 1 );
	}
	if ( count( $GLOBALS['alexblair_ai_failover_test_deleted'] ) <= $deleted_before ) {
		fwrite( STDERR, "FAIL: state B self-heal did not discard old secrets\n" );
		exit( 1 );
	}
	$notice = get_transient( SecretsKey::NOTICE_TRANSIENT );
	if ( ! is_array( $notice ) || 'added' !== $notice['status'] || false === strpos( $notice['message'], 'encryption was rebuilt' ) ) {
		fwrite( STDERR, "FAIL: state B self-heal did not report success\n" );
		exit( 1 );
	}

	// 测试失败时必须原样不动：不写配置、不清旧凭证。
	file_put_contents( $config, $original );
	chmod( $config, 0750 );
	$GLOBALS['alexblair_ai_failover_test_http_fail'] = true;
	$deleted_before_fail = count( $GLOBALS['alexblair_ai_failover_test_deleted'] );
	$failed = SecretsKey::prepare( array(
		'base_url' => 'http://127.0.0.1:8787/v1',
		'api_key'  => 'sk-bad',
	) );
	if ( ! is_wp_error( $failed )
		|| file_get_contents( $config ) !== $original
		|| count( $GLOBALS['alexblair_ai_failover_test_deleted'] ) !== $deleted_before_fail ) {
		fwrite( STDERR, "FAIL: failed connectivity test changed state\n" );
		exit( 1 );
	}

	echo "OK: WP_SECRETS_KEY written after salts, 32-byte key, perms kept, idempotent\n";
	echo "OK: self-heal discards only ai namespace + root key, prepare() is a no-op in state A\n";
	echo "OK: state B heals after successful test and stays untouched when the test fails\n";
	echo "INTEGRATION_OK\n";
} finally {
	@unlink( $config );
	foreach ( glob( $config . '.alexblair-ai-failover-*.tmp' ) ?: array() as $tmp ) {
		@unlink( $tmp );
	}
	@rmdir( $sandbox );
}
