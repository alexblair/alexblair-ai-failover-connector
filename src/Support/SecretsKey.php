<?php

/**
 * WP_SECRETS_KEY 自动写入与自愈支持。
 *
 * 关键事实：wp-config.php 里存的是加密主密钥 WP_SECRETS_KEY，不是 API Key；
 * API Key 的密文在数据库的 `_wp_secret_ai/{connector}_api_key`。AI 插件的
 * Secrets_Bridge 对连接器 option 挂了过滤器，写入时加密、读取时解密。
 *
 * 两条路径：
 * 1) 首次保存（主密钥缺失且根密钥不存在）：按官方格式生成主密钥写入配置，
 *    由 AI 插件在下次页面加载把明文 Key 加密。
 * 2) 自愈（主密钥缺失/不可用但根密钥还在，旧密文解不开）：要求重新输入
 *    API Key → 先用输入值做连通性测试 → 成功后丢弃 `ai` 命名空间的旧凭证
 *    与旧根密钥 → 写入新主密钥 → 下次加载加密新 Key。不要求用户回忆旧值，
 *    也不在失败时改动任何配置。
 *
 * 安全约束：
 * 1) 只在 manage_options 权限、已校验 nonce 的保存请求中执行；
 * 2) 常量已定义时绝不覆盖（本请求内无法重定义常量）；
 * 3) 写入用「临时文件 + 原子移动」，失败时原文件保持不动；
 * 4) 自愈只清理 `ai` 命名空间的 secret，不碰其它插件的 secret。
 *
 * @since 1.2.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 一次性提示的暂存键（结果不含密钥本身，不落明文密钥）。
 */
final class SecretsKey {

	/** 保存结果提示的 transient 名称。 */
	public const NOTICE_TRANSIENT = 'alexblair_ai_failover_secrets_key_notice';

	/** 已知不可用的占位符（wp-config-sample.php 原样）。 */
	private const PLACEHOLDER = 'put your unique phrase here';

	/** 不能拿来当 WP_SECRETS_KEY 的认证常量。 */
	private const AUTH_CONSTANTS = array(
		'AUTH_KEY',
		'SECURE_AUTH_KEY',
		'LOGGED_IN_KEY',
		'NONCE_KEY',
		'AUTH_SALT',
		'SECURE_AUTH_SALT',
		'LOGGED_IN_SALT',
		'NONCE_SALT',
	);

	/** AI 插件 secret 的命名空间，见 Secrets_Bridge::SECRET_NAMESPACE。 */
	private const SECRET_NAMESPACE = 'ai';

	/** 1.5.0 之前遗留的 secret option 前缀。 */
	private const LEGACY_PREFIX = '_secret_ai/';

	/** 1.5.0 之前遗留的主密钥 option。 */
	private const LEGACY_MASTER_KEY_OPTION = '_secrets_master_key';

	/** 本请求内是否已写过提示，避免 ensure() 的空消息抹掉自愈提示。 */
	private static $notice_set = false;

	/**
	 * 保存前的准备：判断是否需要自愈，并在需要时先用新 Key 做连通性测试。
	 *
	 * @param array<string,mixed> $input 未清洗的表单输入。
	 * @return \WP_Error|null 失败时返回错误（调用方必须中止保存），正常返回 null。
	 */
	public static function prepare( array $input ) {
		// 宿主用 secrets.php drop-in 自己管密钥，不碰配置文件。
		if ( function_exists( 'wp_using_secrets_dropin' ) && wp_using_secrets_dropin() ) {
			return null;
		}

		// 常量已定义：可用则什么都不做；不可用只能人工修正（本请求无法重定义常量）。
		if ( defined( 'WP_SECRETS_KEY' ) ) {
			if ( 'unusable' === self::definedKeyStatus() ) {
				return new \WP_Error(
					'alexblair_ai_failover_secrets_key_unusable',
					__( 'The WP_SECRETS_KEY in wp-config.php is invalid (empty, a placeholder, or the same as another key). Please fix it manually before saving.', 'alexblair-ai-failover-connector' )
				);
			}

			return null;
		}

		// 没有主密钥、也没有根密钥：首次保存，交给 ensure() 生成即可。
		if ( false === get_site_option( self::rootKeyOption() ) ) {
			return null;
		}

		// 主密钥丢了但根密钥还在：旧密文已不可读，走自愈。
		return self::selfHeal( $input );
	}

	/**
	 * 自愈：验证新 Key → 清旧凭证 → 装新主密钥。
	 *
	 * @param array<string,mixed> $input 未清洗的表单输入。
	 * @return \WP_Error|null 失败返回错误，成功返回 null。
	 */
	private static function selfHeal( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'alexblair_ai_failover_no_capability', __( 'Insufficient permissions; no settings were changed.', 'alexblair-ai-failover-connector' ) );
		}

		$api_key = trim( (string) wp_unslash( (string) ( $input['api_key'] ?? '' ) ) );
		if ( '' === $api_key ) {
			return new \WP_Error(
				'alexblair_ai_failover_key_required',
				__( 'The current encryption master key is invalid and old keys cannot be decrypted. Please re-enter the API key and save again.', 'alexblair-ai-failover-connector' )
			);
		}

		// 连通性测试必须用「本次输入的新 Key」，不能读已存 option（那里是解不开的旧值）。
		$test = ModelsApi::listModels( self::argsFromInput( $input, $api_key ) );
		if ( is_wp_error( $test ) ) {
			return new \WP_Error(
				'alexblair_ai_failover_key_test_failed',
				sprintf(
					/* translators: %s: 上游返回的错误 */
					__( 'Connectivity test with the new API key failed: %s. No settings or data were changed.', 'alexblair-ai-failover-connector' ),
					$test->get_error_message()
				)
			);
		}

		// 测试通过：丢弃已经解不开的旧凭证（只清 ai 命名空间），再装新主密钥。
		self::discardOldSecrets();

		$outcome = self::installNewKey();
		if ( is_wp_error( $outcome ) ) {
			return $outcome;
		}

		self::storeNotice(
			array(
				'status'  => 'added',
				'message' => sprintf(
					/* translators: %d: 测试发现的模型数 */
					__( 'Old encrypted credentials could not be decrypted; encryption was rebuilt with the new key that passed the connectivity test (%d models found). Other settings are unchanged; the new key will be stored encrypted on the next page load.', 'alexblair-ai-failover-connector' ),
					is_array( $test ) ? count( $test ) : 0
				),
			)
		);

		return null;
	}

	/**
	 * 用表单输入组装连接参数，供自愈时的连通性测试使用。
	 *
	 * 清洗规则与 Settings::save() 保持一致；headers 交给 sanitizeHeaders() 自己 wp_unslash。
	 *
	 * @param array<string,mixed> $input  未清洗的表单输入。
	 * @param string              $api_key 本次输入的新 Key。
	 * @return array{base_url:string,api_key:string,headers:array<string,string>,timeout:int,sslverify:bool}
	 */
	private static function argsFromInput( array $input, string $api_key ): array {
		$base = isset( $input['base_url'] ) ? (string) $input['base_url'] : Settings::getBaseUrl();
		$base = rtrim( esc_url_raw( trim( wp_unslash( $base ) ) ), '/' );
		if ( '' !== $base && ! preg_match( '#^https?://#i', $base ) ) {
			$base = '';
		}

		$headers = array_key_exists( 'headers', $input )
			? Settings::sanitizeHeaders( (string) $input['headers'] )
			: Settings::getHeaders();

		$timeout = isset( $input['timeout'] ) ? absint( $input['timeout'] ) : Settings::getTimeout();
		$timeout = min( 120, max( 5, $timeout ) );

		$sslverify = array_key_exists( 'sslverify', $input )
			? ! empty( $input['sslverify'] )
			: Settings::isSslVerify();

		return array(
			'base_url'  => $base,
			'api_key'   => $api_key,
			'headers'   => $headers,
			'timeout'   => $timeout,
			'sslverify' => $sslverify,
		);
	}

	/**
	 * 清除已无法解密的旧凭证：ai 命名空间的全部 secret、根密钥及旧格式遗留。
	 *
	 * 不触碰其它插件命名空间的 secret。
	 *
	 * @return void
	 */
	private static function discardOldSecrets(): void {
		self::ensureSecretsApi();

		if ( function_exists( 'wp_list_secrets' ) ) {
			$secrets = wp_list_secrets( self::SECRET_NAMESPACE );
			if ( ! is_wp_error( $secrets ) && is_array( $secrets ) ) {
				foreach ( $secrets as $entry ) {
					if ( is_array( $entry ) ) {
						$name = isset( $entry['name'] ) && is_string( $entry['name'] ) ? $entry['name'] : '';
					} else {
						$name = is_string( $entry ) ? $entry : '';
					}

					// 不依赖 provider 正确实现 namespace 前缀过滤，这里再挡一次。
					if ( '' === $name || 0 !== strpos( $name, self::SECRET_NAMESPACE . '/' ) ) {
						continue;
					}

					if ( function_exists( 'wp_delete_secret' ) ) {
						wp_delete_secret( $name );
					}
				}
			}
		}

		delete_site_option( self::rootKeyOption() );
		delete_option( self::LEGACY_MASTER_KEY_OPTION );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 一次性清理旧密钥 option；查询已用 $wpdb->prepare()，结果不需要缓存。
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::LEGACY_PREFIX ) . '%'
			)
		);
		foreach ( (array) $names as $name ) {
			delete_option( (string) $name );
		}

		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * 确保 Secrets API 函数可用（优先用 AI 插件自带的 vendored 副本）。
	 *
	 * @return void
	 */
	private static function ensureSecretsApi(): void {
		if ( function_exists( 'wp_list_secrets' ) ) {
			return;
		}

		$class = 'WordPress\\AI\\Experiments\\Key_Encryption\\Key_Encryption';
		if ( class_exists( $class ) ) {
			$class::get_bridge()->ensure_secrets_api();

			return;
		}

		$file = WP_PLUGIN_DIR . '/ai/includes/Vendor/Secrets/load.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * 对外入口：确保 wp-config.php 里有可用的 WP_SECRETS_KEY。
	 *
	 * 每次保存连接设置都会调用，但只有第一次会真的写文件；之后是空操作。
	 *
	 * @return array{status:string,message:string} status 为 added/exists/skipped/error。
	 */
	public static function ensure(): array {
		$result = self::ensureInternal();
		self::storeNotice( $result );

		return $result;
	}

	/**
	 * 取出并删除一次性提示（供设置页渲染）。
	 *
	 * @return string 已转义的提示 HTML，无提示时为空字符串。
	 */
	public static function consumeNotice(): string {
		$result = get_transient( self::NOTICE_TRANSIENT );
		delete_transient( self::NOTICE_TRANSIENT );

		if ( ! is_array( $result ) || empty( $result['status'] ) || empty( $result['message'] ) ) {
			return '';
		}

		$status = (string) $result['status'];
		$class  = 'added' === $status ? 'notice-success' : ( 'skipped' === $status ? 'notice-warning' : 'notice-error' );

		return '<div class="notice ' . $class . ' is-dismissible"><p>'
			. esc_html( (string) $result['message'] )
			. '</p></div>';
	}

	/**
	 * 真正执行写入判断，并返回结构化结果。
	 *
	 * @return array{status:string,message:string}
	 */
	private static function ensureInternal(): array {
		// 纵深防御：调用方已校验 nonce 与权限，这里再挡一次。
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::result( 'error', __( 'Insufficient permissions; wp-config.php was not changed.', 'alexblair-ai-failover-connector' ) );
		}

		if ( defined( 'WP_SECRETS_KEY' ) ) {
			if ( 'unusable' === self::definedKeyStatus() ) {
				return self::result(
					'error',
					__( 'The WP_SECRETS_KEY in wp-config.php is invalid (empty, a placeholder, or the same as another key). Please fix it manually.', 'alexblair-ai-failover-connector' )
				);
			}

			return self::result( 'exists', '' );
		}

		// 自愈没跑成却仍有根密钥：给明确指引，不静默当成成功。
		if ( false !== get_site_option( self::rootKeyOption() ) ) {
			return self::result(
				'skipped',
				__( 'Old encrypted credentials can no longer be decrypted. Please re-enter the API key on the settings page to rebuild encryption.', 'alexblair-ai-failover-connector' )
			);
		}

		$outcome = self::installNewKey();
		if ( is_wp_error( $outcome ) ) {
			return self::result( 'error', $outcome->get_error_message() );
		}

		if ( 'exists' === $outcome ) {
			return self::result( 'exists', '' );
		}

		return self::result(
			'added',
			__( 'WP_SECRETS_KEY has been generated and written to wp-config.php. On the next page load the AI plugin will store API keys encrypted (no longer in plain text in the database).', 'alexblair-ai-failover-connector' )
		);
	}

	/**
	 * 生成主密钥并写入 wp-config.php（已是最新状态时返回 exists）。
	 *
	 * @return string|\WP_Error 'added' / 'exists'，失败返回 WP_Error。
	 */
	private static function installNewKey() {
		$path = self::findConfigFile();
		if ( '' === $path ) {
			return new \WP_Error( 'alexblair_ai_failover_config_missing', __( 'wp-config.php not found; key encryption could not be enabled.', 'alexblair-ai-failover-connector' ) );
		}

		$filesystem = self::filesystem();
		if ( null === $filesystem ) {
			return new \WP_Error( 'alexblair_ai_failover_fs_failed', __( 'Could not initialize WP_Filesystem; wp-config.php was not written.', 'alexblair-ai-failover-connector' ) );
		}

		$content = $filesystem->get_contents( $path );
		if ( ! is_string( $content ) || '' === $content ) {
			return new \WP_Error( 'alexblair_ai_failover_read_failed', __( 'Could not read wp-config.php; check file permissions.', 'alexblair-ai-failover-connector' ) );
		}

		if ( self::hasDefine( $content ) ) {
			return 'exists';
		}

		$key = self::generateKey();
		if ( '' === $key ) {
			return new \WP_Error( 'alexblair_ai_failover_key_gen_failed', __( 'Failed to generate a random key (random_bytes unavailable).', 'alexblair-ai-failover-connector' ) );
		}

		$new_content = self::buildContent( $content, $key );
		if ( '' === $new_content ) {
			return new \WP_Error( 'alexblair_ai_failover_insert_failed', __( 'Could not find a safe insertion point in wp-config.php; the file was not changed.', 'alexblair-ai-failover-connector' ) );
		}

		$write_error = self::atomicWrite( $filesystem, $path, $new_content );
		if ( true !== $write_error ) {
			return new \WP_Error(
				'alexblair_ai_failover_write_failed',
				sprintf(
					/* translators: %s: 失败原因 */
					__( 'Failed to write wp-config.php: %s. Please manually add define( \'WP_SECRETS_KEY\', \'...\' ); below the salts.', 'alexblair-ai-failover-connector' ),
					$write_error
				)
			);
		}

		// 告诉 AI 插件：下次 init 时把明文 API Key 重新加密。
		self::flagMigration();

		return 'added';
	}

	/**
	 * 生成官方推荐格式的密钥：base64 编码的 32 随机字节。
	 *
	 * @return string 密钥；失败时为空字符串。
	 */
	private static function generateKey(): string {
		$key = '';

		for ( $i = 0; $i < 5; ++$i ) {
			try {
				$key = base64_encode( random_bytes( 32 ) );
			} catch ( \Throwable $e ) {
				return '';
			}

			if ( self::keyIsUsable( $key ) ) {
				return $key;
			}
		}

		return $key;
	}

	/**
	 * 校验候选值符合 Secrets API 的可用性规则。
	 *
	 * @param string $key 候选密钥。
	 * @return bool 可用时返回 true。
	 */
	private static function keyIsUsable( string $key ): bool {
		if ( '' === $key || self::PLACEHOLDER === $key ) {
			return false;
		}

		foreach ( self::AUTH_CONSTANTS as $name ) {
			if ( defined( $name ) && is_string( constant( $name ) ) && constant( $name ) === $key ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * 内容里是否已经有 WP_SECRETS_KEY 的 define。
	 *
	 * @param string $content wp-config.php 全文。
	 * @return bool 已有定义时返回 true。
	 */
	private static function hasDefine( string $content ): bool {
		return 1 === preg_match( '/define\s*\(\s*[\'"]WP_SECRETS_KEY[\'"]/i', $content );
	}

	/**
	 * 已定义常量的状态（能拿到 AI 插件的 provider 时才判断）。
	 *
	 * @return string get_key_status() 的返回值，或 'unknown'。
	 */
	private static function definedKeyStatus(): string {
		$class = 'WP_Secrets_Config_Key_Provider';
		if ( ! class_exists( $class ) ) {
			return 'unknown';
		}

		return ( new $class() )->get_key_status();
	}

	/**
	 * Secrets API 根密钥的 option 名（兼容 AI 插件的类常量）。
	 *
	 * @return string option 名称。
	 */
	private static function rootKeyOption(): string {
		$class = 'WP_Secrets_Key_Manager';

		return class_exists( $class ) ? $class::ROOT_KEY_OPTION : '_wp_secrets_root_key';
	}

	/**
	 * 找到 wp-config.php 路径（兼容放在上一级目录的布局）。
	 *
	 * @return string 绝对路径，找不到时为空字符串。
	 */
	private static function findConfigFile(): string {
		$candidates = array(
			ABSPATH . 'wp-config.php',
			dirname( ABSPATH ) . '/wp-config.php',
		);

		foreach ( $candidates as $candidate ) {
			if ( is_file( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * 取得 WP 文件系统对象，失败时返回 null。
	 *
	 * @return object|null 实现了 put_contents/get_contents/move 的对象。
	 */
	private static function filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			$file = ABSPATH . 'wp-admin/includes/file.php';
			if ( ! is_file( $file ) ) {
				return null;
			}
			require_once $file;
		}

		if ( is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'put_contents' ) ) {
			return $wp_filesystem;
		}

		if ( ! WP_Filesystem() ) {
			// 管理端直连兜底：本机可写的配置文件不需要 FTP 凭据。
			$direct = ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			if ( ! is_file( $direct ) ) {
				return null;
			}
			require_once $direct;
			$wp_filesystem = new \WP_Filesystem_Direct( null );
		}

		return is_object( $wp_filesystem ) ? $wp_filesystem : null;
	}

	/**
	 * 计算插入位置：优先 salts 结束标记之后，其次停止编辑注释 / wp-settings 之前。
	 *
	 * @param string[] $lines 按行切分的文件内容。
	 * @return int 行索引，找不到安全位置时返回 -1。
	 */
	private static function findInsertionIndex( array $lines ): int {
		foreach ( $lines as $i => $line ) {
			if ( false !== strpos( $line, '/**#@-*/' ) ) {
				return $i + 1;
			}
		}

		foreach ( $lines as $i => $line ) {
			if ( false !== stripos( $line, 'stop editing' ) || false !== strpos( $line, '请不要再继续编辑' ) ) {
				return $i;
			}
		}

		foreach ( $lines as $i => $line ) {
			if ( false !== stripos( $line, 'wp-settings.php' ) ) {
				return $i;
			}
		}

		return -1;
	}

	/**
	 * 把 define 块插入 wp-config.php 内容，保持原换行风格。
	 *
	 * @param string $content 原文件内容。
	 * @param string $key     生成的密钥。
	 * @return string 新内容；无法安全插入时返回空字符串。
	 */
	private static function buildContent( string $content, string $key ): string {
		$lines = preg_split( '/\r\n|\n|\r/', $content );
		if ( ! is_array( $lines ) ) {
			return '';
		}

		$index = self::findInsertionIndex( $lines );
		if ( $index < 0 ) {
			return '';
		}

		$eol   = false !== strpos( $content, "\r\n" ) ? "\r\n" : "\n";
		$block = array(
			'/* WP_SECRETS_KEY：由「AlexBlair AI Failover Connector」自动生成。请勿修改或删除，否则已加密的密钥将无法读取。 */',
			"define( 'WP_SECRETS_KEY', '" . $key . "' );",
			'',
		);

		array_splice( $lines, $index, 0, $block );

		return implode( $eol, $lines );
	}

	/**
	 * 原子写入：先写临时文件并回读校验，再移动到目标路径。
	 *
	 * @param object $filesystem  WP_Filesystem 对象。
	 * @param string $path        目标文件绝对路径。
	 * @param string $new_content 待写入内容。
	 * @return true|string 成功返回 true，失败返回原因文本。
	 */
	private static function atomicWrite( $filesystem, string $path, string $new_content ) {
		$tmp   = $path . '.alexblair-ai-failover-' . getmypid() . '.tmp';
		$mode  = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
		$perms = fileperms( $path );

		if ( ! $filesystem->put_contents( $tmp, $new_content, $mode ) ) {
			$filesystem->delete( $tmp );

			return __( 'Directory is not writable or the temporary file could not be written', 'alexblair-ai-failover-connector' );
		}

		if ( $filesystem->get_contents( $tmp ) !== $new_content ) {
			$filesystem->delete( $tmp );

			return __( 'Temporary file content check failed', 'alexblair-ai-failover-connector' );
		}

		if ( ! $filesystem->move( $tmp, $path, true ) ) {
			$filesystem->delete( $tmp );

			return __( 'Could not replace wp-config.php', 'alexblair-ai-failover-connector' );
		}

		// 移动会重建文件，恢复原有权限（例如 0755）。
		if ( false !== $perms ) {
			$filesystem->chmod( $path, $perms & 0777 );
		}

		return true;
	}

	/**
	 * 通知 AI 插件在下次 init 时重新加密明文 Key。
	 *
	 * @return bool 已设置迁移标记时返回 true。
	 */
	private static function flagMigration(): bool {
		$class = 'WordPress\\AI\\Experiments\\Key_Encryption\\Key_Encryption';
		if ( ! class_exists( $class ) || ! $class::is_effectively_enabled() ) {
			return false;
		}

		$class::flag_resume_migration();

		return true;
	}

	/**
	 * 构造结构化结果。
	 *
	 * @param string $status  状态。
	 * @param string $message 展示给管理员的提示（不含密钥）。
	 * @return array{status:string,message:string}
	 */
	private static function result( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * 缓存一次性提示；无提示时清掉旧记录（自愈提示已写时不清理）。
	 *
	 * @param array{status:string,message:string} $result 写入结果。
	 * @return void
	 */
	private static function storeNotice( array $result ): void {
		if ( '' === $result['message'] ) {
			if ( ! self::$notice_set ) {
				delete_transient( self::NOTICE_TRANSIENT );
			}

			return;
		}

		set_transient( self::NOTICE_TRANSIENT, $result, DAY_IN_SECONDS );
		self::$notice_set = true;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
