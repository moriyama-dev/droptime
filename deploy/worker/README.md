# 常時起動 VM の DropTime（Docker）

常時起動 VM（ssh の Host 名 `droptime-worker`）は、大会データの正を持ち、取得・同期を cron で動かす。
2026-12-13 から、PHP・Chrome・MySQL は OS に入れず、このフォルダの Docker のコンテナで動かす
（OS の更新で PHP が消え、大会の最中に取得が止まったため）。

| コンテナ | 中身 |
|---|---|
| `app` | Debian trixie・PHP 8.4・Chromium・pdftotext・ssh・rsync。コードと `var/` は VM の `~/droptime` を同じパスで見せる |
| `db` | MySQL 8.4。データは Docker のボリューム `droptime-worker_mysql` |

- 秘密（DB のパスワード）は、リポジトリの外の `~/.config/droptime-worker/db.env` に置く（`MYSQL_PASSWORD`・`MYSQL_ROOT_PASSWORD`）。
  `config/config.php` の `db` は `host => 'db'`・`port => 3306`・`user => 'droptime'` と、同じパスワード。
- 本番（DreamHost）への ssh は、VM の `~/.ssh` を読むだけで見せる。
- docker は sudo で使う（利用者を docker グループに入れない）。

## 使い方（常時起動 VM で）

```bash
cd ~/droptime
deploy/worker/up                              # 作る・起動する（git pull のあと。Dockerfile が変わっていなければ一瞬）
deploy/worker/run php bin/fetch-latest.php    # コンテナの中で動かす
deploy/worker/run bin/sync-prod.sh
deploy/worker/run php bin/test.php
```

## cron（常時起動 VM の利用者 yoshi の crontab）

```
*/10 * * * * /home/yoshi/droptime/deploy/worker/run bin/sync-prod.sh >/dev/null 2>&1 # droptime-sync-prod
5 * * * * h=$(TZ=America/Toronto date +\%H); [ "$h" -ge 7 ] && [ "$h" -le 21 ] && cd /home/yoshi/droptime && deploy/worker/run php -d memory_limit=1024M bin/fetch-latest.php >> var/logs/fetch-cron.log 2>&1 # droptime-fetch
30 4 * * * /home/yoshi/droptime/deploy/worker/run bin/backup-worker-files.sh >/dev/null 2>&1 # droptime-backup-files
*/5 7-21 * * * cd /home/yoshi/droptime && deploy/worker/run php bin/live-progress.php --host-live >/dev/null 2>&1 # droptime-live-host
2-59/10 7-21 * * * cd /home/yoshi/droptime && deploy/worker/run php -d memory_limit=1024M bin/fetch-latest.php --host-live >> var/logs/fetch-cron.log 2>&1; deploy/worker/run bin/sync-prod.sh >/dev/null 2>&1 # droptime-fetch-host-live
```

## 困ったとき

- `deploy/worker/run` が失敗する → `sudo docker ps` でコンテナが動いているか。止まっていれば `deploy/worker/up`。
- DB のバックアップは本番が正（本番の cron「# droptime-backup-daily」）。VM の DB が壊れたら、
  コンテナの DB を空にして、本番の `bin/transfer-data.php export` の写しを `import --replace` で戻す。
