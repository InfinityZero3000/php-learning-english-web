<?php

namespace App\Services;

use App\Http\Resources\VocabularyResource;
use App\Models\Vocabulary;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Tìm kiếm từ vựng bằng Elasticsearch qua REST (không thêm dependency).
 * ES lỗi/tắt -> fallback tìm theo regex trên MongoDB để endpoint vẫn dùng được.
 */
class VocabularySearchService
{
    public const INDEX = 'vocabularies';

    private const FILTERS = ['topic_id', 'lesson_id', 'part_of_speech', 'difficulty_level', 'tags'];

    public function settings(): array
    {
        return [
            'settings' => [
                'analysis' => [
                    'filter' => ['autocomplete_filter' => ['type' => 'edge_ngram', 'min_gram' => 2, 'max_gram' => 15]],
                    'analyzer' => [
                        'autocomplete' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase', 'autocomplete_filter']],
                        'autocomplete_search' => ['type' => 'custom', 'tokenizer' => 'standard', 'filter' => ['lowercase']],
                    ],
                ],
            ],
            'mappings' => [
                'properties' => [
                    'word' => ['type' => 'text', 'analyzer' => 'standard', 'fields' => [
                        'autocomplete' => ['type' => 'text', 'analyzer' => 'autocomplete', 'search_analyzer' => 'autocomplete_search'],
                    ]],
                    'meaning' => ['type' => 'text'],
                    'definition' => ['type' => 'text'],
                    'translation' => ['type' => 'text'],
                    'tags' => ['type' => 'keyword'],
                    'part_of_speech' => ['type' => 'keyword'],
                    'difficulty_level' => ['type' => 'keyword'],
                    'lesson_id' => ['type' => 'long'],
                    'topic_id' => ['type' => 'long'],
                ],
            ],
        ];
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.elasticsearch.host'), '/'))
            ->acceptJson()->timeout(5)->connectTimeout(2);
    }

    /** Tạo index nếu chưa có; $fresh=true xoá index cũ rồi tạo lại. */
    public function ensureIndex(bool $fresh = false): void
    {
        $exists = $this->http()->head(self::INDEX)->successful();
        if ($exists && $fresh) {
            $this->http()->delete(self::INDEX)->throw();
            $exists = false;
        }
        if (! $exists) {
            $this->http()->put(self::INDEX, $this->settings())->throw();
        }
    }

    public function document(Vocabulary $v): array
    {
        $translation = [];
        $raw = $v->translation;
        if (is_array($raw)) {
            array_walk_recursive($raw, function ($s) use (&$translation): void {
                is_scalar($s) && $translation[] = (string) $s;
            });
        }

        return [
            'word' => $v->word, 'meaning' => $v->meaning, 'definition' => $v->definition,
            'translation' => $translation, 'tags' => array_values((array) $v->tags),
            'part_of_speech' => $v->part_of_speech, 'difficulty_level' => $v->difficulty_level,
            'lesson_id' => $v->lesson_id, 'topic_id' => $v->topic_id,
        ];
    }

    /** Index toàn bộ từ vựng bằng _bulk NDJSON, 500 doc/lô. Trả về số doc. */
    public function indexAll(): int
    {
        $total = 0;
        Vocabulary::query()->chunkById(500, function ($rows) use (&$total): void {
            $this->bulk($rows);
            $total += $rows->count();
        });

        return $total;
    }

    public function bulk(iterable $vocabularies): void
    {
        $ndjson = '';
        foreach ($vocabularies as $v) {
            $ndjson .= json_encode(['index' => ['_index' => self::INDEX, '_id' => $v->id]])."\n"
                .json_encode($this->document($v), JSON_UNESCAPED_UNICODE)."\n";
        }
        if ($ndjson === '') {
            return;
        }
        $response = $this->http()->withBody($ndjson, 'application/x-ndjson')->post('_bulk?refresh=wait_for')->throw();
        if ($response->json('errors')) {
            throw new RuntimeException('Elasticsearch bulk reported item errors.');
        }
    }

    /**
     * @param  array<string,mixed>  $filters  topic_id|lesson_id|part_of_speech|difficulty_level|tags
     * @return array{hits:list<array<string,mixed>>,total:int,source:string}
     */
    public function search(string $q, array $filters = [], int $page = 1, int $limit = 20, ?int $userId = null): array
    {
        $page = max(1, $page);
        $body = [
            'from' => ($page - 1) * $limit,
            'size' => $limit,
            'query' => ['bool' => [
                'must' => [['multi_match' => [
                    'query' => $q,
                    'fields' => ['word^3', 'word.autocomplete', 'meaning^2', 'definition', 'translation'],
                    'fuzziness' => 'AUTO',
                ]]],
                'filter' => $this->filterClauses($filters),
            ]],
            'highlight' => ['fields' => ['word' => new \stdClass, 'meaning' => new \stdClass, 'definition' => new \stdClass]],
        ];

        try {
            $json = $this->http()->post(self::INDEX.'/_search', $body)->throw()->json();

            return [
                'hits' => $this->hydrateSearchHits(
                    array_map(fn ($h) => ['id' => (int) $h['_id'], 'score' => $h['_score'], ...$h['_source'], 'highlight' => $h['highlight'] ?? []], $json['hits']['hits'] ?? []),
                    $userId,
                ),
                'total' => (int) ($json['hits']['total']['value'] ?? 0),
                'source' => 'elasticsearch',
            ];
        } catch (Throwable $e) {
            Log::warning('Elasticsearch search failed, falling back to MongoDB: '.$e->getMessage());

            return $this->mongoFallback($q, $filters, $page, $limit, $userId);
        }
    }

    /** Gợi ý khi gõ dở (edge_ngram trên word.autocomplete). Lỗi ES -> mảng rỗng. */
    public function suggest(string $q, int $limit = 8): array
    {
        try {
            $json = $this->http()->post(self::INDEX.'/_search', [
                'size' => $limit,
                '_source' => ['word', 'meaning'],
                'query' => ['match' => ['word.autocomplete' => ['query' => $q]]],
            ])->throw()->json();

            return $this->withCurrentData(array_map(fn ($h) => ['id' => (int) $h['_id'], ...$h['_source']], $json['hits']['hits'] ?? []));
        } catch (Throwable $e) {
            Log::warning('Elasticsearch suggest failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * ES là bản sao dựng lại theo lô (nosql:index-search), MongoDB là nguồn sự thật: bỏ hit của từ đã xoá và
     * ghi đè các trường bằng dữ liệu hiện tại (`total` giữ theo ES cho tới lần index lại).
     *
     * @param  list<array<string,mixed>>  $hits
     * @return list<array<string,mixed>>
     */
    private function withCurrentData(array $hits): array
    {
        $current = Vocabulary::query()->whereIn('id', array_column($hits, 'id'))->get()->keyBy('id');

        return array_values(array_filter(array_map(function (array $hit) use ($current): ?array {
            $v = $current->get($hit['id']);

            return $v ? array_replace($hit, array_intersect_key($this->document($v), $hit)) : null;
        }, $hits)));
    }

    /**
     * Ghép dữ liệu đầy đủ từ MongoDB (kèm topic/lesson/is_bookmarked theo VocabularyResource) để UI dùng trực tiếp.
     *
     * @param  list<array<string,mixed>>  $hits
     * @return list<array<string,mixed>>
     */
    private function hydrateSearchHits(array $hits, ?int $userId): array
    {
        if ($hits === []) {
            return [];
        }
        $query = Vocabulary::query()->with(['topic', 'lesson'])->whereIn('id', array_column($hits, 'id'));
        if ($userId !== null) {
            $query->withExists(['bookmarks as is_bookmarked' => fn ($b) => $b->where('user_id', $userId)]);
        }
        $current = $query->get()->keyBy('id');

        return array_values(array_filter(array_map(function (array $hit) use ($current): ?array {
            /** @var Vocabulary|null $v */
            $v = $current->get($hit['id']);
            if (! $v) {
                return null;
            }

            return [
                ...(new VocabularyResource($v))->resolve(),
                'lesson_id' => $v->lesson_id,
                'topic_id' => $v->topic_id,
                'score' => $hit['score'] ?? null,
                'highlight' => $hit['highlight'] ?? [],
            ];
        }, $hits)));
    }

    private function filterClauses(array $filters): array
    {
        $clauses = [];
        foreach (self::FILTERS as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $clauses[] = ['term' => [$field => $filters[$field]]];
            }
        }

        return $clauses;
    }

    private function mongoFallback(string $q, array $filters, int $page, int $limit, ?int $userId = null): array
    {
        $like = '%'.addcslashes($q, '%_\\').'%';
        $query = Vocabulary::query()
            ->with(['topic', 'lesson'])
            ->where(fn ($w) => $w->where('word', 'like', $like)->orWhere('meaning', 'like', $like)->orWhere('definition', 'like', $like));
        if ($userId !== null) {
            $query->withExists(['bookmarks as is_bookmarked' => fn ($b) => $b->where('user_id', $userId)]);
        }
        foreach (self::FILTERS as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }
        $total = (clone $query)->count();
        $hits = $query->orderBy('word')->forPage($page, $limit)->get()->map(fn (Vocabulary $v) => [
            ...(new VocabularyResource($v))->resolve(),
            'lesson_id' => $v->lesson_id,
            'topic_id' => $v->topic_id,
            'score' => null,
            'highlight' => [],
        ])->all();

        return ['hits' => $hits, 'total' => $total, 'source' => 'mongodb'];
    }
}
