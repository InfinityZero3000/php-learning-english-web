// =====================================================================
// Neo4j – truy vấn đồ thị bài học / từ vựng (Neo4j Browser: http://localhost:7474)
// Mô hình: (Course)-[:HAS_UNIT]->(Unit)-[:HAS_LESSON]->(Lesson)
//          (Lesson)-[:REQUIRES]->(Lesson)
//          (Lesson)-[:TEACHES]->(Vocabulary)-[:IN_TOPIC]->(Topic)
// Nạp dữ liệu: php artisan nosql:sync-graph   (idempotent, chạy lại an toàn)
// =====================================================================

// ---------- A. 8 truy vấn cơ bản ----------

// A1. Đếm số node theo nhãn
MATCH (n) RETURN labels(n) AS label, count(*) AS total ORDER BY total DESC;

// A2. Liệt kê khoá học đã publish
MATCH (c:Course {status: 'published'}) RETURN c.id, c.title ORDER BY c.title;

// A3. Các unit của một khoá học
MATCH (c:Course {id: 1})-[:HAS_UNIT]->(u:Unit) RETURN u.id, u.title ORDER BY u.id;

// A4. Các bài học trong một unit
MATCH (:Unit {id: 1})-[:HAS_LESSON]->(l:Lesson) RETURN l.id, l.title, l.status ORDER BY l.id;

// A5. Bài tiên quyết trực tiếp của một bài
MATCH (:Lesson {id: 5})-[:REQUIRES]->(p:Lesson) RETURN p.id, p.title;

// A6. Từ vựng được dạy trong một bài
MATCH (:Lesson {id: 5})-[:TEACHES]->(v:Vocabulary) RETURN v.id, v.word, v.meaning ORDER BY v.word;

// A7. Từ vựng thuộc một chủ đề
MATCH (v:Vocabulary)-[:IN_TOPIC]->(:Topic {name: 'Food'}) RETURN v.word, v.meaning LIMIT 50;

// A8. Bài học không có bài tiên quyết (điểm vào của lộ trình)
MATCH (l:Lesson) WHERE NOT (l)-[:REQUIRES]->() RETURN l.id, l.title ORDER BY l.id;

// ---------- B. 6 truy vấn nâng cao ----------

// B1. [Dùng trong API GET /lessons/{id}/path] Chuỗi tiên quyết đệ quy mọi độ sâu.
//     Độ sâu lớn nhất xếp trước = bài cần học trước nhất.
MATCH (l:Lesson {id: $id}) MATCH p = (l)-[:REQUIRES*1..]->(pre:Lesson)
RETURN pre.id AS id, pre.title AS title, max(length(p)) AS depth ORDER BY depth DESC, id;

// B2. [Dùng trong API] Từ vựng liên quan: cùng Topic với từ của bài này nhưng bài này chưa dạy.
MATCH (l:Lesson {id: $id})-[:TEACHES]->(:Vocabulary)-[:IN_TOPIC]->(t:Topic)<-[:IN_TOPIC]-(v:Vocabulary)
WHERE NOT (l)-[:TEACHES]->(v)
RETURN DISTINCT v.id AS id, v.word AS word, t.name AS topic ORDER BY word LIMIT 20;

// B3. Bài "nền tảng": được nhiều bài khác phụ thuộc nhất (trực tiếp + gián tiếp)
MATCH (l:Lesson)<-[:REQUIRES*1..]-(dependent:Lesson)
RETURN l.id, l.title, count(DISTINCT dependent) AS dependents ORDER BY dependents DESC LIMIT 10;

// B4. Phát hiện vòng lặp tiên quyết (dữ liệu sai): bài tự phụ thuộc chính nó
MATCH p = (l:Lesson)-[:REQUIRES*1..]->(l) RETURN l.id, l.title, length(p) AS cycle_length;

// B5. Lộ trình dài nhất trong mỗi khoá học (số bước tiên quyết liên tiếp)
MATCH (c:Course)-[:HAS_UNIT]->(:Unit)-[:HAS_LESSON]->(l:Lesson)
MATCH p = (l)-[:REQUIRES*1..]->(:Lesson)
RETURN c.title AS course, l.title AS lesson, max(length(p)) AS steps ORDER BY steps DESC LIMIT 5;

// B6. Chủ đề được "dạy" ở nhiều bài khác nhau nhất + số từ vựng (thống kê độ phủ chủ đề)
MATCH (l:Lesson)-[:TEACHES]->(v:Vocabulary)-[:IN_TOPIC]->(t:Topic)
RETURN t.name AS topic, count(DISTINCT l) AS lessons, count(DISTINCT v) AS words ORDER BY lessons DESC, words DESC LIMIT 10;
