<?php

/**
 * 把插件源码里的简体中文 gettext 源串换成英文，并把未包裹的中文提示
 * 用 __() 包起来。翻译映射见 languages/strings.php。
 *
 * 用法：php scripts/convert-source-strings.php
 *
 * @package AlexBlair\AiFailoverConnector
 */


// 本地构建脚本：Web 环境直接访问时立即退出；CLI 构建时由 PHP_SAPI 判断跳过。
if ( PHP_SAPI !== 'cli' ) {
	defined( 'ABSPATH' ) || exit;
}

function alexblair_convert_source_strings_build(): void {
	$root   = dirname( __DIR__ );
	$map    = require $root . '/languages/strings.php';
	$domain = 'alexblair-ai-failover-connector';

	/**
	 * 未进入 gettext 的运行时中文提示，需要额外包裹 __()。
	 */
	$hardcoded = array(
		'/models 未返回合法模型列表。',
		'OpenAI 兼容 provider 未配置 API 基础地址。',
		'响应中未找到模型列表（data 字段）：',
		'基础地址必须使用 http 或 https。',
		'已按接口返回数据初始化 %d 个模型，所有人工修改已清除。',
		'接口返回 HTTP %d：%s',
		'接口返回的不是合法 JSON：',
		'接口返回的模型列表为空。',
		'无权限。',
		'服务端返回 HTTP %d。',
		'检测完成，共 %d 个模型。',
		'请先填写 API 基础地址。',
		'请填写 API 基础地址。',
		'请求失败：',
		'连接成功，发现 %d 个模型。连接设置已一并保存。',
	);

	/**
	 * 转义成单引号 PHP 字符串的字面量内容。
	 *
	 * @param string $value 原始字符串。
	 * @return string 可放进单引号字面量的内容。
	 */
	function alexblair_q( string $value ): string {
		return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), $value );
	}

	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
	$changed  = 0;
	$total    = 0;

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() || $file->getExtension() !== 'php' ) {
			continue;
		}
		$path = $file->getPathname();
		if ( strpos( $path, '/tests/' ) !== false || strpos( $path, '/languages/' ) !== false || strpos( $path, '/scripts/' ) !== false ) {
			continue;
		}

		$content = (string) file_get_contents( $path );
		$before  = $content;

		// 1) 先包裹未翻译的硬编码提示。
		foreach ( $hardcoded as $cn ) {
			if ( ! isset( $map[ $cn ] ) ) {
				continue;
			}
			$from = "'" . alexblair_q( $cn ) . "'";
			$to   = "__('" . alexblair_q( $map[ $cn ]['en'] ) . "', '" . $domain . "')";
			$content = str_replace( $from, $to, $content, $count );
			$total += $count;
		}

		// 2) 再把已有 gettext 调用的中文源串换成英文源串。
		foreach ( $map as $cn => $entry ) {
			$from = "'" . alexblair_q( (string) $cn ) . "'";
			$to   = "'" . alexblair_q( $entry['en'] ) . "'";
			$content = str_replace( $from, $to, $content, $count );
			$total += $count;
		}

		if ( $content !== $before ) {
			// phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- 本地构建脚本写生成文件，不随插件分发。
			file_put_contents( $path, $content );
			$changed++;
		}
	}

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI 构建脚本输出为终端纯文本，非 HTML 上下文。
	echo "已替换 {$total} 处，修改 {$changed} 个文件\n";
}

alexblair_convert_source_strings_build();
