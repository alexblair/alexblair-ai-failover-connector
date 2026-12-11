<?php

/**
 * models.dev / OpenCode catalog 的模型级补丁模块。
 *
 * 只对当前模型生效，且只应用 headers 与 body；compatibility 字段仅作信息保留，
 * 不擅自改写核心请求，避免不可验证的行为。
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Patches\Modules
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Patches\Modules;

use AlexBlair\AiFailoverConnector\Patches\PatchModuleInterface;
use AlexBlair\AiFailoverConnector\Support\PresetHeaders;
use AlexBlair\AiFailoverConnector\Support\ProviderPresets;

/**
 * 模型级 catalog 补丁。
 */
final class CatalogModelPatches implements PatchModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'catalog_model_patches';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Catalog model patches';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return '按当前模型应用 models.dev catalog 里的额外请求头或请求体字段（如 service_tier）。';
	}

	/**
	 * {@inheritDoc}
	 */
	public function defaultEnabled(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function applies( array $context ): bool {
		return ! empty( $this->patches( $context ) );
	}

	/**
	 * 当前模型的补丁。
	 *
	 * @param array<string,mixed> $context 上下文。
	 * @return array<string,mixed> 补丁。
	 */
	private function patches( array $context ): array {
		$preset  = ProviderPresets::get( isset( $context['preset_id'] ) ? (string) $context['preset_id'] : '' );
		$modelId = isset( $context['model_id'] ) ? (string) $context['model_id'] : '';
		if ( null === $preset || '' === $modelId || empty( $preset['model_patches'][ $modelId ] ) ) {
			return array();
		}

		return (array) $preset['model_patches'][ $modelId ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function headers( array $headers, array $context ): array {
		$patches = $this->patches( $context );
		if ( empty( $patches['headers'] ) || ! is_array( $patches['headers'] ) ) {
			return $headers;
		}

		return array_merge( $headers, PresetHeaders::resolve( $patches['headers'], $context ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function body( array $body, array $context ): array {
		$patches = $this->patches( $context );
		if ( empty( $patches['body'] ) || ! is_array( $patches['body'] ) ) {
			return $body;
		}

		return array_merge( $body, $patches['body'] );
	}
}
