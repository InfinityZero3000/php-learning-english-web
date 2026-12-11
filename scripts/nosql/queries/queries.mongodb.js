// Truy vấn MongoDB cho ứng dụng học tiếng Anh — chạy bằng mongosh hoặc mongo-express/Compass.
//   mongosh "mongodb://localhost:27017/english_learning" --file scripts/nosql/queries/queries.mongodb.js
// Dữ liệu mẫu: php artisan db:seed --class=MongoSeeder
// Collections: learning_events, learning_assistance_results, operations_audits, media_listening_sessions, audit_logs

const t = (title) => print("\n=== " + title + " ===");
const show = (x) => printjson(x);

// ---------------------------------------------------------------- CƠ BẢN (CRUD / filter / index)
t("B1. Đếm số document mỗi collection");
db.getCollectionNames().forEach((c) => print(c, db[c].countDocuments()));

t("B2. Tìm 3 sự kiện trả lời đúng gần nhất (filter + sort + limit + projection)");
show(db.learning_events.find({ event_type: "answer", is_correct: true },
  { user_id: 1, occurred_at: 1, "metadata.vocabulary_id": 1 }).sort({ occurred_at: -1 }).limit(3).toArray());

t("B3. Lọc theo khoảng thời gian + toán tử so sánh ($gte, $lt, $in)");
show(db.learning_events.countDocuments({
  event_type: { $in: ["answer", "pronunciation"] },
  occurred_at: { $gte: new Date(Date.now() - 7 * 864e5), $lt: new Date() },
}));

t("B4. Phát âm tốt: pronunciation_score >= 90");
show(db.learning_events.find({ event_type: "pronunciation", pronunciation_score: { $gte: 90 } },
  { user_id: 1, pronunciation_score: 1 }).limit(3).toArray());

t("B5. Truy vấn trong document lồng nhau (dot notation)");
show(db.learning_events.countDocuments({ "metadata.vocabulary_id": 10 }));

t("B6. Insert / Update / Delete một sự kiện thử");
const ins = db.learning_events.insertOne({ user_id: 1, event_type: "answer", is_correct: false,
  request_id: "demo-" + new ObjectId().toString(), occurred_at: new Date(), metadata: { demo: true } });
show(ins);
show(db.learning_events.updateOne({ _id: ins.insertedId }, { $set: { is_correct: true }, $inc: { hint_level: 1 } }));
show(db.learning_events.deleteOne({ _id: ins.insertedId }));

t("B7. Danh sách audit theo actor (index actor_occurred)");
show(db.operations_audits.find({ actor_id: 1 }, { action: 1, occurred_at: 1 }).sort({ occurred_at: -1 }).limit(3).toArray());

t("B8. Index: xem danh sách + explain (IXSCAN thay vì COLLSCAN)");
show(db.learning_events.getIndexes().map((i) => i.name));
const plan = db.learning_events.find({ user_id: 1 }).sort({ occurred_at: -1 }).explain("executionStats");
print("stage:", JSON.stringify(plan.queryPlanner.winningPlan).includes("IXSCAN") ? "IXSCAN" : "COLLSCAN",
  "| docsExamined:", plan.executionStats.totalDocsExamined, "| returned:", plan.executionStats.nReturned);

t("B9. Unique index request_id: insert trùng bị từ chối (idempotency)");
const rid = db.learning_events.findOne({ request_id: { $type: "string" } }).request_id;
try { db.learning_events.insertOne({ user_id: 1, event_type: "answer", request_id: rid, occurred_at: new Date() }); }
catch (e) { print("E" + e.code, "duplicate key — đúng như mong đợi"); }

// ---------------------------------------------------------------- NÂNG CAO (aggregation)
t("N1. Tỉ lệ trả lời đúng + thời gian trung bình theo NGÀY (7 ngày gần nhất)");
show(db.learning_events.aggregate([
  { $match: { event_type: "answer", occurred_at: { $gte: new Date(Date.now() - 7 * 864e5) } } },
  { $group: { _id: { $dateToString: { format: "%Y-%m-%d", date: "$occurred_at" } },
      total: { $sum: 1 }, correct: { $sum: { $cond: ["$is_correct", 1, 0] } }, avg_ms: { $avg: "$duration_ms" } } },
  { $project: { total: 1, avg_ms: { $round: ["$avg_ms", 0] }, correct_rate: { $round: [{ $multiply: [{ $divide: ["$correct", "$total"] }, 100] }, 1] } } },
  { $sort: { _id: 1 } },
]).toArray());

t("N2. Top 5 từ vựng bị trả lời SAI nhiều nhất (nhóm theo metadata.vocabulary_id)");
show(db.learning_events.aggregate([
  { $match: { event_type: "answer", is_correct: false, "metadata.vocabulary_id": { $exists: true } } },
  { $group: { _id: "$metadata.vocabulary_id", wrong: { $sum: 1 }, avg_hint: { $avg: "$hint_level" } } },
  { $sort: { wrong: -1 } }, { $limit: 5 },
]).toArray());

t("N3. Bảng xếp hạng người học: số câu đúng, độ chính xác (chỉ user có >= 20 câu)");
show(db.learning_events.aggregate([
  { $match: { event_type: "answer" } },
  { $group: { _id: "$user_id", answers: { $sum: 1 }, correct: { $sum: { $cond: ["$is_correct", 1, 0] } } } },
  { $match: { answers: { $gte: 20 } } },
  { $addFields: { accuracy: { $round: [{ $multiply: [{ $divide: ["$correct", "$answers"] }, 100] }, 1] } } },
  { $sort: { correct: -1 } }, { $limit: 5 },
]).toArray());

t("N4. $facet: nhiều thống kê trong MỘT truy vấn (theo loại sự kiện + khoảng điểm phát âm)");
show(db.learning_events.aggregate([{ $facet: {
  by_type: [{ $group: { _id: "$event_type", n: { $sum: 1 } } }, { $sort: { n: -1 } }],
  pronunciation_buckets: [
    { $match: { event_type: "pronunciation" } },
    { $bucket: { groupBy: "$pronunciation_score", boundaries: [0, 50, 70, 90, 101], default: "other", output: { n: { $sum: 1 } } } }],
  slowest: [{ $match: { duration_ms: { $exists: true } } }, { $sort: { duration_ms: -1 } }, { $limit: 1 }, { $project: { duration_ms: 1, event_type: 1 } }],
} }]).toArray());

t("N5. Phân vị thời gian trả lời theo loại sự kiện ($percentile — MongoDB 7+)");
show(db.learning_events.aggregate([
  { $match: { duration_ms: { $exists: true } } },
  { $group: { _id: "$event_type", p50_ms: { $percentile: { input: "$duration_ms", p: [0.5], method: "approximate" } },
      p90_ms: { $percentile: { input: "$duration_ms", p: [0.9], method: "approximate" } } } },
]).toArray());

t("N6. Giờ cao điểm học (theo giờ trong ngày) — $hour");
show(db.learning_events.aggregate([
  { $group: { _id: { $hour: "$occurred_at" }, events: { $sum: 1 } } }, { $sort: { events: -1 } }, { $limit: 3 },
]).toArray());

t("N7. $lookup: ghép kết quả AI hỗ trợ vào sự kiện (learning_assistance_results.learning_event_id = _id số nguyên của event)");
show(db.learning_events.aggregate([
  { $match: { event_type: "ai_assistance" } }, { $limit: 3 },
  { $lookup: { from: "learning_assistance_results", localField: "_id", foreignField: "learning_event_id", as: "assistance" } },
  { $project: { user_id: 1, "assistance.status": 1, "assistance.source": 1 } },
]).toArray());

t("N8. Audit: số thao tác theo hành động và người thực hiện (30 ngày)");
show(db.operations_audits.aggregate([
  { $match: { occurred_at: { $gte: new Date(Date.now() - 30 * 864e5) } } },
  { $group: { _id: { action: "$action", actor: "$actor_id" }, n: { $sum: 1 } } },
  { $sort: { n: -1 } }, { $limit: 5 },
]).toArray());

t("N9. Phiên nghe: kênh có tiến độ xem trung bình cao nhất ($avg, $sum, $max)");
show(db.media_listening_sessions.aggregate([
  { $group: { _id: "$channel", sessions: { $sum: 1 }, avg_watched: { $avg: "$watched_percentage" }, best_score: { $max: "$best_pronunciation_score" } } },
  { $sort: { avg_watched: -1 } },
]).toArray());

t("N10. Cửa sổ trượt: số sự kiện lũy kế theo ngày ($setWindowFields)");
show(db.learning_events.aggregate([
  { $group: { _id: { $dateTrunc: { date: "$occurred_at", unit: "day" } }, n: { $sum: 1 } } },
  { $setWindowFields: { sortBy: { _id: 1 }, output: { cumulative: { $sum: "$n", window: { documents: ["unbounded", "current"] } } } } },
  { $sort: { _id: -1 } }, { $limit: 3 },
]).toArray());
