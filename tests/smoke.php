<?php

/**
 * 离线烟囱测试（不加载 WordPress，仅验证类结构、能力探测与 provider 注册）。
 *
 * 用法：php tests/smoke.php
 *
 * 说明：脚本用最小函数桩模拟 WordPress 环境，不连接真实 API。
 * 它验证：所有类可加载 → /models 条目解析 → ModelMetadata 构造 →
 * 核心 ProviderRegistry 可注册本 provider 并读取元数据。
 *
 * @package AlexBlair\AiFailoverConnector
 */

$pluginDir = dirname( __DIR__ );
$wpRoot    = dirname( $pluginDir, 3 );

// 最小 WordPress 函数桩。
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) ); }
function esc_url_raw( $v ) { return (string) $v; }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function __( $s, $d = '' ) { return $s; }
function apply_filters( $tag, $value ) { return $value; }
function did_action( $tag ) { return 1; }
function is_admin() { return false; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function update_option( $k, $v ) { return true; }

$GLOBALS['alexblair_ai_failover_test_options'] = array(
	'connectors_ai_alexblair_ai_failover_api_key' => 'sk-test',
	'alexblair_ai_failover_base_url'                        => 'https://api.example.com/v1',
	'alexblair_ai_failover_display_name'                    => 'My Compatible AI',
);

function get_option( $k, $default = false ) {
	return isset( $GLOBALS['alexblair_ai_failover_test_options'][ $k ] ) ? $GLOBALS['alexblair_ai_failover_test_options'][ $k ] : $default;
}

define( 'ABSPATH', $wpRoot . '/' );

require $wpRoot . '/wp-includes/php-ai-client/autoload.php';
require $pluginDir . '/src/autoload.php';

$classes = array(
	'AlexBlair\\AiFailoverConnector\\Support\\Settings',
	'AlexBlair\\AiFailoverConnector\\Support\\SecretsKey',
	'AlexBlair\\AiFailoverConnector\\Support\\ModelsApi',
	'AlexBlair\\AiFailoverConnector\\Support\\ModelInspector',
	'AlexBlair\\AiFailoverConnector\\Provider\\AiFailoverProvider',
	'AlexBlair\\AiFailoverConnector\\Provider\\ModelMetadataDirectory',
	'AlexBlair\\AiFailoverConnector\\Models\\TextGenerationModel',
	'AlexBlair\\AiFailoverConnector\\Models\\ImageGenerationModel',
	'AlexBlair\\AiFailoverConnector\\Models\\EmbeddingGenerationModel',
	'AlexBlair\\AiFailoverConnector\\Admin\\SettingsPage',
);

foreach ( $classes as $class ) {
	if ( ! class_exists( $class ) ) {
		fwrite( STDERR, "FAIL: cannot load {$class}\n" );
		exit( 1 );
	}
}
echo "OK: all classes load\n";

use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use AlexBlair\AiFailoverConnector\Support\ModelInspector;
use AlexBlair\AiFailoverConnector\Support\Overrides;

$samples = array(
	array( 'id' => 'gpt-4o', 'owned_by' => 'openai', 'capabilities' => array( 'chat', 'tools' ) ),
	array( 'id' => 'text-embedding-3-large', 'owned_by' => 'openai' ),
	array( 'id' => 'dall-e-3', 'owned_by' => 'openai' ),
	array( 'id' => 'deepseek-chat', 'top_provider' => array( 'context_length' => 65536, 'max_completion_tokens' => 8192 ) ),
	// 上游真实形状：capabilities 是对象，modalities.input 含 image/*，limit 是嵌套对象。
	array(
		'id'                 => 'opencode-free/deepseek-v4.1-flash-free',
		'name'               => 'DeepSeek V4.1 Flash Free',
		'type'               => 'chat',
		'modalities'         => array(
			'input'  => array( 'text', 'image/jpeg', 'image/png' ),
			'output' => array( 'text' ),
		),
		'capabilities'       => array(
			'tools'             => array( 'supported' => true ),
			'reasoning'         => array( 'supported' => true ),
			'structured_output' => true,
			'temperature'       => true,
			'top_p'             => true,
		),
		'limit'              => array( 'context' => 200000, 'output' => 32000 ),
	),
	array(
		'id'           => 'opencode-free/big-pickle',
		'name'         => 'Big Pickle',
		'type'         => 'chat',
		'modalities'   => array( 'input' => array( 'text' ), 'output' => array( 'text' ) ),
		'capabilities' => array( 'tools' => array( 'supported' => true ), 'reasoning' => true ),
		'limit'        => array( 'context' => 200000, 'output' => 32000 ),
	),
);

foreach ( $samples as $raw ) {
	$record = ModelInspector::inspect( $raw );
	printf(
		"%s => caps=[%s] ctx=%d out=%d in=[%s] tools=%d source=%s\n",
		$record['id'],
		implode( ',', $record['capabilities'] ),
		$record['context_window'],
		$record['max_output'],
		implode( ',', $record['input_modalities'] ),
		$record['supports_tools'],
		$record['source']
	);
	foreach ( $record['capabilities'] as $cap ) {
		if ( null === CapabilityEnum::tryFrom( $cap ) ) {
			fwrite( STDERR, "FAIL: invalid capability {$cap}\n" );
			exit( 1 );
		}
	}
}

// 反射调用私有方法，确认 SupportedOption / ModalityEnum 均可实例化。
$ref = new ReflectionMethod(
	'AlexBlair\\AiFailoverConnector\\Provider\\ModelMetadataDirectory',
	'toModelMetadata'
);
$ref->setAccessible( true );
foreach ( $samples as $raw ) {
	$meta = $ref->invoke( null, ModelInspector::inspect( $raw ) );
	if ( null === $meta ) {
		fwrite( STDERR, 'FAIL: no metadata for ' . $raw['id'] . "\n" );
		exit( 1 );
	}
	printf( "META %s: options=%d, capabilities=%d\n", $meta->getId(), count( $meta->getSupportedOptions() ), count( $meta->getSupportedCapabilities() ) );
}

// 验证核心 ProviderRegistry 能注册本 provider。
$registry      = \WordPress\AiClient\AiClient::defaultRegistry();
$providerClass = 'AlexBlair\\AiFailoverConnector\\Provider\\AiFailoverProvider';
if ( ! $registry->hasProvider( $providerClass ) ) {
	$registry->registerProvider( $providerClass );
}
if ( ! $registry->hasProvider( 'alexblair_ai_failover' ) ) {
	fwrite( STDERR, "FAIL: provider id not registered\n" );
	exit( 1 );
}

$meta = $providerClass::metadata();
printf(
	"REGISTRY ok: id=%s name=%s auth=%s ids=[%s]\n",
	$meta->getId(),
	$meta->getName(),
	$meta->getAuthenticationMethod()->value,
	implode( ',', $registry->getRegisteredProviderIds() )
);

// 断言：对象格式 capabilities 被正确解析，且不同模型的输入模态有差异。
$deepseek = ModelInspector::inspect( $samples[4] );
$pickle   = ModelInspector::inspect( $samples[5] );
if ( ! in_array( 'image', $deepseek['input_modalities'], true ) ) {
	fwrite( STDERR, "FAIL: deepseek image input not detected\n" );
	exit( 1 );
}
if ( in_array( 'image', $pickle['input_modalities'], true ) ) {
	fwrite( STDERR, "FAIL: big-pickle should be text-only\n" );
	exit( 1 );
}
if ( empty( $deepseek['supports_tools'] ) || empty( $deepseek['supports_reasoning'] ) ) {
	fwrite( STDERR, "FAIL: object-form capability flags lost\n" );
	exit( 1 );
}
echo "OK: object capabilities + modalities parsed distinctly\n";

// ---------------------------------------------------------------------------
// WP_SECRETS_KEY 支持：纯逻辑离线验证（不写真实 wp-config.php）。
// ---------------------------------------------------------------------------
$skClass = 'AlexBlair\\AiFailoverConnector\\Support\\SecretsKey';
$invoke  = static function ( string $method, array $args = array() ) use ( $skClass ) {
	$ref = new ReflectionMethod( $skClass, $method );
	$ref->setAccessible( true );

	return $ref->invokeArgs( null, $args );
};

// 1) 官方格式：base64 严格解码为 32 字节且可无损往返。
$key = $invoke( 'generateKey' );
$raw = base64_decode( $key, true );
if ( false === $raw || 32 !== strlen( $raw ) || base64_encode( $raw ) !== $key ) {
	fwrite( STDERR, "FAIL: WP_SECRETS_KEY is not canonical base64 of 32 bytes\n" );
	exit( 1 );
}
if ( ! $invoke( 'keyIsUsable', array( $key ) ) ) {
	fwrite( STDERR, "FAIL: generated key considered unusable\n" );
	exit( 1 );
}
echo "OK: WP_SECRETS_KEY format (base64 of 32 random bytes)\n";

// 2) 只识别 define，不把注释里的字样当成已有定义。
$fixture = "<?php\ndefine('AUTH_KEY', 'x');\n/**#@-*/\n\$table_prefix = 'wp_';\nrequire_once(ABSPATH . 'wp-settings.php');\n";
if ( ! $invoke( 'hasDefine', array( "<?php\ndefine( 'WP_SECRETS_KEY', 'abc' );\n" ) ) ) {
	fwrite( STDERR, "FAIL: hasDefine missed a real define\n" );
	exit( 1 );
}
if ( $invoke( 'hasDefine', array( "<?php\n// WP_SECRETS_KEY mentioned in a comment\n" ) ) ) {
	fwrite( STDERR, "FAIL: hasDefine matched a comment\n" );
	exit( 1 );
}

// 3) 插入位置：优先 salts 结束标记之后。
$lines   = preg_split( '/\r\n|\n|\r/', $fixture );
$index   = $invoke( 'findInsertionIndex', array( $lines ) );
if ( 3 !== $index ) {
	fwrite( STDERR, "FAIL: insertion index after salts marker expected, got {$index}\n" );
	exit( 1 );
}

// 4) 写入内容：单行 define、保留其余内容、不重复、保持换行风格。
$built = $invoke( 'buildContent', array( $fixture, $key ) );
if ( 1 !== preg_match( '/define\s*\(\s*[\'"]WP_SECRETS_KEY[\'"]/i', $built ) ) {
	fwrite( STDERR, "FAIL: built content must contain exactly one define\n" );
	exit( 1 );
}
if ( false === strpos( $built, "\$table_prefix" ) || false === strpos( $built, 'wp-settings.php' ) ) {
	fwrite( STDERR, "FAIL: built content lost original lines\n" );
	exit( 1 );
}
if ( false !== strpos( $built, "\r\n" ) ) {
	fwrite( STDERR, "FAIL: LF fixture unexpectedly became CRLF\n" );
	exit( 1 );
}
$crlf = $invoke( 'buildContent', array( str_replace( "\n", "\r\n", $fixture ), $key ) );
if ( 1 === preg_match( '/(?<!\r)\n/', $crlf ) ) {
	fwrite( STDERR, "FAIL: CRLF line endings not preserved\n" );
	exit( 1 );
}
if ( false === strpos( $built, "define( 'WP_SECRETS_KEY', '" . $key . "' );" ) ) {
	fwrite( STDERR, "FAIL: built define is malformed\n" );
	exit( 1 );
}
echo "OK: wp-config insertion (marker, define, line endings)\n";

// 5) 自愈测试用的连接参数必须来自表单输入（新 Key），且清洗规则与保存一致。
$args = $invoke( 'argsFromInput', array(
	array(
		'base_url'  => 'http://127.0.0.1:8787/v1/',
		'api_key'   => 'sk-new-key',
		'headers'   => 'x-api-key: abc123',
		'timeout'   => 999,
		'sslverify' => '0',
	),
	'sk-new-key',
) );
if ( 'http://127.0.0.1:8787/v1' !== $args['base_url']
	|| 'sk-new-key' !== $args['api_key']
	|| array( 'x-api-key' => 'abc123' ) !== $args['headers']
	|| 120 !== $args['timeout']
	|| false !== $args['sslverify'] ) {
	fwrite( STDERR, 'FAIL: argsFromInput did not use submitted values: ' . var_export( $args, true ) . "\n" );
	exit( 1 );
}
echo "OK: self-heal test uses submitted key and sanitized connection args\n";

// ---------------------------------------------------------------------------
// v1.3.0：全量能力 / 模态 / 选项检测，以及人工覆盖修正（不再陈旧覆盖）。
// ---------------------------------------------------------------------------

// 1) 8 种能力 + 5 种输入模态 + 未知 flag 全部保留。
$allCapsRaw = array(
	'id'          => 'vendor/all-caps',
	'type'        => 'chat',
	'capabilities' => array(
		'text_generation'      => true,
		'image_generation'     => true,
		'embedding'            => true,
		'text_to_speech'       => true,
		'speech'               => true,
		'music'                => true,
		'video'                => true,
		'chat_history'         => true,
		'future_unknown_flag'  => array( 'supported' => true ),
	),
	'modalities'  => array(
		'input'  => array( 'text', 'image/png', 'audio/mpeg', 'video/mp4', 'application/pdf' ),
		'output' => array( 'text', 'image/png' ),
	),
	'limit'       => array( 'context' => 128000, 'output' => 4096 ),
);
$allCaps = ModelInspector::inspect( $allCapsRaw );
foreach ( CapabilityEnum::getValues() as $expected ) {
	if ( ! in_array( $expected, $allCaps['capabilities'], true ) ) {
		fwrite( STDERR, "FAIL: missing capability {$expected}\n" );
		exit( 1 );
	}
}
foreach ( array( 'text', 'image', 'audio', 'video', 'document' ) as $modality ) {
	if ( ! in_array( $modality, $allCaps['input_modalities'], true ) ) {
		fwrite( STDERR, "FAIL: missing input modality {$modality}\n" );
		exit( 1 );
	}
}
if ( empty( $allCaps['vision'] ) || ! in_array( 'future_unknown_flag', $allCaps['flags'], true ) ) {
	fwrite( STDERR, "FAIL: vision or unknown flag lost\n" );
	exit( 1 );
}
echo "OK: full capability/modality/flag detection (incl. video + unknown flags)\n";

// 2) DS 真实形状：图片输入 ≠ 图像生成，输出只有 text。
$ds = ModelInspector::inspect( $samples[4] );
if ( empty( $ds['vision'] ) || array( 'text', 'image' ) !== $ds['input_modalities'] ) {
	fwrite( STDERR, "FAIL: DS vision input not derived\n" );
	exit( 1 );
}
if ( in_array( 'image_generation', $ds['capabilities'], true ) || array( 'text' ) !== $ds['output_modalities'] ) {
	fwrite( STDERR, "FAIL: DS must not claim image generation\n" );
	exit( 1 );
}
echo "OK: DS vision-input vs image-generation distinction\n";

// 3) 全量声明 OptionEnum，且 inputModalities 含 WordPress 视觉判定所需的 [text,image]。
$metaRef = new ReflectionMethod(
	'AlexBlair\\AiFailoverConnector\\Provider\\ModelMetadataDirectory',
	'toModelMetadata'
);
$metaRef->setAccessible( true );
$dsMeta     = $metaRef->invoke( null, $ds );
$optionNames = array();
$inputOption = null;
foreach ( $dsMeta->getSupportedOptions() as $option ) {
	$optionNames[] = $option->getName()->value;
	if ( $option->getName()->isInputModalities() ) {
		$inputOption = $option;
	}
}
if ( count( $optionNames ) !== count( array_unique( $optionNames ) ) ) {
	fwrite( STDERR, "FAIL: duplicate supported options\n" );
	exit( 1 );
}
foreach ( OptionEnum::getValues() as $optionName ) {
	if ( ! in_array( $optionName, $optionNames, true ) ) {
		fwrite( STDERR, "FAIL: option {$optionName} not declared\n" );
		exit( 1 );
	}
}
if ( null === $inputOption || ! $inputOption->isSupportedValue( array( ModalityEnum::text(), ModalityEnum::image() ) ) ) {
	fwrite( STDERR, "FAIL: [text,image] not supported for DS\n" );
	exit( 1 );
}
$allMeta = $metaRef->invoke( null, $allCaps );
foreach ( $allMeta->getSupportedOptions() as $option ) {
	if ( $option->getName()->isInputModalities() && ! $option->isSupportedValue( array( ModalityEnum::text(), ModalityEnum::video() ) ) ) {
		fwrite( STDERR, "FAIL: video modality not declared\n" );
		exit( 1 );
	}
}
echo "OK: full OptionEnum declaration + vision/video option values\n";

// 4) 只保留显式人工修正；未改字段在重新检测时刷新。
$stored                   = $ds;
$stored['enabled']        = 0;
$stored['capabilities']   = array( 'text_generation' );
$stored['context_window'] = 999;
$user                     = Overrides::detect( $stored );
if ( 0 !== $user['enabled'] || array( 'text_generation' ) !== $user['capabilities'] || 999 !== $user['context_window'] ) {
	fwrite( STDERR, "FAIL: manual overrides not detected\n" );
	exit( 1 );
}
if ( array_key_exists( 'flags', $user ) || array_key_exists( 'output_modalities', $user ) ) {
	fwrite( STDERR, "FAIL: unchanged fields recorded as overrides\n" );
	exit( 1 );
}
$stored[ Overrides::FIELD ] = $user;
$merged                     = Overrides::apply( ModelInspector::inspect( $samples[4] ), $stored );
if ( 0 !== $merged['enabled'] || array( 'text_generation' ) !== $merged['capabilities'] || 999 !== $merged['context_window'] ) {
	fwrite( STDERR, "FAIL: manual overrides not applied\n" );
	exit( 1 );
}
if ( array( 'text' ) !== $merged['output_modalities'] ) {
	fwrite( STDERR, "FAIL: fresh fields not refreshed\n" );
	exit( 1 );
}
// 旧存储没有 user_overrides 时：探测字段刷新，但用户选择「禁用」不能被悄悄改回启用。
$legacyStored = $stored;
unset( $legacyStored[ Overrides::FIELD ] );
$legacy = Overrides::apply( ModelInspector::inspect( $samples[4] ), $legacyStored );
if ( 0 !== $legacy['enabled'] ) {
	fwrite( STDERR, "FAIL: legacy disabled model got re-enabled\n" );
	exit( 1 );
}
if ( array( 'text_generation', 'chat_history' ) !== $legacy['capabilities'] ) {
	fwrite( STDERR, "FAIL: legacy stored record still overrides fresh detection\n" );
	exit( 1 );
}
echo "OK: explicit overrides preserved, stale/legacy fields refreshed, enabled kept\n";

// 5) 「初始化模型参数」：不套用人工修正，完全以接口探测值为准。
$collectRef = new ReflectionMethod(
	'AlexBlair\\AiFailoverConnector\\Admin\\SettingsPage',
	'collectDetectedModels'
);
$collectRef->setAccessible( true );
$dsRaw        = $samples[4];
$dsId         = $dsRaw['id'];
$modified     = ModelInspector::inspect( $dsRaw );
$modified['enabled'] = 0;
$modified[ Overrides::FIELD ] = array(
	'capabilities'   => array( 'embedding_generation' ),
	'context_window' => 1,
);
$storedMap = array( $dsId => $modified );

$resetModels = $collectRef->invoke( null, array( $dsRaw ), $storedMap, false );
$detected    = $collectRef->invoke( null, array( $dsRaw ), $storedMap, true );
$pure        = ModelInspector::inspect( $dsRaw );
if ( $resetModels[ $dsId ]['enabled'] !== 1
	|| $resetModels[ $dsId ]['capabilities'] !== $pure['capabilities']
	|| $resetModels[ $dsId ]['context_window'] !== $pure['context_window'] ) {
	fwrite( STDERR, "FAIL: reset did not discard user modifications\n" );
	exit( 1 );
}
if ( $detected[ $dsId ]['enabled'] !== 0
	|| array( 'embedding_generation' ) !== $detected[ $dsId ]['capabilities']
	|| 1 !== $detected[ $dsId ]['context_window'] ) {
	fwrite( STDERR, "FAIL: normal detect did not preserve user modifications\n" );
	exit( 1 );
}
echo "OK: reset uses API data only, normal detect preserves overrides\n";

echo "SMOKE_OK\n";
