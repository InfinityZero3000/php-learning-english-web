-- Thay space, ngày và mã quản trị viên theo dữ liệu của nhóm.
SELECT release_version FROM system.local;
SELECT space, user_id FROM english_admin.preferences
 WHERE space = 'english_learning' AND user_id = 3;
SELECT alert_id, read_at FROM english_admin.notification_reads
 WHERE space = 'english_learning' AND user_id = 3 LIMIT 20;
SELECT count(*) FROM english_admin.audit_by_day
 WHERE space = 'english_learning' AND day_key = '2026-11-15';
SELECT occurred_at, event_key, action FROM english_admin.audit_by_day
 WHERE space = 'english_learning' AND day_key = '2026-11-15' LIMIT 50;
