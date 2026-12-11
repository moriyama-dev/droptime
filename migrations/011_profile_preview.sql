-- 管理者が「はじめての人」として利用者の画面を試したときに作られるお気に入りの入れ物の印。
--
-- 管理画面の「利用者の画面を試す」（src/Http/Preview.php）で作ったものだけに 1 を付け、
-- 試し終えたとき・次に試し始めたときに消す。利用者が作った入れ物はすべて 0 のまま。
--
-- profiles は利用者のデータ（DataTables::USER_DATA）。列を足すだけで、中身は消さない。

ALTER TABLE profiles
    ADD COLUMN is_preview TINYINT(1) NOT NULL DEFAULT 0 AFTER last_seen_at;
