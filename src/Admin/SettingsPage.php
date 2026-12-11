<?php

/**
 * 管理后台设置页与 AJAX 接口。
 *
 * 功能：
 * 1) 填写 API 基础地址 / Key / 自定义请求头 / 超时 / SSL；
 * 2) 测试连接（GET /models）；
 * 3) 探测模型并展示能力、上下文窗口、最大输出；
 * 4) 人工修正探测结果与启用/禁用模型。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Admin
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Admin;

use AlexBlair\AiFailoverConnector\Patches\Registry;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Support\Locale;
use AlexBlair\AiFailoverConnector\Support\ModelInspector;
use AlexBlair\AiFailoverConnector\Support\ModelsApi;
use AlexBlair\AiFailoverConnector\Support\Overrides;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;
use AlexBlair\AiFailoverConnector\Support\SecretsKey;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 设置页控制器（全部静态方法）。
 */
final class SettingsPage {

	/** 设置页 slug。 */
	public const MENU_SLUG = 'alexblair-ai-failover';

	/** AJAX nonce 动作。 */
	public const AJAX_NONCE = 'alexblair_ai_failover_ajax';

	/**
	 * 注册「设置」二级菜单。
	 *
	 * @return void
	 */
	public static function addMenu(): void {
		add_options_page(
			esc_html( defined( 'ALEXBLAIR_AI_FAILOVER_NAME' ) ? ALEXBLAIR_AI_FAILOVER_NAME : 'AlexBlair AI Failover Connector' ),
			esc_html( defined( 'ALEXBLAIR_AI_FAILOVER_NAME' ) ? ALEXBLAIR_AI_FAILOVER_NAME : 'AlexBlair AI Failover Connector' ),
			'manage_options',
			self::MENU_SLUG,
			array( self::class, 'renderPage' )
		);
	}

	/**
	 * 仅在自己的页面加载 JS。
	 *
	 * @param string $hook 当前后台页面 hook。
	 * @return void
	 */
	public static function enqueueAssets( string $hook ): void {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		$version = defined( 'ALEXBLAIR_AI_FAILOVER_VERSION' ) ? ALEXBLAIR_AI_FAILOVER_VERSION : '1.0.0';
		$base    = dirname( __DIR__, 2 ) . '/plugin.php';

		// 卡片式响应式布局：移动端单列、平板双列、宽屏 PC 三列。
		wp_enqueue_style(
			'alexblair-ai-failover-admin',
			plugins_url( 'assets/admin.css', $base ),
			array(),
			$version
		);

		wp_enqueue_script(
			'alexblair-ai-failover-admin',
			plugins_url( 'assets/admin.js', $base ),
			array( 'jquery' ),
			$version,
			true
		);
		wp_localize_script(
			'alexblair-ai-failover-admin',
			'abOaic',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
				'presets' => ProviderPresets::all(),
				'preset'  => Settings::getPreset(),
			)
		);
	}

	/**
	 * 渲染设置页，并在提交表单时保存。
	 *
	 * @return void
	 */
	public static function renderPage(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice     = '';
		$save_error = null;
		if ( isset( $_POST['alexblair_ai_failover_save'] ) ) {
			check_admin_referer( 'alexblair_ai_failover_save' );
			$save_error = self::handleSave();
			if ( ! is_wp_error( $save_error ) ) {
				$notice = '<div class="notice notice-success"><p>' . esc_html__( 'Settings saved.', 'alexblair-ai-failover-connector' ) . '</p></div>';
			}
		}

		// 加密自愈失败时给出明确错误，且不显示「设置已保存」。
		if ( is_wp_error( $save_error ) ) {
			$notice = '<div class="notice notice-error"><p>' . esc_html( $save_error->get_error_message() ) . '</p></div>';
		}

		// 展示 WP_SECRETS_KEY 写入结果（含 AJAX 保存时的结果，仅显示一次）。
		$notice .= SecretsKey::consumeNotice();

		$models     = Settings::getModels();
		$lastDetect = Settings::getLastDetect();
		$presets    = ProviderPresets::all();
		$presetId   = Settings::getPreset();
		$locale        = Locale::override();
		$patchModules = Registry::modules();
		$patchDebug   = (bool) get_option( Registry::DEBUG_OPTION, false );
		$patchTrace   = Registry::traceLog();
		$groupLabels = array(
			'domestic'   => __( 'Chinese providers', 'alexblair-ai-failover-connector' ),
			'plan'       => __( 'Coding / Token Plan', 'alexblair-ai-failover-connector' ),
			'anthropic'  => __( 'Anthropic protocol', 'alexblair-ai-failover-connector' ),
			'aggregator' => __( 'Aggregators / gateways', 'alexblair-ai-failover-connector' ),
			'global'     => __( 'Global services', 'alexblair-ai-failover-connector' ),
		);
		?>
		<div class="wrap alexblair-ai-failover-wrap">
			<h1><?php echo esc_html( defined( 'ALEXBLAIR_AI_FAILOVER_NAME' ) ? ALEXBLAIR_AI_FAILOVER_NAME : 'AlexBlair AI Failover Connector' ); ?></h1>
			<p class="description"><?php echo esc_html( defined( 'ALEXBLAIR_AI_FAILOVER_DESCRIPTION' ) ? ALEXBLAIR_AI_FAILOVER_DESCRIPTION : 'Connect any OpenAI-compatible or Anthropic API to the WordPress AI Client: 195 presets, per-model capability detection, and multi-account failover.' ); ?></p>
			<?php
			$poolAccounts = Accounts::all();
			$poolEnabled  = Accounts::enabled();
			?>
			<p class="alexblair-ai-failover-pool-summary">
				<a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=' . PoolPage::MENU_SLUG ) ); ?>"><?php esc_html_e( 'AI Pool: accounts, priority & failover', 'alexblair-ai-failover-connector' ); ?></a>
				<span class="description">
					<?php
					printf(
						/* translators: 1: number of configured accounts, 2: number of enabled accounts */
						esc_html__( '%1$d account(s) configured, %2$d enabled. The primary account below is the first enabled account; additional accounts and the routing strategy are managed on the AI Pool page.', 'alexblair-ai-failover-connector' ),
						count( $poolAccounts ),
						count( $poolEnabled )
					);
					?>
				</span>
			</p>
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 固定文本。 ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::MENU_SLUG ) ); ?>">
				<?php wp_nonce_field( 'alexblair_ai_failover_save' ); ?>
				<h2><?php esc_html_e( 'Primary account connection', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description"><?php esc_html_e( 'These fields edit the primary (first enabled) account. To add more accounts, reorder them, or configure failover, open the AI Pool page.', 'alexblair-ai-failover-connector' ); ?></p>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_locale"><?php esc_html_e( 'Interface language', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<select id="alexblair_ai_failover_locale" name="locale">
									<option value="" <?php selected( $locale, '' ); ?>><?php esc_html_e( 'Follow WordPress', 'alexblair-ai-failover-connector' ); ?></option>
									<option value="zh_CN" <?php selected( $locale, 'zh_CN' ); ?>><?php esc_html_e( '简体中文', 'alexblair-ai-failover-connector' ); ?></option>
									<option value="zh_TW" <?php selected( $locale, 'zh_TW' ); ?>><?php esc_html_e( '繁體中文', 'alexblair-ai-failover-connector' ); ?></option>
									<option value="en_US" <?php selected( $locale, 'en_US' ); ?>><?php esc_html_e( 'English', 'alexblair-ai-failover-connector' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Changes take effect after saving and reloading the page.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_preset"><?php esc_html_e( 'Provider preset', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<select id="alexblair_ai_failover_preset" name="preset">
									<option value=""><?php esc_html_e( 'Custom / enter manually', 'alexblair-ai-failover-connector' ); ?></option>
									<?php foreach ( $groupLabels as $groupKey => $groupLabel ) : ?>
										<?php $hasGroup = false; ?>
										<?php foreach ( $presets as $preset ) : ?>
											<?php if ( $preset['group'] !== $groupKey ) { continue; } ?>
											<?php if ( ! $hasGroup ) : $hasGroup = true; ?>
												<optgroup label="<?php echo esc_attr( $groupLabel ); ?>">
											<?php endif; ?>
											<option value="<?php echo esc_attr( $preset['id'] ); ?>" <?php selected( $presetId, $preset['id'] ); ?>><?php echo esc_html( $preset['name'] ); ?></option>
										<?php endforeach; ?>
										<?php if ( $hasGroup ) : ?>
											</optgroup>
										<?php endif; ?>
									<?php endforeach; ?>
								</select>
								<input type="hidden" id="alexblair_ai_failover_manual_models" name="manual_models" value="<?php echo esc_attr( Settings::getManualModels() ); ?>" />
								<p class="description" id="alexblair_ai_failover_preset_note"><?php esc_html_e( 'Selecting a preset fills in the base URL, display name and recommended models; then just enter the API key and click「Detect available models」。Source: models.dev (MIT).', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_display_name"><?php esc_html_e( 'Display name', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="text" id="alexblair_ai_failover_display_name" name="display_name" class="regular-text"
									value="<?php echo esc_attr( Settings::getDisplayName() ); ?>" />
								<p class="description"><?php esc_html_e( 'The provider name shown in the WordPress AI interface.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_base_url"><?php esc_html_e( 'API base URL', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="url" id="alexblair_ai_failover_base_url" name="base_url" class="large-text code"
									placeholder="https://api.example.com/v1"
									value="<?php echo esc_attr( Settings::getBaseUrl() ); ?>" />
								<p class="description"><?php esc_html_e( 'OpenAI-compatible root URL, usually ending in /v1. /models and /chat/completions are appended automatically.', 'alexblair-ai-failover-connector' ); ?></p>
								<p class="description alexblair-ai-failover-preview">
									<?php esc_html_e( 'Actual request:', 'alexblair-ai-failover-connector' ); ?>
									<code id="alexblair_ai_failover_preview_models"></code> /
									<code id="alexblair_ai_failover_preview_chat"></code>
								</p>
								<p class="description alexblair-ai-failover-url-warning" id="alexblair_ai_failover_url_warning" style="display:none;color:#b32d2e;">
									<?php esc_html_e( 'Note: the current URL has no path (such as /v1). Most OpenAI-compatible services need /v1, otherwise requests go to the wrong path.', 'alexblair-ai-failover-connector' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_api_key"><?php esc_html_e( 'API Key', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="password" id="alexblair_ai_failover_api_key" name="api_key" class="large-text"
									autocomplete="new-password" value="" />
								<p class="description">
									<?php esc_html_e( 'Leave blank to keep the saved key. It uses the same option as Settings → Connectors and is protected by the key encryption experiment.', 'alexblair-ai-failover-connector' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_headers"><?php esc_html_e( 'Custom request headers', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<textarea id="alexblair_ai_failover_headers" name="headers" rows="4" class="large-text code" placeholder="x-api-key: your-key"><?php echo esc_textarea( self::headersToText( Settings::getHeaders() ) ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One「Header: Value」per line. Can override the default Authorization / Content-Type for x-api-key style services.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair_ai_failover_timeout"><?php esc_html_e( 'Timeout (seconds)', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="number" id="alexblair_ai_failover_timeout" name="timeout" min="5" max="120"
									value="<?php echo esc_attr( (string) Settings::getTimeout() ); ?>" />
								<label><input type="checkbox" name="sslverify" value="1" <?php checked( Settings::isSslVerify() ); ?> /> <?php esc_html_e( 'Verify SSL certificate', 'alexblair-ai-failover-connector' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'API Key encryption', 'alexblair-ai-failover-connector' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="enable_secrets_key" value="1" <?php checked( Settings::isSecretsKeyEnabled() ); ?> />
									<?php esc_html_e( 'Enable (allow writing WP_SECRETS_KEY to wp-config.php)', 'alexblair-ai-failover-connector' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Off by default. Only when checked will saving settings generate WP_SECRETS_KEY in wp-config.php in the official format, so the AI plugin can store API keys encrypted; when unchecked the plugin never touches wp-config.php. Existing keys are neither deleted nor overwritten.', 'alexblair-ai-failover-connector' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Compatibility patch modules', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Patches are optional and can be disabled per module or per preset.', 'alexblair-ai-failover-connector' ); ?></p>
				<table class="form-table" role="presentation">
					<tbody>
						<?php foreach ( $patchModules as $module ) : ?>
							<?php
							$moduleSetting   = Registry::setting( $module->id() );
							$moduleEnabled   = array_key_exists( 'enabled', $moduleSetting ) ? (bool) $moduleSetting['enabled'] : $module->defaultEnabled();
							$disabledPresets = isset( $moduleSetting['disabled_presets'] ) ? (string) $moduleSetting['disabled_presets'] : '';
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $module->label() ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="patch_modules[<?php echo esc_attr( $module->id() ); ?>][enabled]" value="1" <?php checked( $moduleEnabled ); ?> />
										<?php esc_html_e( 'Enable', 'alexblair-ai-failover-connector' ); ?>
									</label>
									<p class="description"><?php echo esc_html( $module->description() ); ?></p>
									<input type="text" class="regular-text" name="patch_modules[<?php echo esc_attr( $module->id() ); ?>][disabled_presets]" value="<?php echo esc_attr( $disabledPresets ); ?>" placeholder="opencode, minimax" />
									<p class="description"><?php esc_html_e( 'Disabled presets (comma-separated)', 'alexblair-ai-failover-connector' ); ?></p>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable patch debug log (keys are never recorded)', 'alexblair-ai-failover-connector' ); ?></th>
							<td>
								<label><input type="checkbox" name="patch_debug" value="1" <?php checked( $patchDebug ); ?> /> <?php esc_html_e( 'Enable', 'alexblair-ai-failover-connector' ); ?></label>
							</td>
						</tr>
					</tbody>
				</table>
				<h3><?php esc_html_e( 'Recent patch activity', 'alexblair-ai-failover-connector' ); ?></h3>
				<?php if ( empty( $patchTrace ) ) : ?>
					<p class="description"><?php esc_html_e( 'No patch activity recorded.', 'alexblair-ai-failover-connector' ); ?></p>
				<?php else : ?>
					<ul>
						<?php foreach ( array_reverse( $patchTrace ) as $entry ) : ?>
							<li><code><?php echo esc_html( $entry['module'] . '/' . $entry['stage'] ); ?></code> — <?php echo esc_html( $entry['preset'] . ' / ' . $entry['model'] ); ?> — <?php echo esc_html( gmdate( 'Y-m-d H:i:s', $entry['time'] ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<button type="submit" name="patch_clear" value="1" class="button"><?php esc_html_e( 'Clear log', 'alexblair-ai-failover-connector' ); ?></button>

				<p class="submit">
					<button type="submit" name="alexblair_ai_failover_save" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'alexblair-ai-failover-connector' ); ?></button>
					<button type="button" id="alexblair_ai_failover_test" class="button"><?php esc_html_e( 'Test connection', 'alexblair-ai-failover-connector' ); ?></button>
					<button type="button" id="alexblair_ai_failover_detect" class="button"><?php esc_html_e( 'Detect available models', 'alexblair-ai-failover-connector' ); ?></button>
					<button type="button" id="alexblair_ai_failover_reset" class="button" style="color:#b32d2e;" title="<?php echo esc_attr__( 'Discard all manual changes and rebuild the model catalog from the endpoint', 'alexblair-ai-failover-connector' ); ?>"><?php esc_html_e( 'Initialize model parameters', 'alexblair-ai-failover-connector' ); ?></button>
					<span class="spinner" id="alexblair_ai_failover_spinner"></span>
				</p>
				<p class="description">
					<?php esc_html_e( '「Test connection」and「Detect available models」save the current connection settings first, so the endpoint you test is the one the AI Client uses.「Initialize model parameters」re-reads the endpoint and discards all manual changes (including enabled/disabled states); the catalog is rebuilt from the endpoint data only.', 'alexblair-ai-failover-connector' ); ?>
				</p>
				<div id="alexblair_ai_failover_result" class="notice inline" style="display:none;"></div>

				<h2><?php esc_html_e( 'Models and capabilities', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description">
					<?php
					printf(
						/* translators: %s: 时间 */
						esc_html__( 'Last detection: %s. Each model is a card showing all 8 capabilities, 5 input/output modalities and every feature flag from the endpoint; narrow screens use one column. Use the toolbar to filter, enable models and correct values.「Image」means image generation; image input is shown by the「Vision」badge or「Input modalities → Image」(WordPress requires text+image for vision). Re-detection keeps only fields you changed and refreshes the rest.', 'alexblair-ai-failover-connector' ),
						$lastDetect > 0 ? esc_html( wp_date( 'Y-m-d H:i:s', $lastDetect ) ) : esc_html__( 'Never detected', 'alexblair-ai-failover-connector' )
					);
					?>
				</p>
				<p class="description">
					<?php esc_html_e( 'Model selection is controlled by the WordPress AI plugin: open Settings → AI, click the Developer Tools icon, enable「Model selection」, then choose a provider and model for each feature. To use this connector, select it as the provider and pick an enabled model above.', 'alexblair-ai-failover-connector' ); ?>
				</p>
				<div id="alexblair_ai_failover_models_wrap"><?php echo self::modelsTable( $models ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 方法内部已转义。 ?></div>
				<p class="submit">
					<button type="submit" name="alexblair_ai_failover_save" value="1" class="button button-primary"><?php esc_html_e( 'Save model settings', 'alexblair-ai-failover-connector' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * 保存表单（基本设置 + 模型覆盖）。
	 *
	 * @return \WP_Error|null 加密自愈失败时返回错误，正常为 null。
	 */
	private static function handleSave() {
		// 调用方 renderPage() 已校验同一 nonce；这里再次校验，既防御直接调用，也让静态检查可见。
		check_admin_referer( 'alexblair_ai_failover_save' );

		// Settings::save() 内部会对自己的字段做 wp_unslash，这里不重复处理整份 $_POST。
		$error = Settings::save( $_POST );
		if ( is_wp_error( $error ) ) {
			return $error;
		}

		if ( ! isset( $_POST['models'] ) || ! is_array( $_POST['models'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- 逐模型字段由 Settings::saveModels() 消毒后才会写库。
		$models = wp_unslash( $_POST['models'] );
		$existing = Settings::getModels();
		$merged   = array();
		foreach ( $models as $id => $model ) {
			if ( ! is_array( $model ) ) {
				continue;
			}
			// 表单只提交可编辑项；原始响应、派生标记与人工修正集必须沿用旧值，
			// 否则一次「保存模型配置」会把探测到的 flags / 覆盖记录清空。
			if ( isset( $existing[ $id ] ) && is_array( $existing[ $id ] ) ) {
				foreach ( array( 'raw', 'flags', 'vision', Overrides::FIELD, 'supports_reasoning', 'supports_structured_output', 'supports_temperature', 'supports_top_p' ) as $field ) {
					if ( ! array_key_exists( $field, $model ) && array_key_exists( $field, $existing[ $id ] ) ) {
						$model[ $field ] = $existing[ $id ][ $field ];
					}
				}
			}
			$merged[ (string) $id ] = $model;
		}

		// 只保存元数据/启用状态，不改变账号成员表（成员表由检测维护）。
		Settings::saveModels( $merged, false );

		return null;
	}

	/**
	 * 测试连接 AJAX：只探测，不写库。
	 *
	 * @return void
	 */
	public static function ajaxTest(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __('Permission denied.', 'alexblair-ai-failover-connector') ) );
		}

		// 关键：测试用的就是最终保存的设置，避免「检测成功但运行时用的还是旧地址」。
		$save_error = Settings::save( $_POST );
		if ( is_wp_error( $save_error ) ) {
			wp_send_json_error( array( 'message' => $save_error->get_error_message() ) );
		}
		$result = ModelsApi::listModels( Settings::getConnectionArgs() );
		if ( is_wp_error( $result ) ) {
			self::markPrimaryHealth( false, $result->get_error_message() );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		self::markPrimaryHealth( true );

		wp_send_json_success(
			array(
				/* translators: %d: number of detected models. */
				'message' => sprintf( __( 'Connected: %d models found. Connection settings were saved as well.', 'alexblair-ai-failover-connector' ), count( $result ) ),
				'count'   => count( $result ),
			)
		);
	}

	/**
	 * 检测模型 AJAX：探测并保存，返回新表格 HTML。
	 *
	 * @return void
	 */
	public static function ajaxDetect(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __('Permission denied.', 'alexblair-ai-failover-connector') ) );
		}

		// 与测试一致：先保存连接设置，再用保存后的值探测，确保前后端一致。
		$save_error = Settings::save( $_POST );
		if ( is_wp_error( $save_error ) ) {
			wp_send_json_error( array( 'message' => $save_error->get_error_message() ) );
		}
		$result = ModelsApi::listModels( Settings::getConnectionArgs() );
		if ( is_wp_error( $result ) ) {
			self::markPrimaryHealth( false, $result->get_error_message() );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		$existing = Settings::getModels();
		$detected = self::collectDetectedModels( $result, $existing, true );
		$models   = self::mergeWithOtherAccounts( $detected, $existing );

		// 主账号的成员表只记录本次探测到的模型；其它账号的模型保留在目录里。
		Settings::saveModels( $models, false );
		$primaryId = Accounts::primaryId();
		if ( '' !== $primaryId ) {
			Accounts::saveAccountModels( $primaryId, array_keys( $detected ) );
		}
		self::markPrimaryHealth( true );

		wp_send_json_success(
			array(
				/* translators: %d: number of detected models. */
				'message' => sprintf( __( 'Detection complete: %d models found.', 'alexblair-ai-failover-connector' ), count( $models ) ),
				'count'   => count( $models ),
				'html'    => self::modelsTable( $models ),
			)
		);
	}

	/**
	 * 把接口返回的原始模型列表转成可保存的记录集合。
	 *
	 * 普通检测会套用显式人工修正；初始化则完全不套用，纯粹以接口数据为准。
	 *
	 * @param list<array<string,mixed>>         $result          ModelsApi::listModels() 的原始条目。
	 * @param array<string,array<string,mixed>> $existing        已保存的模型记录。
	 * @param bool                              $applyOverrides  是否套用人工修正。
	 * @return array<string,array<string,mixed>> 以模型 ID 为键的记录。
	 */
	private static function collectDetectedModels( array $result, array $existing, bool $applyOverrides ): array {
		$models = array();

		foreach ( $result as $raw ) {
			$id = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
			if ( '' === $id ) {
				continue;
			}

			// 探测结果永远是全新推断；只有普通检测才把显式人工修正合并回来。
			$record = ModelInspector::inspect( $raw );
			if ( $applyOverrides && isset( $existing[ $id ] ) && is_array( $existing[ $id ] ) ) {
				$record = Overrides::apply( $record, $existing[ $id ] );
			}
			$models[ $id ] = $record;
		}

		return $models;
	}

	/**
	 * 保留其它账号提供的模型，避免主账号检测/初始化把多账号目录清空。
	 *
	 * @param array<string,array<string,mixed>> $detected 主账号本次探测结果。
	 * @param array<string,array<string,mixed>> $existing 现有完整目录。
	 * @return array<string,array<string,mixed>> 合并后的目录。
	 */
	private static function mergeWithOtherAccounts( array $detected, array $existing ): array {
		$primaryId = Accounts::primaryId();
		$merged    = $detected;

		foreach ( $existing as $id => $record ) {
			if ( isset( $detected[ $id ] ) ) {
				continue;
			}

			$providers = Accounts::accountIdsForModel( (string) $id, true );
			$providers = array_values(
				array_filter(
					$providers,
					static function ( $accountId ) use ( $primaryId ) {
						return $accountId !== $primaryId;
					}
				)
			);

			if ( ! empty( $providers ) ) {
				$merged[ $id ] = $record;
			}
		}

		return $merged;
	}

	/**
	 * 初始化模型参数 AJAX：丢弃全部人工修改，以接口返回数据为唯一依据重建目录。
	 *
	 * 与普通检测的唯一区别是不套用 user_overrides，也不继承旧的 enabled 状态，
	 * 因此所有能力、模态、上下文和启用状态都回到刚探测到的原始值。
	 *
	 * @return void
	 */
	public static function ajaxReset(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __('Permission denied.', 'alexblair-ai-failover-connector') ) );
		}

		// 先保存连接设置，确保初始化用的就是当前表单里填的地址/Key。
		$save_error = Settings::save( $_POST );
		if ( is_wp_error( $save_error ) ) {
			wp_send_json_error( array( 'message' => $save_error->get_error_message() ) );
		}
		$result = ModelsApi::listModels( Settings::getConnectionArgs() );
		if ( is_wp_error( $result ) ) {
			self::markPrimaryHealth( false, $result->get_error_message() );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// 传空数组且不套用修正：每条记录都是纯接口探测结果；其它账号的模型继续保留。
		$detected = self::collectDetectedModels( $result, array(), false );
		$models   = self::mergeWithOtherAccounts( $detected, Settings::getModels() );

		Settings::saveModels( $models, false );
		$primaryId = Accounts::primaryId();
		if ( '' !== $primaryId ) {
			Accounts::saveAccountModels( $primaryId, array_keys( $detected ) );
		}
		self::markPrimaryHealth( true );

		wp_send_json_success(
			array(
				/* translators: %d: number of rebuilt models. */
				'message' => sprintf( __( 'Initialized %d models from the endpoint; all manual changes were cleared.', 'alexblair-ai-failover-connector' ), count( $models ) ),
				'count'   => count( $models ),
				'html'    => self::modelsTable( $models ),
			)
		);
	}

	/**
	 * 渲染模型卡片列表（可编辑）。
	 *
	 * 交互设计：移动端单列、平板双列、宽屏 PC 三列；每张卡片保留原表格的全部字段
	 * 与表单 name，把「身份 / 能力 / 模态 / 限额 / 来源」分组展示，避免横向拥挤。
	 * 模型 ID 可整串换行，名称与数字框占满卡片宽度，解决长文本被裁切的问题。
	 *
	 * @param array<string,array<string,mixed>> $models 模型记录。
	 * @return string HTML 片段。
	 */
	private static function modelsTable( array $models ): string {
		if ( empty( $models ) ) {
			return '<p class="description">' . esc_html__( 'No model data yet. Click「Detect available models」to start.', 'alexblair-ai-failover-connector' ) . '</p>';
		}

		// 全量展示 WordPress CapabilityEnum 的 8 个值，未来核心新增能力需同步到这里。
		$choices = array(
			'text_generation'           => __( 'Text generation', 'alexblair-ai-failover-connector' ),
			'chat_history'              => __( 'Chat history', 'alexblair-ai-failover-connector' ),
			'image_generation'          => __( 'Image generation', 'alexblair-ai-failover-connector' ),
			'embedding_generation'      => __( 'Embeddings', 'alexblair-ai-failover-connector' ),
			'text_to_speech_conversion' => __( 'Text-to-speech', 'alexblair-ai-failover-connector' ),
			'speech_generation'         => __( 'Speech generation', 'alexblair-ai-failover-connector' ),
			'music_generation'          => __( 'Music generation', 'alexblair-ai-failover-connector' ),
			'video_generation'          => __( 'Video generation', 'alexblair-ai-failover-connector' ),
		);

		$modalityLabels = array(
			'text'     => __( 'Text', 'alexblair-ai-failover-connector' ),
			'image'    => __( 'Image', 'alexblair-ai-failover-connector' ),
			'audio'    => __( 'Audio', 'alexblair-ai-failover-connector' ),
			'video'    => __( 'Video', 'alexblair-ai-failover-connector' ),
			'document' => __( 'Document', 'alexblair-ai-failover-connector' ),
		);

		// 特性标记友好名；未列出的标记原样显示，保证上游新增属性不丢失。
		$flagLabels = array(
			'tools'             => __( 'Tool calling', 'alexblair-ai-failover-connector' ),
			'reasoning'         => __( 'Reasoning', 'alexblair-ai-failover-connector' ),
			'structured_output' => __( 'Structured output', 'alexblair-ai-failover-connector' ),
			'temperature'       => __( 'Temperature', 'alexblair-ai-failover-connector' ),
			'top_p'             => __( 'Top-P', 'alexblair-ai-failover-connector' ),
			'top_k'             => __( 'Top-K', 'alexblair-ai-failover-connector' ),
			'web_search'        => __( 'Web search', 'alexblair-ai-failover-connector' ),
			'cache'             => __( 'Caching', 'alexblair-ai-failover-connector' ),
			'vision'            => __( 'Vision', 'alexblair-ai-failover-connector' ),
			'streaming'         => __( 'Streaming', 'alexblair-ai-failover-connector' ),
		);

		$enabledCount = 0;
		foreach ( $models as $model ) {
			if ( ! empty( $model['enabled'] ) ) {
				++$enabledCount;
			}
		}

		ob_start();
		?>
		<div class="alexblair-ai-failover-toolbar">
			<span class="alexblair-ai-failover-toolbar__title"><?php esc_html_e( 'Model list', 'alexblair-ai-failover-connector' ); ?></span>
			<button type="button" class="button button-small" id="alexblair_ai_failover_all"><?php esc_html_e( 'Select all', 'alexblair-ai-failover-connector' ); ?></button>
			<button type="button" class="button button-small" id="alexblair_ai_failover_none"><?php esc_html_e( 'Select none', 'alexblair-ai-failover-connector' ); ?></button>
			<label class="alexblair-ai-failover-toolbar__search">
				<span class="screen-reader-text"><?php esc_html_e( 'Filter by model ID or name', 'alexblair-ai-failover-connector' ); ?></span>
				<input type="search" id="alexblair_ai_failover_search" autocomplete="off"
					placeholder="<?php echo esc_attr__( 'Filter by model ID / name', 'alexblair-ai-failover-connector' ); ?>" />
			</label>
			<span class="alexblair-ai-failover-toolbar__count" id="alexblair_ai_failover_count">
				<?php
				printf(
					/* translators: 1: 已启用数量, 2: 模型总数 */
					esc_html__( '%1$d of %2$d enabled', 'alexblair-ai-failover-connector' ),
					(int) $enabledCount,
					count( $models )
				);
				?>
			</span>
		</div>
		<div class="alexblair-ai-failover-grid" id="alexblair_ai_failover_grid">
			<?php foreach ( $models as $id => $model ) : ?>
				<?php
				$id          = (string) $id;
				$name        = (string) ( $model['name'] ?? $id );
				$caps        = isset( $model['capabilities'] ) && is_array( $model['capabilities'] ) ? $model['capabilities'] : array();
				$inputModes  = isset( $model['input_modalities'] ) && is_array( $model['input_modalities'] ) ? $model['input_modalities'] : array( 'text' );
				$outputModes = isset( $model['output_modalities'] ) && is_array( $model['output_modalities'] ) ? $model['output_modalities'] : array( 'text' );
				$flags       = isset( $model['flags'] ) && is_array( $model['flags'] ) ? $model['flags'] : array();
				$context     = absint( $model['context_window'] ?? 0 );
				$output      = absint( $model['max_output'] ?? 0 );
				$source      = (string) ( $model['source'] ?? 'heuristic' );
				$hints       = (string) ( $model['hints'] ?? '' );
				$enabled     = ! empty( $model['enabled'] );
				$modelAccounts = Settings::getModelAccounts( $id );
				$accountNames  = array();
				foreach ( $modelAccounts as $accountId ) {
					$accountNames[] = Accounts::label( (string) $accountId );
				}
				$fallbackText = Router::fallbacksFor( $id );
				$pin          = Router::pinFor( $id );
				$pinWarning   = '';
				if ( '' !== $pin ) {
					$pinAccount = Accounts::get( $pin );
					if ( null === $pinAccount || empty( $pinAccount['enabled'] ) || ! in_array( $pin, $modelAccounts, true ) ) {
						$pinWarning = __( 'The preferred account does not currently provide this model (or is disabled), so the pin is ignored.', 'alexblair-ai-failover-connector' );
					} else {
						$providerIds = Settings::getModelAccounts( $id, true );
						$modelProtocol = 'openai';
						if ( ! empty( $providerIds ) ) {
							$firstProvider = Accounts::get( (string) $providerIds[0] );
							if ( null !== $firstProvider ) {
								$modelProtocol = Accounts::protocol( $firstProvider );
							}
						}
						if ( Accounts::protocol( $pinAccount ) !== $modelProtocol ) {
							$pinWarning = __( 'The preferred account uses a different protocol than the model providers, so the pin is ignored.', 'alexblair-ai-failover-connector' );
						}
					}
				}
				$fallbackWarnings = array();
				$primaryProviders = Settings::getModelAccounts( $id, true );
				$primaryProtocol  = 'openai';
				if ( ! empty( $primaryProviders ) ) {
					$primaryProvider = Accounts::get( (string) $primaryProviders[0] );
					if ( null !== $primaryProvider ) {
						$primaryProtocol = Accounts::protocol( $primaryProvider );
					}
				}
				foreach ( Router::fallbackTokens( $fallbackText ) as $token ) {
					$fallbackId = $token;
					if ( false !== strpos( $token, ':' ) ) {
						list( $left, $right ) = explode( ':', $token, 2 );
						if ( '' !== trim( $left ) && '' !== trim( $right ) ) {
							$fallbackId = trim( $right );
						}
					}

					$fallbackModel = Settings::getModel( $fallbackId );
					if ( null === $fallbackModel ) {
						$fallbackWarnings[] = sprintf(
							/* translators: %s: model ID */
							__( '%s: not detected in the catalog yet.', 'alexblair-ai-failover-connector' ),
							$fallbackId
						);
						continue;
					}

					$fallbackProviders = Settings::getModelAccounts( $fallbackId, true );
					$fallbackProtocol  = 'openai';
					if ( ! empty( $fallbackProviders ) ) {
						$fallbackProvider = Accounts::get( (string) $fallbackProviders[0] );
						if ( null !== $fallbackProvider ) {
							$fallbackProtocol = Accounts::protocol( $fallbackProvider );
						}
					}
					if ( $fallbackProtocol !== $primaryProtocol ) {
						$fallbackWarnings[] = sprintf(
							/* translators: %s: model ID */
							__( '%s uses a different protocol and will be skipped.', 'alexblair-ai-failover-connector' ),
							$fallbackId
						);
						continue;
					}

					$missingCaps = array_diff( $caps, (array) ( $fallbackModel['capabilities'] ?? array() ) );
					$missingIn   = array_diff( $inputModes, (array) ( $fallbackModel['input_modalities'] ?? array() ) );
					$missingOut  = array_diff( $outputModes, (array) ( $fallbackModel['output_modalities'] ?? array() ) );

					if ( ! empty( $missingCaps ) || ! empty( $missingIn ) || ! empty( $missingOut ) ) {
						$bits = array();
						if ( ! empty( $missingCaps ) ) {
							$bits[] = 'capabilities: ' . implode( ', ', $missingCaps );
						}
						if ( ! empty( $missingIn ) ) {
							$bits[] = 'input: ' . implode( ', ', $missingIn );
						}
						if ( ! empty( $missingOut ) ) {
							$bits[] = 'output: ' . implode( ', ', $missingOut );
						}
						$fallbackWarnings[] = sprintf(
							/* translators: 1: fallback model ID, 2: missing capabilities/modalities */
							__( '%1$s is missing %2$s.', 'alexblair-ai-failover-connector' ),
							$fallbackId,
							implode( '; ', $bits )
						);
					}
				}
				$fieldKey    = 'models[' . esc_attr( $id ) . ']';
				$nameId      = 'alexblair_ai_failover_name_' . preg_replace( '/[^A-Za-z0-9_-]/', '_', $id );
				$isVision    = ! empty( $model['vision'] ) || ( in_array( 'text', $inputModes, true ) && in_array( 'image', $inputModes, true ) );
				$searchText  = $id . ' ' . $name;
				if ( ! empty( $accountNames ) ) {
					$searchText .= ' ' . implode( ' ', $accountNames );
				}
				sort( $flags );
				?>
				<article class="alexblair-ai-failover-card <?php echo $enabled ? 'is-enabled' : ''; ?>"
					data-search="<?php echo esc_attr( $searchText ); ?>">
					<input type="hidden" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已 esc_attr。 ?>[source]" value="<?php echo esc_attr( $source ); ?>" />
					<header class="alexblair-ai-failover-card__head">
						<label class="alexblair-ai-failover-card__toggle">
							<input type="checkbox" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[enabled]" value="1" <?php checked( $enabled ); ?> />
							<span><?php esc_html_e( 'Enabled', 'alexblair-ai-failover-connector' ); ?></span>
						</label>
						<div class="alexblair-ai-failover-card__identity">
							<code class="alexblair-ai-failover-card__id"><?php echo esc_html( $id ); ?></code>
							<label class="alexblair-ai-failover-card__name-label" for="<?php echo esc_attr( $nameId ); ?>"><?php esc_html_e( 'Display name', 'alexblair-ai-failover-connector' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $nameId ); ?>"
								name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[name]"
								class="alexblair-ai-failover-card__name" value="<?php echo esc_attr( $name ); ?>"
								title="<?php echo esc_attr( $name ); ?>" autocomplete="off" spellcheck="false" />
						</div>
						<div class="alexblair-ai-failover-card__headmeta">
							<?php if ( $isVision ) : ?>
								<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--vision" title="<?php echo esc_attr__( 'Supports text+image input', 'alexblair-ai-failover-connector' ); ?>">&#10004; <?php esc_html_e( 'Vision', 'alexblair-ai-failover-connector' ); ?></span>
							<?php else : ?>
								<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--off"><?php esc_html_e( 'No vision', 'alexblair-ai-failover-connector' ); ?></span>
							<?php endif; ?>
							<span class="alexblair-ai-failover-badge <?php echo 'api' === $source ? 'alexblair-ai-failover-badge--api' : ''; ?>"><?php echo esc_html( $source ); ?></span>
							<?php if ( ! empty( $accountNames ) ) : ?>
								<?php foreach ( $accountNames as $accountName ) : ?>
									<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--account"><?php echo esc_html( $accountName ); ?></span>
								<?php endforeach; ?>
							<?php else : ?>
								<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--off"><?php esc_html_e( 'Primary account only', 'alexblair-ai-failover-connector' ); ?></span>
							<?php endif; ?>
						</div>
					</header>
					<div class="alexblair-ai-failover-card__body">
						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title">
								<?php esc_html_e( 'Capabilities', 'alexblair-ai-failover-connector' ); ?>
								<span class="alexblair-ai-failover-field__hint"><?php esc_html_e( '(full list; Image = image generation)', 'alexblair-ai-failover-connector' ); ?></span>
							</h4>
							<div class="alexblair-ai-failover-chips">
								<?php foreach ( $choices as $value => $label ) : ?>
									<label class="alexblair-ai-failover-chip">
										<input type="checkbox" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[capabilities][]" value="<?php echo esc_attr( $value ); ?>" <?php checked( in_array( $value, $caps, true ) ); ?> />
										<span><?php echo esc_html( $label ); ?></span>
									</label>
								<?php endforeach; ?>
								<label class="alexblair-ai-failover-chip">
									<input type="checkbox" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[supports_tools]" value="1" <?php checked( ! empty( $model['supports_tools'] ) ); ?> />
									<span><?php esc_html_e( 'Tool calling', 'alexblair-ai-failover-connector' ); ?></span>
								</label>
							</div>
						</section>

						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title">
								<?php esc_html_e( 'Input modalities', 'alexblair-ai-failover-connector' ); ?>
								<span class="alexblair-ai-failover-field__hint">
									<?php echo $isVision ? esc_html__( '· Vision supported (text+image)', 'alexblair-ai-failover-connector' ) : esc_html__( '· No vision', 'alexblair-ai-failover-connector' ); ?>
								</span>
							</h4>
							<div class="alexblair-ai-failover-chips">
								<?php foreach ( $modalityLabels as $mode => $modeLabel ) : ?>
									<label class="alexblair-ai-failover-chip">
										<input type="hidden" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[input_modalities][]" value="" />
										<input type="checkbox" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[input_modalities][]" value="<?php echo esc_attr( $mode ); ?>" <?php checked( in_array( $mode, $inputModes, true ) ); ?> />
										<span><?php echo esc_html( $modeLabel ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</section>

						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Output modalities', 'alexblair-ai-failover-connector' ); ?></h4>
							<div class="alexblair-ai-failover-chips">
								<?php foreach ( $modalityLabels as $mode => $modeLabel ) : ?>
									<label class="alexblair-ai-failover-chip">
										<input type="hidden" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[output_modalities][]" value="" />
										<input type="checkbox" name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[output_modalities][]" value="<?php echo esc_attr( $mode ); ?>" <?php checked( in_array( $mode, $outputModes, true ) ); ?> />
										<span><?php echo esc_html( $modeLabel ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</section>

						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Feature flags', 'alexblair-ai-failover-connector' ); ?></h4>
							<?php if ( empty( $flags ) ) : ?>
								<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--off">&mdash;</span>
							<?php else : ?>
								<div class="alexblair-ai-failover-chips">
									<?php foreach ( $flags as $flag ) : ?>
										<span class="alexblair-ai-failover-badge"><?php echo esc_html( $flagLabels[ $flag ] ?? $flag ); ?></span>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</section>

						<?php /* 不能用 step=1024/512：上游真实值如 200000、1000000 不是整数倍，会被浏览器原生校验判为无效。 */ ?>
						<section class="alexblair-ai-failover-field alexblair-ai-failover-field--split">
							<div>
								<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Context window', 'alexblair-ai-failover-connector' ); ?></h4>
								<input type="number" min="0" step="1" inputmode="numeric"
									name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[context_window]"
									value="<?php echo esc_attr( (string) $context ); ?>" class="alexblair-ai-failover-number" />
							</div>
							<div>
								<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Max output', 'alexblair-ai-failover-connector' ); ?></h4>
								<input type="number" min="0" step="1" inputmode="numeric"
									name="<?php echo $fieldKey; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>[max_output]"
									value="<?php echo esc_attr( (string) $output ); ?>" class="alexblair-ai-failover-number" />
							</div>
						</section>

						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Fallback models', 'alexblair-ai-failover-connector' ); ?></h4>
							<p class="description"><?php esc_html_e( 'Preferred account', 'alexblair-ai-failover-connector' ); ?></p>
							<select name="model_pins[<?php echo esc_attr( $id ); ?>]">
								<option value=""><?php esc_html_e( 'Automatic (priority / round-robin)', 'alexblair-ai-failover-connector' ); ?></option>
								<?php foreach ( Accounts::enabled() as $pinAccount ) : ?>
									<option value="<?php echo esc_attr( (string) $pinAccount['id'] ); ?>" <?php selected( $pin, (string) $pinAccount['id'] ); ?>>
										<?php echo esc_html( (string) $pinAccount['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<?php if ( '' !== $pinWarning ) : ?>
								<p class="description alexblair-ai-failover-warning"><?php echo esc_html( $pinWarning ); ?></p>
							<?php endif; ?>
							<input type="text" class="large-text code" name="model_fallbacks[<?php echo esc_attr( $id ); ?>]"
								value="<?php echo esc_attr( $fallbackText ); ?>"
								placeholder="<?php echo esc_attr__( 'model-id-1, model-id-2', 'alexblair-ai-failover-connector' ); ?>" />
							<p class="description"><?php esc_html_e( 'If this model fails with a retryable error, try these model IDs next. Use「account-id:model-id」to pin a specific account. The accounts that provide the same model are always tried first.', 'alexblair-ai-failover-connector' ); ?></p>
							<?php if ( ! empty( $fallbackWarnings ) ) : ?>
								<p class="description alexblair-ai-failover-warning"><?php echo esc_html( implode( ' ', array_slice( $fallbackWarnings, 0, 5 ) ) ); ?></p>
							<?php endif; ?>
						</section>

						<section class="alexblair-ai-failover-field">
							<h4 class="alexblair-ai-failover-field__title"><?php esc_html_e( 'Source', 'alexblair-ai-failover-connector' ); ?></h4>
							<div class="alexblair-ai-failover-source">
								<?php echo esc_html( $source ); ?>
								<?php if ( '' !== $hints ) : ?>
									<small><?php echo esc_html( $hints ); ?></small>
								<?php endif; ?>
							</div>
						</section>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * 把请求头数组转成 textarea 文本。
	 *
	 * @param array<string,string> $headers 请求头。
	 * @return string 多行文本。
	 */
	private static function headersToText( array $headers ): string {
		$lines = array();
		foreach ( $headers as $key => $value ) {
			$lines[] = $key . ': ' . $value;
		}

		return implode( "\n", $lines );
	}

	/**
	 * 记录主账号健康状态（检测/测试结果）。
	 *
	 * @param bool   $ok      是否成功。
	 * @param string $message 失败摘要。
	 * @return void
	 */
	private static function markPrimaryHealth( bool $ok, string $message = '' ): void {
		$primary = Accounts::primary();
		if ( null === $primary ) {
			return;
		}

		if ( $ok ) {
			Accounts::markSuccess( (string) $primary['id'] );
			return;
		}

		$settings = Router::settings();
		Accounts::markFailure( (string) $primary['id'], 0, $message, (int) $settings['cooldown'] );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
