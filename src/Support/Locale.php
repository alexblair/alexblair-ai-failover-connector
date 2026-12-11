<?php

/**
 * 插件界面语言：默认跟随 WordPress，可由用户在插件设置里覆盖。
 *
 * 语言文件位于 languages/<textdomain>-<locale>.mo，源文件为英文，
 * 由 scripts/build-translations.php 从 languages/strings.php 生成。
 *
 * @since 1.8.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 语言处理（全部静态方法）。
 */
final class Locale {

	/** 用户覆盖选项；空字符串表示跟随 WordPress。 */
	public const OPTION = 'alexblair_ai_failover_locale';

	/** 文本域，与插件头 Text Domain 一致。 */
	public const DOMAIN = 'alexblair-ai-failover-connector';

	/** 支持的语种。 */
	public const SUPPORTED = array( 'zh_CN', 'zh_TW', 'en_US' );

	/**
	 * 把用户输入规范化为支持的语种代码（大小写不敏感）。
	 *
	 * 不能用 sanitize_key()：它会把 en_US / zh_TW 全转成小写，之后再与
	 * SUPPORTED 做严格比较必然失败，导致保存后永远退回「跟随 WordPress」。
	 * 这里只按白名单做大小写不敏感匹配，命中则返回规范写法，否则返回空字符串。
	 * 不调用 WP 函数，便于 tests/locale.php 离线测试。
	 *
	 * @param string $value 用户输入。
	 * @return string 规范语种代码或空字符串。
	 */
	public static function normalize( string $value ): string {
		$value = trim( $value );
		foreach ( self::SUPPORTED as $locale ) {
			if ( 0 === strcasecmp( $value, $locale ) ) {
				return $locale;
			}
		}

		return '';
	}

	/**
	 * 用户选择的覆盖值，未选择返回空字符串。
	 *
	 * @return string 覆盖值或空字符串。
	 */
	public static function override(): string {
		$value = get_option( self::OPTION, '' );

		return is_string( $value ) ? self::normalize( $value ) : '';
	}

	/**
	 * 当前实际使用的语种。
	 *
	 * @return string 语种代码。
	 */
	public static function active(): string {
		$override = self::override();
		if ( '' !== $override ) {
			return $override;
		}

		$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : (string) get_locale();

		return in_array( $locale, self::SUPPORTED, true ) ? $locale : 'en_US';
	}

	/**
	 * 加载对应语种的翻译文件。
	 *
	 * 在 plugins_loaded 里调用；文件名按用户覆盖后的语种选择，但注册译文时
	 * **不要**给 load_textdomain() 传第三个 locale 参数。WP 6.5+ 的翻译控制器
	 * 以 locale 为键保存已加载文件，而 WP_Translations 翻译时不传 locale，
	 * 用的是控制器当前 locale。若这里传入 zh_TW/en_US，随后核心的
	 * load_default_textdomain()（wp-settings.php）会把当前 locale 改回站点语种，
	 * 本域译文就再也查不到，界面退回英文原文。
	 * 不传该参数时，WP 用 determine_locale() 同时完成注册与查询，覆盖才能真正生效。
	 *
	 * @return void
	 */
	public static function load(): void {
		$mofile = dirname( __DIR__, 2 ) . '/languages/' . self::DOMAIN . '-' . self::active() . '.mo';

		if ( is_file( $mofile ) && function_exists( 'load_textdomain' ) ) {
			load_textdomain( self::DOMAIN, $mofile );
		}
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
