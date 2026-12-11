<?php

/**
 * 本插件的 PSR-4 风格自动加载器。
 *
 * 只处理本插件自己的命名空间，避免与站点上其他插件的自动加载器冲突。
 *
 * @since 1.0.0
 *
 * @package AlexBlair\AiFailoverConnector
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'AlexBlair\\AiFailoverConnector\\';
		$base   = __DIR__ . '/';

		if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = $base . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_file( $file ) ) {
			require $file;
		}
	}
);
