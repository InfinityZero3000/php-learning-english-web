Schema SQL cũ (MySQL/SQLite), giữ lại chỉ để tham khảo khi viết báo cáo và đối chiếu dữ liệu cũ.
Laravel KHÔNG chạy thư mục này. Dữ liệu cũ được chép sang MongoDB bằng `php artisan nosql:import-legacy-sql`.
Ràng buộc UNIQUE/FK của schema này đã được thay bằng index trong app/Support/MongoIndexes.php.
