#!/usr/bin/env bash
#
# 构建 wordpress.org 提交用 zip（本脚本属于过程工具，不进提交包）。
#
# 用法（在任意目录）：
#   bash scripts/build-submission-zip.sh                    # 默认输出到 /tmp/opencode/<slug>-<version>.zip
#   bash scripts/build-submission-zip.sh /path/to/out.zip   # 指定输出路径
#
# 做三件事：
#   1) 校验 plugin.php Version 与 readme.txt Stable tag 一致；
#   2) 排除 tests/、scripts/、docs/、languages/strings*.php、.git 等不属于提交包的目录/文件；
#   3) 校验 ≤10 MB、plugin.php 与 readme.txt 在 zip 根目录、且排除项确实不在包内。
#
# 重要：以后插件新增文件或调整目录结构时，必须同步更新下面的 EXCLUDES 与结构校验，
#       否则脚本会"看似成功"却把不该发布的文件打进包里。
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="$(basename "$PLUGIN_DIR")"
PLUGIN_FILE="$PLUGIN_DIR/plugin.php"
README_FILE="$PLUGIN_DIR/readme.txt"

if [[ ! -f "$PLUGIN_FILE" || ! -f "$README_FILE" ]]; then
	echo "FAIL: 缺少 plugin.php 或 readme.txt，无法构建提交包。" >&2
	exit 1
fi

# 版本号必须从真实文件头读取；不一致时拒绝打包（PCP 会阻断提交）。
# 插件头注释带 " * " 前缀，readme 头在行首，两者都要兼容。
VERSION="$(grep -m1 -i -E '^[ \t*]*Version:' "$PLUGIN_FILE" | sed -E 's/.*:[[:space:]]*//' | tr -d '\r')"
STABLE="$(grep -m1 -i -E '^[ \t*]*Stable tag:' "$README_FILE" | sed -E 's/.*:[[:space:]]*//' | tr -d '\r')"

if [[ -z "$VERSION" || -z "$STABLE" ]]; then
	echo "FAIL: 无法从 plugin.php / readme.txt 读取版本号。" >&2
	exit 1
fi
if [[ "$VERSION" != "$STABLE" ]]; then
	echo "FAIL: Version ($VERSION) 与 Stable tag ($STABLE) 不一致，请先同步。" >&2
	exit 1
fi

OUTPUT="${1:-/tmp/opencode/${SLUG}-${VERSION}.zip}"
if [[ "$OUTPUT" != /* ]]; then
	OUTPUT="$(pwd)/$OUTPUT"
fi
mkdir -p "$(dirname "$OUTPUT")"
rm -f "$OUTPUT"

PARENT_DIR="$(dirname "$PLUGIN_DIR")"

# 排除清单：新增构建产物或临时目录时在这里追加。
EXCLUDES=(
	"${SLUG}/tests/*"
	"${SLUG}/scripts/*"
	"${SLUG}/docs/*"
	"${SLUG}/.wordpress-org-assets/*"
	"${SLUG}/languages/strings*.php"
	"${SLUG}/.git/*"
	"${SLUG}/.gitignore"
	"${SLUG}/.pcpignore"
	"${SLUG}/README-zh_CN.md"
	"${SLUG}/.DS_Store"
	"${SLUG}/*.zip"
)

echo "== 打包 ${SLUG} ${VERSION} =="
echo "   输出: ${OUTPUT}"
echo "   排除: tests/ scripts/ docs/ .wordpress-org-assets/ languages/strings*.php .git/"

(
	cd "$PARENT_DIR"
	zip -q -r -9 "$OUTPUT" "$SLUG" -x "${EXCLUDES[@]}"
)

if [[ ! -s "$OUTPUT" ]]; then
	echo "FAIL: zip 未生成或为空。" >&2
	exit 1
fi

# 大小上限：10 MiB（wordpress.org FAQ）。
if SIZE="$(stat -c %s "$OUTPUT" 2>/dev/null || stat -f %z "$OUTPUT")"; then
	MAX=$((10 * 1024 * 1024))
	if (( SIZE > MAX )); then
		echo "FAIL: 包体 $(( SIZE / 1024 )) KiB 超过 10 MiB 上限。" >&2
		rm -f "$OUTPUT"
		exit 1
	fi
fi

# 结构校验：主文件与 readme 必须在 zip 内的插件根目录下。
LISTING="$(unzip -Z1 "$OUTPUT")"
for required in "${SLUG}/plugin.php" "${SLUG}/readme.txt"; do
	if ! grep -Fxq "$required" <<<"$LISTING"; then
		echo "FAIL: zip 内缺少 $required（主文件与 readme 必须在根目录）。" >&2
		rm -f "$OUTPUT"
		exit 1
	fi
done

# 排除项复核：若这些路径出现在包里，说明排除规则失效。
if grep -E -q "^${SLUG}/(tests|scripts|docs|\.wordpress-org-assets)/|^${SLUG}/languages/strings|^${SLUG}/README-zh_CN\.md" <<<"$LISTING"; then
	echo "FAIL: 排除目录/文件仍出现在 zip 内，请检查 EXCLUDES。" >&2
	rm -f "$OUTPUT"
	exit 1
fi

echo "OK: $(basename "$OUTPUT")  ${SIZE:-?} bytes ($(( ${SIZE:-0} / 1024 )) KiB)"
echo "复核 PCP（可选）："
echo "  wp --allow-root plugin check ${SLUG} --require=/tmp/opencode/plugin-check/plugin-check/cli.php --exclude-directories=scripts,tests,docs --format=table"
