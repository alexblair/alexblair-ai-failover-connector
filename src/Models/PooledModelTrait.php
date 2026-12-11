<?php

/**
 * 模型适配器的“路由池”接入层。
 *
 * 使用本 trait 的模型类会：
 * 1) 懒加载当前模型的 RoutePlan（主账号、候选链、协议）；
 * 2) 用计划的 base URL / headers 构造初始请求；
 * 3) 把核心注入的 HttpTransporter 包成 FailoverTransporter；
 * 4) 在没有主 Key 时不抛异常（交给后续账号的 Key 认证）。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Models
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Models;

use Throwable;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use AlexBlair\AiFailoverConnector\Pool\Accounts;
use AlexBlair\AiFailoverConnector\Pool\FailoverTransporter;
use AlexBlair\AiFailoverConnector\Pool\RoutePlan;
use AlexBlair\AiFailoverConnector\Pool\Router;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 让任意 ApiBasedModel 走路由池。
 */
trait PooledModelTrait {

	/** @var RoutePlan|null 当前模型的候选计划。 */
	private $poolRoutePlan = null;

	/**
	 * 当前模型的候选计划。
	 *
	 * @return RoutePlan 计划。
	 */
	protected function poolPlan(): RoutePlan {
		if ( null === $this->poolRoutePlan ) {
			$this->poolRoutePlan = Router::plan( $this->metadata()->getId() );
		}

		return $this->poolRoutePlan;
	}

	/**
	 * 计划的主 Base URL。
	 *
	 * @return string Base URL。
	 */
	protected function poolBaseUrl(): string {
		return $this->poolPlan()->baseUrl();
	}

	/**
	 * 计划的请求头。
	 *
	 * @return array<string,string> 请求头。
	 */
	protected function poolHeaders(): array {
		return $this->poolPlan()->headers();
	}

	/**
	 * 计划的完整 URL。
	 *
	 * @param string $path 相对路径。
	 * @return string URL。
	 */
	protected function poolUrl( string $path = '' ): string {
		return $this->poolPlan()->url( $path );
	}

	/**
	 * 计划主账号的预设 ID。
	 *
	 * @return string 预设 ID。
	 */
	protected function poolPreset(): string {
		$primary = $this->poolPlan()->primary();
		if ( null !== $primary && isset( $primary['account']['preset'] ) ) {
			return (string) $primary['account']['preset'];
		}

		return Settings::getPreset();
	}

	/**
	 * 计划协议。
	 *
	 * @return string openai|anthropic。
	 */
	protected function poolProtocol(): string {
		return $this->poolPlan()->protocol();
	}

	/**
	 * 包一层故障转移传输器。
	 *
	 * @return HttpTransporterInterface 传输器。
	 */
	public function getHttpTransporter(): HttpTransporterInterface {
		$inner = parent::getHttpTransporter();
		if ( ! $this->poolPlan()->hasCandidates() ) {
			return $inner;
		}

		return new FailoverTransporter( $inner, $this->poolPlan() );
	}

	/**
	 * 主 Key 缺失时返回空认证，避免在核心注入前直接抛异常。
	 *
	 * 真正的认证头由 FailoverTransporter 按候选账号重写。
	 *
	 * @return RequestAuthenticationInterface 认证对象。
	 */
	public function getRequestAuthentication(): RequestAuthenticationInterface {
		try {
			return parent::getRequestAuthentication();
		} catch ( Throwable $e ) {
			return new ApiKeyRequestAuthentication( '' );
		}
	}
}
