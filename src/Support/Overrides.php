<?php

/**
 * 人工修正项的识别、保存与合并。
 *
 * 历史 bug：检测 AJAX 与元数据目录都把存储里的全部字段无条件覆盖回新探测结果，
 * 导致后来才加入 saveModels() 的字段（如 output_modalities）永远保留旧值，
 * 用户看到「所有模型能力一样 / 重新检测没变化」。
 *
 * 解决方案：存储里只记「显式人工修正」的字段（user_overrides），而不是整份记录。
 * 重新检测时把这份白名单合并到全新探测结果上 —— 未被人工改过的字段一律刷新。
 *
 * @since 1.3.0
 *
 * @package AlexBlair\AiFailoverConnector\Support
 */

declare(strict_types=1);

namespace AlexBlair\AiFailoverConnector\Support;

/**
 * 人工修正项处理器（全部静态方法，无状态）。
 */
final class Overrides {

	/** 存储里承载人工修正的字段名。 */
	public const FIELD = 'user_overrides';

	/**
	 * 设置页真正可编辑的字段。
	 *
	 * flags / model_type / supports_* 等派生字段没有表单控件，必须始终跟随探测结果，
	 * 不能被误当成人工修正而永久固定（这正是旧实现「字段一直不刷新」的根源之一）。
	 * enabled 虽是复选框，但没有对应的上游值，因此永远算人工项。
	 */
	private const FIELDS = array(
		'name',
		'capabilities',
		'context_window',
		'max_output',
		'enabled',
		'input_modalities',
		'output_modalities',
		'supports_tools',
	);

	/**
	 * 把存储中的人工修正合并到一份全新探测结果上。
	 *
	 * @param array<string,mixed> $fresh  全新的探测记录。
	 * @param array<string,mixed> $stored 存储中的旧记录。
	 * @return array<string,mixed> 合并后的记录。
	 */
	public static function apply( array $fresh, array $stored ): array {
		$user = isset( $stored[ self::FIELD ] ) && is_array( $stored[ self::FIELD ] ) ? $stored[ self::FIELD ] : array();

		foreach ( self::FIELDS as $field ) {
			// 启用状态是纯用户选择，没有上游字段可比；旧数据没有 user_overrides 时也要保留。
			if ( 'enabled' === $field ) {
				if ( array_key_exists( 'enabled', $stored ) ) {
					$fresh['enabled'] = $stored['enabled'];
				}
				continue;
			}
			if ( array_key_exists( $field, $user ) ) {
				$fresh[ $field ] = self::cleanList( $user[ $field ] );
			}
		}

		return $fresh;
	}

	/**
	 * 从一条（可能已被用户编辑的）记录中算出显式人工修正集。
	 *
	 * 基线来自记录自带的 raw 原始响应：凡是与基线不同的字段即视为用户改过。
	 * 没有 raw 时无法判定，只能保守地认为没有人工修正（让新探测生效）。
	 *
	 * @param array<string,mixed> $record 当前记录（含 raw）。
	 * @return array<string,mixed> 仅含人工修正字段的数组。
	 */
	public static function detect( array $record ): array {
		$raw      = isset( $record['raw'] ) && is_array( $record['raw'] ) ? $record['raw'] : null;
		$baseline = null !== $raw ? ModelInspector::inspect( $raw ) : array();
		$user     = array();

		foreach ( self::FIELDS as $field ) {
			if ( ! array_key_exists( $field, $record ) ) {
				continue;
			}
			// 模态复选框会附带 value="" 的隐藏项，先清掉，否则每次保存都被误判为人工修改。
			$value = self::cleanList( $record[ $field ] );
			// 启用状态没有对应的上游字段，用户每次勾选/取消都是显式修正。
			if ( 'enabled' === $field ) {
				$user[ $field ] = $value;
				continue;
			}
			if ( ! array_key_exists( $field, $baseline ) || ! self::equal( $value, $baseline[ $field ] ) ) {
				$user[ $field ] = $value;
			}
		}

		return $user;
	}

	/**
	 * 清掉列表里的空字符串（复选框隐藏项）。
	 *
	 * @param mixed $value 值。
	 * @return mixed 清洗后的值。
	 */
	private static function cleanList( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$result = array();
		foreach ( $value as $key => $item ) {
			if ( is_string( $item ) && '' === $item ) {
				continue;
			}
			$result[ $key ] = $item;
		}

		return $result;
	}

	/**
	 * 规范化比较值：列表排序后比较，避免顺序差异被误判为用户修改。
	 *
	 * @param mixed $a 值 A。
	 * @param mixed $b 值 B。
	 * @return bool 相同返回 true。
	 */
	private static function equal( $a, $b ): bool {
		return self::canonical( $a ) === self::canonical( $b );
	}

	/**
	 * 把值转成可严格比较的规范形式。
	 *
	 * @param mixed $value 任意值。
	 * @return mixed 规范形式。
	 */
	private static function canonical( $value ) {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : $value;
		}

		$out = array();
		foreach ( $value as $key => $item ) {
			$out[ $key ] = self::canonical( $item );
		}
		if ( array_is_list( $value ) ) {
			sort( $out );
		}

		return $out;
	}

	/**
	 * 禁止实例化。
	 */
	private function __construct() {
	}
}
