# TÀI LIỆU ĐẶC TẢ YÊU CẦU PHẦN MỀM (SRS v2.0)
## HỆ THỐNG HỌC TIẾNG ANH TRỰC TUYẾN ĐA MÔ HÌNH CƠ SỞ DỮ LIỆU NOSQL (POLYGLOT PERSISTENCE)

---

### NHÓM THỰC HIỆN

| MSSV | Họ và tên | Vai trò | Phụ trách chính |
|---|---|---|---|
| **2001230257** | Đặng Nguyên Hoài | Thành viên | MongoDB Document Store, Migration/Indexes, Backup/Restore, Seeder |
| **2001230835** | Phạm Văn Tú | Thành viên | Redis (Leaderboard ZSET, HyperLogLog DAU, Session/Cache/Queue) & Elasticsearch (Fuzzy Search, Edge-Ngram Autocomplete) |
| **2001230909** | Nguyễn Hữu Thắng | Nhóm trưởng | Kiến trúc tổng thể, Neo4j Property Graph (`nosql:sync-graph`, Lesson Path), Frontend/Admin Next.js, Báo cáo & SRS |

---

### THÔNG TIN KIỂM SOÁT TÀI LIỆU

| Phiên bản | Ngày | Người soạn | Mô tả thay đổi |
|---|---|---|---|
| **1.0** | 2026-10-16 | Nhóm phát triển | Khởi tạo tài liệu SRS từ rà soát trực tiếp mã nguồn hệ thống (kiến trúc RDBMS ban đầu). |
| **1.1** | 2026-10-16 | Nhóm phát triển | Bổ sung Thông tin kiểm soát tài liệu, Danh sách yêu cầu chức năng có mã hóa (`FR-01`..`FR-30`), Yêu cầu giao diện ngoài và chỉ tiêu SLA. |
| **1.2** | 2026-10-16 | Nhóm phát triển | Hiệu chỉnh phân quyền 4 vai trò cố định (`learner`, `teacher`, `admin`, `super_admin`) và kiểm soát Gate/Policy. |
| **2.0** | 2026-11-29 | Nhóm phát triển | **Tái thiết kế toàn diện sang Kiến trúc Đa mô hình NoSQL (Polyglot Persistence)**: Thay thế hoàn toàn MySQL bằng **MongoDB 8 (Replica Set `rs0`)** làm CSDL chính (40 collections, bộ đếm `counters`, Partial Unique Index, `CascadesDeletes`, `lockForUpdate` write-touch), tích hợp **Redis 8** (Session, Cache, Queue, ZSET Weekly Leaderboard, HyperLogLog DAU), **Neo4j 5** (Đồ thị lộ trình bài học tiên quyết & từ vựng liên quan) và **Elasticsearch 8** (Tìm kiếm từ vựng mờ Fuzzy & gợi ý Edge-Ngram Autocomplete). Bổ sung `UC-08`..`UC-10` và `FR-31`..`FR-36`. |

---

## 1. GIỚI THIỆU

### 1.1. Mục đích của tài liệu
Tài liệu Đặc tả Yêu cầu Phần mềm (Software Requirements Specification — SRS) phiên bản **2.0** này định nghĩa đầy đủ các yêu cầu nghiệp vụ, yêu cầu chức năng, thiết kế cơ sở dữ liệu đa mô hình (Polyglot Persistence), giao diện tích hợp và chỉ tiêu phi chức năng của **Hệ thống Học tiếng Anh Trực tuyến (Linguist / LexiLingo Platform)**. Tài liệu là cơ sở chuẩn cho nhóm phát triển, kiểm thử tự động (558+ PHPUnit tests, 135+ Vitest tests, kiểm thử E2E 4 CSDL) và báo cáo học phần **Dữ liệu NoSQL (14DH)**.

### 1.2. Phạm vi hệ thống
Hệ thống cung cấp nền tảng học tiếng Anh có giám sát (Supervised English Learning) với 3 thành phần ứng dụng và 4 hệ quản trị cơ sở dữ liệu NoSQL chuyên biệt:
1. **Learner Web App (`frontend/` — Next.js 16)**: Giao diện học tập theo lộ trình khóa học/chương/bài học, tìm kiếm từ vựng thông minh (chịu lỗi chính tả & gợi ý khi gõ), ôn tập lặp lại ngắt quãng FSRS-6, làm bài kiểm tra (Lesson Quiz & Vocabulary Quiz), luyện nghe/phát âm AI (Shadowing & TraceCAG), xem bảng xếp hạng tuần và đồ thị bài học tiên quyết.
2. **Admin & Teacher Control Center (`admin-frontend/` — Next.js 16)**: Giao diện dành cho Giáo viên (theo dõi tiến độ, cảnh báo học tập, giao bài tập hỗ trợ, ghi chú can thiệp) và Quản trị viên / Super Admin (quản trị danh mục, duyệt nhập liệu hai pha từ LexiLingo, quản lý người dùng/vai trò, hạn ngạch AI, luật cảnh báo và nhật ký kiểm toán hợp nhất).
3. **Core API & Polyglot Data Layer (Laravel 13 / PHP 8.5)**: Tầng dịch vụ trung tâm điều phối 4 cơ sở dữ liệu NoSQL:
   - **MongoDB 8 (Replica Set `rs0`)**: Cơ sở dữ liệu **chính (Single Source of Truth)** lưu trữ toàn bộ 40 collections nghiệp vụ, vận hành và nhật ký sự kiện.
   - **Redis 8**: Lưu trữ In-Memory cho phiên đăng nhập (Session), bộ nhớ đệm (Cache), hàng đợi (Queue), bảng xếp hạng tuần (`ZSET`) và đếm người dùng hoạt động theo ngày (`HyperLogLog`).
   - **Neo4j 5**: Cơ sở dữ liệu đồ thị thuộc tính (Property Graph) mô hình hóa cấu trúc khóa học, chuỗi bài học tiên quyết đệ quy và mạng lưới từ vựng đồng chủ đề.
   - **Elasticsearch 8**: Công cụ tìm kiếm toàn văn (Full-Text Search) hỗ trợ tìm kiếm mờ (`fuzziness: AUTO`), đánh dấu từ khóa (`highlight`) và gợi ý tự động (`edge_ngram` 2..15 ký tự).

### 1.3. Từ viết tắt & thuật ngữ

| Từ viết tắt / Thuật ngữ | Giải nghĩa |
|---|---|
| **Polyglot Persistence** | Kiến trúc lưu trữ đa mô hình: kết hợp nhiều hệ CSDL NoSQL khác nhau trong cùng một hệ thống, mỗi hệ đảm nhận đúng bài toán tối ưu nhất của mô hình đó. |
| **BSON** | Binary JSON — định dạng nhị phân có kiểu dữ liệu phong phú (`UTCDateTime`, `Int32/Int64`, mảng và tài liệu lồng nhau gốc) của MongoDB. |
| **Replica Set (`rs0`)** | Cụm nhân bản MongoDB hỗ trợ giao dịch đa tài liệu (Multi-Document ACID Transactions) và Oplog. |
| **Partial Unique Index** | Chỉ mục duy nhất có điều kiện lọc (`partialFilterExpression`) trên MongoDB, cho phép nhiều tài liệu có trường `null` nhưng đảm bảo duy nhất khi trường mang giá trị thực (tương đương ràng buộc `UNIQUE` của SQL). |
| **ZSET (Sorted Set)** | Cấu trúc tập hợp có thứ tự của Redis, sắp xếp phần tử theo điểm số (`score`) với độ phức tạp $O(\log N)$, dùng cho bảng xếp hạng thời gian thực. |
| **HyperLogLog (HLL)** | Cấu trúc dữ liệu xác suất trên Redis (`PFADD`, `PFCOUNT`, `PFMERGE`) ước lượng số lượng phần tử duy nhất (cardinality) chỉ với ~12 KB bộ nhớ và sai số chuẩn ~0.81%. |
| **Property Graph / Cypher** | Mô hình đồ thị thuộc tính gồm Đỉnh (Node), Cạnh có hướng (Relationship) và Thuộc tính (Property), truy vấn bằng ngôn ngữ khai báo Cypher trên Neo4j. |
| **Edge N-Gram** | Bộ tách từ tiền tố (độ dài 2..15 ký tự) trong Elasticsearch giúp khớp tức thì từ vựng khi người học mới gõ vài chữ cái đầu. |
| **FSRS-6** | Free Spaced Repetition Scheduler v6 — thuật toán lập lịch ôn tập ngắt quãng dựa trên mô hình trí nhớ DSR (Difficulty, Stability, Retrievability). |
| **TraceCAG** | Dịch vụ AI phân tích lỗi câu trả lời và sinh gợi ý sư phạm có cấu trúc theo ngữ cảnh phiên học. |

### 1.4. Tổng quan cấu trúc tài liệu
Tài liệu gồm 10 chương: (1) Giới thiệu; (2) Mô tả tổng quan hệ thống; (3) Use Case & Yêu cầu chức năng (`UC-01`..`UC-10`, `FR-01`..`FR-36`); (4) Thiết kế CSDL Đa mô hình NoSQL; (5) Sơ đồ lớp; (6) Sơ đồ hoạt động; (7) Sơ đồ tuần tự; (8) Sơ đồ luồng dữ liệu DFD; (9) Yêu cầu giao diện ngoài; (10) Yêu cầu phi chức năng & SLA.

---

## 2. MÔ TẢ TỔNG QUAN HỆ THỐNG

### 2.1. Bối cảnh & kiến trúc tổng thể Đa mô hình (Polyglot Persistence)

```mermaid
flowchart TB
    subgraph Clients["Tầng Giao diện (Next.js 16 App Router)"]
        LFE["Learner Frontend (frontend/)\nCourses · Words (ES) · FSRS · Quiz · Progress (Redis)"]
        AFE["Admin & Teacher Frontend (admin-frontend/)\nCatalog · Import 2-Phase · Teacher Scope · Audit"]
    end

    subgraph Backend["Tầng Ứng dụng (Laravel 13 · PHP 8.5)"]
        API["REST API (/api/v1/* & /health)\nSession + CSRF Cookie + Role/Gate Policy"]
        SVC["Tầng Dịch vụ Đa mô hình\nMongoDocument · CascadesDeletes · MongoIndexes\nLeaderboardService · GraphSyncService · VocabularySearchService"]
        OBS["Eloquent Observers\nAttemptObserver · LearningEventObserver"]
    end

    subgraph NoSQL["Tầng Lưu trữ Đa mô hình NoSQL (4 Databases)"]
        MDB[("1. MongoDB 8 (Replica Set rs0)\nCSDL CHÍNH — 40 Collections\nNguồn sự thật duy nhất")]
        RDS[("2. Redis 8\nSession · Cache · Queue\nZSET Leaderboard · HLL DAU")]
        N4J[("3. Neo4j 5\nĐồ thị Lộ trình & Tiên quyết\n(Course/Unit/Lesson/Vocab/Topic)")]
        ES[("4. Elasticsearch 8\nIndex vocabularies\nFuzzy Search & Edge-Ngram")]
    end

    subgraph GUI["Công cụ Quản trị CSDL Trực quan (GUI Tools)"]
        ME["mongo-express (:8082)"]
        RC["Redis Commander (:8083)"]
        NB["Neo4j Browser (:7474)"]
    end

    LFE -->|Same-origin /api/v1| API
    AFE -->|Same-origin /api/v1| API
    API --> SVC
    SVC --> OBS
    SVC -->|ACID Tx / BSON CRUD / Aggregation| MDB
    SVC -->|Session / Cache / Queue / ZREVRANGE / PFCOUNT| RDS
    OBS -->|ZINCRBY + PFADD| RDS
    SVC -->|Bolt Cypher PREREQUISITE_CHAIN| N4J
    SVC -->|HTTP REST _search / _bulk| ES
    MDB -.->|nosql:sync-graph (1 Tx)| N4J
    MDB -.->|nosql:index-search --fresh| ES
    ME --- MDB
    RC --- RDS
    NB --- N4J
```

**Nguyên tắc thiết kế cốt lõi:**
1. **MongoDB là Nguồn sự thật duy nhất (Single Source of Truth)**: Toàn bộ 40 collections định danh bằng `_id` số nguyên tự tăng cấp phát nguyên tử qua collection `counters` (`MongoDocument::nextId`). Nhờ đó các đường dẫn REST (`/api/v1/lessons/12`) và khóa tham chiếu mềm (`user_id`, `lesson_id`, `event_id`) giữ tính tương thích tuyệt đối.
2. **Neo4j và Elasticsearch là các Read-Optimized Projections dựng lại được từ MongoDB**:
   - Lệnh `php artisan nosql:sync-graph` dựng lại toàn bộ đồ thị catalog trong **một giao dịch Neo4j duy nhất** (`DETACH DELETE` node catalog cũ rồi `UNWIND ... MERGE` theo lô 500 bản ghi), đảm bảo không bao giờ sót đỉnh/cạnh đã xóa ở MongoDB và người đọc không bao giờ thấy đồ thị dở dang.
   - Lệnh `php artisan nosql:index-search [--fresh]` nạp toàn bộ từ vựng qua Elasticsearch `_bulk` NDJSON API.
   - Khi truy vấn, kết quả trả về từ Neo4j và Elasticsearch **luôn được đối chiếu (reconcile) lại với MongoDB** để lọc bỏ bản ghi nháp/đã xóa và lấy dữ liệu mới nhất.
3. **Suy giảm duyên dáng (Graceful Degradation)**:
   - Khi **Elasticsearch** ngừng hoạt động: `VocabularySearchService` tự động ghi log cảnh báo và chuyển sang truy vấn biểu thức chính quy (`like`) trực tiếp trên **MongoDB** (`meta.source = "mongodb"`).
   - Khi **Neo4j** ngừng hoạt động: `LessonPathController` trả về danh sách tiên quyết/từ liên quan rỗng kèm `meta.source = "unavailable"`, không làm lỗi trang lộ trình khóa học.
   - Khi **Redis** gặp sự cố trên nhánh bảng xếp hạng/DAU: `LeaderboardService` bọc `try/catch` trả về mảng rỗng hoặc `0`, không làm gián đoạn việc ghi sự kiện học tập vào MongoDB.

### 2.2. Đối tượng người dùng & vai trò

| Vai trò (`roles.slug`) | Mô tả & Quyền hạn chính |
|---|---|
| **Guest (Khách)** | Xem danh mục khóa học/bài học/chủ đề đã xuất bản, tra cứu từ vựng (Elasticsearch fuzzy search & autocomplete), đăng ký tài khoản, đăng nhập Email hoặc Google/Facebook OAuth. |
| **Learner (`learner`)** | Ghi danh khóa học, học theo lộ trình cá nhân hóa, làm Lesson Quiz & Vocabulary Quiz, ôn thẻ từ vựng theo FSRS-6, luyện nghe/phát âm AI, xem bảng xếp hạng tuần (Redis) và đồ thị bài học tiên quyết (Neo4j). |
| **Teacher (`teacher`)** | Xem danh sách học viên thuộc phạm vi phụ trách (`teacher_assignments`), xem tiến độ và bằng chứng sự kiện học tập (`learning_events`), xử lý cảnh báo giám sát (`supervision_alerts`), giao bài tập hỗ trợ (`assignments`) và tạo ghi chú can thiệp (`intervention_notes`). |
| **Admin (`admin`)** | Đăng nhập bắt buộc qua Google OAuth nội bộ (`google.admin`), quản trị danh mục (Level, Category, Course, Unit, Lesson, Topic, Vocabulary, Deck, Quiz), khởi tạo tiến trình đồng bộ dữ liệu LexiLingo, quản lý tài khoản người dùng (tạo, khóa/mở khóa, xóa có kiểm tra ràng buộc `RESTRICT`). |
| **Super Admin (`super_admin`)** | Kế thừa toàn bộ quyền Admin; có thêm quyền duyệt & áp dụng dữ liệu import đã staged (`apply-content-import` kèm xác thực bước 2 Google trong 15 phút), gán phạm vi Giáo viên – Học viên, đổi vai trò người dùng, cấu hình chính sách hạn ngạch (`quota_policies`), luật cảnh báo (`alert_rules`) và tra cứu dòng sự kiện kiểm toán hợp nhất (`operations_audits` + `audit_logs`). |

### 2.3. Công nghệ sử dụng

| Tầng | Công nghệ / Phiên bản | Vai trò |
|---|---|---|
| **Backend API** | PHP 8.5, Laravel 13.8 | REST API, xác thực Session/CSRF, điều phối đa CSDL, Queue Worker |
| **CSDL Chính (Document)** | MongoDB 8.0 (`replicaSet=rs0`), `mongodb/laravel-mongodb` 5.11 | Lưu trữ toàn bộ 40 collections, Transaction ACID, Aggregation Pipeline |
| **CSDL In-Memory (Key-Value)** | Redis 8.0 (`phpredis`) | Session, Cache, Queue, Weekly Leaderboard (`ZSET`), DAU (`HyperLogLog`) |
| **CSDL Đồ thị (Graph)** | Neo4j 5 Community, `laudis/neo4j-php-client` 3.6 | Lưu trữ & duyệt đồ thị lộ trình bài học tiên quyết và từ vựng đồng chủ đề |
| **Công cụ Tìm kiếm (Search)** | Elasticsearch 8.15 (REST HTTP API) | Tìm kiếm từ vựng toàn văn, chịu lỗi chính tả (`fuzziness: AUTO`), gợi ý `edge_ngram` |
| **Công cụ GUI CSDL** | mongo-express 1.0 (`:8082`), Redis Commander (`:8083`), Neo4j Browser (`:7474`) | Giao diện trực quan phục vụ quản trị, kiểm thử và trình diễn truy vấn NoSQL |
| **Frontend** | Next.js 16.4.6, React 19.2, TypeScript 5, Tailwind CSS 4 | Ứng dụng Learner (`frontend/`) và ứng dụng Admin (`admin-frontend/`) |
| **Kiểm thử & CI/CD** | PHPUnit 12, Laravel Pint, Vitest 4, Docker Compose, GitHub Actions, Fly.io + MongoDB Atlas | Kiểm thử đơn vị, tích hợp, E2E 4 CSDL và triển khai đám mây |

---

## 3. USE CASE — YÊU CẦU CHỨC NĂNG

### 3.1. Sơ đồ Use Case tổng quan

```mermaid
flowchart LR
    Guest(["Khách (Guest)"])
    Learner(["Người học (Learner)"])
    Teacher(["Giáo viên (Teacher)"])
    Admin(["Quản trị viên (Admin)"])
    Super(["Super Admin"])

    Learner --> Guest
    Super --> Admin

    subgraph LearnerUC["Phân hệ Người học & Tra cứu Đa mô hình"]
        UC1("UC-01: Đăng ký / Đăng nhập\n(Email & Google/Facebook OAuth)")
        UC2("UC-02: Ghi danh & Học theo\nLộ trình Khóa học (MongoDB)")
        UC3("UC-03: Làm Quiz Bài học\n& Chấm điểm tự động")
        UC4("UC-04: Ôn tập Từ vựng\nNgắt quãng FSRS-6")
        UC8("UC-08: Tìm kiếm Từ vựng Mờ (Fuzzy)\n& Gợi ý Autocomplete (Elasticsearch)")
        UC9("UC-09: Xem Chuỗi Tiên quyết Đệ quy\n& Từ liên quan (Neo4j Graph)")
        UC10("UC-10: Xem Bảng xếp hạng Tuần\n& Hoạt động Cộng đồng (Redis)")
    end

    subgraph TeacherUC["Phân hệ Giám sát Học tập"]
        UC5("UC-05: Giáo viên giao Bài tập\nHỗ trợ (Assignment)")
        UC6("UC-06: Xử lý Cảnh báo Giám sát\n& Ghi chú Can thiệp")
    end

    subgraph AdminUC["Phân hệ Quản trị & Vận hành"]
        UC7("UC-07: Quản trị Danh mục Catalog\n& Đồng bộ Đồ thị/Chỉ mục")
        UC11("UC-11: Nhập liệu LexiLingo 2 Pha\n& Kiểm toán Hợp nhất (Super Admin)")
    end

    Guest --> UC1
    Guest --> UC8
    Learner --> UC2
    Learner --> UC3
    Learner --> UC4
    Learner --> UC9
    Learner --> UC10
    Teacher --> UC5
    Teacher --> UC6
    Admin --> UC7
    Super --> UC11
```

### 3.2. Đặc tả chi tiết các Use Case trọng tâm (Bổ sung các Use Case Đa mô hình NoSQL)

#### UC-08. Tìm kiếm từ vựng mờ (Fuzzy Search) và Gợi ý tự động (Autocomplete) trên Elasticsearch
- **Tác nhân**: Khách (Guest) hoặc Người học (Learner).
- **Tiền điều kiện**: Collection `vocabularies` trên MongoDB đã có dữ liệu; chỉ mục `vocabularies` trên Elasticsearch đã được đồng bộ qua `php artisan nosql:index-search` (hoặc hệ thống tự chuyển sang nhánh dự phòng MongoDB nếu Elasticsearch tắt).
- **Luồng sự kiện chính**:
  1. Người dùng nhập từ khóa (từ 2 ký tự trở lên, ví dụ `"ap"`) vào ô tìm kiếm trên trang Từ vựng (`/vocabulary`).
  2. Giao diện gọi `GET /api/v1/vocabulary/suggest?q=ap` (debounce 180ms).
  3. `VocabularySearchService::suggest()` gửi truy vấn `match` trên trường con `word.autocomplete` (sử dụng bộ phân tích `edge_ngram` 2..15 ký tự) tới Elasticsearch, sau đó đối chiếu danh sách `id` với MongoDB để loại bỏ từ đã xóa và trả về tối đa 8 từ gợi ý (`apple`, `apricot`, `appetizer`, `application`...).
  4. Người dùng chọn một gợi ý hoặc nhấn **Tìm** với từ khóa có thể sai chính tả (ví dụ `"aple"`) kèm bộ lọc `topic_id` hoặc `tags`.
  5. Giao diện gọi `GET /api/v1/vocabulary/search?q=aple&topic_id=...`.
  6. `VocabularySearchService::search()` thực thi truy vấn `bool` gồm `multi_match` trên `['word^3', 'word.autocomplete', 'meaning^2', 'definition', 'translation']` với `fuzziness: "AUTO"`, mệnh đề `filter` (`term` trên `topic_id`, `lesson_id`, `part_of_speech`, `difficulty_level`, `tags`) và `highlight`.
  7. Hệ thống nạp dữ liệu thực thể mới nhất từ MongoDB (`Vocabulary::with(['topic', 'lesson'])` kèm trạng thái `is_bookmarked` của người dùng hiện tại) và trả về kết quả kèm `meta.source = "elasticsearch"`.
- **Luồng ngoại lệ (Elasticsearch ngừng hoạt động)**:
  - Bước 6a: Nếu kết nối REST tới Elasticsearch lỗi hoặc quá thời gian chờ (timeout 5s), hệ thống ghi cảnh báo log và tự động gọi `mongoFallback()` truy vấn biểu thức chính quy trên MongoDB, trả kết quả hợp lệ kèm `meta.source = "mongodb"`.

#### UC-09. Truy vấn lộ trình bài học tiên quyết đệ quy và từ vựng mở rộng trên đồ thị Neo4j
- **Tác nhân**: Người học đã đăng nhập (Learner).
- **Tiền điều kiện**: Người học đang xem chi tiết lộ trình khóa học (`/courses/{id}`); đồ thị Neo4j đã được đồng bộ qua `php artisan nosql:sync-graph`.
- **Luồng sự kiện chính**:
  1. Trên một bài học khả dụng hoặc đã hoàn thành, người học bấm nút **"Chi tiết lộ trình"**.
  2. Giao diện gọi `GET /api/v1/lessons/{lesson}/path`.
  3. `LessonPathController` kiểm tra bài học tồn tại và đang ở trạng thái hiển thị cho người học (`visibleToLearners()`) trên MongoDB.
  4. `GraphSyncService::lessonPath()` mở kết nối Bolt tới Neo4j và thực thi 2 truy vấn Cypher:
     - Truy vấn đệ quy độ dài biến thiên `MATCH (l:Lesson {id: $id}) MATCH p = (l)-[:REQUIRES*1..]->(pre:Lesson) RETURN pre.id AS id, pre.title AS title, max(length(p)) AS depth ORDER BY depth DESC, id` để lấy toàn bộ chuỗi bài học tiên quyết trực tiếp và gián tiếp (bài có `depth` lớn nhất xếp trước).
     - Truy vấn lan truyền qua chủ đề `MATCH (l:Lesson {id: $id})-[:TEACHES]->(:Vocabulary)-[:IN_TOPIC]->(t:Topic)<-[:IN_TOPIC]-(v:Vocabulary) WHERE NOT (l)-[:TEACHES]->(v) RETURN DISTINCT v.id AS id, v.word AS word, t.name AS topic ORDER BY word LIMIT 20` để gợi ý các từ vựng cùng chủ đề thuộc bài học khác.
  5. Controller đối chiếu danh sách `id` trả về từ Neo4j với MongoDB để lọc bỏ các bài học hoặc từ vựng thuộc bài học chưa xuất bản (`draft`), rồi trả về kèm `meta.source = "neo4j"`.
- **Luồng ngoại lệ (Neo4j ngừng hoạt động)**:
  - Bước 4a: Nếu kết nối Bolt lỗi, dịch vụ trả về `null`; Controller trả về mảng rỗng với HTTP 200 và `meta.source = "unavailable"`.

#### UC-10. Ghi nhận sự kiện học tập thời gian thực và cập nhật Bảng xếp hạng tuần / DAU trên Redis
- **Tác nhân**: Người học (Learner) và Hệ thống (`LearningEventObserver`).
- **Luồng sự kiện chính**:
  1. Khi người học nộp câu trả lời trong phiên học (`POST /api/v1/learning/sessions/{session}/attempts`) hoặc hoàn thành hoạt động học tập, hệ thống ghi một tài liệu mới vào collection `learning_events` trên MongoDB trong giao dịch ACID.
  2. Ngay khi tài liệu `LearningEvent` được tạo, `LearningEventObserver::created()` tự động kích hoạt:
     - Nếu `event_type === 'answer'` và `is_correct === true`: gọi `LeaderboardService::increment($userId)` thực thi lệnh Redis `ZINCRBY leaderboard:{YYYY-Www} 1 "{userId}"` và đặt `EXPIRE` 14 ngày.
     - Với mọi loại sự kiện học tập: gọi `LeaderboardService::trackActive($userId)` thực thi lệnh Redis `PFADD dau:{YYYY-MM-DD} "{userId}"` (HyperLogLog) và đặt `EXPIRE` 14 ngày.
  3. Khi người học mở trang Tiến độ (`/progress`), giao diện gọi `GET /api/v1/leaderboard?limit=5`.
  4. `LeaderboardService::top()` gọi `ZREVRANGE leaderboard:{YYYY-Www} 0 4 WITHSCORES` lấy Top N `user_id` kèm điểm số, thực hiện **đúng 1 truy vấn** `User::whereIn('id', ...)->pluck('name', 'id')` trên MongoDB để ghép tên hiển thị, và gọi `PFCOUNT dau:{YYYY-MM-DD}` để trả về số người học hoạt động trong ngày.

### 3.3. Danh sách yêu cầu chức năng (Functional Requirements `FR-01`..`FR-36`)

| Mã YC | Nhóm chức năng | Mô tả yêu cầu chi tiết | CSDL liên quan |
|---|---|---|---|
| **FR-01** | Xác thực & Phiên | Đăng ký tài khoản người học bằng email/mật khẩu, kiểm tra trùng email bằng Partial Unique Index và gửi email xác minh. | MongoDB, Redis |
| **FR-02** | Xác thực & Phiên | Đăng nhập bằng email/mật khẩu, lưu phiên làm việc trên Redis (`SESSION_DRIVER=redis`), từ chối tài khoản có `locked_at != null`. | MongoDB, Redis |
| **FR-03** | Xác thực & Phiên | Đăng nhập OAuth qua Google/Facebook cho Learner; chặn xung đột nếu email thuộc tài khoản có vai trò khác Learner. | MongoDB, Redis |
| **FR-04** | Xác thực & Phiên | Đăng nhập Google OAuth riêng cho Admin/Super Admin (`/api/v1/auth/oauth/google/admin`), kiểm tra whitelist và ghi dấu thời gian xác thực bước 2 (`RecentGoogleAdmin`). | MongoDB, Redis |
| **FR-05** | Hồ sơ & Quyền riêng tư | Cập nhật hồ sơ, đổi mật khẩu và xóa/ẩn danh hóa tài khoản (`AnonymizeAccount`) trong một giao dịch MongoDB: xóa dữ liệu cá nhân, ẩn danh hóa tài khoản nhưng giữ lại nhật ký kiểm toán đã làm sạch PII. | MongoDB, Redis |
| **FR-06** | Danh mục Catalog | Xem danh sách khóa học, chương (`units`), bài học (`lessons`), chủ đề (`topics`), cấp độ (`levels`) đã xuất bản (`visibleToLearners`). | MongoDB |
| **FR-07** | Danh mục Catalog | Quản lý quan hệ nhiều-nhiều (`course_topic`, `lesson_prerequisites`, `vocabulary_deck_vocabulary`) qua các collection pivot riêng bằng `MongoPivotBelongsToMany` (hỗ trợ `sync`, `attach`, `detach`, `withPivot`, `orderByPivot`). | MongoDB |
| **FR-08** | Ghi danh & Lộ trình | Ghi danh khóa học idempotent theo `X-Request-ID` và `(user_id, course_id)` unique index; tính toán trạng thái mở khóa bài học theo điều kiện tiên quyết (`CourseLearningPath`). | MongoDB |
| **FR-09** | Phiên học tập | Khởi tạo hoặc tiếp tục phiên học (`learning_sessions`), khóa tài liệu bằng `lockForUpdate()` (ghi chạm `_lock` + retry `WriteConflict`) để chống tạo trùng phiên đang hoạt động. | MongoDB |
| **FR-10** | Phiên học tập | Chấm câu trả lời từ vựng trong phiên học, khởi tạo thẻ `user_vocabularies` nếu chưa có và ghi sự kiện `learning_events` idempotent theo `request_id`. | MongoDB, Redis |
| **FR-11** | Quiz bài học | Khởi tạo hoặc khôi phục lượt làm bài quiz (`attempts`), khóa câu trả lời sau khi nộp (`attempt_answers`) và chấm điểm khi hoàn tất. | MongoDB |
| **FR-12** | Tiến độ bài học | Tự động ghi nhận hoàn thành phần Quiz qua `AttemptObserver` và phần Từ vựng qua `ProgressService`; chỉ đánh dấu bài học `completed` khi hoàn tất đủ các thành phần bài học hiện có. | MongoDB |
| **FR-13** | Ôn tập FSRS-6 | Xem trước khoảng cách lịch ôn (`POST /api/v1/fsrs/preview`) cho 4 mức đánh giá (`Again=1`, `Hard=2`, `Good=3`, `Easy=4`) mà không ghi DB. | MongoDB |
| **FR-14** | Ôn tập FSRS-6 | Ghi nhận lượt ôn thẻ FSRS (`POST /api/v1/fsrs/review`) trong giao dịch MongoDB: kiểm tra `base_revision`, cập nhật `stability`, `difficulty`, `due_at`, lưu `vocabulary_reviews` và `learning_events`. | MongoDB, Redis |
| **FR-15** | Thống kê FSRS | Tổng hợp chỉ số sức khỏe trí nhớ (Retention, Stability trung bình, phân bố trạng thái thẻ, dự báo 7 ngày tới) trên bảng điều khiển Tiến độ. | MongoDB |
| **FR-16** | Công cụ Người học | Quản lý đánh dấu trang (`bookmarks`) cho từ vựng và bài học; làm quiz từ vựng tự chọn (`vocabulary_quiz_sessions`); nhập danh sách từ cá nhân (`learner_import_runs`). | MongoDB |
| **FR-17** | Luyện nghe Media | Tìm kiếm video/kênh YouTube qua proxy, lưu tiến độ xem và điểm phát âm shadowing cao nhất trong `media_listening_sessions`. | MongoDB, Redis |
| **FR-18** | AI & TraceCAG | Proxy dịch thuật, TTS, STT, chấm phát âm và phân tích sư phạm TraceCAG (`/api/v1/ai/trace-cag`), lưu kết quả cấu trúc vào `learning_assistance_results` và tự động fallback khi AI upstream lỗi. | MongoDB |
| **FR-19** | Giám sát & Cảnh báo | Tự động đánh giá luật cảnh báo (`alert_rules`) sau mỗi sự kiện học tập và phát sinh `supervision_alerts` chống trùng theo `active_fingerprint`. | MongoDB |
| **FR-20** | Không gian Giáo viên | Giáo viên xem danh sách học viên trong phạm vi được gán, xem bằng chứng sự kiện học tập (`learning_events`), giao bài tập hỗ trợ (`assignments`), ghi chú can thiệp (`intervention_notes`) và đóng cảnh báo. | MongoDB |
| **FR-21** | Quản trị Danh mục | Admin thực hiện CRUD đầy đủ trên Level, Topic, Category, Course, Unit, Lesson, Vocabulary, Deck, Quiz/Question/Answer kèm kiểm soát quyền sở hữu nguồn (`HasCatalogOwnership`). | MongoDB |
| **FR-22** | Toàn vẹn Xóa (FK Parity) | Thực thi luật xóa đa tầng trong giao dịch MongoDB qua trait `CascadesDeletes`: chặn xóa (`RESTRICT` -> HTTP 409/422) khi còn dữ liệu phụ thuộc, xóa lan truyền (`CASCADE`) hoặc làm rỗng khóa ngoại (`SET NULL`). | MongoDB |
| **FR-23** | Nhập liệu 2 Pha | Đặt khóa tiến trình (`admin_import_locks`), kéo dữ liệu từ LexiLingo qua hàng đợi Redis (`RunAdminImport`), phân loại bản ghi vào `staged_items` và ghi lỗi chi tiết vào `lexilingo_import_failures`. | MongoDB, Redis |
| **FR-24** | Duyệt & Áp dụng Import | Super Admin có xác thực Google mới trong 15 phút duyệt và áp dụng bản ghi `staged_items` vào catalog, đối chiếu `catalog_revision` để tránh ghi đè chỉnh sửa thủ công và chỉ nâng `lexilingo_import_checkpoints.cursor` khi hoàn tất. | MongoDB |
| **FR-25** | Quản trị Người dùng | Admin xem danh sách, tạo người dùng mới (đánh dấu đã xác minh email), khóa/mở khóa tài khoản (chặn tự khóa mình hoặc khóa Admin cuối cùng), xóa tài khoản chưa phát sinh dữ liệu ràng buộc. | MongoDB, Redis |
| **FR-26** | Quản trị Super Admin | Quản lý phân công Giáo viên – Học viên, đổi vai trò, tạo phiên bản chính sách hạn ngạch (`quota_policies`) và luật cảnh báo (`alert_rules`). | MongoDB |
| **FR-27** | Kiểm toán Hợp nhất | Ghi nhận mọi thao tác nhạy cảm vào `operations_audits` (kèm `before_state`/`after_state` dạng BSON gốc) và `audit_logs`; cung cấp API hợp nhất dòng thời gian kiểm toán cho Super Admin. | MongoDB |
| **FR-28** | Di trú SQL sang NoSQL | Cung cấp lệnh `php artisan nosql:import-legacy-sql` sao chép toàn bộ dữ liệu từ hệ RDBMS cũ sang MongoDB, giữ nguyên `_id` số nguyên, ép kiểu BSON (`UTCDateTime`, boolean, embedded object) và đồng bộ bộ đếm `counters`. | MongoDB |
| **FR-29** | Sao lưu & Phục hồi | Cung cấp bộ script `scripts/nosql/{backup,restore,export,import}.sh` thực hiện `mongodump --archive --gzip`, `BGSAVE` Redis RDB, `neo4j-admin database dump`, kiểm tra mã băm `SHA256SUMS` và phục hồi an toàn vào DB tạm `<db>_restore`. | MongoDB, Redis, Neo4j |
| **FR-30** | Kiểm tra Sức khỏe | Endpoint `GET /health` và `GET /api/v1/health` thực hiện lệnh `ping` thật tới MongoDB và Redis, trả HTTP 200 khi khỏe mạnh và HTTP 503 khi mất kết nối. | MongoDB, Redis |
| **FR-31** | Bảng xếp hạng Tuần | Tự động cộng điểm vào Redis Sorted Set (`leaderboard:{YYYY-Www}`, TTL 14 ngày) mỗi khi người học trả lời đúng và cung cấp API `GET /api/v1/leaderboard` kèm giao diện vinh danh trên trang Tiến độ. | Redis, MongoDB |
| **FR-32** | Đếm DAU Xác suất | Tự động ghi nhận người dùng hoạt động hằng ngày bằng cấu trúc Redis HyperLogLog (`dau:{YYYY-MM-DD}`, TTL 14 ngày) và trả về chỉ số DAU thời gian thực. | Redis |
| **FR-33** | Đồng bộ Đồ thị Neo4j | Cung cấp lệnh `php artisan nosql:sync-graph` tạo 5 ràng buộc duy nhất và dựng lại toàn bộ đồ thị `(Course)-[:HAS_UNIT]->(Unit)-[:HAS_LESSON]->(Lesson)`, `(Lesson)-[:REQUIRES]->(Lesson)`, `(Lesson)-[:TEACHES]->(Vocabulary)-[:IN_TOPIC]->(Topic)` trong một giao dịch Neo4j duy nhất. | Neo4j, MongoDB |
| **FR-34** | Truy vấn Lộ trình Đồ thị | Cung cấp API `GET /api/v1/lessons/{lesson}/path` và giao diện tra cứu chuỗi bài học tiên quyết đệ quy mọi độ sâu cùng từ vựng mở rộng đồng chủ đề từ Neo4j, có lọc quyền hiển thị theo MongoDB. | Neo4j, MongoDB |
| **FR-35** | Đánh chỉ mục Tìm kiếm | Cung cấp lệnh `php artisan nosql:index-search [--fresh]` khởi tạo index `vocabularies` với bộ lọc `edge_ngram` (2..15) và nạp toàn bộ từ vựng lên Elasticsearch theo lô `_bulk` NDJSON. | Elasticsearch, MongoDB |
| **FR-36** | Tìm kiếm Mờ & Gợi ý | Cung cấp API `GET /api/v1/vocabulary/search` (fuzzy `AUTO`, highlight, lọc theo `topic_id`, `lesson_id`, `part_of_speech`, `difficulty_level`, `tags`), `GET /api/v1/vocabulary/suggest` (autocomplete) và tự động fallback sang MongoDB khi Elasticsearch tắt. | Elasticsearch, MongoDB |

---

## 4. THIẾT KẾ CƠ SỞ DỮ LIỆU ĐA MÔ HÌNH (POLYGLOT DATA MODEL)

### 4.1. Mô hình Tài liệu trên MongoDB 8 (CSDL Chính — 40 Collections)

#### 4.1.1. Chiến lược Định danh, Ràng buộc Duy nhất & Toàn vẹn Tham chiếu
1. **Định danh số nguyên tự tăng (`_id: int`)**:
   - Mọi model nghiệp vụ kế thừa lớp trừu tượng `App\Models\MongoDocument`.
   - Khi thêm mới tài liệu chưa có khóa, `MongoDocument::nextId($collection)` thực hiện lệnh nguyên tử `findOneAndUpdate(['_id' => $collection], ['$inc' => ['seq' => 1]], ['upsert' => true])` trên collection `counters`.
   - Khi tuần tự hóa sang mảng/JSON (`attributesToArray`), trường `_id` được ánh xạ thành `id` ở đầu đối tượng; `MongoQueryBuilder` tự động ép kiểu chuỗi chữ số từ URL/Request sang `int` cho mọi cột `id`, `_id`, `*_id` (trừ các cột định danh chuỗi ngoại vi: `external_id`, `google_id`, `request_id`, `target_id`, `subject_id`, `notification_key`).
2. **Chỉ mục Duy nhất Từng phần (Partial Unique Indexes — `App\Support\MongoIndexes`)**:
   - Thay thế hoàn toàn ràng buộc `UNIQUE` của SQL. Mọi unique index đều kèm `partialFilterExpression` chỉ đánh chỉ mục khi các trường khóa thuộc kiểu khác `null`, cho phép nhiều bản ghi mang giá trị `null` (ví dụ `users.google_id` hoặc `lessons.external_id`).
   - Khi vi phạm trùng khóa (mã lỗi MongoDB `E11000`), `MongoDocument::performInsert` chuyển đổi ngoại lệ `BulkWriteException` thành `UniqueConstraintViolationException` của Laravel để toàn bộ cơ chế xử lý idempotency hoạt động thống nhất.
3. **Đồng bộ Khóa dòng (`lockForUpdate`) & Giao dịch ACID (`MongoConnection::transaction`)**:
   - Bên trong giao dịch replica set, `MongoQueryBuilder::getFresh()` với `lockForUpdate()` thực hiện **ghi chạm (write-touch)** (`$set: {'_lock': true}` rồi `$unset: {'_lock': ''}`) trước khi đọc tài liệu.
   - Mọi giao dịch đồng thời cố gắng khóa hoặc sửa cùng tài liệu sẽ gặp `WriteConflict` (nhãn `TransientTransactionError`) và được `MongoConnection::transaction()` tự động thử lại trên snapshot mới với jitter backoff (tối đa 8 lần).
4. **Toàn vẹn Tham chiếu Đa tầng (`App\Models\Concerns\CascadesDeletes`)**:
   - Mỗi model khai báo phương thức `deleteRules()` gồm 4 nhóm chạy trong cùng một giao dịch MongoDB khi gọi `$model->delete()`:
     - `restrict`: Kiểm tra sự tồn tại của bản ghi con trước mọi thao tác; nếu còn dữ liệu phụ thuộc sẽ ném `DeleteRestrictedException` (HTTP 409/422) và giữ nguyên toàn bộ dữ liệu.
     - `cascade`: Tải từng model con và gọi `->each->delete()` đệ quy để kích hoạt tiếp luật xóa của các tầng cháu.
     - `pivots`: Xóa các tài liệu liên kết trong các collection trung gian nhiều-nhiều.
     - `nullify`: Cập nhật khóa ngoại ở các collection nhật ký/tham chiếu mềm về `null` (`ON DELETE SET NULL`).

#### 4.1.2. Danh mục 40 Collections theo 5 Phân hệ

| Phân hệ | Tên Collection | Khóa chính & Unique Index (`MongoIndexes::UNIQUE`) | Query Index (`MongoIndexes::QUERY`) & Cấu trúc BSON lồng nhau | Luật xóa (`CascadesDeletes`) |
|---|---|---|---|---|
| **1. Người dùng & Phân quyền** | `roles` | `_id: int`; Unique: `(name)`, `(slug)` | — | `nullify`: `users.role_id` |
| | `users` | `_id: int`; Unique: `(email)`, `(google_id)` | — | `restrict`: `teacher_assignments`, `assignments`, `intervention_notes`, `supervision_alerts.learner_id`, `admin_import_runs`; `cascade`: `enrollments`, `learning_sessions`, `attempts`, `progress`, `bookmarks`, `user_vocabularies`, `learning_events`, `media_listening_sessions`, `vocabulary_quiz_sessions`, `admin_preferences`; `pivots`: `learner_import_runs`, `learner_notification_reads`, `admin_notification_reads`; `nullify`: `alert_rules`, `quota_policies`, `supervision_alerts.(assignee_id\|resolved_by)`, `operations_audits`, `audit_logs` |
| | `teacher_assignments` | `_id: int`; Unique: `(teacher_id, learner_id)` | — | — |
| | `admin_preferences` | `_id / user_id: int` | Nhúng BSON: `notifications`, `ui` | — |
| | `quota_policies` | `_id: int`; Unique: `(version)` | Nhúng BSON: `limits` | — |
| | `alert_rules` | `_id: int`; Unique: `(rule_key, version)` | Nhúng BSON: `parameters` | `nullify`: `supervision_alerts.alert_rule_id` |
| **2. Danh mục Catalog** | `levels` | `_id: int`; Unique: `(slug)` | — | `nullify`: `courses.level_id` |
| | `topics` | `_id: int`; Unique: `(slug)`, `(source_system, external_id)` | Nhúng BSON: `source_snapshot` | `pivots`: `course_topic`; `nullify`: `vocabularies.topic_id` |
| | `course_categories` | `_id: int`; Unique: `(slug)`, `(source_system, external_id)` | Nhúng BSON: `source_snapshot` | `nullify`: `courses.category_id` |
| | `courses` | `_id: int`; Unique: `(slug)`, `(source_system, external_id)` | Nhúng BSON: `source_snapshot` | `restrict`: `enrollments`; `cascade`: `units`, `lessons`, `learning_sessions`; `pivots`: `course_topic` |
| | `units` | `_id: int`; Unique: `(source_system, external_id)`, `(course_id, sort_order)` | Nhúng BSON: `source_snapshot` | `nullify`: `lessons.unit_id` |
| | `lessons` | `_id: int`; Unique: `(source_system, external_id)`, `(course_id, slug)` | `(course_id)`, `(unit_id)`, `(status)`; Nhúng BSON: `source_snapshot` | `cascade`: `quizzes`, `progress`, `bookmarks`, `assignments`; `pivots`: `lesson_prerequisites (lesson_id & prerequisite_lesson_id)`; `nullify`: `vocabularies.lesson_id`, `learning_sessions.lesson_id` |
| | `vocabularies` | `_id: int`; Unique: `(source_system, external_id)`, `(import_fingerprint)` | `(lesson_id)`, `(topic_id)`, `(word)`; Nhúng BSON: `translation`, `tags`, `source_snapshot` | `cascade`: `bookmarks`, `user_vocabularies`, `assignments`; `pivots`: `vocabulary_deck_vocabulary` |
| | `vocabulary_decks` | `_id: int`; Unique: `(slug)` | — | `pivots`: `vocabulary_deck_vocabulary` |
| | `quizzes` | `_id: int`; Unique: `(external_id)` | `(lesson_id)` | `cascade`: `questions`, `attempts` |
| | `questions` | `_id: int`; Unique: `(external_id)` | `(quiz_id)` | `cascade`: `answers`, `attempt_answers` |
| | `answers` | `_id: int`; Unique: `(external_id)` | `(question_id)` | `nullify`: `attempt_answers.answer_id` |
| | `course_topic` | `_id: int`; Unique: `(course_id, topic_id)` | Collection Pivot N–N | — |
| | `lesson_prerequisites` | `_id: int`; Unique: `(lesson_id, prerequisite_lesson_id)` | Collection Pivot N–N (cạnh đồ thị `REQUIRES`) | — |
| | `vocabulary_deck_vocabulary` | `_id: int`; Unique: `(vocabulary_deck_id, vocabulary_id)` | Collection Pivot N–N kèm `sort_order` | — |
| **3. Học tập & FSRS** | `enrollments` | `_id: int`; Unique: `(user_id, course_id)` | — | `cascade`: `learning_sessions` |
| | `learning_sessions` | `_id: int` | `(user_id, status)`, `(enrollment_id)`; Nhúng BSON: `summary` | `nullify`: `learning_events.learning_session_id` |
| | `progress` | `_id: int`; Unique: `(user_id, lesson_id)` | `vocabulary_completed_at`, `quiz_completed_at`, `completed_at` | — |
| | `attempts` | `_id: int`; Unique: `(user_id, active_quiz_id)` | `(user_id, quiz_id)` | `cascade`: `attempt_answers`; `nullify`: `learning_events.attempt_id` |
| | `attempt_answers` | `_id: int`; Unique: `(attempt_id, question_id)` | Bản chụp `question_content`, `answer_content` | — |
| | `bookmarks` | `_id: int`; Unique: `(user_id, vocabulary_id, bookmark_type)`, `(user_id, lesson_id, bookmark_type)` | — | — |
| | `user_vocabularies` | `_id: int`; Unique: `(user_id, vocabulary_id)` | `(user_id, due_at)` (truy vấn thẻ FSRS đến hạn) | `cascade`: `vocabulary_reviews` |
| | `vocabulary_reviews` | `_id: int`; Unique: `(request_id)` | `(user_vocabulary_id, reviewed_at desc)` | `nullify`: `learning_events.vocabulary_review_id` |
| | `vocabulary_quiz_sessions` | `_id: int` | Nhúng BSON: `word_ids`, `answers` | — |
| | `assignments` | `_id: int`; Unique: `(teacher_id, learner_id, active_lesson_id)`, `(teacher_id, learner_id, active_vocabulary_id)` | — | `nullify`: `learning_sessions.assignment_id`, `intervention_notes.assignment_id` |
| | `intervention_notes` | `_id: int` | — | — |
| | `supervision_alerts` | `_id: int`; Unique: `(active_fingerprint)` | `(learner_id, state)`; Nhúng BSON: `evidence` | `cascade`: `intervention_notes`; `pivots`: `admin_notification_reads`; `nullify`: `assignments.supervision_alert_id` |
| **4. Sự kiện & Nhật ký** | `learning_events` | `_id: int`; Unique: `(request_id)` | `(user_id, occurred_at desc)`, `(event_type, occurred_at desc)`, `(learning_session_id)`, `(occurred_at desc)`; Nhúng BSON: `metadata` | `cascade`: `learning_assistance_results` |
| | `learning_assistance_results` | `_id: int`; Unique: `(request_id)` | `(learning_event_id)`; Nhúng BSON: `diagnosis`, `hints`, `metadata` | — |
| | `operations_audits` | `_id: int`; Unique: `(request_id)` | `(actor_id, occurred_at desc)`, `(action, occurred_at desc)`; Nhúng BSON: `context`, `before_state`, `after_state` | — |
| | `audit_logs` | `_id: int` | `(created_at desc)`, `(actor_id, created_at desc)` | — |
| | `media_listening_sessions` | `_id: int`; Unique: `(user_id, source, external_id)` | — | — |
| **5. Vận hành & Hạ tầng** | `admin_import_runs` | `_id: int`; Unique: `(request_id)` | — | `cascade`: `staged_items`, `lexilingo_import_failures`; `nullify`: `admin_import_locks.current_run_id` |
| | `admin_import_locks` | `_id / entity: string`; Unique: `(entity)` | Khóa đồng bộ theo loại thực thể | — |
| | `staged_items` | `_id: int` | Nhúng BSON: `incoming_snapshot`, `existing_snapshot`, `errors` | — |
| | `lexilingo_import_checkpoints` | `_id: int`; Unique: `(entity)` | Lưu `cursor` đồng bộ theo thực thể | — |
| | `lexilingo_import_failures` | `_id: int` | Nhúng BSON: `payload`, `errors` | — |
| | `learner_import_runs` | `_id: int` | Lịch sử nhập từ vựng của người học | — |
| | `learner_notification_reads` | `_id: int`; Unique: `(user_id, notification_key)` | — | — |
| | `admin_notification_reads` | `_id: int`; Unique: `(user_id, supervision_alert_id)` | — | — |
| | `counters` | `_id: string` (tên collection) | `{ "_id": "lessons", "seq": 15 }` — Cấp phát ID nguyên tử | — |

### 4.2. Mô hình Cấu trúc Dữ liệu In-Memory trên Redis 8

| Mẫu Key (sau `REDIS_PREFIX`) | Kiểu dữ liệu Redis | Cấu trúc & Lệnh thao tác chính | TTL | Mục đích nghiệp vụ |
|---|---|---|---|---|
| `leaderboard:{YYYY-Www}` (vd: `leaderboard:2026-W48`) | **Sorted Set (`ZSET`)** | `member = "{user_id}"`, `score = số câu đúng trong tuần`. Ghi: `ZINCRBY`; Đọc Top N: `ZREVRANGE key 0 N-1 WITHSCORES`; Gộp nhiều tuần: `ZUNIONSTORE` / `ZINTERSTORE`. | 14 ngày (`1209600s`) | Bảng xếp hạng người học hằng tuần thời gian thực (`GET /api/v1/leaderboard`). |
| `dau:{YYYY-MM-DD}` (vd: `dau:2026-11-29`) | **HyperLogLog (`HLL`)** | Ghi nhận user hoạt động: `PFADD key "{userId}"`; Đếm DAU: `PFCOUNT key`; Tính WAU 7 ngày: `PFCOUNT key1..key7` hoặc `PFMERGE`. | 14 ngày (`1209600s`) | Thống kê người dùng hoạt động theo ngày/tuần với bộ nhớ cố định ~12 KB/key. |
| `cache:*` / `sessions:*` | **String / Hash** | `GET`, `SETEX`, `DEL` (DB `0` cho session, DB `1` cho cache). | Theo cấu hình (`120m` session) | Lưu phiên đăng nhập xác thực cookie và cache trang từ vựng upstream. |
| `queues:default` | **List / ZSET** | `RPUSH`, `BLPOP` (Worker Supervisor `php artisan queue:work redis`). | Theo vòng đời Job | Hàng đợi xử lý bất đồng bộ cho các tiến trình đồng bộ dữ liệu `RunAdminImport`. |

### 4.3. Mô hình Đồ thị Thuộc tính (Property Graph) trên Neo4j 5

```mermaid
flowchart LR
    C(["(:Course)\n{id: int, title: string, status: string}"])
    U(["(:Unit)\n{id: int, title: string, status: string}"])
    L1(["(:Lesson)\n{id: int, title: string, status: string}"])
    L2(["(:Lesson)\n{id: int, title: string, status: string}"])
    V1(["(:Vocabulary)\n{id: int, word: string, meaning: string}"])
    V2(["(:Vocabulary)\n{id: int, word: string, meaning: string}"])
    T(["(:Topic)\n{id: int, name: string}"])

    C -->|":HAS_UNIT"| U
    U -->|":HAS_LESSON"| L2
    C -.->|":HAS_LESSON (khi unit_id = null)"| L1
    L2 -->|":REQUIRES (tiên quyết)"| L1
    L2 -->|":TEACHES"| V2
    L1 -->|":TEACHES"| V1
    V1 -->|":IN_TOPIC"| T
    V2 -->|":IN_TOPIC"| T
```

- **Ràng buộc Duy nhất (Uniqueness Constraints)**:
  - `course_id`: `FOR (n:Course) REQUIRE n.id IS UNIQUE`
  - `unit_id`: `FOR (n:Unit) REQUIRE n.id IS UNIQUE`
  - `lesson_id`: `FOR (n:Lesson) REQUIRE n.id IS UNIQUE`
  - `vocabulary_id`: `FOR (n:Vocabulary) REQUIRE n.id IS UNIQUE`
  - `topic_id`: `FOR (n:Topic) REQUIRE n.id IS UNIQUE`
- **Cơ chế Đồng bộ Nguyên tử**: `GraphSyncService::sync()` mở một `writeTransaction` duy nhất: thực thi `CLEAR_CATALOG` (`MATCH (n) WHERE n:Course OR n:Unit OR n:Lesson OR n:Vocabulary OR n:Topic DETACH DELETE n`), sau đó đọc theo lô 500 bản ghi từ MongoDB và `UNWIND $rows AS r MERGE ...` toàn bộ đỉnh và cạnh.

### 4.4. Mô hình Chỉ mục Đảo (Inverted Index) trên Elasticsearch 8

- **Tên Index**: `vocabularies`
- **Bộ phân tích ngôn ngữ (Analysis)**:
  - `autocomplete_filter`: `type = "edge_ngram"`, `min_gram = 2`, `max_gram = 15`.
  - `autocomplete` analyzer (khi đánh chỉ mục): `tokenizer = "standard"`, `filter = ["lowercase", "autocomplete_filter"]`.
  - `autocomplete_search` analyzer (khi tìm kiếm): `tokenizer = "standard"`, `filter = ["lowercase"]`.
- **Cấu trúc Mapping**:
  - `word`: `type = "text"`, `analyzer = "standard"`, kèm trường con `word.autocomplete` (`analyzer = "autocomplete"`, `search_analyzer = "autocomplete_search"`).
  - `meaning`, `definition`, `translation`: `type = "text"`.
  - `tags`, `part_of_speech`, `difficulty_level`: `type = "keyword"` (dùng cho lọc chính xác `term`/`terms` và thống kê `aggs`).
  - `lesson_id`, `topic_id`: `type = "long"`.

---

## 5. SƠ ĐỒ LỚP (CLASS DIAGRAM)

```mermaid
classDiagram
    class MongoDocument {
        <<abstract>>
        #string connection = "mongodb"
        #string keyType = "int"
        +nextId(string collection)$ int
        #performInsert(Builder query) bool
        +attributesToArray() array
        #newBaseQueryBuilder() MongoQueryBuilder
    }

    class CascadesDeletes {
        <<trait>>
        #deleteRules()* array
        +delete() mixed
    }

    class HasCatalogOwnership {
        <<trait>>
        +markLocallyOverridden() void
        +syncFromSource(string entity, string source, string externalId, array attrs)$ array
    }

    class MongoConnection {
        +transaction(Closure callback, int attempts, array options) mixed
        +table(string table, string as) MongoQueryBuilder
    }

    class MongoQueryBuilder {
        +insert(array values) bool
        +insertGetId(array values, string sequence) int
        +getFresh(array columns, bool returnLazy) mixed
        +convertKey(mixed id) mixed
        +where(mixed column, mixed operator, mixed value, string boolean) self
    }

    class MongoIndexes {
        +array UNIQUE$
        +array QUERY$
        +ensure()$ void
    }

    class MongoPivotBelongsToMany {
        +make(Model parent, string related, string collection, string fk, string rk, string relation)$ self
        +orderByPivot(string column, string direction) self
        +attach(mixed id, array attributes, bool touch) void
        +detach(mixed ids, bool touch) int
        +sync(mixed ids, bool detaching) array
    }

    class User {
        +role() BelongsTo
        +hasRole(string ...roles) bool
        #deleteRules() array
    }

    class Course {
        +units() HasMany
        +lessons() HasMany
        +topics() MongoPivotBelongsToMany
        #deleteRules() array
    }

    class Lesson {
        +course() BelongsTo
        +unit() BelongsTo
        +vocabularies() HasMany
        +prerequisites() MongoPivotBelongsToMany
        #deleteRules() array
    }

    class Vocabulary {
        +lesson() BelongsTo
        +topic() BelongsTo
        +decks() MongoPivotBelongsToMany
        #deleteRules() array
    }

    class LearningEvent {
        +session() BelongsTo
        +user() BelongsTo
        +assistanceResults() HasMany
        #deleteRules() array
    }

    class LeaderboardService {
        +weekKey(DateTimeInterface at) string
        +dauKey(DateTimeInterface at) string
        +increment(int userId) void
        +trackActive(int userId) void
        +dailyActiveUsers(DateTimeInterface at) int
        +top(int limit, DateTimeInterface at) array
    }

    class GraphSyncService {
        +sync() array
        +lessonPath(int lessonId) ?array
    }

    class VocabularySearchService {
        +ensureIndex(bool fresh) void
        +indexAll() int
        +bulk(iterable vocabularies) void
        +search(string q, array filters, int page, int limit, ?int userId) array
        +suggest(string q, int limit) array
    }

    MongoDocument <|-- User
    MongoDocument <|-- Course
    MongoDocument <|-- Lesson
    MongoDocument <|-- Vocabulary
    MongoDocument <|-- LearningEvent
    CascadesDeletes ..> MongoDocument
    HasCatalogOwnership ..> Course
    HasCatalogOwnership ..> Lesson
    HasCatalogOwnership ..> Vocabulary
    MongoDocument --> MongoQueryBuilder
    MongoConnection --> MongoQueryBuilder
    Course --> MongoPivotBelongsToMany
    Lesson --> MongoPivotBelongsToMany
    Vocabulary --> MongoPivotBelongsToMany
    LearningEvent ..> LeaderboardService : "LearningEventObserver"
    GraphSyncService ..> Lesson
    GraphSyncService ..> Vocabulary
    VocabularySearchService ..> Vocabulary
```

---

## 6. SƠ ĐỒ HOẠT ĐỘNG (ACTIVITY DIAGRAM)

### 6.1. Luồng Tìm kiếm Từ vựng Đa mô hình (Elasticsearch Fuzzy Search & Fallback MongoDB)

```mermaid
flowchart TD
    A(["Người học nhập từ khóa trên trang /vocabulary"]) --> B{"Độ dài từ khóa >= 2\n& đang gõ?"}
    B -- "Có" --> C["Gọi GET /api/v1/vocabulary/suggest?q=..."]
    C --> D{"Elasticsearch\nkhả dụng?"}
    D -- "Có" --> E["Truy vấn match trên word.autocomplete\n(edge_ngram 2..15)"]
    E --> F["Đối chiếu ID với MongoDB\n(bỏ từ đã xóa, lấy nghĩa mới nhất)"]
    F --> G["Hiển thị danh sách gợi ý (Listbox)"]
    D -- "Không" --> H["Trả mảng rỗng [] (không báo lỗi UI)"]
    B -- "Nhấn Tìm / Chọn gợi ý" --> I["Gọi GET /api/v1/vocabulary/search?q=...&topic_id=...&tags=..."]
    G --> I
    I --> J{"Elasticsearch\nkhả dụng?"}
    J -- "Có" --> K["Thực thi bool query: multi_match (fuzziness: AUTO)\n+ term filters + highlight"]
    K --> L["Hydrate từ MongoDB: Vocabulary::with(topic, lesson)\n+ trạng thái is_bookmarked"]
    L --> M["Trả kết quả kèm meta.source = 'elasticsearch'"]
    J -- "Không (Timeout / 5xx)" --> N["Ghi Log::warning & chuyển sang mongoFallback()\nTruy vấn regex like trên MongoDB"]
    N --> O["Trả kết quả kèm meta.source = 'mongodb'"]
    M --> P(["Hiển thị thẻ VocabularyCard + Badge nguồn dữ liệu"])
    O --> P
```

### 6.2. Luồng Phiên học, Ghi sự kiện MongoDB và Đồng bộ Thời gian thực sang Redis

```mermaid
flowchart TD
    S(["Người học gửi câu trả lời trong phiên học\nPOST /api/v1/learning/sessions/{id}/attempts"]) --> C1{"Kiểm tra request_id\nđã tồn tại trong\nlearning_events?"}
    C1 -- "Đã tồn tại" --> R1["Kiểm tra idempotency_fingerprint\n& trả lại kết quả cũ (Idempotent Replay)"]
    C1 -- "Chưa tồn tại" --> TX["Bắt đầu MongoConnection::transaction()"]
    TX --> LCK["Khóa phiên học bằng lockForUpdate()\n(Write-touch trường _lock; tự retry nếu WriteConflict)"]
    LCK --> CHK["Đối chiếu đáp án với Vocabulary trong MongoDB\nKhởi tạo UserVocabulary (FSRS) nếu là từ mới"]
    CHK --> INS["Tạo document LearningEvent trong MongoDB\n(cấp _id nguyên từ collection counters)"]
    INS --> OBS["LearningEventObserver::created() kích hoạt"]
    OBS --> ANS{"event_type == 'answer'\n& is_correct == true?"}
    ANS -- "Đúng" --> ZINC["Redis ZINCRBY leaderboard:{YYYY-Www} 1 userId\n+ EXPIRE 14 ngày"]
    ANS -- "Sai / Sự kiện khác" --> HLL["Redis PFADD dau:{YYYY-MM-DD} userId\n+ EXPIRE 14 ngày"]
    ZINC --> HLL
    HLL --> CMT["Commit Transaction MongoDB\n& Đánh giá SupervisionAlertService"]
    CMT --> END(["Trả kết quả { event_id, is_correct } cho giao diện"])
```

---

## 7. SƠ ĐỒ TUẦN TỰ (SEQUENCE DIAGRAM)

### 7.1. Luồng Đồng bộ và Truy vấn Lộ trình Bài học trên Đồ thị Neo4j

```mermaid
sequenceDiagram
    autonumber
    actor Admin as Quản trị viên / CLI
    actor Learner as Người học
    participant FE as Learner Next.js
    participant API as LessonPathController
    participant GS as GraphSyncService
    participant MDB as MongoDB 8 (rs0)
    participant N4J as Neo4j 5 (Bolt)

    Note over Admin,N4J: Pha 1 — Đồng bộ đồ thị từ nguồn sự thật MongoDB (php artisan nosql:sync-graph)
    Admin->>GS: Chạy lệnh nosql:sync-graph
    GS->>N4J: CREATE CONSTRAINT ... IF NOT EXISTS (5 nhãn đỉnh)
    GS->>N4J: Bắt đầu writeTransaction(tx)
    GS->>N4J: MATCH (n) WHERE n:Course OR n:Unit OR n:Lesson OR n:Vocabulary OR n:Topic DETACH DELETE n
    GS->>MDB: Đọc theo lô 500 bản ghi (Courses, Topics, Units, Lessons, Vocabularies, lesson_prerequisites)
    MDB-->>GS: Dữ liệu Catalog hiện hành
    GS->>N4J: UNWIND $rows AS r MERGE đỉnh & cạnh (:HAS_UNIT, :HAS_LESSON, :REQUIRES, :TEACHES, :IN_TOPIC)
    GS->>N4J: Commit writeTransaction

    Note over Learner,N4J: Pha 2 — Truy vấn chuỗi tiên quyết đệ quy & từ vựng liên quan
    Learner->>FE: Bấm "Chi tiết lộ trình" trên Bài học #L
    FE->>API: GET /api/v1/lessons/{L}/path
    API->>MDB: Lesson::visibleToLearners()->find(L)
    MDB-->>API: Bài học hợp lệ (status = published)
    API->>GS: lessonPath(L)
    GS->>N4J: Cypher PREREQUISITE_CHAIN (:REQUIRES*1..)
    N4J-->>GS: Danh sách bài tiên quyết + depth
    GS->>N4J: Cypher RELATED_VOCABULARY (:TEACHES->:Vocabulary->:IN_TOPIC<-:Vocabulary)
    N4J-->>GS: Danh sách từ vựng cùng Topic chưa dạy ở bài L
    API->>MDB: Kiểm tra trạng thái visibleToLearners() của các bài học & từ vựng trả về
    MDB-->>API: Danh sách ID bài học được phép hiển thị
    API-->>FE: JSON { lesson_id, prerequisites, related_vocabulary, meta: { source: "neo4j" } }
    FE-->>Learner: Hiển thị chuỗi bài tiên quyết theo bậc & chip từ vựng liên quan
```

### 7.2. Luồng Ôn tập Ngắt quãng FSRS-6 với Khóa dòng MongoDB (`lockForUpdate`)

```mermaid
sequenceDiagram
    autonumber
    actor U as Người học
    participant FE as Learner Next.js (/review)
    participant API as FsrsController
    participant MDB as MongoDB 8 (rs0)
    participant RDS as Redis 8

    U->>FE: Lật thẻ & chọn mức đánh giá (1: Again .. 4: Easy)
    FE->>API: POST /api/v1/fsrs/review (X-Request-ID, user_vocabulary_id, rating, base_revision)
    API->>MDB: Tìm VocabularyReview theo request_id (kiểm tra Idempotency)
    alt Đã xử lý request_id này
        MDB-->>API: Bản ghi VocabularyReview cũ
        API-->>FE: Trả lại trạng thái thẻ (Idempotent Replay)
    else Yêu cầu mới
        API->>MDB: Bắt đầu MongoConnection::transaction()
        API->>MDB: UserVocabulary::lockForUpdate()->find(id) ($set/_lock + $unset/_lock)
        alt base_revision không khớp hoặc thẻ chưa đến hạn
            API-->>FE: HTTP 409 Conflict (Yêu cầu tải lại thẻ)
        else Hợp lệ
            API->>API: FsrsService tính stability, difficulty, scheduled_days, state, due_at mới
            API->>MDB: Cập nhật UserVocabulary (revision + 1)
            API->>MDB: Tạo VocabularyReview & LearningEvent (event_type = vocabulary_review)
            MDB->>RDS: LearningEventObserver -> PFADD dau:{YYYY-MM-DD}
            API->>MDB: Commit Transaction
            API-->>FE: HTTP 200 (Thẻ đã cập nhật)
        end
    end
```

---

## 8. SƠ ĐỒ LUỒNG DỮ LIỆU (DATA FLOW DIAGRAM — DFD)

### 8.1. DFD Mức 0 (Context Diagram)

```mermaid
flowchart LR
    Guest["Khách (Guest)"]
    Learner["Người học (Learner)"]
    Teacher["Giáo viên (Teacher)"]
    Admin["Admin / Super Admin"]
    OAuth["Google / Facebook OAuth"]
    Lexi["LexiLingo Backend & AI Service"]

    SYS(("0. Hệ thống Học\nTiếng Anh Đa mô hình\nNoSQL"))

    Guest -->|"Từ khóa tìm kiếm, thông tin đăng ký"| SYS
    SYS -->|"Danh mục khóa học, gợi ý từ vựng"| Guest
    Learner -->|"Câu trả lời, đánh giá FSRS, bài làm Quiz, giọng nói"| SYS
    SYS -->|"Lộ trình học, thẻ ôn, điểm số, BXH tuần, đồ thị tiên quyết"| Learner
    Teacher -->|"Bài tập giao, ghi chú can thiệp, xử lý cảnh báo"| SYS
    SYS -->|"Tiến độ học viên, bằng chứng sự kiện, cảnh báo giám sát"| Teacher
    Admin -->|"Thao tác CRUD catalog, lệnh đồng bộ, duyệt import, khóa user"| SYS
    SYS -->|"Báo cáo vận hành, lịch sử import, nhật ký kiểm toán"| Admin
    SYS <-->|"Mã xác thực & hồ sơ định danh"| OAuth
    SYS <-->|"Dữ liệu catalog đối tác & phân tích AI/STT/TTS/TraceCAG"| Lexi
```

### 8.2. DFD Mức 1 — Phân rã tiến trình và 4 Kho dữ liệu NoSQL (`D1`..`D4`)

```mermaid
flowchart TB
    Learner["Người học"]
    Teacher["Giáo viên"]
    Admin["Admin / Super Admin"]

    P1(["1.0 Xác thực &\nQuản lý Phiên"])
    P2(["2.0 Tra cứu Danh mục,\nLộ trình Đồ thị & Tìm kiếm"])
    P3(["3.0 Học tập, Làm Quiz,\nÔn FSRS & Xếp hạng"])
    P4(["4.0 Giám sát Học tập\n& Cảnh báo Giáo viên"])
    P5(["5.0 Quản trị Catalog,\nNhập liệu 2 Pha & Kiểm toán"])

    D1[("D1: MongoDB 8 (rs0)\n40 Collections chính")]
    D2[("D2: Redis 8\nSession/Cache/Queue/ZSET/HLL")]
    D3[("D3: Neo4j 5\nĐồ thị Lộ trình & Từ vựng")]
    D4[("D4: Elasticsearch 8\nIndex Từ vựng Fuzzy/N-gram")]

    Learner --> P1
    P1 <--> D1
    P1 <--> D2

    Learner --> P2
    P2 <--> D1
    P2 <--> D3
    P2 <--> D4

    Learner --> P3
    P3 <--> D1
    P3 <--> D2

    Teacher --> P4
    P3 -->|"Sự kiện học tập"| D1
    D1 -->|"Đánh giá luật cảnh báo"| P4
    P4 <--> D1

    Admin --> P5
    P5 <--> D1
    P5 <--> D2
    P5 -->|"nosql:sync-graph"| D3
    P5 -->|"nosql:index-search"| D4
```

---

## 9. YÊU CẦU GIAO DIỆN NGOÀI (EXTERNAL INTERFACE REQUIREMENTS)

### 9.1. Giao diện người dùng (User Interfaces)
1. **Learner Web Application (`http://localhost:3000`)**:
   - `/`: Trang kế hoạch học tập hôm nay (`TodayPage`).
   - `/courses` & `/courses/[id]`: Danh mục khóa học, bản đồ chặng học (`Unit` / `Lesson`) và ngăn kéo **"Chi tiết lộ trình"** hiển thị chuỗi bài tiên quyết đệ quy + từ vựng mở rộng từ **Neo4j**.
   - `/vocabulary`: Tra cứu từ vựng tích hợp hộp gợi ý tự động (`role="listbox"`) từ **Elasticsearch Edge-Ngram** và tìm kiếm mờ (`fuzziness: AUTO`) kèm huy hiệu nguồn truy vấn (`Elasticsearch · Tìm kiếm mờ` / `MongoDB · Dự phòng`).
   - `/review` & `/flashcards`: Giao diện ôn thẻ lặp lại ngắt quãng FSRS-6 (hỗ trợ phím tắt `Space` và `1..4`).
   - `/session/[id]` & `/quiz`: Giao diện phiên học chủ động (tích hợp ghi âm STT, chấm phát âm, gợi ý AI Coach TraceCAG) và làm bài kiểm tra trắc nghiệm.
   - `/progress`: Bảng điều khiển sức khỏe ghi nhớ FSRS, biểu đồ dự báo 7 ngày và **"Bảng xếp hạng tuần"** + chỉ số người học hoạt động hôm nay từ **Redis (`ZSET` + `HyperLogLog`)**.
2. **Admin & Teacher Web Application (`http://localhost:3001`)**:
   - `/login`: Cổng đăng nhập Google OAuth dành riêng cho Admin/Super Admin.
   - `/courses`, `/lessons`, `/vocabulary`, `/decks`, `/quizzes`, `/topics`, `/levels`: Quản trị danh mục nội dung.
   - `/import`: Bảng điều khiển đồng bộ dữ liệu LexiLingo và duyệt/áp dụng từng bản ghi `staged_items`.
   - `/users` & `/roles`: Quản lý người dùng, khóa/mở khóa tài khoản, phân quyền và gán phạm vi Giáo viên – Học viên.
   - `/operations` & `/audit-logs`: Cấu hình hạn ngạch AI, luật cảnh báo và tra cứu nhật ký kiểm toán hợp nhất.
3. **Giao diện Công cụ Quản trị CSDL (Database GUI Tools)**:
   - **mongo-express** (`http://localhost:8082`): Quản trị trực quan 40 collections trên MongoDB `english_learning`.
   - **Redis Commander** (`http://localhost:8083`): Quan sát trực tiếp các khóa `leaderboard:*` (`ZSET`), `dau:*` (`HyperLogLog`), session và queue.
   - **Neo4j Browser** (`http://localhost:7474`): Thực thi và trực quan hóa đồ thị Cypher.

### 9.2. Giao diện phần mềm (REST API Contract — `/api/v1/*`)
- Toàn bộ đặc tả OpenAPI 3.0 được duy trì tại `docs/openapi/laravel-v1.yaml`.
- Các endpoint tiêu biểu của tầng đa mô hình NoSQL:
  - `GET /api/v1/vocabulary/search?q={query}&limit={1..50}&page={1..}&topic_id={id}&lesson_id={id}&part_of_speech={pos}&difficulty_level={lvl}&tags={tag}`: Tìm kiếm từ vựng trên Elasticsearch (fallback MongoDB).
  - `GET /api/v1/vocabulary/suggest?q={prefix}`: Gợi ý autocomplete từ vựng trên Elasticsearch (`edge_ngram`).
  - `GET /api/v1/leaderboard?limit={1..100}`: Lấy bảng xếp hạng tuần (`ZSET`) và số người dùng hoạt động trong ngày (`HyperLogLog`) từ Redis.
  - `GET /api/v1/lessons/{lesson}/path`: Lấy chuỗi bài học tiên quyết đệ quy và từ vựng mở rộng cùng chủ đề từ Neo4j.
  - `GET /health` & `GET /api/v1/health`: Kiểm tra kết nối thực tế (`ping`) tới MongoDB và Redis.

---

## 10. YÊU CẦU PHI CHỨC NĂNG & CHỈ TIÊU ĐO LƯỜNG (NFR & SLA)

### 10.1. Yêu cầu định tính
1. **Tính toàn vẹn giao dịch (Transactional Integrity)**: Mọi thao tác cập nhật nhiều tài liệu liên quan trên MongoDB (ôn thẻ FSRS, nộp câu trả lời phiên học, hoàn thành quiz, xóa thực thể có `CascadesDeletes`, duyệt import) phải chạy trong giao dịch đa tài liệu của Replica Set `rs0` kèm cơ chế khóa dòng `lockForUpdate` và tự động thử lại khi có `WriteConflict`.
2. **Tính chịu lỗi và suy giảm duyên dáng (Fault Tolerance & Graceful Degradation)**: Sự cố hoặc quá trình bảo trì trên các CSDL phụ (**Redis**, **Neo4j**, **Elasticsearch**) tuyệt đối không được làm gián đoạn luồng học tập chính hoặc gây lỗi HTTP 500 cho người học.
3. **Tính khả chuyển và khả năng khôi phục (Reproducibility & Recoverability)**: Toàn bộ dữ liệu trên Neo4j và Elasticsearch có thể tái tạo hoàn toàn từ MongoDB bất kỳ lúc nào qua 2 lệnh CLI (`nosql:sync-graph`, `nosql:index-search --fresh`). Các bản sao lưu MongoDB/Redis/Neo4j đều có kiểm chứng mã băm `SHA-256`.

### 10.2. Chỉ tiêu đo lường cụ thể (SLA / Performance Targets)

| Chỉ tiêu | Ngưỡng mục tiêu | Cơ chế đảm bảo kỹ thuật |
|---|---|---|
| **Thời gian phản hồi Bảng xếp hạng & DAU (`/api/v1/leaderboard`)** | $p_{95} < 30\text{ ms}$ | Đọc trực tiếp từ bộ nhớ **Redis** (`ZREVRANGE` $O(\log N + M)$ + `PFCOUNT` $O(1)$) kết hợp đúng 1 truy vấn `whereIn('_id', ...)` trên MongoDB. |
| **Thời gian phản hồi Gợi ý Từ vựng (`/api/v1/vocabulary/suggest`)** | $p_{95} < 50\text{ ms}$ | Đánh chỉ mục tiền tố sẵn bằng `edge_ngram` (2..15) trên **Elasticsearch** (`word.autocomplete`), không cần quét regex. |
| **Thời gian phản hồi Tìm kiếm Mờ (`/api/v1/vocabulary/search`)** | $p_{95} < 120\text{ ms}$ | Truy vấn chỉ mục đảo trên **Elasticsearch** với `fuzziness: AUTO` và lọc `keyword` không tính điểm (`bool.filter`). |
| **Thời gian duyệt Đồ thị Lộ trình (`/api/v1/lessons/{id}/path`)** | $p_{95} < 80\text{ ms}$ | Truy vấn đồ thị **Neo4j** qua giao thức nhị phân Bolt với ràng buộc duy nhất (Unique Constraint Index) trên `Lesson(id)` và `Topic(id)`. |
| **Truy vấn Nhật ký Học tập (`learning_events` trên MongoDB)** | $100\%$ `IXSCAN` (không `COLLSCAN`) | Đánh chỉ mục ghép `(user_id: 1, occurred_at: -1)` và `(event_type: 1, occurred_at: -1)` trong `MongoIndexes::QUERY` (đã kiểm chứng bằng `explain("executionStats")`). |
| **Độ phủ Kiểm thử Tự động** | $100\%$ pass trước khi merge | **558+ PHPUnit tests** trên MongoDB Replica Set, **4 Live E2E Polyglot tests** trên 4 CSDL thật, **61 Learner Vitest tests**, **74 Admin Vitest tests**. |
