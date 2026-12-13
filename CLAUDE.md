# DropTime（このリポジトリで作業する Claude へ）

子どもたちが通う水泳クラブ（クラブ名は git に入れない）の記録を、保護者と選手に見せる Web アプリ。PHP 8.2・MySQL 8・依存なし。
使い方と構成は README.md、本番への反映は docs/DEPLOY.md。

## 公開リポジトリと個人情報（必ず守る）

このリポジトリは **GitHub で public**（moriyama-dev/droptime）。一方でアプリが扱うのは、実在の子どもたちの名前・年齢・記録。
**個人名や個人情報を git に入れない。GitHub に出たものは消しても残る前提で考える。**

- 子どもたちの名前・記録・出典の証拠・設定は `var/` と `config/config.php` だけに置く（どちらも .gitignore 済み）。
- テストデータ（tests/fixtures・tests/cases）には**架空の名前**を使う。実際の大会結果から新しいフィクスチャを作るときは、
  先に名前を架空のものへ置き換える（文字数を変えない。Hy-Tek は固定幅）。説明書の例は `Doe, Jane` のような見本の名前にする。
- コミットメッセージ・Issue・PR にも実名を書かない。選手は「選手 ID 123」のように書く。
- 「問題を報告」で開く Issue の本文は、版・画面のパス・ブラウザ・言語・日時だけ（`src/Support/IssueReport.php`）。名前を足さない。

### 見張り（自動）

`bin/privacy-check.php` が、DB の全選手の姓名と `var/privacy/extra.txt` の語（家族の名前・子どもが通うクラブの名前など・git 管理外）を探し、
機密情報の型（秘密鍵・トークン・API キー・パスワードのハッシュ・Tailscale の IP・空でないパスワードの設定・個人のメールアドレス）と、
公開してはいけないファイル（config.php・var/ の中身・ダンプ・.env・鍵ファイル）も止める。規則は `src/Support/PrivacyRules.php`。git のフックから毎回動く:

- `.githooks/pre-commit` → `--staged`（コミットに入る内容）
- `.githooks/pre-push` → `--push <範囲>`（push する全コミットの差分・メッセージ・先端のツリー）

作業を始めたら、フックが有効か確かめる。出力が `.githooks` でなければ有効にする:

```bash
git config core.hooksPath          # → .githooks
git config core.hooksPath .githooks
```

- 見張りが止めたら、**`--no-verify` で回避しない**。名前を架空のものにするか、ファイルを git 管理から外して直す。
- DB に接続できないと見張りは止まる（確かめられないものは公開しない）。開発用 MySQL を起動してからやり直す。
- 新しい VM で clone したときも、上の 2 行でフックを有効にし、`var/privacy/extra.txt` を作る（中身は Yoshi に聞く）。
- 公開前の点検は `php bin/privacy-check.php --all`。
- `var/privacy/extra.txt` が無い・空なら止まる。クラブ名は略称も正式名も入れる。足すときは `>>` で（消す・空にするのは Claude のフックが止める）。
- 公開してよいと確かめた行（見本・ダミー）だけ、行に `privacy-check: allow` と理由を書いて外す。
- クラブのコードは `config/config.php` の `fetch.club_code` にだけ書く。コード・説明書・テストでは架空の `ZORC` を使う。
- コミットの作成者のメールは GitHub の非公開用（`git config user.email` → `…@users.noreply.github.com`）。個人のアドレスのコミットは push で止まる。
- コミットメッセージに見張りの設定名やオプション名を書くと Claude のフックに止められることがある。メッセージはファイルに書いて `git commit -F` で渡す。

### VM の外から入る道の見張り

- **GitHub Actions**（`.github/workflows/privacy.yml`・`bin/privacy-ci.php`）: GitHub の Web 画面での編集など、VM のフックを通らない変更を
  push の直後に見つけて失敗の通知を出す（公開は止められない。見つけてすぐ伏せるための合図）。語は平文で渡さず、
  秘密の値 `PRIVACY_TERMS` に塩付きハッシュだけを置く。語を変えたら `bin/privacy-sync-github.sh` で登録し直す（Yoshi の許可が要る）。
- **Claude Code のフック**（`bin/claude-guard.sh`・`~/.claude/settings.json` の PreToolUse）: フックの省略・無効化、強制 push、
  語の一覧の削除を止め、`gh` で GitHub に出す文章（Issue・PR など）も見張りにかける。
- このリポジトリのファイルを GitHub の Web 画面で直接編集しない。Wiki とプロジェクトは無効にしてある。
- 強制 push（履歴の書き換え）は Yoshi の OK があるときだけ。2026-10-27 に一度、クラブ名と個人のメールを履歴から消した。

## 利用者が登録した情報を消さない（必ず守る）

開発のアップデート（コードの反映・マイグレーション・大会データの同期・設定の変更）で、使っている人の
ログインの状態・端末の目印・お気に入り・通知の登録などを、消さない・上書きしない（2026-12-05 Yoshi の指示）。

- 表の区分は `src/Db/DataTables.php`。`MEET_DATA` は同期で VM から入れ替える表、`USER_DATA` は本番が正の利用者のデータ。
  **利用者が入力する表を新しく作ったら、必ず `USER_DATA` に足す**（反映の前後で数を比べるなら `MUST_NOT_SHRINK` にも）。
- マイグレーションで `USER_DATA` の表を DROP・TRUNCATE・DELETE・RENAME しない。形を変えるときは列の追加など、中身を残す方法だけ。
- 同期の取り込み（`bin/transfer-data.php`）は `MEET_DATA` だけを入れ替える。指す選手が無くなったお気に入りは
  `src/Matching/FavoriteRehome.php` が統合の記録 → 同じ名前・生年の順で付け替え、結果をログに出す。
- `deploy/dreamhost/deploy.sh` は反映の前に DB をバックアップし、`bin/user-data-count.php` で利用者のデータの数を前後で比べ、減っていれば失敗にする。
- セッションの保存先（DB の `auth_sessions`）・Cookie の名前（`dt_session`・`dt_device`）・合言葉を変えると全員がログアウトされる。変えるときは反映の前に Yoshi に確認する。
- `tests/cases/DataTablesTest.php` がこの約束を見張る。止められたら、テストを緩めずに作り方を直す。
- 利用者のデータが消える恐れがある変更は、反映の前に Yoshi に質問する（「本番反映は確認なし」の例外）。

## 全アプリ共通のルール

- 画面のフッターに「問題を報告」と「GitHub」を置く（GBrain の `ops/app-feedback-buttons-standard`）。
  DropTime は保護者・選手の画面にだけ出し、管理画面には出さない。
- 日時はトロント時間（America/Toronto）で書く。

## 大会データと本番の自動同期

- 大会データの正は **常時起動 VM**（ssh の Host 名 `droptime-worker`・アプリは `~/droptime`）。2026-12-11 に開発用 VM から移した。
  開発用 VM は必要なときだけ起動するため、止まっている間に大会を取りこぼさないようにした（12/9〜12/11 に実際に取りこぼした）。
- 常時起動 VM の DropTime は **Docker のコンテナ**で動く（2026-12-13 から・`deploy/worker/`・PHP 8.4・Chromium・MySQL 8.4）。
  常時起動 VM で PHP を動かすときは `deploy/worker/run php bin/...`（OS の `php` は使わない。OS の MySQL は止めてある）。
  DB のパスワードはリポジトリの外の `~/.config/droptime-worker/db.env`。Dockerfile を変えたら `deploy/worker/up`（deploy.sh も行う）。
- 常時起動 VM の cron が動かすもの（Yoshi の確認は待たない・2026-10-26 Yoshi の指示。どれも `deploy/worker/run` でコンテナの中で動く）:
  - 毎時 5 分（トロント 7〜21 時・`# droptime-fetch`）`bin/fetch-latest.php`。速報サイト・主催クラブの大会ページ・
    主催クラブの速報（ヘッドレス Chrome）を確認して取り込み、出典の証拠も撮る。ログは `var/logs/fetch-cron.log`。
  - 10 分ごと（2・12・22…分、トロント 7〜21 時・`# droptime-fetch-host-live`）`bin/fetch-latest.php --host-live` → `bin/sync-prod.sh`。
    主催クラブの速報だけを、その大会の泳ぐ日に読んで成績を取り込み、すぐ本番へ運ぶ（2026-12-13 Yoshi の指示）。
  - 5 分ごと（トロント 7〜21 時・`# droptime-live-host`）`bin/live-progress.php --host-live`。主催クラブの速報
    （ブラウザでしか開けない置き場）を大会中に見て、種目の所要時間の実測（event_timings）を蓄える。
    実測は同期のときに本番へ「足す」（`DataTables::WORKER_ADDITIVE`・入れ替えない・消さない）。
  - 10 分ごと（`# droptime-sync-prod`）`bin/sync-prod.sh`。データが変わっていれば本番（DreamHost の MySQL）へ運ぶ。
    運ぶ前に本番の DB をバックアップする。ログは `var/logs/sync-prod.log`。
- 開発用 VM の取得と同期の cron は止めてある（crontab に注記つきで残してある）。**開発用 VM から本番へ大会データを運ばない。**
- 開発用 VM を起動したら、最初に `bin/pull-from-worker.sh` で大会データ・取得の状態・原本・出典の証拠を引き戻す。
  開発用 VM で取り込んだ・統合したデータは、次の引き戻しで常時起動 VM の内容に置き換わる。
  常時起動 VM のデータを直したいときは、常時起動 VM で `bin/` のスクリプトを動かす。
- 本番の管理画面には、大会データを変える機能（取り込み・取得の開始・選手の統合）を置かない（2026-12-11 Yoshi の指示で外した）。
  本番で変えても次の同期で常時起動 VM の内容に戻るため。取り込みは常時起動 VM で `bin/import-hytek.php`（`--commit <番号>` で投入）・
  `bin/import-manual.php`、統合は常時起動 VM で `MergeService` を使う。管理画面には取得の結果とログだけを出す（同期が写す）。
- バックアップの保存の中心は本番（DreamHost の `var/backups/`・Web から届かない）。毎日の DB（30 世代・本番の cron
  「# droptime-backup-daily」）と、常時起動 VM にしか無いファイル（常時起動 VM の cron「# droptime-backup-files」→ `var/backups/worker/`）。
- コードの反映は `DH_SSH=droptime-prod DH_DIR=droptime.takumi.ca deploy/dreamhost/deploy.sh --apply`。
  反映の前に常時起動 VM からデータを引き戻し（見張りが新しい選手の名前も見られるように）、反映の後に常時起動 VM のコードを
  `git pull` とマイグレーションで揃える。**先に GitHub へ push してから反映する**（常時起動 VM は GitHub から取る）。
- 常時起動 VM の設定（`config/config.php`）には、取得と同期に要るものだけを置く（ログインの合言葉・通知の鍵は置かない）。
