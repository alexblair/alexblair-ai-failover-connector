<?php

/**
 * 一次请求的候选链。
 *
 * 由 Router::plan() 生成，模型适配器用它构造主请求，
 * FailoverTransporter 用它逐个重写并发送。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

use AlexBlair\AiFailoverConnector\Support\PatchContext;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 不可变的候选计划。
 */
final class RoutePlan {

	/** @var string 用户选择的模型 ID。 */
	private $modelId;

	/** @var array<int,array<string,mixed>> 候选列表。 */
	private $candidates;

	/** @var string 协议（openai|anthropic）。 */
	private $protocol;

	/** @var int 最多尝试次数。 */
	private $attemptLimit;

	/** @var int 首次候选的超时对冲秒数（0=关闭）。 */
	private $hedgeTimeout;

	/**
	 * 构造。
	 *
	 * @param string                            $modelId      模型 ID。
	 * @param array<int,array<string,mixed>>    $candidates   候选列表。
	 * @param string                            $protocol     协议。
	 * @param int                               $attemptLimit 尝试上限。
	 * @param int                               $hedgeTimeout 首次候选超时秒数。
	 */
	public function __construct( string $modelId, array $candidates, string $protocol, int $attemptLimit, int $hedgeTimeout = 0 ) {
		$this->modelId      = $modelId;
		$this->candidates   = array_values( $candidates );
		$this->protocol     = 'anthropic' === $protocol ? 'anthropic' : 'openai';
		$this->attemptLimit = max( 0, min( 10, $attemptLimit ) );
		$this->hedgeTimeout = max( 0, min( 120, $hedgeTimeout ) );
	}

	/**
	 * 模型 ID。
	 *
	 * @return string 模型 ID。
	 */
	public function modelId(): string {
		return $this->modelId;
	}

	/**
	 * 候选列表。
	 *
	 * @return array<int,array<string,mixed>> 候选。
	 */
	public function candidates(): array {
		return $this->candidates;
	}

	/**
	 * 主候选。
	 *
	 * @return array<string,mixed>|null 候选；没有返回 null。
	 */
	public function primary(): ?array {
		return isset( $this->candidates[0] ) ? $this->candidates[0] : null;
	}

	/**
	 * 协议。
	 *
	 * @return string openai|anthropic。
	 */
	public function protocol(): string {
		return $this->protocol;
	}

	/**
	 * 最多尝试次数。
	 *
	 * @return int 次数。
	 */
	public function attemptLimit(): int {
		return $this->attemptLimit;
	}

	/**
	 * 首次候选的超时对冲秒数（0=关闭）。
	 *
	 * @return int 秒数。
	 */
	public function hedgeTimeout(): int {
		return $this->hedgeTimeout;
	}

	/**
	 * 是否至少有一个候选。
	 *
	 * @return bool 有候选返回 true。
	 */
	public function hasCandidates(): bool {
		return ! empty( $this->candidates );
	}

	/**
	 * 主候选的 Base URL。
	 *
	 * @return string Base URL；没有候选时回退到旧单账号 option。
	 */
	public function baseUrl(): string {
		$primary = $this->primary();
		if ( null !== $primary ) {
			return rtrim( (string) $primary['account']['base_url'], '/' );
		}

		return rtrim( (string) get_option( 'alexblair_ai_failover_base_url', '' ), '/' );
	}

	/**
	 * 主候选的请求头（含预设头、自定义头与补丁）。
	 *
	 * @return array<string,string> 请求头。
	 */
	public function headers(): array {
		$primary = $this->primary();
		if ( null === $primary ) {
			return Settings::getHeaders();
		}

		return Accounts::headers( $primary['account'], $this->modelId );
	}

	/**
	 * 拼接完整 URL。
	 *
	 * @param string $path 相对路径。
	 * @return string 完整 URL。
	 */
	public function url( string $path = '' ): string {
		$base = $this->baseUrl();
		if ( '' === $path ) {
			return $base;
		}

		return rtrim( $base, '/' ) . '/' . ltrim( $path, '/' );
	}

	/**
	 * 主候选账号的预设 ID。
	 *
	 * @return string 预设 ID。
	 */
	public function preset(): string {
		$primary = $this->primary();
		if ( null !== $primary ) {
			return (string) ( $primary['account']['preset'] ?? '' );
		}

		return (string) get_option( 'alexblair_ai_failover_preset', '' );
	}

	/**
	 * 主候选账号的 API Key。
	 *
	 * @return string API Key。
	 */
	public function apiKey(): string {
		$primary = $this->primary();
		if ( null !== $primary ) {
			return (string) ( $primary['account']['api_key'] ?? '' );
		}

		return (string) Settings::getApiKey();
	}

	/**
	 * 补丁模块上下文（按主候选账号，而不是全局主账号）。
	 *
	 * @param string $modelId 模型 ID。
	 * @return array<string,mixed> 上下文。
	 */
	public function patchContext( string $modelId = '' ): array {
		$primary = $this->primary();
		if ( null === $primary ) {
			return PatchContext::for( (string) get_option( 'alexblair_ai_failover_preset', '' ), $modelId );
		}

		return PatchContext::for(
			(string) ( $primary['account']['preset'] ?? '' ),
			$modelId,
			(string) ( $primary['account']['base_url'] ?? '' ),
			(string) ( $primary['account']['api_key'] ?? '' )
		);
	}
}
