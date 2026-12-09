# Website học tiếng Anh

Hệ thống học tiếng Anh gồm Laravel API, learner Next.js và admin Next.js của
Nhóm 8. Thiết kế CSDL đa mô hình NoSQL và tiến độ triển khai được ghi nhận tại
[`docs/nosql/SCHEMA.md`](docs/nosql/SCHEMA.md) và [`docs/nosql/PLAN.md`](docs/nosql/PLAN.md).

## Công nghệ

- Laravel 13, PHP 8.5
- Nginx 1.28, Redis 8 (session/cache/queue/bảng xếp hạng)
- **MongoDB 8** (CSDL chính, replica set), Neo4j 5 (đồ thị lộ trình), Elasticsearch 8 (tìm kiếm từ vựng) — xem [docs/nosql/SCHEMA.md](docs/nosql/SCHEMA.md)
- Bootstrap 5.3 qua CDN
- PHPUnit và Laravel Pint

## Cài đặt cho thành viên nhóm

Yêu cầu: Docker Desktop hoặc Docker Engine có Compose.

### 1. Clone repository

```bash
git clone https://github.com/InfinityZero3000/php-learning-english-web.git
cd php-learning-english-web
```

Nếu đã clone trước đó:

```bash
git switch main
git pull --ff-only origin main
```

### 2. Khởi tạo môi trường

Tạo `.env` cá nhân từ file mẫu. Không gửi file này cho thành viên khác và không commit lên Git.

```bash
cp .env.example .env
```

Các biến development quan trọng:

| Biến | Giá trị mặc định | Mục đích |
|---|---|---|
| `APP_KEY` | Để trống ban đầu | Khóa mã hóa của Laravel; tạo ở bước tiếp theo |
| `APP_URL` | `http://localhost:8080` | URL chạy local |
| `APP_PORT` | `8080` | Port website trên máy host |
| `MONGODB_URI` | `mongodb://mongo:27017/?replicaSet=rs0` | Kết nối MongoDB (replica set rs0 để dùng transaction) |
| `MONGODB_DATABASE` | `english_learning` | Database local |
| `REDIS_HOST` | `redis` | Tên service Redis trong Docker |

Các giá trị này chỉ dành cho development. Production/Fly.io phải dùng secrets
riêng theo [Production Environment Variables](docs/PRODUCTION_ENV.md) và
[Development Workflow](docs/DEVELOPMENT_WORKFLOW.md).

### 3. Build và cài dependency

```bash
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
```

Lệnh `key:generate` tự ghi `APP_KEY` vào `.env`. Mỗi thành viên dùng key local riêng; không copy key production vào máy cá nhân.

### 4. Khởi động và tạo database

```bash
docker compose up -d
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan test
```

Kiểm tra trạng thái container:

```bash
docker compose ps
```

`mongo`, `redis`, `elasticsearch` và `neo4j` phải ở trạng thái healthy. Sau đó mở
<http://localhost:8080>. Các công cụ GUI chỉ có trong `compose.yaml` cho local/dev:

| Công cụ | URL | Dùng cho |
|---|---|---|
| mongo-express | <http://localhost:8082> | Xem/sửa document MongoDB |
| Redis Commander | <http://localhost:8083> | Xem key, ZSET, HyperLogLog |
| Neo4j Browser | <http://localhost:7474> | Truy vấn Cypher (user `neo4j`) |

Dữ liệu mẫu cho demo: `docker compose exec app php artisan db:seed --class=MongoSeeder`.

**Demo 4 CSDL một lệnh:** `scripts/nosql/demo-e2e.sh` (khởi động 4 CSDL, migrate, seed, đồng bộ Neo4j/Elasticsearch, chạy truy vấn mẫu).
Kiểm tra nhanh trạng thái: `docker compose exec app php artisan nosql:status` (4 dòng OK/DOWN, thoát mã 1 nếu có CSDL không phản hồi).

Lưu ý khi demo:

- **MongoDB bắt buộc là replica set** (app dùng transaction/`lockForUpdate`); `mongod` standalone sẽ làm hàng trăm test lỗi `Transaction numbers are only allowed on a replica set member`.
- Cổng `27017` trên host phải trống. Nếu máy đang chạy `mongod` riêng, dừng nó hoặc đặt `FORWARD_MONGO_PORT=27018` trong `.env`.
- Service `scheduler` trong compose chạy `schedule:work` và đồng bộ Elasticsearch + Neo4j từ MongoDB **mỗi 5 phút** (`NOSQL_SYNC_SCHEDULE=true`). Từ vựng/bài học admin vừa thêm xuất hiện ở tìm kiếm/đồ thị sau tối đa 5 phút; cần ngay thì chạy `php artisan nosql:index-search && php artisan nosql:sync-graph`.
Backup/restore/import/export: [docs/nosql/BACKUP_RESTORE.md](docs/nosql/BACKUP_RESTORE.md).

### 5. Làm việc hằng ngày

```bash
docker compose up -d
docker compose exec app php artisan migrate   # tạo index MongoDB + role hệ thống
docker compose exec app php artisan test
```

Dừng project mà vẫn giữ database:

```bash
docker compose down
```

Không dùng `docker compose down -v` trừ khi muốn xóa toàn bộ dữ liệu MongoDB/Redis/Neo4j/Elasticsearch local.

Các điểm kiểm tra:

- `GET /`: chuyển sang learner frontend đã cấu hình.
- `GET /health`: readiness check cho ứng dụng, MongoDB và Redis đang sử dụng.
- `GET /admin`: chuyển sang admin Next.js; admin dùng xác thực session.
- `GET /api/status`: `{"status":"ok","version":"v1"}`.

## Lệnh kiểm tra

```bash
docker compose config
docker compose exec app ./vendor/bin/pint --test
docker compose exec app php artisan test
docker compose exec app php artisan migrate:rollback
docker compose exec app php artisan migrate
docker compose exec redis redis-cli ping
curl http://localhost:8080/health
```

Redis phải trả `PONG`; health endpoint phải trả HTTP 200.

## Postman

Bộ Postman collection + environment tại `postman/` là nguồn xác minh API
dùng chung cho toàn bộ `/api/v1` và `/api/admin` — issue tài liệu API (#26)
chỉ liên kết tới đây, không tạo bản sao khác.

```bash
docker compose exec app php artisan migrate:fresh --seed
# Import postman/php-learning-english-web.postman_collection.json
# và postman/local.postman_environment.json vào Postman, hoặc chạy CLI:
npx newman run postman/php-learning-english-web.postman_collection.json \
  -e postman/local.postman_environment.json --folder "0a - Login as Learner" \
  --folder "2 - Catalog" --folder "3 - Learning"
```

Ứng dụng xác thực bằng session + CSRF cookie (không dùng bearer token), nên
collection cần chạy đúng thứ tự đăng nhập/đăng xuất — xem mô tả trong
collection (`postman/php-learning-english-web.postman_collection.json`) để
biết chi tiết từng folder.

## Cấu trúc phát triển

- `app/Models`: model và quan hệ Eloquent nền.
- `database/migrations`: schema cho nội dung học, quiz và tiến độ.
- `database/seeders`: role, level và topic mẫu; không tạo user.
- `frontend/`: giao diện learner Next.js.
- `admin-frontend/`: giao diện admin và super admin Next.js.
- `routes`: điểm vào web và API.
- `docs/nosql/PLAN.md`: kế hoạch triển khai và tiến độ đề tài NoSQL.
- `docs/nosql/SCHEMA.md`: thiết kế CSDL đa mô hình (MongoDB, Redis, Neo4j, Elasticsearch).
- `docs/USER_GUIDE.md`: hướng dẫn learner, teacher, admin và super admin.
- `docs/architecture.md`: ranh giới hệ thống và luồng dữ liệu.
- `docs/DEVELOPMENT_WORKFLOW.md`: branch, push, Pull Request, PHPUnit và CI/CD Fly.io.
- `postman/`: Postman collection + environment dùng chung cho kiểm thử API thủ công.

Controller, Form Request, Policy, Resource và Service chỉ được tạo khi module nghiệp vụ tương ứng bắt đầu.

## Xử lý lỗi thường gặp

- **Port 8080, 27017 hoặc 6379 bị chiếm:** đổi `APP_PORT`, `FORWARD_MONGO_PORT` hoặc `FORWARD_REDIS_PORT` trong `.env`, rồi chạy lại Compose.
- **Thiếu application key:** chạy `docker compose exec app php artisan key:generate`.
- **Không kết nối MongoDB:** kiểm tra `docker compose ps`; `mongo` phải healthy và `MONGODB_URI` trỏ `mongo` (replica set `rs0`).
- **Không ghi được storage:** chạy `docker compose exec app chmod -R ug+rw storage bootstrap/cache`.
- **Thay đổi env chưa có hiệu lực:** chạy `docker compose exec app php artisan config:clear`.
- **Muốn làm sạch database dev:** chạy `docker compose exec app php artisan migrate:fresh --seed` (lệnh này xóa mọi collection hiện có).

## Trạng thái triển khai

Auth/profile, catalog, quiz, progress, FSRS, learning session, teacher,
admin/super-admin, tích hợp đa mô hình NoSQL (MongoDB, Redis, Neo4j, Elasticsearch)
và hai giao diện Next.js đã có implementation và test. Xem chi tiết tại
[`docs/nosql/PLAN.md`](docs/nosql/PLAN.md) và [`docs/PRODUCTION_ENV.md`](docs/PRODUCTION_ENV.md).

Quy trình cộng tác và tự động deploy được mô tả tại [Development Workflow](docs/DEVELOPMENT_WORKFLOW.md).
