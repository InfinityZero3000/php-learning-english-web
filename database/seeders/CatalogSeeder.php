<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Level;
use App\Models\Role;
use App\Models\Topic;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        // updateOrCreate (không dùng upsert) để mỗi document nhận id nguyên tăng dần từ MongoDocument::nextId.
        foreach ([
            ['name' => 'Admin',       'slug' => 'admin'],
            ['name' => 'Learner',     'slug' => 'learner'],
            ['name' => 'Teacher',     'slug' => 'teacher'],
            ['name' => 'Super Admin', 'slug' => 'super_admin'],
        ] as $row) {
            Role::updateOrCreate(['slug' => $row['slug']], ['name' => $row['name']]);
        }
        foreach ([
            ['name' => 'Beginner',     'slug' => 'beginner',     'sort_order' => 1],
            ['name' => 'Intermediate', 'slug' => 'intermediate',  'sort_order' => 2],
            ['name' => 'Advanced',     'slug' => 'advanced',      'sort_order' => 3],
            ['name' => 'A1',           'slug' => 'a1',            'sort_order' => 4],
            ['name' => 'A2',           'slug' => 'a2',            'sort_order' => 5],
            ['name' => 'B1',           'slug' => 'b1',            'sort_order' => 6],
            ['name' => 'B2',           'slug' => 'b2',            'sort_order' => 7],
            ['name' => 'C1',           'slug' => 'c1',            'sort_order' => 8],
            ['name' => 'C2',           'slug' => 'c2',            'sort_order' => 9],
        ] as $row) {
            Level::updateOrCreate(['slug' => $row['slug']], ['name' => $row['name'], 'sort_order' => $row['sort_order']]);
        }

        foreach ([
            ['name' => 'General',  'slug' => 'general'],
            ['name' => 'Animals',  'slug' => 'animals'],
            ['name' => 'Food',     'slug' => 'food'],
            ['name' => 'Travel',   'slug' => 'travel'],
            ['name' => 'Business', 'slug' => 'business'],
        ] as $row) {
            Topic::updateOrCreate(['slug' => $row['slug']], ['name' => $row['name']]);
        }

        // Tạo khóa học mẫu nếu chưa có
        $beginner = Level::where('slug', 'beginner')->first();

        if (! Course::where('slug', 'tieng-anh-co-ban')->exists()) {
            Course::create([
                'level_id' => $beginner?->id,
                'title' => 'Tiếng Anh Cơ Bản',
                'slug' => 'tieng-anh-co-ban',
                'description' => 'Khóa học tiếng Anh dành cho người mới bắt đầu. Học từ vựng, ngữ pháp và hội thoại căn bản.',
                'status' => 'published',
            ]);
        }

        if (! Course::where('slug', 'tieng-anh-giao-tiep')->exists()) {
            Course::create([
                'level_id' => Level::where('slug', 'intermediate')->value('id'),
                'title' => 'Tiếng Anh Giao Tiếp',
                'slug' => 'tieng-anh-giao-tiep',
                'description' => 'Khóa học tập trung vào kỹ năng giao tiếp hằng ngày và môi trường làm việc.',
                'status' => 'published',
            ]);
        }

        $this->command->info('✅ CatalogSeeder: Roles, Levels, Topics và Courses đã được seed.');
    }
}
