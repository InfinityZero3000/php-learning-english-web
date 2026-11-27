# Thiết kế CSDL NoSQL — ứng dụng học tiếng Anh (không còn MySQL)

Bốn CSDL, mỗi CSDL một vai trò (polyglot persistence):

| CSDL | Mô hình | Vai trò |
|---|---|---|
| **MongoDB 8** (replica set `rs0`) | Document | CSDL **chính**: toàn bộ dữ liệu ứng dụng (người dùng, catalog, học tập, sự kiện, audit) |
| **Redis 8** | Key-value | Session, cache, queue, bảng xếp hạng tuần (ZSET), người dùng hoạt động/ngày (HyperLogLog) |
| **Neo4j 5** | Đồ thị | Lộ trình bài học, bài tiên quyết, từ vựng liên quan theo chủ đề |
| **Elasticsearch 8** | Search engine | Tìm từ vựng full-text, fuzzy, autocomplete |

Neo4j và Elasticsearch là store phụ, dựng lại từ MongoDB bằng `nosql:sync-graph`, `nosql:index-search`.

## MongoDB — database `english_learning` (cấu hình: `config/database.php`, base model `App\Models\MongoDocument`)

Quy ước chung
- `_id` là **số nguyên tự tăng** theo từng collection (bộ đếm trong collection `counters`, `MongoDocument::nextId`), nên URL/API giữ nguyên dạng `/lessons/12`.
  Tham chiếu giữa các collection là *tham chiếu mềm* (`user_id`, `lesson_id`…), không có FK.
- Ràng buộc UNIQUE của schema SQL cũ → **partial unique index** (chỉ áp cho document có giá trị khác null) trong `app/Support/MongoIndexes.php`
  (`UNIQUE` = ràng buộc/idempotency, `QUERY` = index truy vấn). Tạo bằng `php artisan migrate`.
  Catalog (`course_categories, courses, units, lessons, topics, vocabularies`) unique theo cặp `(source_system, external_id)` như schema SQL.
- FK cũ → `deleteRules()` của từng model (trait `CascadesDeletes`), chạy trong transaction:
  `restrict` (ON DELETE RESTRICT → `DeleteRestrictedException`, HTTP 409; vd. course còn enrollment, user còn phân công/cảnh báo),
  `cascade` (vd. user → enrollments, attempts → attempt_answers…), `nullify` (ON DELETE SET NULL, vd. `operations_audits.actor_id`).
  Chỉ áp cho delete từng model; xoá hàng loạt `query()->delete()` chỉ dùng cho collection không có dữ liệu con.
- Quan hệ nhiều-nhiều (`course_topic`, `lesson_prerequisites`, `vocabulary_deck_vocabulary`) lưu ở collection riêng (`MongoPivotBelongsToMany`).
- Dữ liệu lồng nhau lưu **native BSON** (không `json_encode`): `metadata`, `before_state/after_state`, `hints`, `summary`, `evidence`, `parameters`…

| Nhóm | Collection |
|---|---|
| Người dùng & phân quyền | `users`, `roles`, `teacher_assignments`, `admin_preferences`, `quota_policies`, `alert_rules` |
| Catalog | `levels`, `topics`, `course_categories`, `courses`, `units`, `lessons`, `vocabularies`, `vocabulary_decks`, `quizzes`, `questions`, `answers` + pivot `course_topic`, `lesson_prerequisites`, `vocabulary_deck_vocabulary` |
| Học tập | `enrollments`, `learning_sessions`, `progress`, `attempts`, `attempt_answers`, `bookmarks`, `user_vocabularies`, `vocabulary_reviews` (FSRS), `vocabulary_quiz_sessions`, `assignments`, `intervention_notes`, `supervision_alerts` |
| Sự kiện & nhật ký (append-only) | `learning_events`, `learning_assistance_results`, `operations_audits`, `audit_logs`, `media_listening_sessions` |
| Vận hành / import | `admin_import_runs`, `admin_import_locks`, `staged_items`, `lexilingo_import_checkpoints`, `lexilingo_import_failures`, `learner_notification_reads`, `admin_notification_reads`, `counters` |

Ví dụ document `learning_events` (nhúng `metadata`, khoá idempotency `request_id` unique):
```json
{ "_id": 4821, "user_id": 7, "learning_session_id": 133, "event_type": "answer", "request_id": "b0c1…",
  "is_correct": true, "hint_level": 1, "duration_ms": 5400, "occurred_at": ISODate("2026-11-20T08:15:00Z"),
  "metadata": { "vocabulary_id": 51, "activity_id": "vocabulary:51", "idempotency_fingerprint": "…" } }
```

Seed: `php artisan db:seed` (role, catalog mẫu, quiz) · `--class=TestUserSeeder` (4 tài khoản demo) · `--class=MongoSeeder` (5.000 event, 300 audit, 150 media).
Dữ liệu từ hệ MySQL cũ (nếu có): đặt `LEGACY_DB_*` rồi `php artisan nosql:import-legacy-sql` (giữ nguyên id, chạy lại an toàn), đối chiếu số lượng, sau đó xoá connection `legacy_sql`.
Schema SQL cũ giữ ở `database/legacy_sql_migrations/` chỉ để tham khảo.

## Redis
| Key | Kiểu | Dùng cho | TTL |
|---|---|---|---|
| `leaderboard:{YYYY-Www}` | ZSET (member=user_id, score=số câu đúng) | Bảng xếp hạng tuần `GET /api/v1/leaderboard` | 14 ngày |
| `dau:{YYYY-MM-DD}` | HyperLogLog | Đếm người dùng hoạt động/ngày (xấp xỉ) | 14 ngày |
| session / cache / queue (`SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` = `redis`) | string/list | Session đăng nhập, cache, hàng đợi Laravel | theo cấu hình |

Truy vấn mẫu: `queries.redis.txt`.

## Neo4j (đồ thị)
Nodes: `Course, Unit, Lesson, Vocabulary, Topic` (unique `id`). Relationships: `HAS_UNIT, HAS_LESSON, REQUIRES, TEACHES, IN_TOPIC`.
Đồng bộ: `php artisan nosql:sync-graph` — dựng lại toàn bộ trong **một transaction Neo4j** (xoá catalog cũ rồi MERGE), nên node đã xoá ở MongoDB không sót lại và người đọc không thấy đồ thị dở dang. API lọc lại kết quả theo MongoDB (chỉ bài đã publish). API: `GET /api/v1/lessons/{lesson}/path`. Truy vấn mẫu: `queries.cypher`.

## Elasticsearch
Index `vocabularies` (word + subfield `autocomplete` edge-ngram 2..15, meaning, definition, translation, tags, …).
Đồng bộ: `php artisan nosql:index-search [--fresh]`. API: `GET /api/v1/vocabulary/search`, `/suggest`; kết quả ES luôn được đối chiếu với MongoDB (bỏ từ đã xoá, lấy nội dung mới nhất); tắt ES → fallback regex trên MongoDB (`meta.source = mongodb`).
Truy vấn mẫu: `queries.es.http`.

## Đánh đổi cần nêu trong báo cáo
- **Transaction:** MongoDB transaction (replica set) thay cho MySQL. Transaction lồng nhau gộp vào transaction ngoài (không có savepoint);
  một lệnh ghi lỗi (vd. trùng khoá) làm hỏng cả transaction → code kiểm tra tồn tại *trước khi* ghi, phần replay đặt ngoài transaction.
- `lockForUpdate` (SELECT … FOR UPDATE) → trong transaction, `MongoQueryBuilder` **ghi chạm** vào document (`$set` rồi `$unset` trường `_lock`, không để lại dấu)
  trước khi đọc. Transaction khác ghi cùng document bị `WriteConflict` (nhãn `TransientTransactionError`) và `MongoConnection::transaction`
  chạy lại callback với snapshot mới, có backoff, tối đa 8 lần — tương đương chờ khoá dòng của SQL. Không khoá được document *chưa tồn tại*
  (như gap lock) → dùng unique index. Kiểm chứng: `tests/Feature/NoSql/MongoIntegrityTest.php`.
- Không còn JOIN/FK: dùng truy vấn nhiều bước + `pluck` id, hoặc aggregation pipeline (`$group`, `$lookup`) ở báo cáo thống kê.
- Id vẫn là số nguyên nhờ bộ đếm → có khoảng trống (gap) sau transaction bị huỷ; không ảnh hưởng nghiệp vụ.
- Redis/Neo4j/ES là store phụ: tắt chúng ứng dụng vẫn chạy (log cảnh báo, fallback regex trên MongoDB), dựng lại từ nguồn bằng artisan.
