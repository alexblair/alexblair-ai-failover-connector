<?php

/**
 * 把 assets/*.js 里 t( '中文' ) 的源串换成英文。
 *
 * 用法：php scripts/convert-js-strings.php
 */


// 本地构建脚本：Web 环境直接访问时立即退出；CLI 构建时由 PHP_SAPI 判断跳过。
if ( PHP_SAPI !== 'cli' ) {
	defined( 'ABSPATH' ) || exit;
}

function alexblair_convert_js_strings_build(): void {
	$root = dirname( __DIR__ );
	$map  = array_merge( require $root . '/languages/strings.php', require $root . '/languages/strings-js.php' );

	$total = 0;
	foreach ( glob( $root . '/assets/*.js' ) as $file ) {
		$content = (string) file_get_contents( $file );

		$content = preg_replace_callback(
			"/t\(\s*'((?:\\\\.|[^'\\\\])*)'\s*\)/",
			static function ( $matches ) use ( $map, &$total ): string {
				$raw = $matches[1];
				$cn  = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $raw );
				if ( ! isset( $map[ $cn ] ) ) {
					return $matches[0];
				}
				$en = str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $map[ $cn ]['en'] );
				$total++;

				return "t( '" . $en . "' )";
			},
			$content
		);

		// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- 本地构建脚本写生成文件，不随插件分发。
		file_put_contents( $file, (string) $content );
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI 构建脚本输出为终端纯文本，非 HTML 上下文。
	echo "已替换 {$total} 处 JS 文案\n";
}

alexblair_convert_js_strings_build();
