<?php

/**
 * 故障转移传输层。
 *
 * 核心的模型适配器在发送请求前已经用“主账号”生成了 Request；
 * 这里按 RoutePlan 逐个候选重写 URL、认证头、账号头、model 字段与超时，
 * 成功即返回，失败按策略换下一个。
 *
 * 关键安全点：
 * - 不在日志里记录 Key、请求体或响应正文；
 * - 只替换本插件管理的认证头，保留核心/其它插件添加的头（如 anthropic-beta）；
 * - 跨协议候选在 RoutePlan 阶段已被过滤，这里再做一次双保险。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use AlexBlair\AiFailoverConnector\Support\Settings;

/**
 * 带故障转移的 HTTP 传输器。
 */
final class FailoverTransporter implements HttpTransporterInterface {

	/** @var HttpTransporterInterface 真正的传输器。 */
	private $inner;

	/** @var RoutePlan 本次请求的候选计划。 */
	private $plan;

	/**
	 * 构造。
	 *
	 * @param HttpTransporterInterface $inner 真正的传输器。
	 * @param RoutePlan                $plan  候选计划。
	 */
	public function __construct( HttpTransporterInterface $inner, RoutePlan $plan ) {
		$this->inner = $inner;
		$this->plan  = $plan;
	}

	/**
	 * 发送请求，必要时按候选链回退。
	 *
	 * @param Request             $request 原始请求（按主候选生成）。
	 * @param RequestOptions|null $options 调用方传入的传输选项。
	 * @return Response HTTP 响应。
	 *
	 * @throws \Throwable 所有候选都因网络错误失败时抛出最后一个异常。
	 */
	public function send( Request $request, ?RequestOptions $options = null ): Response {
		$candidates = $this->plan->candidates();
		if ( empty( $candidates ) ) {
			return $this->inner->send( $request, $options );
		}

		$limit        = max( 1, min( count( $candidates ), $this->plan->attemptLimit() ) );
		$attempt      = 0;
		$lastResponse = null;
		$lastException = null;
		$lastWasException = false;

		foreach ( $candidates as $candidate ) {
			if ( $attempt >= $limit ) {
				break;
			}

			$account   = isset( $candidate['account'] ) && is_array( $candidate['account'] ) ? $candidate['account'] : array();
			$accountId = (string) ( $account['id'] ?? '' );
			if ( '' === $accountId || Accounts::protocol( $account ) !== $this->plan->protocol() ) {
				continue;
			}

			++$attempt;
			$started = microtime( true );
			$model   = (string) ( $candidate['model'] ?? $this->plan->modelId() );

			try {
				$attemptRequest = $this->rewrite( $request, $candidate );
				$attemptOptions = $this->optionsFor( $request, $options, $account, $attempt );

				$response = $this->inner->send( $attemptRequest, $attemptOptions );
				$status   = (int) $response->getStatusCode();
				$ms       = (int) round( ( microtime( true ) - $started ) * 1000 );

				if ( $response->isSuccessful() ) {
					Accounts::markSuccess( $accountId, $status );
					$this->log( true, $attempt, $model, $account, $status, $ms, '' );

					return $response;
				}

				$error        = $this->responseError( $response );
				$lastResponse = $response;
				$lastWasException = false;
				$this->log( false, $attempt, $model, $account, $status, $ms, $error );

				if ( Router::shouldFailover( $status ) ) {
					Accounts::markFailure( $accountId, $status, $error, (int) Router::settings()['cooldown'] );
					continue;
				}

				// 不可重试的 4xx（如 400/422）直接返回，不把同一个坏请求发给所有账号。
				return $response;
			} catch ( \Throwable $e ) {
				$ms                = (int) round( ( microtime( true ) - $started ) * 1000 );
				$lastException     = $e;
				$lastWasException  = true;
				$this->log( false, $attempt, $model, $account, 0, $ms, $e->getMessage() );

				if ( Router::shouldFailover( 0, true ) ) {
					Accounts::markFailure( $accountId, 0, $e->getMessage(), (int) Router::settings()['cooldown'] );
					continue;
				}

				throw $e;
			}
		}

		// 优先保留最后一次的真实响应；如果最后是网络异常，则抛异常。
		if ( $lastWasException && null !== $lastException ) {
			throw $lastException;
		}
		if ( null !== $lastResponse ) {
			return $lastResponse;
		}

		// 理论上不会到这里；保持与单账号行为一致。
		return $this->inner->send( $request, $options );
	}

	/**
	 * 重写请求到候选账号。
	 *
	 * @param Request             $request   原始请求。
	 * @param array<string,mixed> $candidate 候选（account/model/source）。
	 * @return Request 新请求。
	 */
	private function rewrite( Request $request, array $candidate ): Request {
		$account = $candidate['account'];
		$model   = (string) $candidate['model'];
		$primary = $this->plan->primary();
		$primaryAccount = null !== $primary ? $primary['account'] : $account;

		$uri      = $request->getUri();
		$path     = $this->relativePath( $uri, (string) ( $primaryAccount['base_url'] ?? '' ) );
		$baseUrl  = rtrim( (string) ( $account['base_url'] ?? '' ), '/' );
		$newUri   = '' !== $baseUrl ? $baseUrl . $path : $uri;

		$headers = $this->headerMap( $request->getHeaders() );

		// 去掉主账号管理的认证头与账号头，避免把 A 的 Key/应用头带到 B。
		$managed = array( 'authorization', 'x-api-key', 'anthropic-version' );
		foreach ( array_keys( Accounts::headers( $primaryAccount, $this->plan->modelId() ) ) as $name ) {
			$managed[] = strtolower( (string) $name );
		}
		foreach ( array_unique( $managed ) as $name ) {
			unset( $headers[ $name ] );
		}

		$candidateHeaders = $this->headerMap( Accounts::headers( $account, $model ) );
		$filtered = apply_filters( 'alexblair_ai_failover_request_headers', $candidateHeaders, $path, $request->getMethod()->value );
		if ( is_array( $filtered ) ) {
			$candidateHeaders = $this->headerMap( $filtered );
		}
		$filtered = apply_filters( 'alexblair_ai_failover_pool_request_headers', $candidateHeaders, $account, $model, $path );
		if ( is_array( $filtered ) ) {
			$candidateHeaders = $this->headerMap( $filtered );
		}

		$headers = array_merge( $headers, $candidateHeaders );

		$protocol = Accounts::protocol( $account );
		$apiKey   = (string) ( $account['api_key'] ?? '' );
		$primaryId = Accounts::primaryId();
		if ( '' === $apiKey && (string) ( $account['id'] ?? '' ) === $primaryId ) {
			// 账号密文解不开但核心 Connector 里仍有可用 Key 时，优先用后者。
			$apiKey = Settings::getApiKey();
		}

		$hasCustomAuth = isset( $candidateHeaders['authorization'] ) || isset( $candidateHeaders['x-api-key'] );
		if ( ! $hasCustomAuth ) {
			if ( 'anthropic' === $protocol ) {
				unset( $headers['authorization'] );
				$headers['x-api-key']          = $apiKey;
				$headers['anthropic-version']  = '2023-06-01';
			} else {
				unset( $headers['x-api-key'], $headers['anthropic-version'] );
				$headers['authorization'] = 'Bearer ' . $apiKey;
			}
		}

		if ( ! isset( $headers['content-type'] ) ) {
			$headers['content-type'] = 'application/json';
		}

		return new Request(
			$request->getMethod(),
			$newUri,
			$headers,
			$this->bodyFor( $request, $model ),
			$request->getOptions()
		);
	}

	/**
	 * 计算相对主账号 base URL 的路径。
	 *
	 * @param string $uri        原始 URL。
	 * @param string $primaryBase 主账号 base URL。
	 * @return string 以 / 开头的路径（含 query）。
	 */
	private function relativePath( string $uri, string $primaryBase ): string {
		$primaryBase = rtrim( $primaryBase, '/' );
		if ( '' !== $primaryBase && 0 === strpos( $uri, $primaryBase ) ) {
			$path = substr( $uri, strlen( $primaryBase ) );

			return '' === $path ? '/' : $path;
		}

		$parts = wp_parse_url( $uri );
		if ( ! is_array( $parts ) ) {
			return '/';
		}

		$path = isset( $parts['path'] ) && '' !== (string) $parts['path'] ? (string) $parts['path'] : '/';
		if ( ! empty( $parts['query'] ) ) {
			$path .= '?' . (string) $parts['query'];
		}

		return $path;
	}

	/**
	 * 替换请求体里的 model 字段。
	 *
	 * @param Request $request 原始请求。
	 * @param string  $model   候选模型。
	 * @return array<string,mixed>|string|null 新数据。
	 */
	private function bodyFor( Request $request, string $model ) {
		$data = $request->getData();
		if ( is_array( $data ) ) {
			if ( array_key_exists( 'model', $data ) ) {
				$data['model'] = $model;
			}

			return $data;
		}

		$body = $request->getBody();
		if ( null === $body || '' === $body ) {
			return $body;
		}

		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) && array_key_exists( 'model', $decoded ) ) {
			$decoded['model'] = $model;
			$encoded = json_encode( $decoded );

			return is_string( $encoded ) ? $encoded : $body;
		}

		return $body;
	}

	/**
	 * 合并调用方选项与账号超时。
	 *
	 * @param Request             $request 原始请求。
	 * @param RequestOptions|null $options 调用方选项。
	 * @param array<string,mixed> $account 候选账号。
	 * @return RequestOptions 传输选项。
	 */
	private function optionsFor( Request $request, ?RequestOptions $options, array $account, int $attempt = 1 ): RequestOptions {
		$result = null !== $options ? clone $options : null;
		if ( null === $result && null !== $request->getOptions() ) {
			$result = clone $request->getOptions();
		}
		if ( null === $result ) {
			$result = new RequestOptions();
		}

		$timeout = (float) ( $account['timeout'] ?? 20 );
		if ( 1 === $attempt && $this->plan->hedgeTimeout() > 0 ) {
			$timeout = min( $timeout, (float) $this->plan->hedgeTimeout() );
		}
		if ( $timeout > 0 ) {
			$result->setTimeout( $timeout );
		}

		return $result;
	}

	/**
	 * 把 Request 的头（数组值）压平成字符串映射。
	 *
	 * @param array<string,mixed> $headers 原始头。
	 * @return array<string,string> 小写名 => 字符串值。
	 */
	private function headerMap( array $headers ): array {
		$result = array();
		foreach ( $headers as $name => $value ) {
			$name = strtolower( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$result[ $name ] = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
		}

		return $result;
	}

	/**
	 * 从响应体提取可读错误，不记录完整正文。
	 *
	 * @param Response $response 响应。
	 * @return string 错误摘要。
	 */
	private function responseError( Response $response ): string {
		$status = (int) $response->getStatusCode();
		$body   = (string) ( $response->getBody() ?? '' );
		$data   = '' !== $body ? json_decode( $body, true ) : null;

		if ( is_array( $data ) ) {
			if ( isset( $data['error']['message'] ) && is_string( $data['error']['message'] ) ) {
				return $this->excerpt( $data['error']['message'] );
			}
			if ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
				return $this->excerpt( $data['error'] );
			}
			if ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
				return $this->excerpt( $data['message'] );
			}
		}

		return 'HTTP ' . $status;
	}

	/**
	 * 写一条路由日志。
	 *
	 * @param bool                $ok      是否成功。
	 * @param int                 $attempt 第几次尝试。
	 * @param string              $model   模型。
	 * @param array<string,mixed> $account 账号。
	 * @param int                 $status  HTTP 状态。
	 * @param int                 $ms      耗时毫秒。
	 * @param string              $error   错误摘要。
	 * @return void
	 */
	private function log( bool $ok, int $attempt, string $model, array $account, int $status, int $ms, string $error ): void {
		RouterLog::add(
			array(
				'ok'      => $ok,
				'attempt' => $attempt,
				'model'   => $model,
				'account' => (string) ( $account['id'] ?? '' ),
				'label'   => (string) ( $account['label'] ?? '' ),
				'status'  => $status,
				'ms'      => $ms,
				'error'   => $error,
			)
		);
	}

	/**
	 * 截断错误信息。
	 *
	 * @param string $text 原始文本。
	 * @return string 摘要。
	 */
	private function excerpt( string $text ): string {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) ?? '' );

		return strlen( $text ) > 200 ? substr( $text, 0, 200 ) . '…' : $text;
	}
}
