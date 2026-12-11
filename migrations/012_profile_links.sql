-- 引き継ぎリンク。別の端末で開くと、合言葉もコードも入れずに、同じお気に入りで使い始められる。
--
-- お気に入りの画面で「別の端末で使う」を押すと 2 本作る。
--   qr  … QR コード用。その場で別の端末のカメラで読む。期限は 10 分。
--   url … コピーしてメールなどで自分に送るリンク用。期限は 24 時間。
-- どちらも 1 回使うと無効（used_at）。新しく作ると、同じ入れ物のまだ使っていないリンクは消える。
-- リンクの中身そのものは保存せず、SHA-256 だけを持つ。時刻は epoch 秒（login_attempts と同じ）。
--
-- 利用者が本番で作るものなので、利用者のデータ（DataTables::USER_DATA）に入れる。
-- 既にある表には触れない。

CREATE TABLE profile_links (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    profile_id      INT UNSIGNED NOT NULL,
    token_hash      CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    kind            VARCHAR(8) NOT NULL,
    created_at      INT UNSIGNED NOT NULL,
    expires_at      INT UNSIGNED NOT NULL,
    used_at         INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_profile_links_token (token_hash),
    KEY ix_profile_links_profile (profile_id),
    KEY ix_profile_links_expires (expires_at),
    CONSTRAINT fk_profile_links_profile FOREIGN KEY (profile_id) REFERENCES profiles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
