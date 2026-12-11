#!/usr/bin/env bash
#
# 常時起動 VM にしか無いファイルを、毎日 1 回本番（DreamHost）へ写して残す。常時起動 VM の cron「# droptime-backup-files」から呼ぶ。
#
#   bin/backup-worker-files.sh
#
# 写すもの（大会データの DB は本番にも同じものがあり、本番の毎日のバックアップ「# droptime-backup-daily」に入る）:
#   var/manual   取得した大会の原本（速報サイトのページ・PDF）と、手入力の JSON
#   var/uploads  取り込んだファイルの原本
#   var/fetch    どの大会をどこまで見たかの状態
# 出典の証拠（var/evidence）は同期（bin/sync-prod.sh）が毎回運ぶので、ここでは写さない。
#
# 写す先は本番の var/backups/worker/（Web から届かない。公開しているのは public/ だけ）。
# 常時起動 VM で消したファイルも本番では消さない（--delete を付けない）。誤って消したときに戻せるように。
#
# ログ: var/logs/backup-files.log（時刻はトロント時間）
#
set -euo pipefail
cd "$(dirname "$0")/.."

DH_SSH="${DH_SSH:-droptime-prod}"
DH_DIR="${DH_DIR:-droptime.takumi.ca}"
LOG=var/logs/backup-files.log
mkdir -p var/logs

log() { echo "$(TZ=America/Toronto date '+%Y-%m-%d %H:%M:%S %Z') $*" >> "$LOG"; }

if ! {
  ssh "$DH_SSH" "mkdir -p $DH_DIR/var/backups/worker && chmod 700 $DH_DIR/var/backups/worker" &&
  rsync -a --chmod=Du=rwx,Dgo=,Fu=rw,Fgo= var/manual var/uploads var/fetch "$DH_SSH:$DH_DIR/var/backups/worker/"
} >> "$LOG" 2>&1; then
  log "失敗しました。明日もう一度写します"
  exit 1
fi

log "本番へ写しました"
