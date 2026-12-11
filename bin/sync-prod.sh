#!/usr/bin/env bash
#
# 大会データが変わったら、本番（DreamHost）へ自動で運ぶ。常時起動 VM の cron から 10 分ごとに呼ぶ。
#
#   bin/sync-prod.sh            変わっていれば運ぶ（変わっていなければ何もしない）
#   bin/sync-prod.sh --force    変わっていなくても運ぶ
#
# 大会データの正は常時起動 VM（2026-12-11 から。それまでは開発用 VM）。取得・取り込みはそこで行い、本番はその写しになる
# （本番の管理画面には取り込み・統合を置かない。本番で変えても次の同期で戻るため）。開発用 VM からは動かさない。
# 取得の結果とログも、取得が終わるたびに本番へ写す（管理画面の「記録の自動取得」に出る）。
# 運ぶ前に本番の DB をバックアップする（bin/backup.php・7 世代）。
# コードは運ばない（コードの反映は deploy/dreamhost/deploy.sh）。
#
# ログ: var/logs/sync-prod.log（時刻はトロント時間）
#
set -euo pipefail
cd "$(dirname "$0")/.."

DH_SSH="${DH_SSH:-droptime-prod}"
DH_DIR="${DH_DIR:-droptime.takumi.ca}"
DH_PHP="${DH_PHP:-php}"
STATE=var/sync
LOG=var/logs/sync-prod.log
mkdir -p "$STATE" var/logs

log() { echo "$(TZ=America/Toronto date '+%Y-%m-%d %H:%M:%S %Z') $*" >> "$LOG"; }

# 二重起動しない
exec 9> "$STATE/lock"
flock -n 9 || exit 0

# 「最新の記録を取得」が動いている最中は、途中の状態を運ばないよう次の回に回す
if [ -e var/fetch/run.lock ] && ! flock -n var/fetch/run.lock true; then
  exit 0
fi

# 取得の結果とログ（var/fetch/status.json・last.log）を本番へ写す。本番の管理画面の「記録の自動取得」に出る。
# 大会データが変わっていなくても、取得が終わるたびに写す（常時起動 VM が動いていることを携帯から確かめられるように）。
# cron の取得はログを var/logs/fetch-cron.log に足していくので、その最後の回だけを切り出して last.log として写す。
if [ -f var/fetch/status.json ] && [ var/fetch/status.json -nt "$STATE/fetch-status.sent" ]; then
  OUT="$STATE/fetch-out"
  mkdir -p "$OUT"
  cp var/fetch/status.json "$OUT/status.json"
  if [ -f var/logs/fetch-cron.log ]; then
    tail -n 3000 var/logs/fetch-cron.log | awk '/最新の記録の取得を始めます/ { n = NR } { line[NR] = $0 } END { for (i = n; i <= NR; i++) print line[i] }' > "$OUT/last.log"
  else
    cp var/fetch/last.log "$OUT/last.log" 2>/dev/null || : > "$OUT/last.log"
  fi
  if rsync -a "$OUT/status.json" "$OUT/last.log" "$DH_SSH:$DH_DIR/var/fetch/" >> "$LOG" 2>&1; then
    touch "$STATE/fetch-status.sent"
  else
    log "取得の結果を本番へ写せませんでした。次の回にやり直します"
  fi
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

php bin/transfer-data.php export "$TMP/data.json.gz" > /dev/null

# 書き出した日時を除いた中身と、出典の証拠の台帳で、変わったかを判定する
HASH="$(php -d memory_limit=1024M -r '
  $d = json_decode(gzdecode(file_get_contents($argv[1])), true);
  $ledger = is_file($argv[2]) ? hash_file("sha256", $argv[2]) : "";
  echo hash("sha256", json_encode([$d["tables"], $d["upsert"] ?? []]) . $ledger);
' "$TMP/data.json.gz" var/evidence/ledger.jsonl)"

if [ "${1:-}" != "--force" ] && [ -f "$STATE/last.sha256" ] && [ "$(cat "$STATE/last.sha256")" = "$HASH" ]; then
  exit 0
fi

log "VM の大会データが変わったので本番へ運びます"

if ! {
  ssh "$DH_SSH" "cd $DH_DIR && $DH_PHP bin/backup.php" > /dev/null &&
  rsync -az var/evidence/ "$DH_SSH:$DH_DIR/var/evidence/" &&
  scp -q "$TMP/data.json.gz" "$DH_SSH:$DH_DIR/var/backups/transfer.json.gz" &&
  ssh "$DH_SSH" "cd $DH_DIR && $DH_PHP -d memory_limit=1024M bin/transfer-data.php import var/backups/transfer.json.gz --replace && rm var/backups/transfer.json.gz"
} >> "$LOG" 2>&1; then
  log "失敗しました。次の回にやり直します"
  exit 1
fi

echo "$HASH" > "$STATE/last.sha256"
log "本番へ運びました"
