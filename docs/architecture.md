# Kiến trúc hệ thống

Cập nhật: 26/11/2026 (bỏ MySQL, chuyển sang MongoDB — thiết kế CSDL ở tài liệu đồ án cục bộ `docs/nosql/`).

```text
Learner Next.js ─┐
                 ├─ same-origin /api rewrite ─ Laravel ─ MongoDB (dữ liệu chính, replica set)
Admin Next.js ───┘                              ├─ Redis session/cache/queue, leaderboard
                                                ├─ Neo4j lộ trình học (dựng lại từ MongoDB)
                                                ├─ Elasticsearch tìm từ vựng (dựng lại từ MongoDB)
                                                └─ LexiLingo backend/AI
```

- Laravel là nguồn dữ liệu và phân quyền duy nhất. Hai frontend không kết nối
  database và không giữ LexiLingo secret.
- Xác thực trình duyệt dùng Laravel session, CSRF cookie và `X-XSRF-TOKEN`;
  không dùng bearer token.
- `routes/spa.php` chứa API cần session. `routes/web.php` giữ callback/tên route
  tương thích và chuyển giao diện cũ sang Next.js.
- Dữ liệu catalog được import vào MongoDB theo `(source_system, external_id)`; request học đọc dữ
  liệu local. AI HTTP được Laravel proxy server-to-server với timeout, giới hạn
  và lỗi đã chuẩn hóa.
- Admin thường quản lý nội dung/tổng hợp. Super admin mới thấy operations,
  quota, alert rule, audit và teacher scope. Backend luôn kiểm tra capability,
  không dựa vào việc ẩn menu.

Chi tiết thiết kế lưu trữ đa mô hình nằm tại
[`nosql/SCHEMA.md`](nosql/SCHEMA.md); cấu hình production nằm tại
[`PRODUCTION_ENV.md`](PRODUCTION_ENV.md).
