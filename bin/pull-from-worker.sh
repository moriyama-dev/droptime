#!/usr/bin/env bash
#
# 常時起動 VM（大会データの正）から、開発用 VM へ大会データと var/ の状態を引き戻す。
# 開発用 VM は必要なときだけ起動するので、起動したら最初にこれを動かして最新にする。
# deploy/dreamhost/deploy.sh も、反映の前にこれを動かす（見張りが新しい選手の名前も見られるように）。
#
#   bin/pull-from-worker.sh
#
# 環境変数:
#   WORKER_SSH  常時起動 VM への ssh の接続先（~/.ssh/config の Host 名）。既定 droptime-worker
#   WORKER_DIR  常時起動 VM のアプリの置き場所。既定 droptime（ホーム直下）
#   WORKER_PHP  常時起動 VM で PHP を動かすコマンド。既定 deploy/worker/run php（Docker のコンテナの中。2026-12-13 から）
#
# 運ぶのは大会データの表（src/Db/DataTables.php の MEET_DATA）と、取得の状態・原本・出典の証拠だけ。
# 開発用 VM の利用者のデータ（USER_DATA）には触らない。
#
set -euo pipefail
cd "$(dirname "$0")/.."

WORKER_SSH="${WORKER_SSH:-droptime-worker}"
WORKER_DIR="${WORKER_DIR:-droptime}"
WORKER_PHP="${WORKER_PHP:-deploy/worker/run php}"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

echo "常時起動 VM（$WORKER_SSH）から大会データを引き戻します"
ssh "$WORKER_SSH" "cd $WORKER_DIR && $WORKER_PHP -d memory_limit=1024M bin/transfer-data.php export var/backups/pull.json.gz >/dev/null"
scp -q "$WORKER_SSH:$WORKER_DIR/var/backups/pull.json.gz" "$TMP/data.json.gz"
ssh "$WORKER_SSH" "rm -f $WORKER_DIR/var/backups/pull.json.gz"
php -d memory_limit=1024M bin/transfer-data.php import "$TMP/data.json.gz" --replace

for dir in fetch manual evidence; do
  rsync -az "$WORKER_SSH:$WORKER_DIR/var/$dir/" "var/$dir/"
done

echo "引き戻しました"
