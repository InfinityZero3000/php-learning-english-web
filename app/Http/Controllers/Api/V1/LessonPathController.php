<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Vocabulary;
use App\Services\GraphSyncService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class LessonPathController extends Controller
{
    public function show(int $lesson, GraphSyncService $graph): JsonResponse
    {
        // Chỉ bài đã publish (đúng quy tắc hiển thị của learner), kể cả chuỗi tiên quyết.
        $target = Lesson::query()->visibleToLearners()->find($lesson);
        if (! $target) {
            return ApiResponse::error('NOT_FOUND', 'Lesson not found.', 404);
        }

        $path = $graph->lessonPath($target->id);
        if ($path === null) {
            return ApiResponse::success(
                ['lesson_id' => $target->id, 'prerequisites' => [], 'related_vocabulary' => []],
                meta: ['source' => 'unavailable'],
            );
        }

        // No subquery/qualified columns on Mongo: resolve visibility with plain id lists.
        $vocab = Vocabulary::query()->whereIn('id', array_column($path['related_vocabulary'], 'id'))->get(['lesson_id']);
        $visible = Lesson::query()->visibleToLearners()
            ->whereIn('id', [...array_column($path['prerequisites'], 'id'), ...$vocab->pluck('lesson_id')->filter()->all()])
            ->pluck('id')->all();
        $visibleVocab = $vocab->filter(fn ($v) => $v->lesson_id === null || in_array($v->lesson_id, $visible, true))
            ->pluck('id')->all();

        return ApiResponse::success([
            'lesson_id' => $target->id,
            'prerequisites' => array_values(array_filter($path['prerequisites'], fn ($p) => in_array($p['id'], $visible, true))),
            'related_vocabulary' => array_values(array_filter($path['related_vocabulary'], fn ($v) => in_array($v['id'], $visibleVocab, true))),
        ], meta: ['source' => 'neo4j']);
    }
}
