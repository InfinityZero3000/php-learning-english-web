#!/usr/bin/env bash
# Export 1 collection ra JSON Lines hoặc CSV bằng mongoexport.
# Dùng: scripts/nosql/export.sh learning_events                       -> exports/learning_events.jsonl
#       scripts/nosql/export.sh learning_events csv user_id,event_type,is_correct,duration_ms
#       QUERY='{"event_type":"answer"}' scripts/nosql/export.sh learning_events
set -euo pipefail
cd "$(dirname "$0")/../.."
DC="${DC:-docker compose}"
DB="${MONGODB_DATABASE:-english_learning}"
COLL="${1:?Thiếu tên collection}"
FORMAT="${2:-json}"
FIELDS="${3:-}"
mkdir -p exports
if [ "$FORMAT" = "csv" ]; then
  : "${FIELDS:?CSV cần danh sách field, ví dụ user_id,event_type}"
  $DC exec -T mongo mongoexport --db "$DB" --collection "$COLL" --type=csv --fields "$FIELDS" \
    ${QUERY:+--query "$QUERY"} > "exports/$COLL.csv"
  echo "exports/$COLL.csv"
else
  $DC exec -T mongo mongoexport --db "$DB" --collection "$COLL" ${QUERY:+--query "$QUERY"} > "exports/$COLL.jsonl"
  echo "exports/$COLL.jsonl"
fi
