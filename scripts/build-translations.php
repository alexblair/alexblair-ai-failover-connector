<?php

/**
 * 用 WordPress 自带的 POMO 生成 .po / .mo 文件。
 *
 * 用法：php scripts/build-translations.php
 *
 * @package AlexBlair\AiFailoverConnector
 */

$root   = dirname( __DIR__ );
$wpRoot = dirname( $root, 3 );
$domain = 'alexblair-ai-failover-connector';

require_once $wpRoot . '/wp-includes/pomo/translations.php';
require_once $wpRoot . '/wp-includes/pomo/entry.php';
require_once $wpRoot . '/wp-includes/pomo/po.php';
require_once $wpRoot . '/wp-includes/pomo/mo.php';

$map      = array_merge( require $root . '/languages/strings.php', require $root . '/languages/strings-js.php' );
$locales  = array( 'zh_CN', 'zh_TW', 'en_US' );

foreach ( $locales as $locale ) {
	$header = "Project-Id-Version: {$domain} 2.4.0\n"
		. "Language: {$locale}\n"
		. "MIME-Version: 1.0\n"
		. "Content-Type: text/plain; charset=UTF-8\n"
		. "Content-Transfer-Encoding: 8bit\n"
		. "Plural-Forms: nplurals=2; plural=(n != 1);\n";

	$po = new PO();
	$po->add_entry( array( 'singular' => '', 'translations' => array( $header ) ) );
	$mo = new MO();
	$mo->add_entry( array( 'singular' => '', 'translations' => array( $header ) ) );

	foreach ( $map as $cn => $entry ) {
		$msgid = (string) $entry['en'];
		if ( 'en_US' === $locale ) {
			$msgstr = $msgid;
		} elseif ( 'zh_CN' === $locale ) {
			// 映射的键就是原始简体中文，即 zh_CN 译文。
			$msgstr = isset( $entry['zh_CN'] ) ? (string) $entry['zh_CN'] : (string) $cn;
		} else {
			$msgstr = (string) $entry['zh_TW'];
		}
		$po->add_entry( array( 'singular' => $msgid, 'translations' => array( $msgstr ) ) );
		$mo->add_entry( array( 'singular' => $msgid, 'translations' => array( $msgstr ) ) );
	}

	$po->export_to_file( $root . '/languages/' . $domain . '-' . $locale . '.po' );
	$mo->export_to_file( $root . '/languages/' . $domain . '-' . $locale . '.mo' );

	echo "generated {$locale}: ", count( $map ), " entries\n";
}
