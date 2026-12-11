<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseCategoryResource;
use App\Http\Resources\CourseResource;
use App\Http\Resources\LessonResource;
use App\Http\Resources\TopicResource;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\Lesson;
use App\Models\Topic;
use App\Services\CourseLearningPath;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    public function topics(): JsonResponse
    {
        return ApiResponse::success(TopicResource::collection(
            Topic::query()->orderBy('name')->get(),
        ));
    }

    public function categories(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 20)));
        $page = CourseCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->paginate($perPage);

        return ApiResponse::success(CourseCategoryResource::collection($page->items()), meta: [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]);
    }

    public function courses(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 20)));
        $query = Course::query()
            ->with(['level', 'category', 'topics'])
            ->withCount(['lessons' => fn ($lessons) => $lessons->visibleToLearners()])
            ->where('status', 'published');

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('level_id')) {
            $query->where('level_id', $request->integer('level_id'));
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('topic_id')) {
            $query->whereIn('id', DB::table('course_topic')->where('topic_id', $request->integer('topic_id'))->pluck('course_id')->all());
        }

        $sortBy = $request->string('sort_by')->toString();
        match ($sortBy) {
            'title' => $query->orderBy('title'),
            'created_at' => $query->orderBy('created_at', 'desc'),
            default => $query->orderBy('total_xp', 'desc'),
        };

        $page = $query->paginate($perPage);

        return ApiResponse::success(
            CourseResource::collection($page->items()),
            meta: [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function course(Course $course): JsonResponse
    {
        abort_unless($course->status === 'published', 404);
        $course->load(['level', 'category', 'topics']);
        $course->loadCount([
            'lessons' => fn ($lessons) => $lessons->visibleToLearners(),
            'units' => fn ($units) => $units->where('status', 'published'),
        ]);

        return ApiResponse::success(new CourseResource($course));
    }

    public function coursePath(Request $request, Course $course, CourseLearningPath $paths): JsonResponse
    {
        return ApiResponse::success($paths->path($request->user(), $course));
    }

    public function lessons(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, $request->integer('per_page', 20)));
        $query = Lesson::query()
            ->with('course')
            ->withCount(['quizzes' => fn ($quizzes) => $quizzes->where('status', 'published'), 'vocabularies'])
            ->visibleToLearners();

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where('title', 'like', "%{$search}%");
        }

        if ($request->filled('course_id')) {
            $query->where('course_id', $request->integer('course_id'));
        }

        if ($request->filled('lesson_type')) {
            $query->where('lesson_type', $request->string('lesson_type'));
        }

        $query->orderBy('course_id')->orderBy('sort_order');

        $page = $query->paginate($perPage);

        return ApiResponse::success(
            LessonResource::collection($page->items()),
            meta: [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }

    public function lesson(Lesson $lesson): JsonResponse
    {
        abort_unless(Lesson::query()->visibleToLearners()->whereKey($lesson->id)->exists(), 404);
        $publishedQuizzes = fn ($query) => $query->where('status', 'published');
        $lesson->load(['course', 'quizzes' => $publishedQuizzes, 'vocabularies']);
        $lesson->loadCount(['quizzes' => $publishedQuizzes, 'vocabularies']);

        return ApiResponse::success(new LessonResource($lesson));
    }

    public function courseLessons(Request $request, Course $course): JsonResponse
    {
        abort_unless($course->status === 'published', 404);
        $perPage = min(100, max(1, $request->integer('per_page', 20)));
        $query = $course->lessons()
            ->with('course')
            ->withCount(['quizzes' => fn ($quizzes) => $quizzes->where('status', 'published'), 'vocabularies'])
            ->visibleToLearners()
            ->orderBy('sort_order');

        $page = $query->paginate($perPage);

        return ApiResponse::success(
            LessonResource::collection($page->items()),
            meta: [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        );
    }
}
