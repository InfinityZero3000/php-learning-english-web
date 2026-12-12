# Import / Export / Backup / Restore

Tất cả script chạy trên host, dùng `docker compose exec` (cần `docker compose up -d mongo redis cassandra`). Biến: `MONGODB_DATABASE` (mặc định `english_learning`).

| Việc | Lệnh | Công cụ |
|---|---|---|
| Backup | `scripts/nosql/backup.sh` → `backups/<time>/{mongo-*.archive.gz, redis-dump.rdb, preferences.csv, notification_reads.csv, SHA256SUMS}` | `mongodump --archive --gzip`, `BGSAVE` |
| Backup + Neo4j | `WITH_NEO4J=1 scripts/nosql/backup.sh` (dừng Neo4j vài giây) | `neo4j-admin database dump` |
| Restore (an toàn) | `scripts/nosql/restore.sh backups/<time>/mongo-english_learning.archive.gz` → vào DB `english_learning_restore`, tự kiểm checksum + đếm document | `mongorestore --drop --nsFrom/--nsTo` |
| Restore đè DB thật | `TARGET_DB=english_learning scripts/nosql/restore.sh <file>` (hỏi xác nhận gõ tên DB) | |
| Export | `scripts/nosql/export.sh learning_events` (JSONL) hoặc `… csv user_id,event_type,is_correct`; lọc: `QUERY='{"event_type":"answer"}'` | `mongoexport` |
| Import | `scripts/nosql/import.sh exports/learning_events.jsonl learning_events_copy` (upsert, chạy lại không nhân đôi) | `mongoimport --mode=upsert` |

Restore Redis: `docker compose stop redis`, chép `redis-dump.rdb` vào volume `/data/dump.rdb`, `docker compose start redis`.

## Cassandra và các chỉ mục tìm kiếm

Chạy backup.sh khi đã khởi tạo schema và tạm dừng ghi. File preferences.csv và notification_reads.csv chứa dữ liệu của **mọi space** trong keyspace english_admin, cần bảo quản như dữ liệu cá nhân. Chạy WITH_NEO4J=1 để giữ ghi chú giáo viên. Trên môi trường đích trống, phục hồi MongoDB và Neo4j, dùng cùng tên MONGODB_DATABASE rồi nạp lại hai bảng. Thực hiện từ thư mục gốc repo và đặt OUT trỏ đến thư mục đã kiểm tra checksum.

```bash
docker compose exec -T cassandra cqlsh < scripts/nosql/cassandra/schema.cql
docker compose cp "$OUT/preferences.csv" cassandra:/tmp/preferences.csv
docker compose cp "$OUT/notification_reads.csv" cassandra:/tmp/notification_reads.csv
docker compose exec -T cassandra cqlsh -e "COPY english_admin.preferences (space,user_id,settings) FROM '/tmp/preferences.csv' WITH HEADER=true;"
docker compose exec -T cassandra cqlsh -e "COPY english_admin.notification_reads (space,user_id,alert_id,read_at) FROM '/tmp/notification_reads.csv' WITH HEADER=true;"
docker compose exec -T app php artisan nosql:sync-roles
docker compose exec -T app php artisan nosql:sync-graph
docker compose exec -T app php artisan nosql:index-search --fresh
```

Kiểm tra số dòng và lỗi nhập trước khi mở ghi. Các chỉ mục Elasticsearch và bảng audit_by_day đều có thể dựng lại. Nếu đang chuyển từ bản cũ, hãy giữ bản sao các chỉ mục cũ trước khi chạy --import-legacy.

Kiểm chứng (2026-11-24, mongo:8 + redis:8 qua compose): backup 50 document → restore vào DB `_restore` đủ 50, checksum OK;
export JSONL/CSV 50 bản ghi; import 50 document vào collection mới.
