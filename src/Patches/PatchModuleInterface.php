<?php

/**
 * 兼容性补丁模块接口。
 *
 * 每个模块只处理一种非标准兼容行为，可单独关闭、单独调试、单独删除。
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Patches
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Patches;

/**
 * 补丁模块契约。
 */
interface PatchModuleInterface {

	/**
	 * 模块 ID（同时作为配置键）。
	 *
	 * @return string 模块 ID。
	 */
	public function id(): string;

	/**
	 * 模块名称。
	 *
	 * @return string 名称。
	 */
	public function label(): string;

	/**
	 * 模块说明。
	 *
	 * @return string 说明。
	 */
	public function description(): string;

	/**
	 * 该模块是否适用于当前请求。
	 *
	 * @param array<string,mixed> $context 上下文（preset_id / protocol / model_id / base_url）。
	 * @return bool 适用返回 true。
	 */
	public function applies( array $context ): bool;

	/**
	 * 修改请求头。
	 *
	 * @param array<string,string> $headers 请求头。
	 * @param array<string,mixed>  $context 上下文。
	 * @return array<string,string> 处理后的请求头。
	 */
	public function headers( array $headers, array $context ): array;

	/**
	 * 修改请求体。
	 *
	 * @param array<string,mixed> $body    请求体。
	 * @param array<string,mixed> $context 上下文。
	 * @return array<string,mixed> 处理后的请求体。
	 */
	public function body( array $body, array $context ): array;

	/**
	 * 模块默认是否启用。
	 *
	 * @return bool 默认启用返回 true。
	 */
	public function defaultEnabled(): bool;
}
