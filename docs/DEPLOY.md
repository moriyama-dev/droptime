# 本番デプロイ（DreamHost 共有ホスティング）

対象は DreamHost の共有ホスティング。root 権限・常駐プロセス・Docker は使えない前提。
以下 `~/droptime` にアプリ本体を置くものとして書く。パスは読み替えてよい。

## 0. 事前に決めること

- 公開するドメイン（例: `swim.example.com`）
- 保護者用の合言葉と、管理用の合言葉（**必ず別の文字列**）

## 1. パネルでの設定

1. **PHP バージョン**: ドメインの設定で **PHP 8.2** を選ぶ
2. **HTTPS**: Let's Encrypt を有効にする（Cookie が `Secure` なので HTTPS 必須）
3. **Web ディレクトリ**: `~/droptime/public` に向ける。
   変更できない場合は `public/` の中身をドキュメントルートに置き、
   `.htaccess` 先頭の `SetEnv DROPTIME_ROOT /home/USER/droptime` を有効にする
4. **MySQL**: パネルで DB とユーザーを作る（例: DB `droptime_prod`）。
   ホスト名はパネルに表示されるもの（`mysql.example.com` 形式）を使う

## 2. コードを置く

```bash
# 手元から（.git や var の中身は送らない）
rsync -av --exclude '.git' --exclude 'var/*' --exclude 'config/config.php' \
      ./ USER@server:~/droptime/
ssh USER@server 'mkdir -p ~/droptime/var/{uploads,logs,backups}'
```

`var/` 以下 3 ディレクトリには `.htaccess`（`Require all denied`）と
`.gitignore` が必要。rsync で送られなかった場合はリポジトリからコピーする。

## 3. 設定ファイル

```bash
cp config/config.example.php config/config.php
```

本番で必ず変える値:

| キー | 値 |
|---|---|
| `app.env` | `prod` |
| `auth.password_hash` | `php bin/hash-password.php` で**本番用の新しい合言葉**から生成 |
| `auth.admin_password_hash` | 同上（別の合言葉で） |
| `db.*` | パネルで作った DB の接続情報（`db.host` はパネル表示のホスト名） |
| `security.cookie_secure` | `true` |
| `tools.pdftotext` | `/usr/bin/pdftotext`（`which pdftotext` で確認） |
| `tools.mysqldump` | `which mysqldump` の結果。無ければそのままでよい |

合言葉の平文はリポジトリやサーバーのファイルに残さず、`config.php` にはハッシュだけを書くこと。

## 4. スキーマ構築と点検

開発のデータは持ち込まない。マイグレーションで空から作る。

```bash
cd ~/droptime
php bin/migrate.php --status
php bin/migrate.php
php bin/check-prod.php     # 全項目 OK になるまで公開しない
```

## 5. 動作確認（ブラウザ）

1. `https://ドメイン/` → ログイン画面へリダイレクトされる
2. ログイン画面の HTML に `noindex` がある（表示 → ソースを表示）
3. `https://ドメイン/robots.txt` → `Disallow: /`
4. `https://ドメイン/config/config.php` → 404 か 403（**200 になったら公開を止めて構成を見直す**）
5. `https://ドメイン/var/logs/` → 403
6. 合言葉でログイン → 空のトップが出る
7. `/admin` → 管理の合言葉 → 管理画面のトップと「記録の自動取得」が出る

## 6. バックアップ

データの保存の中心は本番（DreamHost）に置く（2026-12-11 Yoshi の方針）。置き場所はどれも `var/backups/` の下で、
Web から届かない（公開しているのは `public/` だけ）。ファイルは本人だけが読める権限（0600）。

| 何を | どこへ | いつ・何世代 | 誰が |
|---|---|---|---|
| 本番の DB 全部（大会データ＋利用者のデータ） | 本番 `var/backups/daily/` | 毎日 1 時（太平洋時間＝トロント 4 時）・30 世代 | 本番の cron「# droptime-backup-daily」 |
| 本番の DB 全部 | 本番 `var/backups/` | 同期・反映の直前・7 世代 | `bin/sync-prod.sh`・`deploy.sh` |
| 常時起動 VM にしか無いファイル（原本・取り込んだファイル・取得の状態） | 本番 `var/backups/worker/` | 毎日 4 時半（トロント）・消さずに足していく | 常時起動 VM の cron「# droptime-backup-files」（`bin/backup-worker-files.sh`） |

```bash
# 本番の cron（crontab -e。DreamHost の cron は太平洋時間）
0 1 * * * cd /home/droptime/droptime.takumi.ca && /usr/bin/php bin/backup.php --dir=var/backups/daily --keep=30 >> var/logs/backup-daily.log 2>&1 # droptime-backup-daily
# 常時起動 VM の cron（トロント時間）
30 4 * * * /home/yoshi/droptime/deploy/worker/run bin/backup-worker-files.sh >/dev/null 2>&1 # droptime-backup-files
```

- 常時起動 VM の DB は本番の大会データと同じもの（同期で運ぶ）なので、本番の毎日のバックアップに含まれる
- `mysqldump` が無いサーバーでは `php bin/backup.php --php` に変える

月に 1 回は `var/backups/` の最新ファイルを手元にもダウンロードしておく
（サーバーごと消える事故に備える。子供の名前を含むので保管場所には注意）。

## 7. 更新のデプロイ（`deploy/dreamhost/deploy.sh`）

手順 2〜4 と更新はスクリプトにまとめてある。既定は下見で、何も変えない。

```bash
DH_SSH=USER@server deploy/dreamhost/deploy.sh                 # 下見（rsync --dry-run）
DH_SSH=USER@server deploy/dreamhost/deploy.sh --apply         # 反映
DH_SSH=USER@server deploy/dreamhost/deploy.sh --apply --data  # 初回のみ: 大会データも運ぶ
```

やること: 手元のテスト → 本番 DB のバックアップ → コードの rsync（`config.php` と
`var/` の中身は送らない・本番側のそれらは消さない）→ **出典の証拠 `var/evidence` の送付**
（本番では Chrome が動かず撮れないため）→ マイグレーション →（`--data` のとき）大会データ →
`check-prod`。`DH_DIR`（既定 `droptime`）・`DH_PHP`（既定 `php`）で置き場所と PHP を変えられる。

### 大会データを運ぶ（`--data`）

手順 4 では「開発のデータは持ち込まない」としていたが、開発環境で取り込み・確認・統合の
判定まで済ませた大会データは、`bin/transfer-data.php` で本番へ運べる。運ぶのは公開情報から
作った表（チーム・選手・大会・種目・エントリー・結果・スプリット・統合の判定）だけで、
ログイン・セッション・お気に入り・取り込み履歴は運ばない。本番に大会が 1 件でもあると
止まる（入れ替えるときは `--data-replace`。先にバックアップが取られる）。

- マイグレーションは追記のみ（適用済みファイルは編集しない）
- 更新前に `php bin/backup.php` を一度回しておくと巻き戻せる

### 大会データの自動同期（`bin/sync-prod.sh`）

**常時起動 VM**（ssh の Host 名 `droptime-worker`）の cron から 10 分ごとに動き、大会データ（と出典の証拠）が変わっていれば、
本番の DB をバックアップしてから `transfer-data.php import --replace` で入れ替える。変わっていなければ何もしない。
ログは `var/logs/sync-prod.log`。大会データの正は常時起動 VM なので、本番の管理画面には取り込み・取得の開始・選手の統合を置かない
（2026-12-11 に外した。本番で変えても次の同期で戻るため）。取得の結果とログ（`var/fetch/status.json`・`last.log`）は、
取得が終わるたびに同期が本番へ写し、管理画面の「記録の自動取得」に出る。
2026-12-11 までは開発用 VM で動いていた。開発用 VM は必要なときだけ起動するため、移した（開発用 VM の cron は止めてある）。

```bash
ssh droptime-worker 'crontab -l | grep droptime'                 # 登録の確認
ssh droptime-worker 'cd droptime && bin/sync-prod.sh --force'    # 今すぐ運ぶ
bin/pull-from-worker.sh                                         # 開発用 VM へ最新のデータを引き戻す
```

常時起動 VM の準備（2026-12-11 に実施）: PHP 8.3・MySQL 8.0・poppler-utils・rsync を apt で入れ、GitHub から `~/droptime` に clone、
開発用 VM の DB と `var/`（fetch・manual・evidence・sync・uploads）とヘッドレス Chrome（`~/.local/share/headless-chrome`）を写した。
`config/config.php` は取得と同期に要るものだけ（合言葉・通知の鍵は空）。本番への ssh の鍵と `droptime-prod` の Host を置いた。
コードは `deploy.sh` が反映の後に `git pull --ff-only` とマイグレーションで揃える。

2026-12-13 から、常時起動 VM の PHP・Chrome・MySQL は Docker のコンテナで動かす（`deploy/worker/`・使い方は
[deploy/worker/README.md](../deploy/worker/README.md)）。OS の更新（Ubuntu 26.04）で PHP が消え、大会中に取得が止まったため。
cron は `deploy/worker/run <コマンド>` でコンテナの中で動かし、`deploy.sh` は反映の後に `deploy/worker/up` で作り直す。
OS の MySQL は止めた（`systemctl disable --now mysql`・データは残してある）。

### 大会当日のカウントダウンの補正（`bin/live-progress.php`・本番の cron）

本番の cron から 3 分おきに動く。今日が会期中で、誰かのお気に入りの選手が出ている大会だけ、速報サイトの
「最後に終わった種目」を読み（1 大会 2 通信）、終わった時刻を `live_event_status` に残す。ホームのカウントダウンはこの時刻で補正する。
お気に入りの選手が泳ぎ終わった種目は、そのページも読んで結果を `live_results` に置き、ホームの「この大会の泳ぎ」に正式な取り込みより先に出す。
時間帯（トロント時間 6〜23 時）の判定はスクリプトの中で行う。`live_event_status`・`live_results` は同期（`transfer-data.php`）の対象外なので、同期で消えない。

```bash
crontab -l | grep droptime-live         # 登録の確認（本番）
php bin/live-progress.php --force        # 今すぐ確かめる（結果を画面に出す）
```

### 最新の記録の自動取得（`bin/fetch-latest.php`・常時起動 VM の cron）

常時起動 VM の cron から毎時（トロント時間 7〜21 時）動き、速報サイトの全大会を確かめる。中身が変わった大会だけを読み直す。
結果に加えて、まだ泳いでいない種目の Psych Sheet もエントリーとして取り込み、目次のセッション（開始時刻・種目の並び）を
`meet_sessions` と `events.meet_session_id` / `session_position` に書く。取り込んだデータは `sync-prod.sh` が本番へ運ぶ。

主催クラブの速報（ブラウザでしか開けない置き場）は、その大会の泳ぐ日（セッションの日付が今日）だけ、10 分ごとにも読む
（cron「# droptime-fetch-host-live」`bin/fetch-latest.php --host-live` のあとに `bin/sync-prod.sh`。2026-12-13 Yoshi の指示）。
泳ぐ日でなければ何もせずに終わる。毎時 5 分の取得と重ならないよう 2・12・22…分に動かす。

## 8. 障害時

| 症状 | 見る場所 |
|---|---|
| 500 が出る | `var/logs/app-日付.log`（画面には詳細を出さない設計） |
| セットアップ画面が出る | `config/config.php` が無い・読めない |
| DB 接続エラー | config の `db.*`、パネルの DB ホスト名 |
| 取り込みが失敗する | 常時起動 VM で `bin/import-hytek.php` の出力 → 失敗理由が出る。元ファイルは `var/uploads/` に残っている |

復元は「空の DB にバックアップ SQL を流す → コード再配置 → check-prod」。

## 9. 公開後の運用メモ

- 合言葉は保護者への連絡手段（LINE 等）で共有。漏れた気配があれば
  `bin/hash-password.php` で作り直して `config.php` を差し替えるだけ（全員再ログイン）
- 大会のたび: 結果とヒートシートは常時起動 VM が自動で取り込む。メールで届いた PDF などは、常時起動 VM で
  `bin/import-hytek.php <PDF>` → 内容を確かめて `--commit <番号>`
- 選手の統合は常時起動 VM で行う（`src/Matching/MergeService.php`。本番の管理画面の統合の画面は外した）
