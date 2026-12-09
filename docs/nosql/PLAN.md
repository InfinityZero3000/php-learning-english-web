# Kế hoạch NoSQL — Ứng dụng học tiếng Anh (môn Dữ liệu NoSQL 14DH)

Đề tài: **Thiết kế CSDL đa mô hình (polyglot persistence) cho ứng dụng học tiếng Anh**, dùng MongoDB làm
CSDL chính (toàn bộ dữ liệu, đã bỏ MySQL), kết hợp Redis, Neo4j, Elasticsearch. Hạ tầng chạy bằng
`compose.yaml`; GUI tool: mongo-express (Mongo), Redis Commander (Redis), Neo4j Browser (Neo4j).

## 0. Phân vai từng CSDL (vì sao chọn)

| CSDL | Mô hình | Dữ liệu / chức năng trong app | Vì sao hợp |
|---|---|---|---|
| **MongoDB** (CSDL chính) | Document | Toàn bộ 40 collection: users/roles, catalog, học tập (enrollments, progress, attempts…), sự kiện & nhật ký | Schema linh hoạt (dữ liệu lồng nhau), ghi nhiều, aggregation; transaction trên replica set + unique index thay ràng buộc SQL |
| **Redis** | Key-value / cấu trúc | Session, cache, queue; bảng xếp hạng tuần (ZSET), người dùng hoạt động theo ngày![alt text](image.png) (HyperLogLog) | Đọc/ghi in-memory, ZSET cho top-N |
| **Neo4j** | Đồ thị | `(Course)-[:HAS_UNIT]->(Unit)-[:HAS_LESSON]->(Lesson)`, `(Lesson)-[:REQUIRES]->(Lesson)`, `(Lesson)-[:TEACHES]->(Vocabulary)-[:IN_TOPIC]->(Topic)` | Truy vấn lộ trình học / tiên quyết / từ liên quan theo chủ đề bằng traversal |
| **Elasticsearch** | Search engine | Index `vocabularies`: tìm full-text, fuzzy, autocomplete (edge-ngram) | Tìm kiếm từ vựng có lỗi chính tả, gợi ý khi gõ |

Nguyên tắc: MongoDB là nguồn sự thật; Neo4j/ES là store phụ **dựng lại được** từ MongoDB (lệnh `nosql:sync-graph`,
`nosql:index-search`), kết quả của chúng luôn được đối chiếu lại với MongoDB, nên app vẫn chạy đúng khi chúng tắt hoặc chưa đồng bộ
(fallback / bỏ qua có log).

## Bước 1 — Chốt đề tài & phạm vi (với GV Nguyễn Thị Định)
- Đề xuất: "MongoDB + mongo-express cho ứng dụng học tiếng Anh" (đề tự đề xuất, cần GV đồng ý).
- Vì tool là Mongo/Neo4j/Redis (không có GUI tool mới) → mục 1–4 (2đ) quy đổi sang thiết kế DB + chức năng ứng dụng
  (mục 5, 9). Muốn giữ 2đ lý thuyết: nghiên cứu thêm **Kibana** (Elasticsearch) như GUI tool mới, so sánh với mongo-express.
- Phân công 3 người: (1) Mongo + migrate, (2) Redis + ES, (3) Neo4j + báo cáo/slide.

## Bước 2 — Chuyển dữ liệu sang MongoDB + seeder (mục 5, 8)
1. Models → `MongoDB\Laravel\Eloquent\Model` (connection `mongodb`): `LearningEvent`, `LearningAssistanceResult`,
   `OperationsAudit`, `MediaListeningSession` (AuditLog đã có).
2. `database/mongo/indexes` (migration Mongo): unique **partial** index `request_id` (giữ idempotency như UNIQUE của SQL),
   `(user_id, occurred_at)`, `(event_type, occurred_at)`, `(actor_id, occurred_at)`, TTL không dùng (audit phải giữ).
3. Sửa code gọi: bắt `BulkWriteException` (mã 11000) thay `QueryException`; ghi event **sau** khi các ghi SQL trong
   transaction thành công (Mongo không rollback theo MySQL); Observer xoá events khi xoá user (thay cho FK cascade).
4. `php artisan nosql:migrate-from-sql [--purge]`: copy dữ liệu cũ từ bảng SQL sang Mongo (idempotent).
5. `MongoSeeder`: sinh dữ liệu mẫu đủ cho demo (≥ 5.000 learning_events, audit, media sessions).
6. Chạy lại toàn bộ test (baseline 546 test) — không được giảm.

## Bước 3 — Truy vấn cơ bản & nâng cao (mục 7)
`docs/nosql/queries.mongodb.js` (chạy trong mongosh / mongo-express): CRUD, filter, projection, sort, index + `explain`;
aggregation: tỉ lệ đúng theo ngày, top từ sai nhiều, thời gian trung bình theo loại sự kiện, `$lookup`, `$facet`, `$bucket`.
Tương tự `queries.redis.txt`, `queries.cypher`, `queries.es.http`.

## Bước 4 — Import/Export, Backup/Restore (mục 6)
`scripts/nosql/{backup,restore,export,import}.sh`: `mongodump --archive --gzip` / `mongorestore`, `mongoexport` / `mongoimport` (JSON/CSV),
Redis `BGSAVE` + copy RDB, Neo4j `neo4j-admin dump`, ES snapshot (fs repo). Có kiểm tra checksum + hướng dẫn trong `docs/nosql/BACKUP_RESTORE.md`.

## Bước 5 — Tích hợp Redis / Neo4j / Elasticsearch (mục 8, 9)
- Redis: `LeaderboardService` (ZINCRBY khi trả lời đúng; `GET /api/v1/leaderboard`), HyperLogLog DAU; Redis Commander trong compose.
- Neo4j: `GraphSyncService` + `nosql:sync-graph`; `GET /api/v1/lessons/{lesson}/path` (chuỗi tiên quyết + từ vựng liên quan).
- Elasticsearch: `VocabularySearchService` (HTTP REST, không thêm dependency) + `nosql:index-search`;
  `GET /api/v1/vocabulary/search?q=` fuzzy + autocomplete, fallback SQL `LIKE` khi ES tắt.

## Rủi ro / ghi chú
- `_id` trên MongoDB giữ nguyên kiểu số nguyên tự tăng qua collection `counters` (`MongoDocument::nextId`) để tương thích toàn bộ contract REST/OpenAPI và tham chiếu mềm (`user_id`, `lesson_id`, `event_id`).
- MongoDB transaction trên replica set thay thế hoàn toàn MySQL transaction; các store phụ (Redis, Neo4j, Elasticsearch) đồng bộ bất đồng bộ hoặc dựng lại theo lô từ nguồn sự thật MongoDB.
- Schema SQL cũ lưu tại `database/legacy_sql_migrations/` chỉ để đối chiếu lịch sử thiết kế.

## Tiến độ (cập nhật 2026-11-24)
- [x] Bước 2: 4 collection chuyển sang MongoDB, unique index, `MongoSeeder` (có test).
- [x] Bước 3: `queries.mongodb.js` (9 cơ bản + 10 nâng cao, đã chạy trên 5.000 event), `queries.redis.txt`, `queries.cypher`, `queries.es.http`.
- [x] Bước 4: `scripts/nosql/*.sh` + `BACKUP_RESTORE.md` (đã chạy thật trên Mongo/Redis).
- [x] Bước 5: Redis leaderboard/DAU, Neo4j graph path, Elasticsearch search/suggest (đã chạy thật trong docker).
- [ ] Việc còn lại cho nhóm: báo cáo Word 50–60 trang + slide (Bước 1: chốt đề tài với GV); chụp màn hình mongo-express / Neo4j Browser / Redis Commander cho mục 7.
- [x] Dữ liệu đã xoá ở nguồn: `nosql:sync-graph` dựng lại đồ thị trong 1 transaction; kết quả ES được lọc theo MongoDB (`--fresh` để dọn index).

## Cập nhật 2026-11-26 — bỏ hẳn MySQL
- [x] 40 model → MongoDB (`MongoDocument`, id số nguyên từ `counters`); session/cache/queue → Redis; `compose.yaml`, `.env.example`, CI, Dockerfile đã bỏ MySQL/Adminer.
- [x] Ràng buộc UNIQUE/FK cũ → `MongoIndexes` + `CascadesDeletes`; `nosql:import-legacy-sql` chép dữ liệu cũ (giữ id).
- [x] Toàn bộ test: 552/552 pass trên MongoDB replica set (test dùng `directConnection`, mặc định cổng 27017 của compose).
- [x] Production (Fly.io) → **MongoDB Atlas** (replica set, vùng Singapore): `fly.toml` (mongodb/redis session/queue), `Dockerfile.fly` (ext mongodb + OpenSSL),
  worker `queue:work redis`, bỏ `docker/fly/mysql.fly.toml`; tài liệu PRODUCTION_ENV/DEVELOPMENT_WORKFLOW/runbook/architecture đã cập nhật.
  Còn lại (thao tác của nhóm): tạo cluster Atlas, `fly secrets set MONGODB_URI`, chép dữ liệu cũ bằng `nosql:import-legacy-sql` trước khi deploy.
- [x] Đúng nghiệp vụ như schema SQL: `lockForUpdate` thật (ghi chạm + retry WriteConflict), luật xoá RESTRICT/CASCADE/SET NULL đủ theo FK cũ,
  unique `(source_system, external_id)` cho catalog, `/health` ping MongoDB thật (trước đó luôn báo ok).

## Cập nhật 2026-11-27 — hoàn thiện UI đa mô hình & dọn nợ kỹ thuật
- [x] Tích hợp đầy đủ giao diện Learner Next.js (`frontend/`) cho cả 3 store phụ để phục vụ demo mục 8–9:
  - **Elasticsearch**: tìm kiếm mờ (fuzzy) + gợi ý autocomplete (edge-ngram) trực tiếp trên trang Từ vựng (`/vocabulary`), hiển thị nguồn truy vấn (`Elasticsearch` / `MongoDB fallback`).
  - **Redis**: bảng xếp hạng tuần (ZSET) + số người học hoạt động trong ngày (HyperLogLog) trên trang Tiến độ (`/progress`).
  - **Neo4j**: xem chuỗi bài học tiên quyết đệ quy & từ vựng liên quan cùng chủ đề ngay trên từng bài học ở trang Lộ trình khóa học (`/courses/[id]`).
- [x] Bổ sung bộ truy vấn `docs/nosql/queries.redis.txt` (8 cơ bản + 7 nâng cao: ZSET, `ZUNIONSTORE`/`ZINTERSTORE`, HyperLogLog `PFCOUNT`/`PFMERGE`).
- [x] Dọn dẹp nợ kỹ thuật: đồng bộ kiểu `event_id` số nguyên trên OpenAPI & `frontend/src/lib/api.ts`, hỗ trợ lọc `tags` trên `/api/v1/vocabulary/search` (cả ES và MongoDB fallback), xoá dependency thừa `elasticsearch/elasticsearch`, xoá index `legacy_id` cũ và sửa toàn bộ liên kết tài liệu hỏng.

## Cập nhật 2026-11-29 — kiểm thử E2E 4 CSDL thật, kịch bản Demo 1-lệnh & SRS v2.0
- [x] Mở rộng `MongoSeeder` nạp đủ catalog đa mô hình (2 `CourseCategory`, 2 `Course`, 2 `Unit`, 6 `Lesson`, chuỗi tiên quyết 2 bậc `lesson_prerequisites`, 16 `Vocabulary` đa chủ đề kèm `tags`/`translation`, `VocabularyDeck`, 60 `LearningAssistanceResult` cho `$lookup` N7) và đẩy điểm xếp hạng tuần + DAU trực tiếp sang Redis (`LeaderboardService`).
- [x] Bổ sung `tests/Feature/NoSql/PolyglotLiveE2ETest.php` (4 test E2E thật, 38 assertions, không mock) và `scripts/nosql/demo-e2e.sh` (khởi động 4 CSDL + GUI, migrate, seed, `nosql:sync-graph`, `nosql:index-search --fresh`, chạy truy vấn mẫu trên cả 4 CSDL và chạy E2E test).
- [x] Tự động chuyển `REDIS_CLIENT` sang `predis` khi máy host chưa cài `ext-redis` (`config/database.php`).
- [x] Biên soạn mới bộ tài liệu **SRS v2.0 — Hệ thống Học tiếng Anh Đa mô hình NoSQL** tại `docs/SRS_NoSQL_System.md`, cập nhật `docs/SRS_Diagrams_Code.md` và xuất file Word chuẩn định dạng tại `docs/STT-11_SRS_UngDungHocTiengAnh.docx`.
- [x] Hoàn thiện demo (2026-12-09): service `scheduler` (compose + Fly supervisord) chạy `schedule:work`; `nosql:index-search` / `nosql:sync-graph` chạy mỗi 5 phút khi `NOSQL_SYNC_SCHEDULE=true`; lệnh `nosql:status` kiểm 4 CSDL; `NEO4J_PASSWORD` có mặc định `secretpass`; user bị ẩn danh được gỡ khỏi ZSET leaderboard (`LeaderboardService::forget`).
- Phạm vi môi trường: **production (Fly.io) chỉ chạy MongoDB Atlas + Redis**; Elasticsearch và Neo4j chỉ có ở môi trường demo/dev nên trên production tìm kiếm tự fallback sang MongoDB và `/lessons/{id}/path` trả `source: unavailable`.
- Giới hạn bảo mật (chỉ chấp nhận cho local/demo): Elasticsearch tắt security, MongoDB không auth, Neo4j dùng mật khẩu mặc định, các cổng mở ra mọi interface của host.

