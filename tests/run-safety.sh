#!/usr/bin/env bash
#
# 并行对冲安全验证（全部脚本化，无人工步骤，不访问真实 API）。
#
# 用法（插件目录）：
#   bash tests/run-safety.sh
#
# 1) 静态扫描：禁止 curl_multi / Requests::request_multiple 等绕过 WP HTTP 栈的 API
# 2) 单元测试：hedge_timeout 夹紧、首候选超时、后续候选恢复账号超时
# 3) 运行时集成测试：慢账号超时后顺序切换，两次请求都经过 pre_http_request
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "== 1/3 static safety scan =="
php "${PLUGIN_DIR}/tests/hedge-safety.php"

echo "== 2/3 unit tests =="
php "${PLUGIN_DIR}/tests/pool.php"

echo "== 3/3 runtime integration =="
bash "${PLUGIN_DIR}/tests/run-integration.sh"

echo
echo "SAFETY_OK: parallel hedge remains disabled; sequential timeout hedge verified."
