#!/usr/bin/env bash
#
# 多账号路由的离线集成测试：真实 WordPress + 本地 mock provider。
#
# 用法（插件目录）：
#   bash tests/run-integration.sh
#
# 不需要真实 Key，不会连接任何外部 AI 服务；结束后恢复站点原有 option。
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SITE_DIR="$(cd "${PLUGIN_DIR}/../../.." && pwd)"
STATE_DIR="/tmp/opencode"
STATE_FILE="${STATE_DIR}/alexblair_ai_failover_mock_$$.json"
LOG_FILE="${STATE_DIR}/alexblair_ai_failover_mock_$$.log"
SLOW_LOG_FILE="${STATE_DIR}/alexblair_ai_failover_mock_slow_$$.log"

mkdir -p "${STATE_DIR}"
rm -f "${STATE_FILE}" "${LOG_FILE}" "${SLOW_LOG_FILE}"

if ! command -v wp >/dev/null 2>&1; then
	echo "FAIL: wp-cli not found in PATH." >&2
	exit 1
fi
if ! command -v php >/dev/null 2>&1; then
	echo "FAIL: php not found in PATH." >&2
	exit 1
fi

alloc_port() {
	php -r '
$s = @stream_socket_server("tcp://127.0.0.1:0", $errno, $errstr);
if (!$s) { fwrite(STDERR, "could not allocate a port\n"); exit(1); }
$name = stream_socket_get_name($s, false);
$port = (int) substr(strrchr($name, ":"), 1);
fclose($s);
echo $port;
'
}

PORT="$(alloc_port)"
SLOW_PORT="$(alloc_port)"
BASE="http://127.0.0.1:${PORT}"
SLOW_BASE="http://127.0.0.1:${SLOW_PORT}"

AB_OAIC_MOCK_STATE="${STATE_FILE}" php -S "127.0.0.1:${PORT}" "${PLUGIN_DIR}/tests/mock-provider.php" >"${LOG_FILE}" 2>&1 &
MOCK_PID=$!
php -S "127.0.0.1:${SLOW_PORT}" "${PLUGIN_DIR}/tests/mock-slow-provider.php" >"${SLOW_LOG_FILE}" 2>&1 &
SLOW_PID=$!

cleanup() {
	kill "${MOCK_PID}" "${SLOW_PID}" 2>/dev/null || true
	wait "${MOCK_PID}" 2>/dev/null || true
	wait "${SLOW_PID}" 2>/dev/null || true
	rm -f "${STATE_FILE}" "${LOG_FILE}" "${SLOW_LOG_FILE}"
}
trap cleanup EXIT

ready=0
for _ in $(seq 1 50); do
	if php -r 'exit(@file_get_contents($argv[1]) === false ? 1 : 0);' -- "${BASE}/__health" >/dev/null 2>&1 \
		&& php -r 'exit(@file_get_contents($argv[1]) === false ? 1 : 0);' -- "${SLOW_BASE}/__health" >/dev/null 2>&1; then
		ready=1
		break
	fi
	sleep 0.1
done

if [ "${ready}" -ne 1 ]; then
	echo "FAIL: mock provider did not start. Log:" >&2
	cat "${LOG_FILE}" >&2 || true
	cat "${SLOW_LOG_FILE}" >&2 || true
	exit 1
fi

set +e
AB_OAIC_MOCK_URL="${BASE}" AB_OAIC_MOCK_SLOW_URL="${SLOW_BASE}" wp --allow-root --path="${SITE_DIR}" eval-file "${PLUGIN_DIR}/tests/pool-integration.php"
CODE=$?
set -e

if [ "${CODE}" -ne 0 ]; then
	echo "--- mock provider log ---" >&2
	cat "${LOG_FILE}" >&2 || true
	cat "${SLOW_LOG_FILE}" >&2 || true
	exit "${CODE}"
fi

exit 0
