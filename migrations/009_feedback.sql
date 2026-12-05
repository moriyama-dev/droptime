-- 使い勝手のフィードバック（設定の「ご意見を送る」）と、届いたことを管理者の携帯へ知らせる印。
--
-- 利用者が本番で入力するデータなので、src/Db/DataTables.php の USER_DATA に入れ、同期でも反映でも消さない。
-- 名前・連絡先・端末の目印は持たない（匿名で送れるように）。端末は iPhone／Android／PC の区別だけ。

CREATE TABLE feedback (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mood            TINYINT UNSIGNED NOT NULL,          -- 1（とても不満）〜 5（とても満足）
    category        VARCHAR(16) NULL,                   -- hard・feature・data・other（任意）
    screen          VARCHAR(16) NULL,                   -- どの画面のことか（任意）
    message         TEXT NULL,
    lang            VARCHAR(8) NOT NULL,
    device          VARCHAR(16) NOT NULL,               -- ios・android・pc
    app_version     VARCHAR(64) NOT NULL DEFAULT '',
    created_at      DATETIME NOT NULL,
    read_at         DATETIME NULL,                      -- 管理画面で一覧を開いた時刻
    done_at         DATETIME NULL,                      -- 対応済みにした時刻
    notified_at     DATETIME NULL,                      -- 管理者の携帯へ知らせた時刻
    PRIMARY KEY (id),
    KEY ix_feedback_created (created_at),
    KEY ix_feedback_notified (notified_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- この端末にフィードバックが届いたことを知らせるか（管理画面で切り替える）。列を足すだけで、今の登録は残る。
ALTER TABLE push_subscriptions ADD COLUMN feedback_alerts TINYINT(1) NOT NULL DEFAULT 0 AFTER lang;
