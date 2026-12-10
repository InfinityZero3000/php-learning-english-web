#!/usr/bin/env bash
# Restore MongoDB từ file archive của backup.sh. Mặc định restore vào DB TẠM (<db>_restore) để kiểm tra;
# đặt TARGET_DB=<tên db thật> để ghi đè DB thật (có --drop → mất dữ liệu hiện tại!).
# Dùng: scripts/nosql/restore.sh backups/20260803-101500/mongo-english_learning.archive.gz
set -euo pipefail
cd "$(dirname "$0")/../.."
DC="${DC:-docker compose}"
FILE="${1:?Thiếu đường dẫn file .archive.gz}"
SRC_DB="${MONGODB_DATABASE:-english_learning}"
TARGET_DB="${TARGET_DB:-${SRC_DB}_restore}"
DIR="$(dirname "$FILE")"
[ -f "$DIR/SHA256SUMS" ] && ( cd "$DIR" && shasum -a 256 -c SHA256SUMS --ignore-missing )

if [ "$TARGET_DB" = "$SRC_DB" ]; then
  read -r -p "Sẽ GHI ĐÈ database '$SRC_DB'. Gõ tên database để xác nhận: " ans
  [ "$ans" = "$SRC_DB" ] || { echo "Huỷ."; exit 1; }
fi
$DC exec -T mongo mongorestore --archive --gzip --drop \
  --nsFrom "$SRC_DB.*" --nsTo "$TARGET_DB.*" < "$FILE"
$DC exec -T mongo mongosh --quiet "$TARGET_DB" --eval \
  'db.getCollectionNames().forEach(c => print(c.padEnd(30), db[c].countDocuments()))'
echo "Restore xong vào database: $TARGET_DB"
# Redis: dừng redis, chép redis-dump.rdb vào /data/dump.rdb rồi start lại (xem scripts/nosql/BACKUP_RESTORE.md)
