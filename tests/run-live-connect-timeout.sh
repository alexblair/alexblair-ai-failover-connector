#!/usr/bin/env bash
#
# 真实环境连接超时验证：只发 1 次请求，结束后还原所有 option。
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SITE_DIR="$(cd "${PLUGIN_DIR}/../../.." && pwd)"

if ! command -v wp >/dev/null 2>&1; then
	echo "FAIL: wp-cli not found in PATH." >&2
	exit 1
fi

exec wp --allow-root --path="${SITE_DIR}" eval-file "${PLUGIN_DIR}/tests/live-connect-timeout.php"
