# Bốn mô hình NoSQL và dịch vụ tìm kiếm cho website học tiếng Anh

Nhánh `feat/nosql-role-integration`. Laravel xác thực tài khoản một lần và kiểm tra phân công trước khi đọc dữ liệu cá nhân. Các mũi tên chấm biểu diễn bản sao phục vụ truy vấn.

```mermaid
flowchart TB
    U[Học viên] --> API[Laravel API]
    T[Giáo viên] --> API
    A[Quản trị viên] --> API
    API --> M[(MongoDB / học tập và giao dịch chung)]
    API --> N[(Neo4j / giám sát và ghi chú)]
    API --> C[(Cassandra / quản trị)]
    API --> E[(Elasticsearch / tìm kiếm)]
    API --> R[(Redis / cache dùng chung)]
    M -. phân công, bài tập, học liệu .-> N
    M -. nhật ký, từ vựng .-> E
    M -. nhật ký theo ngày .-> C
```

## MongoDB và các tham chiếu chính

```mermaid
erDiagram
    roles ||--o{ users : role_id
    users ||--o{ enrollments : user_id
    courses ||--o{ enrollments : course_id
    levels ||--o{ courses : level_id
    course_categories ||--o{ courses : category_id
    courses ||--o{ course_topic : course_id
    topics ||--o{ course_topic : topic_id
    courses ||--o{ units : course_id
    courses ||--o{ lessons : course_id
    units o|--o{ lessons : unit_id
    lessons ||--o{ lesson_prerequisites : lesson_id
    lessons ||--o{ lesson_prerequisites : prerequisite_lesson_id
    enrollments o|--o{ learning_sessions : enrollment_id
    learning_sessions o|--o{ learning_events : learning_session_id
    users ||--o{ learning_events : user_id
    learning_events ||--o{ learning_assistance_results : learning_event_id
    users ||--o{ progress : user_id
    lessons ||--o{ progress : lesson_id
    lessons ||--o{ quizzes : lesson_id
    quizzes ||--o{ questions : quiz_id
    questions ||--o{ answers : question_id
    users ||--o{ attempts : user_id
    quizzes ||--o{ attempts : quiz_id
    attempts ||--o{ attempt_answers : attempt_id
    questions ||--o{ attempt_answers : question_id
    lessons o|--o{ vocabularies : lesson_id
    topics o|--o{ vocabularies : topic_id
    vocabulary_decks ||--o{ vocabulary_deck_vocabulary : vocabulary_deck_id
    vocabularies ||--o{ vocabulary_deck_vocabulary : vocabulary_id
    vocabularies ||--o{ user_vocabularies : vocabulary_id
    users ||--o{ user_vocabularies : user_id
    user_vocabularies ||--o{ vocabulary_reviews : user_vocabulary_id
    users ||--o{ teacher_assignments : teacher_id
    users ||--o{ teacher_assignments : learner_id
    users ||--o{ assignments : teacher_id
    users ||--o{ assignments : learner_id
    users ||--o{ supervision_alerts : learner_id
    alert_rules ||--o{ supervision_alerts : alert_rule_id
    admin_import_runs ||--o{ staged_items : admin_import_run_id
```

Mỗi document nghiệp vụ dùng `_id` số nguyên, API trả về `id`. Đây là tham chiếu logic. MongoDB kiểm tra tính duy nhất qua `app/Support/MongoIndexes.php`. Ví dụ cặp user_id, lesson_id chỉ có một dòng progress. Một assignment trỏ đến lesson_id hoặc vocabulary_id. MongoDB giữ kết quả nộp bài để cả hai vai trò đọc cùng một trạng thái.

Các collection bổ sung gồm bookmarks, vocabulary_quiz_sessions, media_listening_sessions, learner_import_runs, learner_notification_reads, quota_policies, operations_audits, audit_logs, role_erasures. Hạ tầng sử dụng counters, migrations, failed_jobs, password_reset_tokens và sessions tùy cấu hình. Các collection có thể chỉ xuất hiện khi ghi lần đầu. Ba nguồn cũ intervention_notes, admin_preferences, admin_notification_reads được giữ cho bước nhập dữ liệu.

## Neo4j cho giáo viên

```mermaid
flowchart LR
    T((Teacher)) -->|SUPERVISES| L((Learner))
    T -->|ASSIGNED| L
    T -->|WROTE| N[InterventionNote]
    N -->|ABOUT| L
    C[Course] -->|HAS_UNIT| U[Unit]
    U -->|HAS_LESSON| B[Lesson]
    C -->|HAS_LESSON| B
    B -->|REQUIRES| P[Lesson]
    B -->|TEACHES| V[Vocabulary]
    V -->|IN_TOPIC| D[Topic]
```

Teacher, Learner, InterventionNote phân biệt bằng cặp space, id. Hai nút người dùng lấy ID từ users. Ghi chú là dữ liệu gốc trong Neo4j. POST /api/v1/teacher/intervention-notes ghi trực tiếp, GET /api/v1/teacher/learners/{learner}/notes đọc ghi chú của giáo viên hiện tại. GET /api/v1/teacher/learners thêm số bài và ghi chú trong supervision. Quyền truy cập luôn kiểm tra trực tiếp trên teacher_assignments kể cả khi cache còn hạn. Phạm vi mới có thể chưa có thống kê cho đến lần đồng bộ sau.

```cypher
MATCH (t:Teacher {space:'english_learning'})-[:SUPERVISES]->(l:Learner)
OPTIONAL MATCH (t)-[:WROTE]->(n:InterventionNote)-[:ABOUT]->(l)
RETURN t.id, l.id, count(n) AS notes
```

## Cassandra cho quản trị viên

Trong keyspace `english_admin`, mỗi truy vấn cung cấp đủ khóa phân vùng. Trường `space` lấy từ `MONGODB_DATABASE` để tách dữ liệu giữa các môi trường. Xem [lược đồ CQL](../scripts/nosql/cassandra/schema.cql) và [truy vấn mẫu](../scripts/nosql/queries/queries.cassandra.cql).

| Bảng | Khóa phân vùng | Chức năng |
|---|---|---|
| preferences | space, user_id | GET và PUT /api/v1/admin/preferences đọc và ghi tùy chọn thông báo và giao diện trong settings. |
| notification_reads | space, user_id | Mỗi alert_id có một read_at. Đánh dấu lại cùng thông báo không tạo dòng trùng. |
| audit_by_day | space, day_key | Bản sao rút gọn từ operations_audits và audit_logs. Sắp theo occurred_at giảm dần, sau đó event_key tăng dần. |

Ở trang `/audit-logs`, super admin chọn ngày. Ví dụ `GET /api/v1/admin/operations/audit-days?date=2026-11-15` trả tối đa 50 sự kiện mới nhất và `meta.source=cassandra`. Ngày tính theo giờ Việt Nam, thời điểm trong JSON là UTC. event_key ghép nguồn và ID để phân biệt hai sự kiện cùng thời điểm. Bảng này không lưu thông tin cá nhân hay nội dung trước và sau thay đổi.

Cassandra là nguồn chính cho tùy chọn và trạng thái đã đọc. Khi mất kết nối, các chức năng này trả 503. Hệ thống dọn hai loại dữ liệu này qua role_erasures khi xóa hoặc ẩn danh tài khoản. MongoDB giữ nhật ký gốc. Lệnh đồng bộ đọc lại hai nguồn và ghi theo khóa cố định, phù hợp với quy mô dữ liệu mẫu.

## Elasticsearch hỗ trợ tìm kiếm

| Index mặc định | Khóa và chức năng |
|---|---|
| english_learning_admin_audits | operations-ID hoặc legacy-ID, lọc action và occurred_at, thống kê 10 thao tác phổ biến |
| vocabularies | Bản sao từ vựng, tìm gần đúng và gợi ý khi nhập |

GET /api/v1/admin/operations trả về audit_summary. GET /api/v1/admin/operations/audit-events dùng Elasticsearch để lọc và phân trang rồi lấy thông tin người thao tác từ MongoDB. Khi tổng số nhật ký chưa khớp, tìm theo nội dung chi tiết, vượt giới hạn 10.000 hoặc lỗi chỉ mục, API dùng MongoDB. Xem meta.source để kiểm chứng.

## Redis cho cả ba vai trò

| Phạm vi khóa, sau tiền tố Laravel | Thời gian |
|---|---|
| dashboard:english_learning:catalog phiên bản và hash URI của danh sách khóa học, bài học, chủ đề, danh mục | 90 giây |
| dashboard:english_learning:catalog biến thể admin:summary | 60 giây |
| dashboard:english_learning:progress:{learner} theo giáo viên | 30 giây |

DB 1 lưu cache. Header X-Cache cho biết MISS, HIT hoặc BYPASS. Chỉ lưu phần JSON sau khi kiểm tra quyền. Observer đổi phiên bản sau commit khi model liên quan được lưu hoặc xóa. Các cập nhật hàng loạt bỏ qua observer có thể chờ hết TTL. DB 0 phục vụ phiên đăng nhập, hàng đợi Redis, leaderboard tuần và dau theo ngày. Hai thống kê cuối có TTL 14 ngày. Cache đọc lỗi có thể bỏ qua, nhưng hệ thống vẫn cần Redis cho phiên và hàng đợi.

## Cài đặt và kiểm tra

Chạy trong thư mục repo với Compose và .env đã cấu hình. Đặt NOSQL_ROLE_STORES=true, CACHE_STORE=redis, REDIS_CACHE_DB=1. MONGODB_DATABASE đặt tên cho không gian đồ thị và tiền tố index quản trị. Dùng chữ thường, số, gạch dưới hoặc gạch ngang. Các host nội bộ là mongo:27017 (rs0), neo4j:7687 (Bolt), cassandra:9042 (CQL), elasticsearch:9200 (HTTP), redis:6379. Bản cài trên máy này xuất cổng MongoDB 27217 và Elasticsearch 19200.

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan nosql:sync-roles --import-legacy
docker compose exec app php artisan nosql:sync-graph
docker compose exec app php artisan nosql:index-search
docker compose exec app php artisan nosql:status
docker compose exec -e MONGODB_URI=mongodb://mongo:27017/?replicaSet=rs0 -e REDIS_DB=13 -e REDIS_CACHE_DB=14 -e ROLE_STORES_LIVE=1 app php vendor/bin/phpunit --filter RoleStoresTest
```

## Chuyển dữ liệu

1. Sao lưu và tạm dừng ghi. Chạy `composer install`, khởi động Cassandra và chờ trạng thái healthy. Keyspace mẫu dùng một nút ở datacenter1.
2. Chạy `php artisan nosql:sync-roles --import-legacy`. Lệnh tạo ba bảng, đọc hai chỉ mục cũ `*_admin_preferences` và `*_admin_reads` trước khi nhập bản MongoDB còn thiếu. IF NOT EXISTS giữ thiết lập mới trong Cassandra khi chạy lại. Lệnh giữ nguyên dữ liệu cũ để đối chiếu.
3. Kiểm tra bằng `php artisan nosql:status`, cqlsh và giao diện trước khi mở ghi. Sau chuyển đổi, dùng `nosql:sync-roles` để cập nhật quan hệ, nhật ký theo ngày, chỉ mục và xử lý xóa tài khoản. Compose lên lịch mỗi 5 phút.
4. Để tạo dữ liệu mẫu, chạy RoleDemoSeeder sau TestUserSeeder và MongoSeeder. Tắt NOSQL_ROLE_STORES sẽ chuyển về dữ liệu cũ trong MongoDB và tạm dừng chức năng nhật ký theo ngày.

Xem [sao lưu và phục hồi](../scripts/nosql/BACKUP_RESTORE.md). Dùng Redis, Neo4j và Elasticsearch riêng khi kiểm thử E2E vì bộ kiểm thử tạo lại chỉ mục và đồ thị học liệu.
