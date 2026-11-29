# Mã nguồn sơ đồ — Hệ thống học tiếng Anh (Kiến trúc Đa mô hình NoSQL v2.0)

PlantUML: dán vào https://www.plantuml.com/plantuml hoặc plantuml.online. DBML: dán vào https://dbdiagram.io/d.
Kiến trúc lưu trữ đa mô hình (Polyglot Persistence): **MongoDB 8** (CSDL chính — 40 collections, Replica Set `rs0`), **Redis 8** (Session, Cache, Queue, ZSET Leaderboard, HyperLogLog DAU), **Neo4j 5** (Đồ thị lộ trình tiên quyết & từ vựng đồng chủ đề), **Elasticsearch 8** (Tìm kiếm từ vựng mờ Fuzzy & gợi ý Edge-Ngram Autocomplete).

## 1. Use Case (PlantUML)

### 1.1. Người học (Guest / Learner)

```plantuml
@startuml
left to right direction
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam packageStyle rectangle

actor "Khách\n(Guest)" as Guest
actor "Người học\n(Learner)" as Learner
Learner --|> Guest

rectangle "HỆ THỐNG HỌC TIẾNG ANH ĐA MÔ HÌNH NOSQL — Nhóm chức năng Người học" {
  usecase "Đăng ký tài khoản" as UC1
  usecase "Đăng nhập bằng\nemail/mật khẩu" as UC2
  usecase "Đăng nhập qua\nGoogle / Facebook" as UC3
  usecase "Xác minh email /\nQuên mật khẩu" as UC4
  usecase "Xem danh mục\nkhóa học, bài học (MongoDB)" as UC5
  usecase "Đăng ký khóa học\n(Enrollment)" as UC6
  usecase "Học bài học\n(Learning Session)" as UC7
  usecase "Làm quiz bài học" as UC8
  usecase "Xem kết quả &\ntiến độ học tập" as UC9
  usecase "Đánh dấu hoàn\nthành bài học" as UC10
  usecase "Tìm kiếm từ vựng mờ (Fuzzy)\n& Gợi ý Autocomplete (Elasticsearch)" as UC11
  usecase "Ôn từ vựng theo\nFSRS (Flashcard)" as UC12
  usecase "Làm quiz từ vựng" as UC13
  usecase "Đánh dấu ghi nhớ\n(Bookmark)" as UC14
  usecase "Luyện nghe\n(Media Listening)" as UC15
  usecase "Xem thông báo" as UC16
  usecase "Xem chuỗi bài tiên quyết\n& từ liên quan (Neo4j Graph)" as UC17
  usecase "Xem bảng xếp hạng tuần\n& DAU (Redis ZSET / HLL)" as UC18
}

Guest --> UC1
Guest --> UC2
Guest --> UC3
Guest --> UC4
Guest --> UC11
Learner --> UC5
Learner --> UC6
Learner --> UC7
Learner --> UC8
Learner --> UC9
Learner --> UC10
Learner --> UC12
Learner --> UC13
Learner --> UC14
Learner --> UC15
Learner --> UC16
Learner --> UC17
Learner --> UC18
UC7 ..> UC6 : <<include>>
UC8 ..> UC7 : <<include>>
UC17 ..> UC5 : <<extend>>
UC18 ..> UC9 : <<extend>>
@enduml
```

### 1.2. Giáo viên (trái) / Admin & Super Admin (phải) — một sơ đồ

```plantuml
@startuml
left to right direction
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam packageStyle rectangle
skinparam nodesep 15
skinparam ranksep 90

actor "Giáo viên\n(Teacher)" as Teacher
actor "Admin" as Admin
actor "Super Admin" as Super
Super --|> Admin

rectangle "HỆ THỐNG HỌC TIẾNG ANH — Nhóm chức năng Giáo viên / Quản trị" {
  rectangle "Giáo viên" as GT {
    usecase "Xem danh sách học\nviên được gán" as T1
    usecase "Xem tiến độ & evidence\nhọc tập của học viên" as T2
    usecase "Xem cảnh báo giám sát\n(Supervision Alert)" as T3
    usecase "Xử lý (resolve)\ncảnh báo" as T4
    usecase "Giao bài tập cho\nhọc viên (Assignment)" as T5
    usecase "Cập nhật trạng thái\nbài tập" as T6
    usecase "Ghi chú can thiệp\n(Intervention Note)" as T7
  }
  rectangle "Quản trị" as GA {
    usecase "Quản lý người dùng\n(CRUD, khóa, đổi vai trò)" as A1
    usecase "Gán giáo viên -\nhọc viên" as A2
    usecase "Quản lý danh mục\nkhóa học / bài học" as A3
    usecase "Quản lý nhập liệu\nnội dung (Import)" as A4
    usecase "Xem nhật ký\nAudit Log" as A5
    usecase "Quản lý vận hành\nhệ thống (Operations)" as A6
    usecase "Xem evidence học tập\ntoàn hệ thống (có audit)" as S1
    usecase "Quản lý vai trò &\nphân quyền" as S2
  }
}

' Teacher đứng bên trái
Teacher --> T1
Teacher --> T2
Teacher --> T3
Teacher --> T4
Teacher --> T5
Teacher --> T6
Teacher --> T7

' mũi tên viết ngược để Admin / Super Admin đứng bên phải
A1 <-- Admin
A2 <-- Admin
A3 <-- Admin
A4 <-- Admin
A5 <-- Admin
A6 <-- Admin
S1 <-- Super
S2 <-- Super
@enduml
```

## 2. ERD (PlantUML) — 4 nhóm

### 2.1. ERD-A — Người dùng, phân quyền & danh mục khóa học

```plantuml
@startuml
hide circle
skinparam linetype ortho
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"

entity Role {
  * id : int <<PK>>
  --
  name : varchar
  slug : varchar
}

entity User {
  * id : int <<PK>>
  --
  role_id : int <<FK>>
  name : varchar
  email : varchar
  google_id : int
  auth_provider : varchar
  password : varchar
  locked_at : timestamp
  last_login_at : timestamp
  email_verified_at : timestamp
}

entity Level {
  * id : int <<PK>>
  --
  name : varchar
  slug : varchar
  sort_order : int
}

entity CourseCategory {
  * id : int <<PK>>
  --
  name : varchar
  slug : varchar
  icon : varchar
  color : varchar
  sort_order : int
  is_active : boolean
}

entity Course {
  * id : int <<PK>>
  --
  level_id : int <<FK>>
  category_id : int <<FK>>
  title : varchar
  slug : varchar
  status : varchar
  language : varchar
  estimated_duration : int
  total_xp : int
}

entity Topic {
  * id : int <<PK>>
  --
  name : varchar
  slug : varchar
}

entity Unit {
  * id : int <<PK>>
  --
  course_id : int <<FK>>
  title : varchar
  sort_order : int
  status : varchar
}

entity Lesson {
  * id : int <<PK>>
  --
  course_id : int <<FK>>
  unit_id : int <<FK>>
  title : varchar
  slug : varchar
  status : varchar
  lesson_type : varchar
  xp_reward : int
  pass_threshold : int
}

Role ||--o{ User : role_id
Level ||--o{ Course : level_id
CourseCategory ||--o{ Course : category_id
Course ||--o{ Unit : course_id
Course ||--o{ Lesson : course_id
Unit ||--o{ Lesson : unit_id
Course }o--o{ Topic
@enduml
```

### 2.2. ERD-B — Ghi danh, tiến độ & Quiz/Attempt

```plantuml
@startuml
hide circle
skinparam linetype ortho
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"

entity User {
  * id : int <<PK>>
  --
  role_id : int <<FK>>
  name : varchar
  email : varchar
  google_id : int
  auth_provider : varchar
  password : varchar
  locked_at : timestamp
  last_login_at : timestamp
  email_verified_at : timestamp
}

entity Course {
  * id : int <<PK>>
  --
  level_id : int <<FK>>
  category_id : int <<FK>>
  title : varchar
  slug : varchar
  status : varchar
  language : varchar
  estimated_duration : int
  total_xp : int
}

entity Lesson {
  * id : int <<PK>>
  --
  course_id : int <<FK>>
  unit_id : int <<FK>>
  title : varchar
  slug : varchar
  status : varchar
  lesson_type : varchar
  xp_reward : int
  pass_threshold : int
}

entity Enrollment {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  course_id : int <<FK>>
  status : varchar
  enrolled_at : timestamp
  completed_at : timestamp
}

entity Progress {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  lesson_id : int <<FK>>
  status : varchar
  best_score : int
  started_at : timestamp
  completed_at : timestamp
}

entity Quiz {
  * id : int <<PK>>
  --
  lesson_id : int <<FK>>
  title : varchar
  passing_score : int
  status : varchar
}

entity Question {
  * id : int <<PK>>
  --
  quiz_id : int <<FK>>
  content : text
  explanation : text
  sort_order : int
}

entity Answer {
  * id : int <<PK>>
  --
  question_id : int <<FK>>
  content : text
  is_correct : boolean
}

entity Attempt {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  quiz_id : int <<FK>>
  score : int
  status : varchar
  correct_answers : int
  total_questions : int
}

entity AttemptAnswer {
  * id : int <<PK>>
  --
  attempt_id : int <<FK>>
  question_id : int <<FK>>
  answer_id : int <<FK>>
  is_correct : boolean
}

entity Bookmark {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  lesson_id : int <<FK>>
  vocabulary_id : int <<FK>>
  bookmark_type : varchar
}

Course ||--o{ Lesson : course_id
User ||--o{ Enrollment : user_id
Course ||--o{ Enrollment : course_id
User ||--o{ Progress : user_id
Lesson ||--o{ Progress : lesson_id
Lesson ||--o{ Quiz : lesson_id
Quiz ||--o{ Question : quiz_id
Question ||--o{ Answer : question_id
User ||--o{ Attempt : user_id
Quiz ||--o{ Attempt : quiz_id
Attempt ||--o{ AttemptAnswer : attempt_id
Question ||--o{ AttemptAnswer : question_id
Answer ||--o{ AttemptAnswer : answer_id
User ||--o{ Bookmark : user_id
Lesson ||--o{ Bookmark : lesson_id
@enduml
```

### 2.3. ERD-C — Từ vựng & ôn tập ngắt quãng (FSRS)

```plantuml
@startuml
hide circle
skinparam linetype ortho
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"

entity User {
  * id : int <<PK>>
  --
  role_id : int <<FK>>
  name : varchar
  email : varchar
  google_id : int
  auth_provider : varchar
  password : varchar
  locked_at : timestamp
  last_login_at : timestamp
  email_verified_at : timestamp
}

entity Vocabulary {
  * id : int <<PK>>
  --
  lesson_id : int <<FK>>
  topic_id : int <<FK>>
  word : varchar
  meaning : varchar
  definition : text
  pronunciation : varchar
  part_of_speech : varchar
  example : text
  audio_path : varchar
}

entity VocabularyDeck {
  * id : int <<PK>>
  --
  name : varchar
  slug : varchar
  is_public : boolean
}

entity UserVocabulary {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  vocabulary_id : int <<FK>>
  state : varchar
  due_at : timestamp
  stability : float
  difficulty : float
  repetitions : int
  lapses : int
  revision : int
}

entity VocabularyReview {
  * id : int <<PK>>
  --
  user_vocabulary_id : int <<FK>>
  rating : int
  before_state : varchar
  before_due_at : timestamp
  before_stability : float
  before_difficulty : float
  after_state : varchar
  after_due_at : timestamp
  after_stability : float
  after_difficulty : float
  request_id : varchar
}

entity VocabularyQuizSession {
  * id : int <<PK>>
  --
  user_id : int <<FK>>
  quiz_type : varchar
  word_ids : json
  answers : json
  correct_count : int
  status : varchar
}

User ||--o{ UserVocabulary : user_id
Vocabulary ||--o{ UserVocabulary : vocabulary_id
UserVocabulary ||--o{ VocabularyReview : user_vocabulary_id
User ||--o{ VocabularyQuizSession : user_id
VocabularyDeck }o--o{ Vocabulary
@enduml
```

### 2.4. ERD-D — Giám sát & hỗ trợ học tập

```plantuml
@startuml
hide circle
skinparam linetype ortho
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"

entity User {
  * id : int <<PK>>
  --
  role_id : int <<FK>>
  name : varchar
  email : varchar
  google_id : int
  auth_provider : varchar
  password : varchar
  locked_at : timestamp
  last_login_at : timestamp
  email_verified_at : timestamp
}

entity TeacherAssignment {
  * id : int <<PK>>
  --
  teacher_id : int <<FK>>
  learner_id : int <<FK>>
  assigned_at : timestamp
}

entity AlertRule {
  * id : int <<PK>>
  --
  rule_key : varchar
  rule_version : int
  severity : varchar
}

entity SupervisionAlert {
  * id : int <<PK>>
  --
  learner_id : int <<FK>>
  alert_rule_id : int <<FK>>
  severity : varchar
  evidence : json
  state : varchar
  resolved_by : int
}

entity Assignment {
  * id : int <<PK>>
  --
  supervision_alert_id : int <<FK>>
  teacher_id : int <<FK>>
  learner_id : int <<FK>>
  lesson_id : int <<FK>>
  vocabulary_id : int <<FK>>
  status : varchar
  due_at : timestamp
}

entity InterventionNote {
  * id : int <<PK>>
  --
  supervision_alert_id : int <<FK>>
  assignment_id : int <<FK>>
  teacher_id : int <<FK>>
  learner_id : int <<FK>>
  note : text
}

entity LearningSession {
  * id : int <<PK>>
  --
  enrollment_id : int <<FK>>
  user_id : int <<FK>>
  course_id : int <<FK>>
  lesson_id : int <<FK>>
  status : varchar
  summary : json
}

entity LearningEvent {
  * id : int <<PK>>
  --
  learning_session_id : int <<FK>>
  user_id : int <<FK>>
  attempt_id : int <<FK>>
  event_type : varchar
  occurred_at : timestamp
}

entity AuditLog {
  * id : int <<PK>>
  --
  actor_id : int <<FK>>
  actor_role : varchar
  action : varchar
  resource : varchar
  detail : text
  ip : varchar
  status : varchar
}

User ||--o{ TeacherAssignment : teacher_id
User ||--o{ TeacherAssignment : learner_id
User ||--o{ SupervisionAlert : learner_id
AlertRule ||--o{ SupervisionAlert : alert_rule_id
SupervisionAlert ||--o{ Assignment : supervision_alert_id
User ||--o{ Assignment : teacher_id
User ||--o{ Assignment : learner_id
SupervisionAlert ||--o{ InterventionNote : supervision_alert_id
Assignment ||--o{ InterventionNote : assignment_id
User ||--o{ InterventionNote : teacher_id
User ||--o{ InterventionNote : learner_id
User ||--o{ LearningSession : user_id
LearningSession ||--o{ LearningEvent : learning_session_id
User ||--o{ LearningEvent : user_id
User ||--o{ AuditLog : actor_id
@enduml
```

## 3. ERD toàn bộ (DBML — dbdiagram.io)

Ghi chú: course_topic và deck_vocabulary là bảng trung gian của quan hệ N–N (thêm để dbdiagram vẽ được).

```dbml
Table Role {
  id int [pk]
  name varchar
  slug varchar
}

Table User {
  id int [pk]
  role_id int
  name varchar
  email varchar
  google_id int
  auth_provider varchar
  password varchar
  locked_at timestamp
  last_login_at timestamp
  email_verified_at timestamp
}

Table Level {
  id int [pk]
  name varchar
  slug varchar
  sort_order int
}

Table CourseCategory {
  id int [pk]
  name varchar
  slug varchar
  icon varchar
  color varchar
  sort_order int
  is_active boolean
}

Table Course {
  id int [pk]
  level_id int
  category_id int
  title varchar
  slug varchar
  status varchar
  language varchar
  estimated_duration int
  total_xp int
}

Table Topic {
  id int [pk]
  name varchar
  slug varchar
}

Table Unit {
  id int [pk]
  course_id int
  title varchar
  sort_order int
  status varchar
}

Table Lesson {
  id int [pk]
  course_id int
  unit_id int
  title varchar
  slug varchar
  status varchar
  lesson_type varchar
  xp_reward int
  pass_threshold int
}

Table Enrollment {
  id int [pk]
  user_id int
  course_id int
  status varchar
  enrolled_at timestamp
  completed_at timestamp
}

Table Progress {
  id int [pk]
  user_id int
  lesson_id int
  status varchar
  best_score int
  started_at timestamp
  completed_at timestamp
}

Table Quiz {
  id int [pk]
  lesson_id int
  title varchar
  passing_score int
  status varchar
}

Table Question {
  id int [pk]
  quiz_id int
  content text
  explanation text
  sort_order int
}

Table Answer {
  id int [pk]
  question_id int
  content text
  is_correct boolean
}

Table Attempt {
  id int [pk]
  user_id int
  quiz_id int
  score int
  status varchar
  correct_answers int
  total_questions int
}

Table AttemptAnswer {
  id int [pk]
  attempt_id int
  question_id int
  answer_id int
  is_correct boolean
}

Table Bookmark {
  id int [pk]
  user_id int
  lesson_id int
  vocabulary_id int
  bookmark_type varchar
}

Table Vocabulary {
  id int [pk]
  lesson_id int
  topic_id int
  word varchar
  meaning varchar
  definition text
  pronunciation varchar
  part_of_speech varchar
  example text
  audio_path varchar
}

Table VocabularyDeck {
  id int [pk]
  name varchar
  slug varchar
  is_public boolean
}

Table UserVocabulary {
  id int [pk]
  user_id int
  vocabulary_id int
  state varchar
  due_at timestamp
  stability float
  difficulty float
  repetitions int
  lapses int
  revision int
}

Table VocabularyReview {
  id int [pk]
  user_vocabulary_id int
  rating int
  before_state varchar
  before_due_at timestamp
  before_stability float
  before_difficulty float
  after_state varchar
  after_due_at timestamp
  after_stability float
  after_difficulty float
  request_id varchar
}

Table VocabularyQuizSession {
  id int [pk]
  user_id int
  quiz_type varchar
  word_ids json
  answers json
  correct_count int
  status varchar
}

Table TeacherAssignment {
  id int [pk]
  teacher_id int
  learner_id int
  assigned_at timestamp
}

Table AlertRule {
  id int [pk]
  rule_key varchar
  rule_version int
  severity varchar
}

Table SupervisionAlert {
  id int [pk]
  learner_id int
  alert_rule_id int
  severity varchar
  evidence json
  state varchar
  resolved_by int
}

Table Assignment {
  id int [pk]
  supervision_alert_id int
  teacher_id int
  learner_id int
  lesson_id int
  vocabulary_id int
  status varchar
  due_at timestamp
}

Table InterventionNote {
  id int [pk]
  supervision_alert_id int
  assignment_id int
  teacher_id int
  learner_id int
  note text
}

Table LearningSession {
  id int [pk]
  enrollment_id int
  user_id int
  course_id int
  lesson_id int
  status varchar
  summary json
}

Table LearningEvent {
  id int [pk]
  learning_session_id int
  user_id int
  attempt_id int
  event_type varchar
  occurred_at timestamp
}

Table AuditLog {
  id int [pk]
  actor_id int
  actor_role varchar
  action varchar
  resource varchar
  detail text
  ip varchar
  status varchar
}

Table course_topic {
  course_id int
  topic_id int
}

Table deck_vocabulary {
  deck_id int
  vocabulary_id int
}

Ref: User.role_id > Role.id
Ref: Course.level_id > Level.id
Ref: Course.category_id > CourseCategory.id
Ref: Unit.course_id > Course.id
Ref: Lesson.course_id > Course.id
Ref: Lesson.unit_id > Unit.id
Ref: Enrollment.user_id > User.id
Ref: Enrollment.course_id > Course.id
Ref: Progress.user_id > User.id
Ref: Progress.lesson_id > Lesson.id
Ref: Quiz.lesson_id > Lesson.id
Ref: Question.quiz_id > Quiz.id
Ref: Answer.question_id > Question.id
Ref: Attempt.user_id > User.id
Ref: Attempt.quiz_id > Quiz.id
Ref: AttemptAnswer.attempt_id > Attempt.id
Ref: AttemptAnswer.question_id > Question.id
Ref: AttemptAnswer.answer_id > Answer.id
Ref: Bookmark.user_id > User.id
Ref: Bookmark.lesson_id > Lesson.id
Ref: Bookmark.vocabulary_id > Vocabulary.id
Ref: Vocabulary.lesson_id > Lesson.id
Ref: Vocabulary.topic_id > Topic.id
Ref: UserVocabulary.user_id > User.id
Ref: UserVocabulary.vocabulary_id > Vocabulary.id
Ref: VocabularyReview.user_vocabulary_id > UserVocabulary.id
Ref: VocabularyQuizSession.user_id > User.id
Ref: TeacherAssignment.teacher_id > User.id
Ref: TeacherAssignment.learner_id > User.id
Ref: SupervisionAlert.learner_id > User.id
Ref: SupervisionAlert.alert_rule_id > AlertRule.id
Ref: Assignment.supervision_alert_id > SupervisionAlert.id
Ref: Assignment.teacher_id > User.id
Ref: Assignment.learner_id > User.id
Ref: Assignment.lesson_id > Lesson.id
Ref: Assignment.vocabulary_id > Vocabulary.id
Ref: InterventionNote.supervision_alert_id > SupervisionAlert.id
Ref: InterventionNote.assignment_id > Assignment.id
Ref: InterventionNote.teacher_id > User.id
Ref: InterventionNote.learner_id > User.id
Ref: LearningSession.enrollment_id > Enrollment.id
Ref: LearningSession.user_id > User.id
Ref: LearningSession.course_id > Course.id
Ref: LearningSession.lesson_id > Lesson.id
Ref: LearningEvent.learning_session_id > LearningSession.id
Ref: LearningEvent.user_id > User.id
Ref: LearningEvent.attempt_id > Attempt.id
Ref: AuditLog.actor_id > User.id
Ref: course_topic.course_id > Course.id
Ref: course_topic.topic_id > Topic.id
Ref: deck_vocabulary.deck_id > VocabularyDeck.id
Ref: deck_vocabulary.vocabulary_id > Vocabulary.id
Ref: SupervisionAlert.resolved_by > User.id
```

## 4. Sơ đồ hoạt động (PlantUML)

### 4.1. Đăng ký và đăng nhập

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam ActivityBackgroundColor white
skinparam ActivityBorderColor black
skinparam ArrowColor black
|Người dùng|
start
:Chọn hình thức đăng nhập;
if (Hình thức?) then (Email và mật khẩu)
  :Nhập email, mật khẩu để đăng ký tài khoản;
  |Hệ thống|
  :Tạo tài khoản với vai trò người học;
  :Gửi email xác minh;
  |Người dùng|
  :Xác minh email và đăng nhập;
  |Hệ thống|
  if (Thông tin hợp lệ và tài khoản không bị khóa?) then (Có)
  else (Không)
    :Từ chối đăng nhập;
    stop
  endif
else (Google hoặc Facebook)
  |Hệ thống|
  :Chuyển hướng tới Google hoặc Facebook;
  |Người dùng|
  :Xác thực và cấp quyền truy cập;
  |Hệ thống|
  :Lấy email từ nhà cung cấp xác thực;
  :Tạo hoặc liên kết tài khoản người học;
  if (Email đã tồn tại với vai trò khác người học?) then (Có)
    :Từ chối và báo xung đột vai trò;
    stop
  else (Không)
  endif
endif
:Tạo phiên đăng nhập mới;
:Đưa người dùng vào hệ thống theo vai trò người học;
stop
@enduml
```

### 4.2. Học bài học và làm Quiz

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam ActivityBackgroundColor white
skinparam ActivityBorderColor black
skinparam ArrowColor black
|Người học|
start
:Xem danh mục và chọn khóa học;
:Đăng ký khóa học;
:Mở lộ trình học và chọn bài học;
|Hệ thống|
:Bắt đầu phiên học;
:Bắt đầu quiz, tạo mới hoặc khôi phục lượt làm bài đang dở;
|Người học|
while (Còn câu hỏi chưa trả lời?) is (Có)
  :Trả lời một câu hỏi;
  |Hệ thống|
  :Khóa câu trả lời sau khi chọn;
  |Người học|
endwhile (Không)
|Hệ thống|
:Hoàn thành lượt làm bài và tính điểm\nbằng số câu đúng chia tổng số câu, nhân 100;
if (Phiên học đã hoàn tất?) then (Có)
  :Đánh dấu hoàn thành bài học;
  :Cập nhật tiến độ gồm điểm cao nhất và thời điểm hoàn thành;
else (Không)
endif
stop
@enduml
```

### 4.3. Ôn từ vựng theo FSRS

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam ActivityBackgroundColor white
skinparam ActivityBorderColor black
skinparam ArrowColor black
|Người học|
start
:Xem danh sách thẻ đến hạn ôn;
while (Còn thẻ đến hạn?) is (Có)
  :Xem mặt trước thẻ và tự đánh giá;
  :Chọn mức đánh giá: quên, khó, tốt hoặc dễ;
  |Hệ thống|
  if (Thẻ chưa bị yêu cầu khác thay đổi\nvà đã đến hạn ôn?) then (Có)
    :Thuật toán FSRS tính trạng thái, lịch ôn,\nđộ ổn định và độ khó mới;
    :Cập nhật thẻ từ vựng;
    :Ghi lịch sử lượt ôn và sự kiện học tập;
    |Người học|
  else (Không)
    :Báo xung đột và yêu cầu tải lại dữ liệu thẻ;
    stop
  endif
endwhile (Không)
:Kết thúc phiên ôn;
stop
@enduml
```

### 4.4. Giáo viên xử lý cảnh báo và giao bài tập

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam ActivityBackgroundColor white
skinparam ActivityBorderColor black
skinparam ArrowColor black
|Hệ thống|
start
:Tự phát sinh cảnh báo giám sát theo luật cảnh báo;
|Giáo viên|
:Xem danh sách cảnh báo của học viên được gán;
:Xem chi tiết cảnh báo gồm bằng chứng và mức độ nghiêm trọng;
if (Cần giao bài tập hỗ trợ?) then (Có)
  |Hệ thống|
  :Tạo bài tập hỗ trợ gắn với cảnh báo;
  :Ghi nhật ký vận hành;
  |Giáo viên|
else (Không)
endif
:Ghi chú can thiệp;
|Hệ thống|
if (Học viên đã hoàn thành bài tập?) then (Có)
  :Cập nhật bài tập sang trạng thái hoàn thành;
  |Giáo viên|
  :Xử lý cảnh báo;
  |Hệ thống|
  :Chuyển cảnh báo sang trạng thái đã xử lý;
else (Chưa)
  :Nhắc lại hoặc chờ đến hạn;
endif
stop
@enduml
```

### 4.5. Admin quản lý danh mục và nhập liệu nội dung

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam ActivityBackgroundColor white
skinparam ActivityBorderColor black
skinparam ArrowColor black
|Admin|
start
:Đăng nhập qua Google OAuth nội bộ;
if (Hình thức thao tác?) then (Trực tiếp)
  :Tạo, sửa, xuất bản, lưu trữ hoặc xóa\nkhóa học, chương, bài học, quiz, từ vựng;
  |Hệ thống|
  :Ghi số phiên bản nội dung\nvà đánh dấu bản ghi chỉnh sửa thủ công;
else (Nhập liệu hàng loạt)
  :Bắt đầu lần nhập liệu từ LexiLingo;
  |Hệ thống|
  :Khóa để tránh chạy trùng;
  :Tạo bản ghi chờ duyệt cho từng mục;
  |Admin|
  :Xem và duyệt các bản ghi chờ duyệt;
  |Hệ thống|
  if (Admin có quyền áp dụng nhập liệu?) then (Có)
    :Ghi chính thức vào danh mục,\ntôn trọng các bản ghi đã chỉnh sửa thủ công;
  else (Không)
    :Từ chối áp dụng;
    stop
  endif
endif
:Ghi nhật ký kiểm toán cho mọi thao tác nhạy cảm;
stop
@enduml
```

## 5. Sơ đồ tuần tự (PlantUML)

### 5.1. Đăng nhập OAuth Google, Facebook

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người dùng" as U
participant "Giao diện\nngười học" as FE
participant "Máy chủ" as BE
participant "Google hoặc\nFacebook" as P
database "Cơ sở dữ liệu" as DB
U -> FE : Chọn đăng nhập Google hoặc Facebook
FE -> BE : Yêu cầu bắt đầu đăng nhập
BE -> BE : Ghi nhớ trang cần quay lại vào phiên
BE --> U : Chuyển hướng tới trang xác thực
U -> P : Xác thực và cấp quyền
P --> BE : Gọi lại hệ thống kèm mã xác thực
BE -> P : Đổi mã xác thực lấy email đã xác minh
P --> BE : Email, họ tên, mã người dùng
BE -> DB : Tìm tài khoản theo email
DB --> BE : Kết quả tìm kiếm
alt Email đã tồn tại với vai trò khác người học
  BE --> FE : Từ chối và báo xung đột vai trò
else Tài khoản bị khóa
  BE --> FE : Từ chối đăng nhập
else Tài khoản hợp lệ hoặc chưa tồn tại
  opt Chưa có tài khoản
    BE -> DB : Tạo tài khoản với vai trò người học
  end
  BE -> BE : Đăng nhập và tạo lại phiên đăng nhập
  BE --> FE : Chuyển hướng về trang đã ghi nhớ
end
@enduml
```

### 5.2. Làm Quiz bài học

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người học" as U
participant "Giao diện\nngười học" as FE
participant "Máy chủ" as BE
participant "Dịch vụ\nquản lý quiz" as SV
database "Cơ sở dữ liệu" as DB
U -> FE : Bắt đầu làm quiz của bài học
FE -> BE : Yêu cầu bắt đầu quiz
BE -> SV : Bắt đầu lượt làm bài
SV -> DB : Khóa dòng và kiểm tra quiz đã xuất bản, người học đủ điều kiện
SV -> DB : Tạo mới hoặc khôi phục lượt làm bài đang dở
DB --> SV : Lượt làm bài
SV --> BE : Lượt làm bài
BE --> FE : Thông tin lượt làm bài và câu hỏi
loop Mỗi câu hỏi
  U -> FE : Chọn phương án trả lời
  FE -> BE : Gửi câu trả lời
  BE -> SV : Ghi nhận câu trả lời
  SV -> DB : Lưu câu trả lời kèm bản chụp nội dung, đúng hoặc sai
  SV --> FE : Kết quả của câu hỏi, câu đã bị khóa
end
U -> FE : Hoàn thành bài làm
FE -> BE : Yêu cầu hoàn thành
BE -> SV : Hoàn thành lượt làm bài
SV -> SV : Tính điểm bằng số câu đúng chia tổng số câu, nhân 100
SV -> DB : Cập nhật điểm và trạng thái hoàn thành
SV --> FE : Điểm số và trạng thái
@enduml
```

### 5.3. Ôn từ vựng theo FSRS

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người học" as U
participant "Giao diện\nngười học" as FE
participant "Máy chủ" as BE
participant "Dịch vụ\nôn từ vựng" as SV
participant "Thuật toán\nFSRS" as F
database "Cơ sở dữ liệu" as DB
U -> FE : Chọn mức đánh giá cho thẻ
FE -> BE : Gửi đánh giá kèm mã định danh yêu cầu
BE -> SV : Ghi nhận lượt ôn
SV -> DB : Kiểm tra mã yêu cầu đã được xử lý chưa
alt Mã yêu cầu đã xử lý trước đó
  DB --> SV : Kết quả cũ
  SV --> FE : Trả lại kết quả cũ
else Yêu cầu mới
  SV -> DB : Khóa thẻ và đọc trạng thái hiện tại
  alt Thẻ đã bị thay đổi hoặc chưa đến hạn
    SV --> FE : Báo xung đột, yêu cầu tải lại thẻ
  else Thẻ hợp lệ
    SV -> F : Tính trạng thái, lịch ôn, độ ổn định, độ khó mới
    F --> SV : Trạng thái mới
    SV -> DB : Cập nhật thẻ và tăng số phiên bản
    SV -> DB : Ghi lịch sử lượt ôn và sự kiện học tập
    SV --> FE : Thẻ sau khi cập nhật và lịch ôn tiếp theo
  end
end
@enduml
```

### 5.4. Giáo viên giao bài tập

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Giáo viên" as T
participant "Giao diện\nquản trị" as FE
participant "Máy chủ" as BE
database "Cơ sở dữ liệu" as DB
T -> FE : Chọn giao bài tập cho cảnh báo của học viên
FE -> BE : Gửi bài tập kèm mã định danh yêu cầu
BE -> DB : Kiểm tra giáo viên được gán học viên này
alt Học viên không thuộc danh sách được gán
  BE --> FE : Từ chối quyền truy cập
else Học viên được gán
  BE -> DB : Kiểm tra mã yêu cầu đã được xử lý chưa
  alt Mã yêu cầu đã xử lý trước đó
    BE --> FE : Trả lại kết quả cũ
  else Yêu cầu mới
    BE -> DB : Tạo bài tập với trạng thái chờ thực hiện
    BE -> DB : Ghi nhật ký vận hành
    BE --> FE : Bài tập vừa tạo
  end
end
@enduml
```

### 5.5. Tìm kiếm Từ vựng Mờ & Autocomplete (Elasticsearch + Fallback MongoDB)

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người học" as U
participant "Giao diện\nTừ vựng" as FE
participant "VocabularySearch\nController" as BE
participant "VocabularySearch\nService" as SV
database "Elasticsearch 8\n(Index vocabularies)" as ES
database "MongoDB 8\n(Collection vocabularies)" as MDB

U -> FE : Gõ từ khóa (vd: "aple") và chọn bộ lọc
FE -> BE : GET /api/v1/vocabulary/search?q=aple&tags=fruit
BE -> SV : search("aple", filters, page, limit, userId)
SV -> ES : POST /vocabularies/_search (multi_match fuzziness=AUTO + term filters + highlight)
alt Elasticsearch phản hồi thành công
  ES --> SV : Danh sách hits (_id, _score, highlight)
  SV -> MDB : Vocabulary::with(topic, lesson)->whereIn('_id', ids) + is_bookmarked
  MDB --> SV : Dữ liệu thực thể mới nhất (bỏ từ đã xóa ở MongoDB)
  SV --> BE : { hits, total, source: "elasticsearch" }
else Elasticsearch lỗi hoặc tắt
  ES --x SV : ConnectionException / 5xx
  SV -> MDB : Truy vấn dự phòng regex (word/meaning/definition like "%aple%")
  MDB --> SV : Danh sách Vocabulary khớp
  SV --> BE : { hits, total, source: "mongodb" }
end
BE --> FE : JSON { data: hits, meta: { total, page, limit, source } }
FE --> U : Hiển thị thẻ từ vựng + Badge nguồn dữ liệu
@enduml
```

### 5.6. Đồng bộ & Truy vấn Đồ thị Lộ trình Bài học trên Neo4j

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người học" as U
participant "Giao diện\nLộ trình (/courses/[id])" as FE
participant "LessonPath\nController" as BE
participant "GraphSync\nService" as GS
database "Neo4j 5\n(Property Graph)" as N4J
database "MongoDB 8\n(Catalog Collections)" as MDB

U -> FE : Bấm "Chi tiết lộ trình" trên Bài học #L
FE -> BE : GET /api/v1/lessons/{L}/path
BE -> MDB : Lesson::visibleToLearners()->find(L)
MDB --> BE : Bài học đã xuất bản
BE -> GS : lessonPath(L)
GS -> N4J : Cypher MATCH p = (l:Lesson {id: $id})-[:REQUIRES*1..]->(pre:Lesson)
N4J --> GS : Chuỗi bài tiên quyết đệ quy kèm độ sâu (depth)
GS -> N4J : Cypher MATCH (l)-[:TEACHES]->(:Vocabulary)-[:IN_TOPIC]->(t:Topic)<-[:IN_TOPIC]-(v:Vocabulary)
N4J --> GS : Danh sách từ vựng liên quan cùng chủ đề
BE -> MDB : Kiểm tra quyền hiển thị (visibleToLearners) của các bài học & từ vựng
MDB --> BE : Danh sách ID hợp lệ
BE --> FE : JSON { lesson_id, prerequisites, related_vocabulary, meta: { source: "neo4j" } }
FE --> U : Hiển thị chuỗi bài tiên quyết theo bậc & từ vựng mở rộng
@enduml
```

### 5.7. Ghi nhận Sự kiện Học tập & Cập nhật Bảng xếp hạng Tuần / DAU trên Redis

```plantuml
@startuml
skinparam monochrome true
skinparam shadowing false
skinparam defaultFontName "Times New Roman"
skinparam defaultFontSize 15
skinparam dpi 200
skinparam sequenceMessageAlign center
skinparam ParticipantPadding 20
autonumber
actor "Người học" as U
participant "Giao diện\nPhiên học / Tiến độ" as FE
participant "Laravel API" as BE
participant "LearningEvent\nObserver" as OBS
participant "Leaderboard\nService" as LB
database "MongoDB 8\n(learning_events, users)" as MDB
database "Redis 8\n(ZSET & HyperLogLog)" as RDS

U -> FE : Gửi câu trả lời đúng trong phiên học
FE -> BE : POST /api/v1/learning/sessions/{id}/attempts
BE -> MDB : Tạo document LearningEvent (trong Transaction)
MDB -> OBS : Sự kiện eloquent.created: LearningEvent
OBS -> LB : increment(userId) [khi event_type=answer & is_correct=true]
LB -> RDS : ZINCRBY leaderboard:{YYYY-Www} 1 "{userId}" + EXPIRE 14d
OBS -> LB : trackActive(userId)
LB -> RDS : PFADD dau:{YYYY-MM-DD} "{userId}" + EXPIRE 14d
BE --> FE : Kết quả chấm { event_id, is_correct: true }

U -> FE : Mở trang Tiến độ (/progress)
FE -> BE : GET /api/v1/leaderboard?limit=5
BE -> LB : top(5) & dailyActiveUsers()
LB -> RDS : ZREVRANGE leaderboard:{YYYY-Www} 0 4 WITHSCORES
RDS --> LB : Top 5 { user_id => score }
LB -> MDB : User::whereIn('_id', userIds)->pluck('name', 'id') (1 query duy nhất)
MDB --> LB : Map { user_id => name }
LB -> RDS : PFCOUNT dau:{YYYY-MM-DD}
RDS --> LB : Số người học hoạt động trong ngày
BE --> FE : JSON { week, top, daily_active_users }
@enduml
```


