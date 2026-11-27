<?php

namespace Tests\Feature\NoSql;

use App\Models\Bookmark;
use App\Models\Topic;
use App\Models\User;
use App\Models\Vocabulary;
use App\Services\VocabularySearchService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VocabularySearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.elasticsearch.host' => 'http://es.test:9200']);
    }

    public function test_ensure_index_creates_autocomplete_mapping_once(): void
    {
        Http::fake(['es.test:9200/vocabularies' => Http::sequence()->push('', 404)->push(['acknowledged' => true])]);

        (new VocabularySearchService)->ensureIndex();

        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && $r['mappings']['properties']['word']['fields']['autocomplete']['analyzer'] === 'autocomplete'
            && $r['settings']['analysis']['filter']['autocomplete_filter']['max_gram'] === 15);
    }

    public function test_bulk_sends_ndjson(): void
    {
        Http::fake(['es.test:9200/_bulk*' => Http::response(['errors' => false, 'items' => []])]);
        $v = Vocabulary::create(['word' => 'apple', 'meaning' => 'quả táo', 'tags' => ['fruit'], 'translation' => ['vi' => 'táo']]);
        $this->assertSame(['táo'], (new VocabularySearchService)->document($v)['translation']);

        (new VocabularySearchService)->bulk([$v]);

        Http::assertSent(function (Request $r) use ($v) {
            $lines = explode("\n", trim($r->body()));

            return str_contains($r->url(), '_bulk') && $r->hasHeader('Content-Type', 'application/x-ndjson')
                && json_decode($lines[0], true)['index']['_id'] === $v->id
                && json_decode($lines[1], true)['translation'] === ['táo'];
        });
    }

    public function test_search_builds_fuzzy_bool_query_and_maps_hits_to_current_mongo_data(): void
    {
        $v = Vocabulary::create(['word' => 'apple', 'meaning' => 'quả táo (đã sửa)']);
        Http::fake(['es.test:9200/vocabularies/_search' => Http::response(['hits' => [
            'total' => ['value' => 2],
            'hits' => [
                ['_id' => (string) $v->id, '_score' => 2.5, '_source' => ['word' => 'apple', 'meaning' => 'quả táo'], 'highlight' => ['word' => ['<em>app</em>le']]],
                ['_id' => '999', '_score' => 1.0, '_source' => ['word' => 'deleted', 'meaning' => 'đã xoá ở MongoDB']],
            ],
        ]])]);

        $res = (new VocabularySearchService)->search('aple', ['topic_id' => 2, 'part_of_speech' => 'noun']);

        $this->assertSame('elasticsearch', $res['source']);
        $this->assertSame(2, $res['total']);
        $this->assertCount(1, $res['hits'], 'hit của từ đã xoá ở MongoDB bị bỏ');
        $this->assertSame($v->id, $res['hits'][0]['id']);
        $this->assertSame('quả táo (đã sửa)', $res['hits'][0]['meaning'], 'nội dung lấy từ MongoDB, không phải bản index cũ');
        $this->assertSame(['word' => ['<em>app</em>le']], $res['hits'][0]['highlight']);
        Http::assertSent(fn (Request $r) => $r['query']['bool']['must'][0]['multi_match']['fuzziness'] === 'AUTO'
            && $r['query']['bool']['filter'] === [['term' => ['topic_id' => 2]], ['term' => ['part_of_speech' => 'noun']]]);
    }

    public function test_search_falls_back_to_mongodb_when_es_is_down(): void
    {
        Http::fake(['es.test:9200/*' => Http::response('boom', 503)]);
        Vocabulary::create(['word' => 'apple', 'meaning' => 'quả táo']);
        Vocabulary::create(['word' => 'car', 'meaning' => 'xe hơi']);

        $res = (new VocabularySearchService)->search('app');

        $this->assertSame('mongodb', $res['source']);
        $this->assertSame(1, $res['total']);
        $this->assertSame('apple', $res['hits'][0]['word']);
    }

    public function test_suggest_returns_empty_when_es_is_down(): void
    {
        Http::fake(['es.test:9200/*' => Http::response('boom', 500)]);
        $this->assertSame([], (new VocabularySearchService)->suggest('ap'));
    }

    public function test_endpoint_is_not_captured_by_vocabulary_id_route(): void
    {
        Http::fake(['es.test:9200/*' => Http::response('boom', 503)]);
        Vocabulary::create(['word' => 'apple', 'meaning' => 'quả táo']);

        $this->getJson('/api/v1/vocabulary/search?q=app&limit=5')
            ->assertOk()
            ->assertJsonPath('meta.source', 'mongodb')
            ->assertJsonPath('meta.limit', 5)
            ->assertJsonPath('data.0.word', 'apple')
            ->assertJsonStructure(['data', 'meta' => ['total', 'page', 'limit', 'source']]);

        $this->getJson('/api/v1/vocabulary/search')->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->getJson('/api/v1/vocabulary/search?q=a&limit=999')->assertStatus(422);
    }

    public function test_search_supports_tags_filter_and_hydrates_bookmark_and_topic_state(): void
    {
        Http::fake(['es.test:9200/*' => Http::response('boom', 503)]);
        $user = User::factory()->create();
        $topic = Topic::create(['name' => 'Food', 'slug' => 'food']);
        $apple = Vocabulary::create(['word' => 'apple', 'meaning' => 'quả táo', 'topic_id' => $topic->id, 'tags' => ['fruit', 'basic']]);
        Vocabulary::create(['word' => 'apricot', 'meaning' => 'quả mơ', 'topic_id' => $topic->id, 'tags' => ['rare']]);
        Bookmark::create(['user_id' => $user->id, 'vocabulary_id' => $apple->id, 'bookmark_type' => 'vocabulary']);

        $this->actingAs($user)
            ->getJson('/api/v1/vocabulary/search?q=ap&tags=fruit')
            ->assertOk()
            ->assertJsonPath('meta.source', 'mongodb')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $apple->id)
            ->assertJsonPath('data.0.is_bookmarked', true)
            ->assertJsonPath('data.0.topic.name', 'Food');
    }
}
