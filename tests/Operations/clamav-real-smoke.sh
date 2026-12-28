#!/usr/bin/env bash
# Isolated loopback clamd and benign fixtures; never uses an existing host daemon.
set -Eeuo pipefail
umask 077
root="$(cd "$(dirname -- "$0")/../.." && pwd)"
php_bin="${PHP_BIN:-php}"
clamd_bin="${CLAMD_BIN:-clamd}"
for bin in "$php_bin" "$clamd_bin" sha256sum; do
  command -v "$bin" >/dev/null || { echo "$bin is required" >&2; exit 1; }
done
[[ -f "$root/vendor/autoload.php" ]] || { echo 'Run composer install first.' >&2; exit 1; }

tmp="$(mktemp -d /tmp/riwaj-clamd.XXXXXXXX)"
pid=''
cleanup() {
  if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi
  rm -rf -- "$tmp"
}
trap cleanup EXIT

mkdir "$tmp/definitions"
printf 'Riwaj Grand benign scan test fixture.\n' > "$tmp/clean.txt"
printf 'Riwaj Grand harmless local daemon signature fixture.\n' > "$tmp/signature.txt"
"$php_bin" -r 'echo substr(str_repeat("Harmless ordinary text for scanner limits.\n", 30000), 0, (int) $argv[1]);' 512000 > "$tmp/near-limit.txt"
"$php_bin" -r 'echo substr(str_repeat("Harmless ordinary text for scanner limits.\n", 30000), 0, (int) $argv[1]);' 532480 > "$tmp/above-engine-limit.txt"
"$php_bin" -r 'echo substr(str_repeat("Harmless ordinary text for scanner limits.\n", 30000), 0, (int) $argv[1]);' 1126400 > "$tmp/above-app-limit.txt"
hash="$(sha256sum "$tmp/signature.txt")"
printf '%s:%s:RiwajGrand.LocalSmoke\n' "${hash%% *}" "$(wc -c < "$tmp/signature.txt")" > "$tmp/definitions/riwaj.hsb"
port="$("$php_bin" -r '
$listener = stream_socket_server("tcp://127.0.0.1:0");
if ($listener === false) exit(1);
echo substr(strrchr(stream_socket_get_name($listener, false), ":"), 1);
')"
cat > "$tmp/clamd.conf" <<EOF
Foreground yes
TCPAddr 127.0.0.1
TCPSocket $port
DatabaseDirectory $tmp/definitions
HeuristicAlerts yes
AlertExceedsMax yes
MaxFileSize 512K
MaxScanSize 4M
StreamMaxLength 2M
EOF
"$clamd_bin" --config-file="$tmp/clamd.conf" > "$tmp/daemon.log" 2>&1 &
pid=$!
ready=false
for ((i=0; i<50; i++)); do
  kill -0 "$pid" 2>/dev/null || break
  if "$php_bin" -r '
$socket = @stream_socket_client("tcp://127.0.0.1:".$argv[1], $errno, $error, 0.2);
if (!$socket) exit(1);
stream_set_timeout($socket, 1);
fwrite($socket, "nPING\n");
exit(fgets($socket) === "PONG\n" ? 0 : 1);
' "$port"; then ready=true; break; fi
  sleep 0.2
done
if ! "$ready"; then cat "$tmp/daemon.log" >&2; exit 1; fi

cd "$root"
export RIWAJ_CLAMD_TEST_DIR="$tmp" RIWAJ_CLAMD_TEST_PORT="$port"
export APP_CONFIG_CACHE="$tmp/nonexistent-config.php" APP_ENV=testing
export DB_CONNECTION=sqlite DB_URL='' DB_DATABASE=:memory: LOG_CHANNEL=stderr
scan() {
  if ! "$php_bin" -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$dir = getenv("RIWAJ_CLAMD_TEST_DIR");
config([
    "services.clamav.enabled" => true,
    "services.clamav.fail_closed" => true,
    "services.clamav.mode" => "daemon",
    "services.clamav.host" => "127.0.0.1",
    "services.clamav.port" => (int) getenv("RIWAJ_CLAMD_TEST_PORT"),
    "services.clamav.quarantine_dir" => "$dir/quarantine",
    "services.clamav.max_file_size" => 1048576,
]);
$scan = $app->make(App\Services\ClamAvScannerService::class)->scan("$dir/".$argv[1]);
if ($scan["status"] !== $argv[2] || $scan["clean"] !== ($argv[2] === "CLEAN")) {
    fwrite(STDERR, "Expected {$argv[2]}, received ".$scan["status"].": ".$scan["message"].PHP_EOL);
    exit(1);
}
' "$1" "$2" 2> "$tmp/application.log"; then
    cat "$tmp/application.log" "$tmp/daemon.log" >&2
    exit 1
  fi
}

scan clean.txt CLEAN
scan near-limit.txt CLEAN
scan above-engine-limit.txt SCAN_INCOMPLETE
scan above-app-limit.txt SIZE_EXCEEDED
scan signature.txt INFECTED
shopt -s nullglob
quarantined=("$tmp/quarantine/"*.quarantine)
[[ "${#quarantined[@]}" -eq 1 ]]
cmp "$tmp/signature.txt" "${quarantined[0]}"
kill "$pid"
wait "$pid" || true
pid=''
scan clean.txt SCANNER_UNAVAILABLE
echo 'Real clamd smoke passed: accepted clean and near-limit files, rejected incomplete/oversized scans, quarantined matching fixture, rejected upload without daemon.'
