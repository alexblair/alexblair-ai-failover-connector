<?php

/**
 * AI Pool 管理页：多账号、优先级、路由策略与故障日志。
 *
 * 页面只负责配置和诊断；真正的切换发生在 Pool\FailoverTransporter。
 * 账号顺序即优先级；每个账号可独立测试/检测，检测前会先保存该账号。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Admin
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Admin;

use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Pool\RouterLog;
use AlexBlair\AiFailoverConnector\Support\ModelInspector;
use AlexBlair\AiFailoverConnector\Support\ModelsApi;
use AlexBlair\AiFailoverConnector\Support\Overrides;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * AI Pool 页面与 AJAX（全部静态方法）。
 */
final class PoolPage {

	/** 页面 slug。 */
	public const MENU_SLUG = 'alexblair-ai-failover-pool';

	/** AJAX nonce 动作。 */
	public const AJAX_NONCE = 'alexblair_ai_failover_pool_ajax';

	/** 表单 nonce 动作。 */
	public const SAVE_NONCE = 'alexblair_ai_failover_pool_save';

	/**
	 * 注册「设置 → AI Pool」子菜单。
	 *
	 * @return void
	 */
	public static function addMenu(): void {
		add_submenu_page(
			'options-general.php',
			__( 'AI Pool', 'alexblair-ai-failover-connector' ),
			__( 'AI Pool', 'alexblair-ai-failover-connector' ),
			'manage_options',
			self::MENU_SLUG,
			array( self::class, 'renderPage' )
		);
	}

	/**
	 * 仅在本页加载脚本与样式。
	 *
	 * @param string $hook 当前后台页面 hook。
	 * @return void
	 */
	public static function enqueueAssets( string $hook ): void {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		$version = defined( 'ALEXBLAIR_AI_FAILOVER_VERSION' ) ? ALEXBLAIR_AI_FAILOVER_VERSION : '2.1.0';
		$base    = dirname( __DIR__, 2 ) . '/plugin.php';

		wp_enqueue_style( 'alexblair-ai-failover-admin', plugins_url( 'assets/admin.css', $base ), array(), $version );
		wp_enqueue_script( 'alexblair-ai-failover-pool', plugins_url( 'assets/pool.js', $base ), array( 'jquery' ), $version, true );

		$presets = array();
		foreach ( ProviderPresets::all() as $preset ) {
			$presets[] = array(
				'id'       => (string) $preset['id'],
				'name'     => (string) $preset['name'],
				'base_url' => (string) $preset['base_url'],
				'protocol' => (string) $preset['protocol'],
				'models'   => array_values( array_map( 'strval', (array) $preset['models'] ) ),
			);
		}

		wp_localize_script(
			'alexblair-ai-failover-pool',
			'abOaicPool',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
				'presets' => $presets,
				'i18n'    => array(
					'working'       => __( 'Working…', 'alexblair-ai-failover-connector' ),
					'failed'        => __( 'Request failed.', 'alexblair-ai-failover-connector' ),
					'confirmRemove'  => __( 'Remove this account? Its detected models and health history will be deleted.', 'alexblair-ai-failover-connector' ),
					'confirmLast'    => __( 'This is the last account. Removing it disconnects the plugin from WordPress AI. Continue?', 'alexblair-ai-failover-connector' ),
					'customPreset'   => __( 'Custom / enter manually', 'alexblair-ai-failover-connector' ),
					'primary'        => __( 'Primary', 'alexblair-ai-failover-connector' ),
					'saving'         => __( 'Saving and testing…', 'alexblair-ai-failover-connector' ),
					'detecting'      => __( 'Detecting models…', 'alexblair-ai-failover-connector' ),
					'unknownError'   => __( 'Unknown error', 'alexblair-ai-failover-connector' ),
					'noKey'          => __( 'Paste the API key', 'alexblair-ai-failover-connector' ),
					'protocolFilled' => __( 'Protocol filled from the preset.', 'alexblair-ai-failover-connector' ),
					'diagRunning'    => __( 'Building the candidate chain…', 'alexblair-ai-failover-connector' ),
					'noCandidates'   => __( 'No candidates. Check that the model and its accounts are enabled.', 'alexblair-ai-failover-connector' ),
					'testAllRunning' => __( 'Testing accounts…', 'alexblair-ai-failover-connector' ),
					'healthy'        => __( 'healthy', 'alexblair-ai-failover-connector' ),
					/* translators: %d: remaining cooldown seconds. */
					'cooling'        => __( 'cooling %d s', 'alexblair-ai-failover-connector' ),
					'diagnosticTitle' => __( 'Candidate chain', 'alexblair-ai-failover-connector' ),
					'testAllTitle'   => __( 'Account test results', 'alexblair-ai-failover-connector' ),
					'pin'            => __( 'Pinned account', 'alexblair-ai-failover-connector' ),
					'skipped'        => __( 'Simulated failures', 'alexblair-ai-failover-connector' ),
				),
			)
		);
	}

	/**
	 * 渲染页面并处理保存。
	 *
	 * @return void
	 */
	public static function renderPage(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = '';
		if ( ! empty( $_POST['reset_health'] ) && is_array( $_POST['reset_health'] ) ) {
			check_admin_referer( self::SAVE_NONCE );
			// 逐项 sanitize_key()，不让未消毒值离开本次循环。
			foreach ( array_map( 'sanitize_key', wp_unslash( (array) $_POST['reset_health'] ) ) as $resetId ) {
				if ( '' !== $resetId ) {
					Accounts::resetHealth( $resetId );
				}
			}
			$notice = '<div class="notice notice-success"><p>' . esc_html__( 'Cooldown cleared.', 'alexblair-ai-failover-connector' ) . '</p></div>';
		}

		if ( isset( $_POST['alexblair_ai_failover_pool_save'] ) ) {
			check_admin_referer( self::SAVE_NONCE );

			if ( ! empty( $_POST['accounts_present'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- 整组字段由 Accounts::normalizeRow() 逐项 wp_unslash + sanitize。
				$rows = isset( $_POST['accounts'] ) && is_array( $_POST['accounts'] ) ? $_POST['accounts'] : array();
				Accounts::saveFromInput( $rows );
			}
			if ( isset( $_POST['pool'] ) && is_array( $_POST['pool'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- 整组字段由 Router::saveSettings() 逐项消毒。
				Router::saveSettings( $_POST['pool'] );
			}
			if ( isset( $_POST['pools'] ) && is_array( $_POST['pools'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- 整组字段由 Router::savePools() 逐项消毒。
				Router::savePools( $_POST['pools'] );
			}
			if ( ! empty( $_POST['clear_log'] ) ) {
				RouterLog::clear();
			}

			$notice = '<div class="notice notice-success"><p>' . esc_html__( 'Pool settings saved.', 'alexblair-ai-failover-connector' ) . '</p></div>';
		}

		$accounts  = Accounts::all();
		$primaryId = Accounts::primaryId();
		$settings  = Router::settings();
		$models    = Settings::getModels();
		$pools     = Router::pools();
		$log       = array_slice( array_reverse( RouterLog::all() ), 0, 20 );
		?>
		<div class="wrap alexblair-ai-failover-wrap alexblair-ai-failover-pool">
			<h1><?php esc_html_e( 'AI Pool', 'alexblair-ai-failover-connector' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Configure multiple accounts. The list order is the priority: enabled accounts are tried from top to bottom, and the next candidate is used when a request fails with a retryable error.', 'alexblair-ai-failover-connector' ); ?>
			</p>
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 固定文本。 ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=' . self::MENU_SLUG ) ); ?>">
				<?php wp_nonce_field( self::SAVE_NONCE ); ?>
				<input type="hidden" name="accounts_present" value="1" />

				<h2><?php esc_html_e( 'Accounts', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Higher rows have higher priority. Disable an account to keep its settings without using it. Changes are saved when you click「Save pool settings」.', 'alexblair-ai-failover-connector' ); ?>
				</p>

				<div id="alexblair-ai-failover-pool-accounts" class="alexblair-ai-failover-pool-accounts">
					<?php foreach ( $accounts as $index => $account ) : ?>
						<?php self::renderAccount( $account, (string) $index, (string) $account['id'] === $primaryId ); ?>
					<?php endforeach; ?>
				</div>

				<p>
					<button type="button" class="button button-secondary" id="alexblair-ai-failover-pool-add">
						<?php esc_html_e( '+ Add account', 'alexblair-ai-failover-connector' ); ?>
					</button>
				</p>

				<template id="alexblair-ai-failover-pool-template">
					<?php self::renderAccount( self::blankAccount(), '__i__', false ); ?>
				</template>

				<h2><?php esc_html_e( 'Feature pools', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'A pool exposes a virtual model (alexblair_ai_failover_pool_<id>) that limits routing to the selected accounts and maps to one real model. Pick the virtual model per feature in the WordPress AI Developer Tools to give each feature its own pool.', 'alexblair-ai-failover-connector' ); ?>
				</p>
				<div id="alexblair-ai-failover-pools" class="alexblair-ai-failover-pools">
					<?php foreach ( $pools as $poolId => $pool ) : ?>
						<?php self::renderPool( (string) $poolId, $pool, $models, $accounts ); ?>
					<?php endforeach; ?>
				</div>
				<p>
					<button type="button" class="button button-secondary" id="alexblair-ai-failover-pool-add-pool"><?php esc_html_e( '+ Add pool', 'alexblair-ai-failover-connector' ); ?></button>
				</p>
				<template id="alexblair-ai-failover-pool-template">
					<?php self::renderPool( '__i__', array( 'label' => '', 'model' => '', 'accounts' => array(), 'enabled' => true ), $models, $accounts ); ?>
				</template>

				<h2><?php esc_html_e( 'Route diagnostics (no network)', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Preview the candidate chain without sending any request. Tick accounts under「Simulate failures」to see what happens when they are unavailable.', 'alexblair-ai-failover-connector' ); ?>
				</p>
				<div class="alexblair-ai-failover-diag">
					<p>
						<label for="alexblair-ai-failover-diag-model"><?php esc_html_e( 'Model', 'alexblair-ai-failover-connector' ); ?></label>
						<select id="alexblair-ai-failover-diag-model">
							<option value=""><?php esc_html_e( 'Choose a model…', 'alexblair-ai-failover-connector' ); ?></option>
							<?php foreach ( $models as $diagId => $diagModel ) : ?>
								<option value="<?php echo esc_attr( (string) $diagId ); ?>">
									<?php
									echo esc_html(
										(string) $diagId . ' — ' . (string) ( $diagModel['name'] ?? $diagId )
										. ( empty( $diagModel['enabled'] ) ? ' [' . __( 'disabled', 'alexblair-ai-failover-connector' ) . ']' : '' )
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button" id="alexblair-ai-failover-diag-run"><?php esc_html_e( 'Run diagnostic', 'alexblair-ai-failover-connector' ); ?></button>
						<button type="button" class="button" id="alexblair-ai-failover-test-all"><?php esc_html_e( 'Test all accounts', 'alexblair-ai-failover-connector' ); ?></button>
					</p>
					<fieldset class="alexblair-ai-failover-diag__skip">
						<legend><?php esc_html_e( 'Simulate failures', 'alexblair-ai-failover-connector' ); ?></legend>
						<?php foreach ( $accounts as $diagAccount ) : ?>
							<label>
								<input type="checkbox" class="alexblair-ai-failover-diag-skip" value="<?php echo esc_attr( (string) $diagAccount['id'] ); ?>" />
								<?php echo esc_html( (string) $diagAccount['label'] ); ?>
								<code><?php echo esc_html( (string) $diagAccount['id'] ); ?></code>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<div id="alexblair-ai-failover-diag-result" class="alexblair-ai-failover-diag__result"></div>
					<div id="alexblair-ai-failover-test-all-result" class="alexblair-ai-failover-diag__result"></div>
				</div>

				<h2><?php esc_html_e( 'Routing policy', 'alexblair-ai-failover-connector' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="alexblair-ai-failover-pool-strategy"><?php esc_html_e( 'Selection strategy', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<select id="alexblair-ai-failover-pool-strategy" name="pool[strategy]">
									<option value="priority" <?php selected( $settings['strategy'], 'priority' ); ?>><?php esc_html_e( 'Priority (top account first)', 'alexblair-ai-failover-connector' ); ?></option>
									<option value="round_robin" <?php selected( $settings['strategy'], 'round_robin' ); ?>><?php esc_html_e( 'Round-robin (spread requests across accounts)', 'alexblair-ai-failover-connector' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Round-robin rotates the starting account between requests; it never sends one prompt to multiple models in parallel.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair-ai-failover-pool-attempts"><?php esc_html_e( 'Max attempts per request', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="number" id="alexblair-ai-failover-pool-attempts" name="pool[max_attempts]" min="1" max="5" value="<?php echo esc_attr( (string) $settings['max_attempts'] ); ?>" />
								<p class="description"><?php esc_html_e( 'How many candidates may be tried for one request (1–5). Includes the primary candidate.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair-ai-failover-pool-cooldown"><?php esc_html_e( 'Cooldown after failure (seconds)', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="number" id="alexblair-ai-failover-pool-cooldown" name="pool[cooldown]" min="0" max="3600" value="<?php echo esc_attr( (string) $settings['cooldown'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Failed accounts are moved to the back of the chain for this long. 401/403 always cool down for at least 10 minutes; 429 for at least 60 seconds.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair-ai-failover-pool-hedge"><?php esc_html_e( 'Hedge timeout (seconds)', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="number" id="alexblair-ai-failover-pool-hedge" name="pool[hedge_timeout]" min="0" max="120" value="<?php echo esc_attr( (string) $settings['hedge_timeout'] ); ?>" />
								<p class="description"><?php esc_html_e( '0 = off. The first candidate is given this timeout; if it does not answer, the next candidate starts immediately. This is a timeout-based hedge, not parallel racing.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Retry behaviour', 'alexblair-ai-failover-connector' ); ?></th>
							<td>
								<input type="hidden" name="pool[retry_network]" value="0" />
								<label><input type="checkbox" name="pool[retry_network]" value="1" <?php checked( ! empty( $settings['retry_network'] ) ); ?> /> <?php esc_html_e( 'Switch account on network errors / timeouts', 'alexblair-ai-failover-connector' ); ?></label><br />
								<input type="hidden" name="pool[retry_bad_request]" value="0" />
								<label><input type="checkbox" name="pool[retry_bad_request]" value="1" <?php checked( ! empty( $settings['retry_bad_request'] ) ); ?> /> <?php esc_html_e( 'Also switch on 400/422 (usually a prompt or parameter problem)', 'alexblair-ai-failover-connector' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="alexblair-ai-failover-pool-statuses"><?php esc_html_e( 'Failover HTTP statuses', 'alexblair-ai-failover-connector' ); ?></label></th>
							<td>
								<input type="text" id="alexblair-ai-failover-pool-statuses" class="regular-text code" name="pool[retry_status]" value="<?php echo esc_attr( Router::statusesText() ); ?>" />
								<p class="description"><?php esc_html_e( 'Comma-separated. 5xx are always retried. Common values: 401, 402, 403, 404, 408, 409, 429, 500, 502, 503, 504.', 'alexblair-ai-failover-connector' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Recent routing activity', 'alexblair-ai-failover-connector' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The last 20 attempts, newest first. API keys and request/response bodies are never logged.', 'alexblair-ai-failover-connector' ); ?></p>
				<?php if ( empty( $log ) ) : ?>
					<p class="description"><?php esc_html_e( 'No routing activity yet.', 'alexblair-ai-failover-connector' ); ?></p>
				<?php else : ?>
					<table class="widefat striped alexblair-ai-failover-pool-log">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Time', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Model', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Account', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Attempt', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Status', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Time (ms)', 'alexblair-ai-failover-connector' ); ?></th>
								<th><?php esc_html_e( 'Error', 'alexblair-ai-failover-connector' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log as $event ) : ?>
								<tr>
									<td><?php echo esc_html( (int) ( $event['time'] ?? 0 ) > 0 ? wp_date( 'Y-m-d H:i:s', (int) $event['time'] ) : '' ); ?></td>
									<td><code><?php echo esc_html( (string) ( $event['model'] ?? '' ) ); ?></code></td>
									<td><?php echo esc_html( (string) ( $event['label'] ?? $event['account'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( (string) ( $event['attempt'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( 0 === (int) ( $event['status'] ?? 0 ) ? 'network' : (string) (int) $event['status'] ); ?></td>
									<td><?php echo esc_html( (string) (int) ( $event['ms'] ?? 0 ) ); ?></td>
									<td><?php echo esc_html( (string) ( $event['error'] ?? '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p><label><input type="checkbox" name="clear_log" value="1" /> <?php esc_html_e( 'Clear the log when saving', 'alexblair-ai-failover-connector' ); ?></label></p>
				<?php endif; ?>

				<p class="submit">
					<button type="submit" name="alexblair_ai_failover_pool_save" value="1" class="button button-primary"><?php esc_html_e( 'Save pool settings', 'alexblair-ai-failover-connector' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * 渲染单个账号卡片。
	 *
	 * @param array<string,mixed> $account   账号（模板时为空账号）。
	 * @param string              $index     表单索引（模板为 __i__）。
	 * @param bool                $isPrimary 是否主账号。
	 * @return void
	 */
	private static function renderAccount( array $account, string $index, bool $isPrimary ): void {
		$prefix  = 'accounts[' . $index . ']';
		$id      = (string) ( $account['id'] ?? '' );
		$hasKey  = '' !== (string) ( $account['api_key'] ?? '' );
		$health  = '' !== $id ? Accounts::health( $id ) : array();
		$models  = '' !== $id ? count( Accounts::modelIdsForAccount( $id ) ) : 0;
		$detect  = '' !== $id ? Accounts::lastDetect( $id ) : 0;
		$cooling = '' !== $id ? Accounts::cooldownRemaining( $id ) : 0;
		$keyHint = $hasKey
			/* translators: %s: masked API key. */
		? sprintf( __( 'Saved: %s (leave blank to keep)', 'alexblair-ai-failover-connector' ), Accounts::maskedKey( $account ) )
			: __( 'Paste the API key, e.g. sk-...', 'alexblair-ai-failover-connector' );
		?>
		<article class="alexblair-ai-failover-account" data-index="<?php echo esc_attr( $index ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[id]" value="<?php echo esc_attr( $id ); ?>" />

			<header class="alexblair-ai-failover-account__head">
				<span class="alexblair-ai-failover-account__order">#<span class="alexblair-ai-failover-account__num"><?php echo esc_html( '__i__' === $index ? '?' : (string) ( (int) $index + 1 ) ); ?></span></span>
				<?php if ( $isPrimary ) : ?>
					<span class="alexblair-ai-failover-badge alexblair-ai-failover-badge--api"><?php esc_html_e( 'Primary', 'alexblair-ai-failover-connector' ); ?></span>
				<?php endif; ?>
				<label class="alexblair-ai-failover-account__enable">
					<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[enabled]" value="0" />
					<input type="checkbox" name="<?php echo esc_attr( $prefix ); ?>[enabled]" value="1" <?php checked( ! isset( $account['enabled'] ) || ! empty( $account['enabled'] ) ); ?> />
					<?php esc_html_e( 'Enabled', 'alexblair-ai-failover-connector' ); ?>
				</label>
				<input type="text" class="alexblair-ai-failover-account__label" name="<?php echo esc_attr( $prefix ); ?>[label]"
					value="<?php echo esc_attr( (string) ( $account['label'] ?? '' ) ); ?>"
					placeholder="<?php esc_attr_e( 'Account name', 'alexblair-ai-failover-connector' ); ?>" autocomplete="off" />
				<span class="alexblair-ai-failover-account__protocol"><?php echo esc_html( '' !== $id ? Accounts::protocol( $account ) : 'openai' ); ?></span>
				<span class="alexblair-ai-failover-account__actions">
					<button type="button" class="button button-small alexblair-ai-failover-account__up" title="<?php esc_attr_e( 'Move up', 'alexblair-ai-failover-connector' ); ?>">&uarr;</button>
					<button type="button" class="button button-small alexblair-ai-failover-account__down" title="<?php esc_attr_e( 'Move down', 'alexblair-ai-failover-connector' ); ?>">&darr;</button>
					<button type="button" class="button button-small button-link-delete alexblair-ai-failover-account__remove"><?php esc_html_e( 'Remove', 'alexblair-ai-failover-connector' ); ?></button>
				</span>
			</header>

			<div class="alexblair-ai-failover-account__grid">
				<p>
					<label><?php esc_html_e( 'Provider preset', 'alexblair-ai-failover-connector' ); ?></label>
					<select class="alexblair-ai-failover-account__preset" name="<?php echo esc_attr( $prefix ); ?>[preset]">
						<option value=""><?php esc_html_e( 'Custom / enter manually', 'alexblair-ai-failover-connector' ); ?></option>
						<?php foreach ( ProviderPresets::all() as $preset ) : ?>
							<option value="<?php echo esc_attr( (string) $preset['id'] ); ?>" <?php selected( (string) ( $account['preset'] ?? '' ), (string) $preset['id'] ); ?>><?php echo esc_html( (string) $preset['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Protocol', 'alexblair-ai-failover-connector' ); ?></label>
					<select name="<?php echo esc_attr( $prefix ); ?>[protocol]">
						<option value="openai" <?php selected( '' !== $id ? Accounts::protocol( $account ) : 'openai', 'openai' ); ?>><?php esc_html_e( 'OpenAI compatible', 'alexblair-ai-failover-connector' ); ?></option>
						<option value="anthropic" <?php selected( '' !== $id ? Accounts::protocol( $account ) : 'openai', 'anthropic' ); ?>><?php esc_html_e( 'Anthropic messages', 'alexblair-ai-failover-connector' ); ?></option>
					</select>
				</p>
				<p class="alexblair-ai-failover-account__field--wide">
					<label><?php esc_html_e( 'API base URL', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="url" class="large-text code" name="<?php echo esc_attr( $prefix ); ?>[base_url]" value="<?php echo esc_attr( (string) ( $account['base_url'] ?? '' ) ); ?>" placeholder="https://api.example.com/v1" />
				</p>
				<p>
					<label><?php esc_html_e( 'API Key', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="password" class="regular-text" name="<?php echo esc_attr( $prefix ); ?>[api_key]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $keyHint ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Timeout (seconds)', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="number" min="5" max="120" name="<?php echo esc_attr( $prefix ); ?>[timeout]" value="<?php echo esc_attr( (string) ( $account['timeout'] ?? 20 ) ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Connect timeout (seconds, 0 = default)', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="number" min="0" max="120" name="<?php echo esc_attr( $prefix ); ?>[connect_timeout]" value="<?php echo esc_attr( (string) ( $account['connect_timeout'] ?? 0 ) ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Weight (round-robin)', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="number" min="1" max="10" name="<?php echo esc_attr( $prefix ); ?>[weight]" value="<?php echo esc_attr( (string) ( $account['weight'] ?? 1 ) ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Relative cost', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="number" min="0" step="0.01" name="<?php echo esc_attr( $prefix ); ?>[cost]" value="<?php echo esc_attr( (string) ( $account['cost'] ?? 1 ) ); ?>" />
				</p>
				<p>
					<label>&nbsp;</label>
					<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[sslverify]" value="0" />
					<label><input type="checkbox" name="<?php echo esc_attr( $prefix ); ?>[sslverify]" value="1" <?php checked( ! isset( $account['sslverify'] ) || ! empty( $account['sslverify'] ) ); ?> /> <?php esc_html_e( 'Verify SSL certificate', 'alexblair-ai-failover-connector' ); ?></label>
				</p>
				<p class="alexblair-ai-failover-account__field--wide">
					<label><?php esc_html_e( 'Manual models (only in manual model mode)', 'alexblair-ai-failover-connector' ); ?></label>
					<input type="text" class="large-text code" name="<?php echo esc_attr( $prefix ); ?>[manual_models]" value="<?php echo esc_attr( (string) ( $account['manual_models'] ?? '' ) ); ?>" placeholder="gpt-4o, gpt-4o-mini" />
				</p>
				<p class="alexblair-ai-failover-account__field--wide">
					<label><?php esc_html_e( 'Custom request headers', 'alexblair-ai-failover-connector' ); ?></label>
					<textarea name="<?php echo esc_attr( $prefix ); ?>[headers]" rows="3" class="large-text code" placeholder="Header: value"><?php echo esc_textarea( self::headersToText( isset( $account['headers'] ) && is_array( $account['headers'] ) ? $account['headers'] : array() ) ); ?></textarea>
				</p>
			</div>

			<div class="alexblair-ai-failover-account__footer">
				<button type="button" class="button alexblair-ai-failover-account__test"><?php esc_html_e( 'Test connection', 'alexblair-ai-failover-connector' ); ?></button>
				<button type="button" class="button alexblair-ai-failover-account__detect"><?php esc_html_e( 'Detect models', 'alexblair-ai-failover-connector' ); ?></button>
				<?php if ( $cooling > 0 && '' !== $id ) : ?>
					<button type="submit" class="button" name="reset_health[]" value="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Clear cooldown', 'alexblair-ai-failover-connector' ); ?></button>
				<?php endif; ?>
				<span class="alexblair-ai-failover-account__result"></span>
			</div>

			<?php if ( '' !== $id ) : ?>
				<p class="description alexblair-ai-failover-account__health">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: model count, 2: last detection time */
							__( 'Account models: %1$d. Last detection: %2$s.', 'alexblair-ai-failover-connector' ),
							$models,
							0 !== $detect ? wp_date( 'Y-m-d H:i:s', $detect ) : __( 'never', 'alexblair-ai-failover-connector' )
						)
					);
					?>
					<?php if ( $cooling > 0 ) : ?>
						<br /><strong><?php
						/* translators: %d: remaining cooldown seconds. */
						echo esc_html( sprintf( __( 'Cooling down for %d seconds.', 'alexblair-ai-failover-connector' ), $cooling ) );
						?></strong>
					<?php endif; ?>
					<?php if ( ! empty( $health['last_error'] ) ) : ?>
						<br /><?php
						/* translators: %s: last error excerpt. */
						echo esc_html( sprintf( __( 'Last error: %s', 'alexblair-ai-failover-connector' ), (string) $health['last_error'] ) );
						?>
					<?php endif; ?>
					<?php if ( ! empty( $health['last_ok'] ) ) : ?>
						<br /><?php
						/* translators: %s: time of the last success. */
						echo esc_html( sprintf( __( 'Last success: %s', 'alexblair-ai-failover-connector' ), wp_date( 'Y-m-d H:i:s', (int) $health['last_ok'] ) ) );
						?>
					<?php endif; ?>
					<?php if ( ! empty( $account['key_unreadable'] ) ) : ?>
						<br /><span class="alexblair-ai-failover-error"><?php esc_html_e( 'The saved key cannot be decrypted (WP_SECRETS_KEY changed?). Re-enter it.', 'alexblair-ai-failover-connector' ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</article>
		<?php
	}

	/**
	 * 渲染单个功能池行。
	 *
	 * @param string                            $id       池 ID（模板为 __i__）。
	 * @param array<string,mixed>               $pool     池配置。
	 * @param array<string,array<string,mixed>> $models   模型目录。
	 * @param array<int,array<string,mixed>>    $accounts 账号。
	 * @return void
	 */
	private static function renderPool( string $id, array $pool, array $models, array $accounts ): void {
		$prefix  = 'pools[' . $id . ']';
		$label   = (string) ( $pool['label'] ?? '' );
		$model   = (string) ( $pool['model'] ?? '' );
		$enabled = ! isset( $pool['enabled'] ) || ! empty( $pool['enabled'] );
		$chosen  = array_map( 'strval', (array) ( $pool['accounts'] ?? array() ) );
		?>
		<article class="alexblair-ai-failover-pool-row" data-index="<?php echo esc_attr( $id ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[id]" value="<?php echo esc_attr( '__i__' === $id ? '' : $id ); ?>" />
			<header class="alexblair-ai-failover-pool-row__head">
				<span class="alexblair-ai-failover-pool-row__order">#<span class="alexblair-ai-failover-pool-row__num"><?php echo esc_html( '__i__' === $id ? '?' : '' ); ?></span></span>
				<label class="alexblair-ai-failover-pool-row__enable">
					<input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[enabled]" value="0" />
					<input type="checkbox" name="<?php echo esc_attr( $prefix ); ?>[enabled]" value="1" <?php checked( $enabled ); ?> />
					<?php esc_html_e( 'Enabled', 'alexblair-ai-failover-connector' ); ?>
				</label>
				<input type="text" class="alexblair-ai-failover-pool-row__label" name="<?php echo esc_attr( $prefix ); ?>[label]"
					value="<?php echo esc_attr( $label ); ?>" placeholder="<?php esc_attr_e( 'Pool name', 'alexblair-ai-failover-connector' ); ?>" />
				<code class="alexblair-ai-failover-pool-row__model-id"><?php echo esc_html( '__i__' === $id ? 'alexblair_ai_failover_pool_<id>' : Router::poolModelId( $id ) ); ?></code>
				<button type="button" class="button button-small button-link-delete alexblair-ai-failover-pool-remove"><?php esc_html_e( 'Remove', 'alexblair-ai-failover-connector' ); ?></button>
			</header>
			<div class="alexblair-ai-failover-pool-row__grid">
				<label class="alexblair-ai-failover-pool-row__field">
					<span><?php esc_html_e( 'Real model', 'alexblair-ai-failover-connector' ); ?></span>
					<select name="<?php echo esc_attr( $prefix ); ?>[model]">
						<option value=""><?php esc_html_e( 'Choose a model…', 'alexblair-ai-failover-connector' ); ?></option>
						<?php foreach ( $models as $modelId => $record ) : ?>
							<option value="<?php echo esc_attr( (string) $modelId ); ?>" <?php selected( $model, (string) $modelId ); ?>>
								<?php echo esc_html( (string) $modelId . ' — ' . (string) ( $record['name'] ?? $modelId ) . ( empty( $record['enabled'] ) ? ' [' . __( 'disabled', 'alexblair-ai-failover-connector' ) . ']' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="alexblair-ai-failover-pool-row__field alexblair-ai-failover-pool-row__field--wide">
					<span><?php esc_html_e( 'Accounts (empty = all enabled)', 'alexblair-ai-failover-connector' ); ?></span>
					<select multiple size="4" name="<?php echo esc_attr( $prefix ); ?>[accounts][]">
						<?php foreach ( $accounts as $poolAccount ) : ?>
							<option value="<?php echo esc_attr( (string) $poolAccount['id'] ); ?>" <?php echo in_array( (string) $poolAccount['id'], $chosen, true ) ? 'selected' : ''; ?>>
								<?php echo esc_html( (string) $poolAccount['label'] . ( empty( $poolAccount['enabled'] ) ? ' [' . __( 'disabled', 'alexblair-ai-failover-connector' ) . ']' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
		</article>
		<?php
	}

	/**
	 * 新账号模板的空白结构。
	 *
	 * @return array<string,mixed> 空白账号。
	 */
	private static function blankAccount(): array {
		return array(
			'id'            => '',
			'label'         => '',
			'preset'        => '',
			'protocol'      => 'openai',
			'base_url'      => '',
			'api_key'       => '',
			'headers'       => array(),
			'timeout'       => 20,
			'connect_timeout' => 0,
			'sslverify'     => true,
			'enabled'       => true,
			'weight'        => 1,
			'cost'          => 1.0,
			'manual_models' => '',
			'last_detect'   => 0,
		);
	}

	/**
	 * 请求头数组转 textarea 文本。
	 *
	 * @param array<string,string> $headers 请求头。
	 * @return string 文本。
	 */
	private static function headersToText( array $headers ): string {
		$lines = array();
		foreach ( $headers as $name => $value ) {
			$lines[] = $name . ': ' . $value;
		}

		return implode( "\n", $lines );
	}

	/**
	 * 测试单个账号。
	 *
	 * @return void
	 */
	public static function ajaxTest(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'alexblair-ai-failover-connector' ) ) );
		}

		$account = Accounts::upsertFromInput( self::rowFromRequest( $_POST ) );
		if ( null === $account ) {
			wp_send_json_error( array( 'message' => __( 'Could not save this account.', 'alexblair-ai-failover-connector' ) ) );
		}

		$args            = Accounts::connectionArgs( $account );
		$args['timeout'] = min( 10, max( 3, (int) $args['timeout'] ) );
		$result          = ModelsApi::listModels( $args );

		if ( is_wp_error( $result ) ) {
			Accounts::markFailure( (string) $account['id'], 0, $result->get_error_message(), (int) Router::settings()['cooldown'] );
			wp_send_json_error(
				array(
					'message'    => $result->get_error_message(),
					'account_id' => (string) $account['id'],
				)
			);
		}

		Accounts::markSuccess( (string) $account['id'], 200 );
		wp_send_json_success(
			array(
				/* translators: %d: number of detected models. */
				'message'    => sprintf( __( 'Connected: %d models found.', 'alexblair-ai-failover-connector' ), count( $result ) ),
				'count'      => count( $result ),
				'account_id' => (string) $account['id'],
			)
		);
	}

	/**
	 * 检测单个账号并保存模型目录。
	 *
	 * @return void
	 */
	public static function ajaxDetect(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'alexblair-ai-failover-connector' ) ) );
		}

		$account = Accounts::upsertFromInput( self::rowFromRequest( $_POST ) );
		if ( null === $account ) {
			wp_send_json_error( array( 'message' => __( 'Could not save this account.', 'alexblair-ai-failover-connector' ) ) );
		}

		$args            = Accounts::connectionArgs( $account );
		$args['timeout'] = min( 10, max( 3, (int) $args['timeout'] ) );
		$result          = ModelsApi::listModels( $args );

		if ( is_wp_error( $result ) ) {
			Accounts::markFailure( (string) $account['id'], 0, $result->get_error_message(), (int) Router::settings()['cooldown'] );
			wp_send_json_error(
				array(
					'message'    => $result->get_error_message(),
					'account_id' => (string) $account['id'],
				)
			);
		}

		$existing = Settings::getModels();
		$records  = array();
		foreach ( $result as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$id = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
			if ( '' === $id ) {
				continue;
			}
			$records[ $id ] = ModelInspector::inspect( $raw );
		}

		if ( (string) $account['id'] === Accounts::primaryId() ) {
			// 主账号检测：刷新该账号的模型元数据，但保留其它账号的模型。
			$merged = $existing;
			foreach ( $records as $id => $fresh ) {
				$merged[ $id ] = isset( $existing[ $id ] ) && is_array( $existing[ $id ] )
					? Overrides::apply( $fresh, $existing[ $id ] )
					: $fresh;
			}
			Settings::saveModels( $merged, false );
			Accounts::saveAccountModels( (string) $account['id'], array_keys( $records ) );
		} else {
			// 次要账号：只补新模型，不覆盖主账号的元数据。
			Settings::mergeDiscoveredModels( $records );
			Accounts::saveAccountModels( (string) $account['id'], array_keys( $records ) );
			Settings::invalidateModelCache();
		}

		Accounts::markSuccess( (string) $account['id'], 200 );

		wp_send_json_success(
			array(
				/* translators: %d: number of detected models. */
				'message'    => sprintf( __( 'Detection complete: %d models found for this account.', 'alexblair-ai-failover-connector' ), count( $records ) ),
				'count'      => count( $records ),
				'account_id' => (string) $account['id'],
			)
		);
	}

	/**
	 * 路由诊断：不发送任何网络请求，只展示当前模型会按什么顺序尝试。
	 *
	 * @return void
	 */
	public static function ajaxPlan(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'alexblair-ai-failover-connector' ) ) );
		}

		$modelId = isset( $_POST['model'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['model'] ) ) ) : '';
		if ( '' === $modelId ) {
			wp_send_json_error( array( 'message' => __( 'Choose a model first.', 'alexblair-ai-failover-connector' ) ) );
		}

		$skip = array();
		if ( isset( $_POST['skip'] ) && is_array( $_POST['skip'] ) ) {
			// 逐项 sanitize_key()，不让未消毒值离开本次循环。
			foreach ( array_map( 'sanitize_key', wp_unslash( (array) $_POST['skip'] ) ) as $skipId ) {
				if ( '' !== $skipId ) {
					$skip[] = $skipId;
				}
			}
		}

		$plan     = Router::plan( $modelId, $skip );
		$settings = Router::settings();
		$rows     = array();

		foreach ( $plan->candidates() as $index => $candidate ) {
			$account   = $candidate['account'];
			$accountId = (string) $account['id'];
			$cooldown  = Accounts::cooldownRemaining( $accountId );

			$rows[] = array(
				'order'     => $index + 1,
				'account'   => $accountId,
				'label'     => (string) $account['label'],
				'model'     => (string) $candidate['model'],
				'source'    => (string) $candidate['source'],
				'protocol'  => Accounts::protocol( $account ),
				'cooling'   => $cooldown,
				'healthy'   => 0 === $cooldown,
			);
		}

		wp_send_json_success(
			array(
				'model'         => $modelId,
				'strategy'      => (string) $settings['strategy'],
				'max_attempts'  => (int) $settings['max_attempts'],
				'attempt_limit' => $plan->attemptLimit(),
				'protocol'      => $plan->protocol(),
				'pin'           => Router::pinFor( $modelId ),
				'skipped'       => $skip,
				'candidates'    => $rows,
			)
		);
	}

	/**
	 * 一键测试所有启用账号。
	 *
	 * @return void
	 */
	public static function ajaxTestAll(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'alexblair-ai-failover-connector' ) ) );
		}

		$cooldown = (int) Router::settings()['cooldown'];
		$results  = array();
		$ok       = 0;

		foreach ( Accounts::enabled() as $account ) {
			$args            = Accounts::connectionArgs( $account );
			$args['timeout'] = min( 10, max( 3, (int) $args['timeout'] ) );
			$result          = ModelsApi::listModels( $args );

			if ( is_wp_error( $result ) ) {
				Accounts::markFailure( (string) $account['id'], 0, $result->get_error_message(), $cooldown );
				$results[] = array(
					'account' => (string) $account['id'],
					'label'   => (string) $account['label'],
					'ok'      => false,
					'count'   => 0,
					'message' => $result->get_error_message(),
				);
				continue;
			}

			Accounts::markSuccess( (string) $account['id'], 200 );
			++$ok;
			$results[] = array(
				'account' => (string) $account['id'],
				'label'   => (string) $account['label'],
				'ok'      => true,
				'count'   => count( $result ),
				'message' => '',
			);
		}

		wp_send_json_success(
			array(
				'ok'      => $ok,
				'total'   => count( $results ),
				'results' => $results,
			)
		);
	}

	/**
	 * 从 AJAX 请求构造账号行。
	 *
	 * @param array<string,mixed> $source 请求数据。
	 * @return array<string,mixed> 账号行。
	 */
	private static function rowFromRequest( array $source ): array {
		return array(
			'id'            => isset( $source['account_id'] ) ? (string) $source['account_id'] : '',
			'label'         => isset( $source['label'] ) ? (string) $source['label'] : '',
			'preset'        => isset( $source['preset'] ) ? (string) $source['preset'] : '',
			'protocol'      => isset( $source['protocol'] ) ? (string) $source['protocol'] : 'openai',
			'base_url'      => isset( $source['base_url'] ) ? (string) $source['base_url'] : '',
			'api_key'       => isset( $source['api_key'] ) ? (string) $source['api_key'] : '',
			'headers'       => isset( $source['headers'] ) ? (string) $source['headers'] : '',
			'timeout'       => isset( $source['timeout'] ) ? (string) $source['timeout'] : '20',
			'connect_timeout' => isset( $source['connect_timeout'] ) ? (string) $source['connect_timeout'] : '0',
			'sslverify'     => ! empty( $source['sslverify'] ),
			'enabled'       => ! empty( $source['enabled'] ),
			'weight'        => isset( $source['weight'] ) ? (string) $source['weight'] : '1',
			'cost'          => isset( $source['cost'] ) ? (string) $source['cost'] : '1.0',
			'manual_models' => isset( $source['manual_models'] ) ? (string) $source['manual_models'] : '',
		);
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
