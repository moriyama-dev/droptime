-- 組の開始予定時刻。
--
-- 主催クラブが公開する組分け表（Hy-Tek MEET MANAGER の Meet Program）には、組ごとに
-- 「Heat 7 of 10  Finals  Starts at 04:43 PM」と開始予定時刻が書かれている。
-- 見積もり（ScheduleEstimator・LiveSchedule）より確かなので、あればこれを出番の時刻にする。
-- 値は現地（トロント）の壁時計 'YYYY-MM-DD HH:MM:SS'。
--
-- entries は大会データ（DataTables::MEET_DATA）。列を足すだけで、中身は消さない。

ALTER TABLE entries
    ADD COLUMN heat_starts_at DATETIME NULL AFTER lane;
