<?php

/**
 * 从本地 models.dev / opencode 源码目录安装服务商图标。
 *
 * 用法：php scripts/install-provider-icons.php <modelsdev-src-dir> <opencode-src-dir>
 *
 * 只复制已存在的官方 SVG，不做任何修改；同时生成 manifest.json 记录
 * 原始尺寸/比例，供后续在连接器卡片里按比例显示。
 *
 * @package AlexBlair\AiFailoverConnector
 */

$root         = dirname( __DIR__ );
$modelsDir    = $argv[1] ?? '';
$opencodeDir  = $argv[2] ?? '';
$targetDir    = $root . '/assets/icons';

if ( '' === $modelsDir || ! is_dir( $modelsDir ) ) {
	fwrite( STDERR, "需要 models.dev 源码目录\n" );
	exit( 1 );
}

$data = json_decode( (string) file_get_contents( $root . '/data/presets.json' ), true );
if ( ! is_array( $data ) || ! isset( $data['presets'] ) ) {
	fwrite( STDERR, "presets.json 无效\n" );
	exit( 1 );
}

if ( ! is_dir( $targetDir ) ) {
	mkdir( $targetDir, 0777, true );
}

/**
 * 读取 SVG 根节点的尺寸属性（只读，不修改）。
 *
 * @param string $file SVG 路径。
 * @return array<string,string> 尺寸信息。
 */
function svg_size( string $file ): array {
	$content = (string) file_get_contents( $file );
	if ( ! preg_match( '/<svg\b[^>]*>/i', $content, $m ) ) {
		return array();
	}
	$tag = $m[0];
	$out = array();
	foreach ( array( 'width', 'height', 'viewBox' ) as $attr ) {
		if ( preg_match( '/\b' . $attr . '\s*=\s*["\']([^"\']+)["\']/i', $tag, $a ) ) {
			$out[ $attr ] = $a[1];
		}
	}

	return $out;
}

/**
 * 从 SVG 尺寸计算宽高比（只读，不修改文件）。
 *
 * @param array<string,string> $size 尺寸信息。
 * @return float 宽高比，无法确定时为 1.0。
 */
function aspect_from_size( array $size ): float {
	$w = isset( $size['width'] ) ? (float) preg_replace( '/[^0-9.]/', '', $size['width'] ) : 0.0;
	$h = isset( $size['height'] ) ? (float) preg_replace( '/[^0-9.]/', '', $size['height'] ) : 0.0;

	if ( $w <= 0 || $h <= 0 ) {
		$viewBox = isset( $size['viewBox'] ) ? trim( $size['viewBox'] ) : '';
		if ( preg_match( '/^\s*[\d.-]+\s+[\d.-]+\s+([\d.]+)\s+([\d.]+)/', $viewBox, $m ) ) {
			$w = (float) $m[1];
			$h = (float) $m[2];
		}
	}

	if ( $w <= 0 || $h <= 0 ) {
		return 1.0;
	}

	return round( $w / $h, 3 );
}

$manifest = array();
$copied   = 0;
$missing  = array();

foreach ( $data['presets'] as $preset ) {
	$id     = (string) $preset['id'];
	$source = '';
	$file   = '';

	$modelsSvg = $modelsDir . '/providers/' . $id . '/logo.svg';
	$openSvg   = '' !== $opencodeDir ? $opencodeDir . '/services/site/public/providers/' . $id . '.svg' : '';

	if ( is_file( $modelsSvg ) ) {
		$source = 'models.dev';
		$file   = $modelsSvg;
	} elseif ( '' !== $openSvg && is_file( $openSvg ) ) {
		$source = 'opencode';
		$file   = $openSvg;
	} else {
		$missing[] = $id;
		continue;
	}

	$target = $targetDir . '/' . $id . '.svg';
	copy( $file, $target );
	$copied++;

	$size  = svg_size( $target );
	$aspect = aspect_from_size( $size );

	$manifest[ $id ] = array(
		'file'    => 'assets/icons/' . $id . '.svg',
		'source'  => $source,
		'width'   => $size['width'] ?? '',
		'height'  => $size['height'] ?? '',
		'viewBox' => $size['viewBox'] ?? '',
		'aspect'  => $aspect,
	);
}

ksort( $manifest );
file_put_contents(
	$targetDir . '/manifest.json',
	(string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n"
);

echo "copied {$copied} icons; missing " . count( $missing ) . "\n";
if ( ! empty( $missing ) ) {
	echo 'missing: ' . implode( ', ', $missing ) . "\n";
}
