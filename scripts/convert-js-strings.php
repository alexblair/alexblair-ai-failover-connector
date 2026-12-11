<?php

/**
 * 把 assets/*.js 里 t( '中文' ) 的源串换成英文。
 *
 * 用法：php scripts/convert-js-strings.php
 */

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

	file_put_contents( $file, (string) $content );
}

echo "已替换 {$total} 处 JS 文案\n";
