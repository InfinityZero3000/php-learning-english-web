#!/usr/bin/env bash
# Import JSON Lines / CSV vào collection bằng mongoimport (upsert theo _id nếu có, không nhân đôi khi chạy lại).
# Dùng: scripts/nosql/import.sh exports/learning_events.jsonl learning_events_copy
#       scripts/nosql/import.sh data.csv some_collection        (CSV có dòng header)
set -euo pipefail
cd "$(dirname "$0")/../.."
DC="${DC:-docker compose}"
DB="${MONGODB_DATABASE:-english_learning}"
FILE="${1:?Thiếu file}"
COLL="${2:?Thiếu tên collection đích}"
case "$FILE" in
  *.csv) ARGS=(--type=csv --headerline) ;;
  *)     ARGS=(--type=json) ;;
esac
$DC exec -T mongo mongoimport --db "$DB" --collection "$COLL" --mode=upsert "${ARGS[@]}" < "$FILE"
