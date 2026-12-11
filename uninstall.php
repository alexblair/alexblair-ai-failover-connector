<?php

/**
 * 卸载清理：删除本插件创建的全部配置项与缓存。
 *
 * @since 1.6.0
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	return;
}

( static function (): void {
	$options = array(
		// 与核心连接器共用的 API Key option。
		'connectors_ai_alexblair_ai_failover_api_key',
		// 连接设置。
		'alexblair_ai_failover_base_url',
		'alexblair_ai_failover_display_name',
		'alexblair_ai_failover_headers',
		'alexblair_ai_failover_timeout',
		'alexblair_ai_failover_sslverify',
		// 模型探测结果。
		'alexblair_ai_failover_models',
		'alexblair_ai_failover_last_detect',
		// 连接器卡片设置。
		'alexblair_ai_failover_model_mode',
		'alexblair_ai_failover_manual_models',
		'alexblair_ai_failover_disable_thinking',
		'alexblair_ai_failover_enable_r1_format',
		'alexblair_ai_failover_supports_images',
		'alexblair_ai_failover_detected_provider',
		'alexblair_ai_failover_secrets_key_enabled',
		'alexblair_ai_failover_preset',
		'alexblair_ai_failover_manual_models',
		'alexblair_ai_failover_locale',
		'alexblair_ai_failover_patch_settings',
		'alexblair_ai_failover_patch_debug',
		'alexblair_ai_failover_patch_trace',
		// 多账号与 AI Pool。
		'alexblair_ai_failover_accounts',
		'alexblair_ai_failover_accounts_version',
		'alexblair_ai_failover_account_models',
		'alexblair_ai_failover_account_health',
		'alexblair_ai_failover_pool_settings',
		'alexblair_ai_failover_model_fallbacks',
		'alexblair_ai_failover_model_pins',
		'alexblair_ai_failover_pools',
		'alexblair_ai_failover_pool_rr',
		'alexblair_ai_failover_pool_log',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// AI Client 的模型元数据缓存以 alexblair_ai_failover_ 为前缀存成 transient。
	if ( isset( $GLOBALS['wpdb'] ) ) {
		$wpdb = $GLOBALS['wpdb'];
		$like = $wpdb->esc_like( 'alexblair_ai_failover_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- 卸载时一次性清理，无需缓存；查询已用 $wpdb->prepare()。
		$transients = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_' . $like,
				'_transient_timeout_' . $like
			)
		);

		foreach ( (array) $transients as $transient_option ) {
			delete_option( (string) $transient_option );
		}
	}
} )();
