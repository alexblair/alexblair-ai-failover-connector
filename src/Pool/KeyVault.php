<?php

/**
 * 账号密钥的透明加密。
 *
 * 目标：多账号场景下不再把每个 Key 都以明文塞进同一个 option。
 * 优先使用 wp-config.php 中已定义的 WP_SECRETS_KEY：
 * - 有 sodium 扩展时用 secretbox（AEAD）；
 * - 否则用 OpenSSL AES-256-GCM（AEAD）。
 * 两者都带前缀，读取时可识别；旧明文值原样返回，保存时自动升级。
 *
 * 注意：这不是 WordPress 核心 Connector 的加密机制，而是插件自己的存储层。
 * 主账号 Key 仍会同步到 connectors_ai_alexblair_ai_failover_api_key，
 * 因此 AI 插件的 Key Encryption 实验对主账号继续生效。
 *
 * @since 2.1.0
 *
 * @package AlexBlair\AiFailoverConnector\Pool
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Pool;

/**
 * 密钥加解密器（全部静态方法，无状态）。
 */
final class KeyVault {

	/** sodium secretbox 密文前缀。 */
	private const SODIUM_PREFIX = 'ab1:';

	/** OpenSSL AES-256-GCM 密文前缀。 */
	private const OPENSSL_PREFIX = 'ab2:';

	/** 界面掩码前缀。 */
	private const MASK_PREFIX = '••••';

	/**
	 * 加密明文密钥。
	 *
	 * 没有可用主密钥或加密扩展时原样返回（与核心 Connector 的明文模式一致）。
	 *
	 * @param string $plain 明文密钥。
	 * @return string 密文或原值。
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain || self::isEncrypted( $plain ) ) {
			return $plain;
		}

		$material = self::keyMaterial();
		if ( '' === $material ) {
			return $plain;
		}

		// 优先 sodium：现代 PHP 默认带。
		if ( function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'random_bytes' ) ) {
			try {
				$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$cipher = sodium_crypto_secretbox( $plain, $nonce, $material );
				if ( is_string( $cipher ) ) {
					return self::SODIUM_PREFIX . base64_encode( $nonce . $cipher );
				}
			} catch ( \Throwable $e ) {
				// 落到 OpenSSL。
			}
		}

		if ( function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_cipher_iv_length' ) ) {
			$cipherName = 'aes-256-gcm';
			$ivLength   = (int) openssl_cipher_iv_length( $cipherName );
			if ( $ivLength > 0 ) {
				$iv  = random_bytes( $ivLength );
				$tag = '';
				$cipher = openssl_encrypt( $plain, $cipherName, $material, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
				if ( is_string( $cipher ) && '' !== $tag ) {
					return self::OPENSSL_PREFIX . base64_encode( $iv . $tag . $cipher );
				}
			}
		}

		return $plain;
	}

	/**
	 * 解密存储值。
	 *
	 * 无法解密时返回空字符串（调用方应视为“Key 不可用”，不要用空值覆盖原密文）。
	 *
	 * @param string $stored 存储值（密文或明文）。
	 * @return string 明文；失败返回空字符串。
	 */
	public static function decrypt( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}

		$material = self::keyMaterial();
		if ( '' === $material ) {
			// 没有主密钥时，密文不能被当成明文 Key 使用；交给界面提示重新输入。
			return self::isEncrypted( $stored ) ? '' : $stored;
		}

		if ( 0 === strpos( $stored, self::SODIUM_PREFIX ) ) {
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
				return '';
			}
			$raw = base64_decode( substr( $stored, strlen( self::SODIUM_PREFIX ) ), true );
			if ( ! is_string( $raw ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $material );

			return is_string( $plain ) ? $plain : '';
		}

		if ( 0 === strpos( $stored, self::OPENSSL_PREFIX ) ) {
			if ( ! function_exists( 'openssl_decrypt' ) ) {
				return '';
			}
			$raw = base64_decode( substr( $stored, strlen( self::OPENSSL_PREFIX ) ), true );
			if ( ! is_string( $raw ) ) {
				return '';
			}
			$ivLength = (int) openssl_cipher_iv_length( 'aes-256-gcm' );
			if ( $ivLength <= 0 || strlen( $raw ) <= $ivLength + 16 ) {
				return '';
			}
			$iv     = substr( $raw, 0, $ivLength );
			$tag    = substr( $raw, $ivLength, 16 );
			$cipher = substr( $raw, $ivLength + 16 );
			$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $material, OPENSSL_RAW_DATA, $iv, $tag );

			return is_string( $plain ) ? $plain : '';
		}

		// 旧明文值。
		return $stored;
	}

	/**
	 * 判断存储值是否已加密。
	 *
	 * @param string $stored 存储值。
	 * @return bool 已加密返回 true。
	 */
	public static function isEncrypted( string $stored ): bool {
		return 0 === strpos( $stored, self::SODIUM_PREFIX ) || 0 === strpos( $stored, self::OPENSSL_PREFIX );
	}

	/**
	 * 生成界面用的掩码。
	 *
	 * @param string $plain 明文密钥。
	 * @return string 掩码文本。
	 */
	public static function mask( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}

		$tail = strlen( $plain ) > 4 ? substr( $plain, -4 ) : '';

		return self::MASK_PREFIX . $tail;
	}

	/**
	 * 当前是否有可用的加密能力。
	 *
	 * @return bool 可用返回 true。
	 */
	public static function isAvailable(): bool {
		return '' !== self::keyMaterial()
			&& ( function_exists( 'sodium_crypto_secretbox' ) || function_exists( 'openssl_encrypt' ) );
	}

	/**
	 * 从 WP_SECRETS_KEY 派生 32 字节密钥材料。
	 *
	 * 常量不存在、为空或不是字符串时不派生，避免把空值当密钥。
	 *
	 * @return string 32 字节原始密钥；不可用时为空字符串。
	 */
	private static function keyMaterial(): string {
		if ( ! defined( 'WP_SECRETS_KEY' ) ) {
			return '';
		}

		$key = constant( 'WP_SECRETS_KEY' );
		if ( ! is_string( $key ) || '' === $key ) {
			return '';
		}

		return hash( 'sha256', $key, true );
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
