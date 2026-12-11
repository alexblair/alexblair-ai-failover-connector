#!/usr/bin/env bash
#
# 真实环境故障转移测试：真账号 + 假账号。
#
# 用法（插件目录）：
#   bash tests/run-live-failover.sh
#
# 会发起一次真实的 AI 请求（很小），并在结束后恢复 model_pins / 健康状态。
# 需要站点已经有真实 Key；不会打印任何 Key。
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SITE_DIR="$(cd "${PLUGIN_DIR}/../../.." && pwd)"

if ! command -v wp >/dev/null 2>&1; then
	echo "FAIL: wp-cli not found in PATH." >&2
	exit 1
fi

exec wp --allow-root --path="${SITE_DIR}" eval-file "${PLUGIN_DIR}/tests/live-failover.php"
