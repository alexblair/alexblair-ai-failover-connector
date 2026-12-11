<?php

/**
 * 补丁模块注册表与调度器。
 *
 * 所有非标准兼容行为都通过这里应用；每个模块可单独关闭、按预设关闭、
 * 单独调试。删除某个模块文件后，注册表会自动跳过它。
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Patches
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Patches;

use AlexBlair\AiFailoverConnector\Patches\Modules\CatalogModelPatches;
use AlexBlair\AiFailoverConnector\Patches\Modules\OpencodeSessionHeaders;

/**
 * 补丁调度（全部静态方法）。
 */
final class Registry {

	/** 模块开关配置 option。 */
	public const SETTINGS_OPTION = 'alexblair_ai_failover_patch_settings';

	/** 是否记录补丁调用轨迹。 */
	public const DEBUG_OPTION = 'alexblair_ai_failover_patch_debug';

	/** 最近轨迹 option。 */
	public const TRACE_OPTION = 'alexblair_ai_failover_patch_trace';

	/** 轨迹最多保留条数。 */
	private const TRACE_LIMIT = 100;

	/**
	 * 已知模块类名。删除对应文件即自动移除模块。
	 *
	 * @return array<int,class-string<PatchModuleInterface>> 类名列表。
	 */
	public static function moduleClasses(): array {
		$classes = array(
			OpencodeSessionHeaders::class,
			CatalogModelPatches::class,
		);

		/**
		 * 允许外部插件增删补丁模块。
		 *
		 * @param array<int,string> $classes 模块类名。
		 */
		$filtered = function_exists( 'apply_filters' ) ? apply_filters( 'alexblair_ai_failover_patch_modules', $classes ) : $classes;

		return is_array( $filtered ) ? array_values( $filtered ) : $classes;
	}

	/**
	 * 返回可实例化的模块。
	 *
	 * @return array<string,PatchModuleInterface> ID 到模块实例。
	 */
	public static function modules(): array {
		$result = array();
		foreach ( self::moduleClasses() as $class ) {
			if ( ! is_string( $class ) || ! class_exists( $class ) ) {
				continue;
			}
			$module = new $class();
			if ( $module instanceof PatchModuleInterface ) {
				$result[ $module->id() ] = $module;
			}
		}

		return $result;
	}

	/**
	 * 读取某模块的设置。
	 *
	 * @param string $id 模块 ID。
	 * @return array<string,mixed> 设置。
	 */
	public static function setting( string $id ): array {
		$all = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) || ! is_array( $all[ $id ] ) ) {
			return array();
		}

		return $all[ $id ];
	}

	/**
	 * 保存某模块的设置。
	 *
	 * @param string              $id      模块 ID。
	 * @param array<string,mixed> $setting 设置。
	 * @return void
	 */
	public static function saveSetting( string $id, array $setting ): void {
		$all = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$all[ $id ] = $setting;
		update_option( self::SETTINGS_OPTION, $all );
	}

	/**
	 * 判断模块是否启用。
	 *
	 * @param PatchModuleInterface $module  模块。
	 * @param array<string,mixed>  $context 上下文。
	 * @return bool 启用返回 true。
	 */
	public static function isEnabled( PatchModuleInterface $module, array $context ): bool {
		$setting = self::setting( $module->id() );
		$enabled = array_key_exists( 'enabled', $setting ) ? (bool) $setting['enabled'] : $module->defaultEnabled();
		if ( ! $enabled ) {
			return false;
		}

		$disabled = isset( $setting['disabled_presets'] ) ? (string) $setting['disabled_presets'] : '';
		$preset   = isset( $context['preset_id'] ) ? (string) $context['preset_id'] : '';
		if ( '' !== $preset && in_array( $preset, array_filter( array_map( 'trim', explode( ',', $disabled ) ) ), true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * 当前生效的模块列表。
	 *
	 * @param array<string,mixed> $context 上下文。
	 * @return array<string,PatchModuleInterface> ID 到模块。
	 */
	public static function active( array $context ): array {
		$result = array();
		foreach ( self::modules() as $id => $module ) {
			if ( $module->applies( $context ) && self::isEnabled( $module, $context ) ) {
				$result[ $id ] = $module;
			}
		}

		return $result;
	}

	/**
	 * 应用所有模块的请求头补丁。
	 *
	 * @param array<string,string> $headers 请求头。
	 * @param array<string,mixed>  $context 上下文。
	 * @return array<string,string> 处理后的请求头。
	 */
	public static function applyHeaders( array $headers, array $context ): array {
		foreach ( self::active( $context ) as $id => $module ) {
			$before = $headers;
			$headers = $module->headers( $headers, $context );
			self::trace( $id, 'headers', $before, $headers, $context );
		}

		return $headers;
	}

	/**
	 * 应用所有模块的请求体补丁。
	 *
	 * @param array<string,mixed> $body    请求体。
	 * @param array<string,mixed> $context 上下文。
	 * @return array<string,mixed> 处理后的请求体。
	 */
	public static function applyBody( array $body, array $context ): array {
		foreach ( self::active( $context ) as $id => $module ) {
			$before = $body;
			$body   = $module->body( $body, $context );
			self::trace( $id, 'body', $before, $body, $context );
		}

		return $body;
	}

	/**
	 * 记录补丁轨迹（只记键名，不记密钥值）。
	 *
	 * @param string              $id      模块 ID。
	 * @param string              $stage   阶段 headers/body。
	 * @param array<string,mixed> $before  修改前。
	 * @param array<string,mixed> $after   修改后。
	 * @param array<string,mixed> $context 上下文。
	 * @return void
	 */
	private static function trace( string $id, string $stage, array $before, array $after, array $context ): void {
		if ( ! (bool) get_option( self::DEBUG_OPTION, false ) ) {
			return;
		}

		$entry = array(
			'time'    => time(),
			'module'  => $id,
			'stage'   => $stage,
			'preset'  => isset( $context['preset_id'] ) ? (string) $context['preset_id'] : '',
			'model'   => isset( $context['model_id'] ) ? (string) $context['model_id'] : '',
			'before'  => array_keys( $before ),
			'after'   => array_keys( $after ),
			'changed' => $before !== $after,
		);

		$trace   = get_option( self::TRACE_OPTION, array() );
		$trace   = is_array( $trace ) ? $trace : array();
		$trace[] = $entry;
		if ( count( $trace ) > self::TRACE_LIMIT ) {
			$trace = array_slice( $trace, -self::TRACE_LIMIT );
		}
		update_option( self::TRACE_OPTION, $trace );
	}

	/**
	 * 读取最近轨迹。
	 *
	 * @return array<int,array<string,mixed>> 轨迹。
	 */
	public static function traceLog(): array {
		$trace = get_option( self::TRACE_OPTION, array() );

		return is_array( $trace ) ? $trace : array();
	}

	/**
	 * 清空轨迹。
	 *
	 * @return void
	 */
	public static function clearTrace(): void {
		delete_option( self::TRACE_OPTION );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
