<?php

/**
 * OpenCode 网关会话头补丁模块。
 *
 * OpenCode Go / Free 要求请求携带一组稳定的会话与项目标识。
 * 这些值由站点 URL + 预设 ID 派生，不是密钥，也不写进预设数据。
 *
 * @since 2.0.0
 *
 * @package AlexBlair\AiFailoverConnector\Patches\Modules
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Patches\Modules;

use AlexBlair\AiFailoverConnector\Patches\PatchModuleInterface;
use AlexBlair\AiFailoverConnector\Support\PresetHeaders;

/**
 * OpenCode 会话头补丁。
 */
final class OpencodeSessionHeaders implements PatchModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'opencode_session_headers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'OpenCode session headers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return '为 opencode / opencode-go 预设补充会话与项目标识头，满足网关校验。';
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
		return in_array( isset( $context['preset_id'] ) ? (string) $context['preset_id'] : '', array( 'opencode', 'opencode-go' ), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function headers( array $headers, array $context ): array {
		$patch = array(
			'User-Agent'           => 'opencode-go-pxy/0.1',
			'x-opencode-client'    => 'cli',
			'x-opencode-session'   => '{SESSION_ID}',
			'x-opencode-session-id' => '{SESSION_ID}',
			'x-session-affinity'   => '{SESSION_ID}',
			'X-Session-Id'         => '{SESSION_ID}',
			'x-opencode-project'   => '{PROJECT_ID}',
		);

		return array_merge( $headers, PresetHeaders::resolve( $patch, $context ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function body( array $body, array $context ): array {
		return $body;
	}
}
