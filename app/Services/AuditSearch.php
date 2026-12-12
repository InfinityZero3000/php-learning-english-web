<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OperationsAudit;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AuditSearch
{
    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.elasticsearch.host'), '/'))
            ->acceptJson()->connectTimeout(2)->timeout(8);
    }

    public function index(string $kind): string
    {
        $space = strtolower(config('services.nosql.space'));
        if (! preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $space)) {
            throw new RuntimeException('Invalid role store namespace.');
        }

        return $space.'_admin_'.$kind;
    }

    public function prepare(): void
    {
        $long = ['type' => 'long'];
        $keyword = ['type' => 'keyword'];
        $date = ['type' => 'date'];
        foreach ([
            'audits' => ['source' => $keyword, 'record' => $long, 'action' => $keyword, 'occurred_at' => $date,
                'target_type' => $keyword, 'target_id' => $keyword, 'sort_key' => $keyword],
        ] as $kind => $properties) {
            $index = $this->index($kind);
            $response = $this->http()->head($index);
            if ($response->notFound()) {
                $response = $this->http()->put($index, [
                    'settings' => ['number_of_replicas' => 0],
                    'mappings' => ['dynamic' => 'strict', 'properties' => $properties],
                ]);
            }
            $response->throw();
        }
    }

    /** One-time read of pre-Cassandra indices, never write the old documents back. */
    public function legacy(string $kind): iterable
    {
        $index = $this->index($kind);
        $response = $this->http()->head($index);
        if ($response->notFound()) {
            return;
        }
        $response->throw();
        $this->http()->send('POST', "$index/_refresh")->throw();
        $query = ['size' => 250, 'sort' => $kind === 'reads' ? ['user_id', 'alert_id'] : ['user_id']];
        do {
            $page = $this->http()->post("$index/_search", $query)->throw()->json();
            if ($page['timed_out'] || $page['_shards']['failed']) {
                throw new RuntimeException('Legacy Elasticsearch import incomplete.');
            }
            $rows = $page['hits']['hits'];
            foreach ($rows as $row) {
                yield $row['_source'];
                $query['search_after'] = $row['sort'];
            }
        } while (count($rows) === $query['size']);
    }

    /** Search metadata only. Actor profiles, free-form details and before/after states stay in Mongo. */
    public function syncAudits(): int
    {
        $total = 0;
        $index = $this->index('audits');
        foreach (['operations' => OperationsAudit::class, 'legacy' => AuditLog::class] as $source => $model) {
            $model::query()->chunkById(500, function ($rows) use ($index, $source, &$total) {
                $body = '';
                foreach ($rows as $row) {
                    $key = "$source-$row->id";
                    $body .= json_encode(['index' => ['_id' => $key]], JSON_THROW_ON_ERROR)."\n";
                    $body .= json_encode([
                        'source' => $source, 'record' => $row->id, 'sort_key' => $key, 'action' => $row->action,
                        'occurred_at' => ($row->occurred_at ?? $row->created_at)?->toISOString(),
                        'target_type' => $row->target_type ?? $row->resource, 'target_id' => $row->target_id,
                    ], JSON_THROW_ON_ERROR)."\n";
                }
                $result = $this->http()->withBody($body, 'application/x-ndjson')->post("$index/_bulk")->throw();
                if ($result->json('errors')) {
                    throw new RuntimeException('Admin audit bulk indexing failed.');
                }
                $total += count($rows);
            });
        }
        $this->http()->send('POST', "$index/_refresh")->throw();

        return $total;
    }

    public function breakdown(): array
    {
        $result = $this->http()->post($this->index('audits').'/_search', [
            'size' => 0, 'track_total_hits' => true,
            'aggs' => ['actions' => ['terms' => ['field' => 'action', 'size' => 10]]],
        ])->throw()->json();

        return ['indexed' => $result['hits']['total']['value'], 'actions' => $result['aggregations']['actions']['buckets']];
    }

    /** The existing free-text filter also searches confidential legacy details, so it stays in Mongo. */
    public function auditPage(array $data, int $page, int $size): ?array
    {
        if (! empty($data['search']) || $page * $size > 10000) {
            return null;
        }
        $filters = [];
        if (! empty($data['action'])) {
            $filters[] = ['term' => ['action' => $data['action']]];
        }
        if (! empty($data['from'])) {
            $filters[] = ['range' => ['occurred_at' => ['gte' => $data['from'].'T00:00:00Z']]];
        }
        if (! empty($data['to'])) {
            $filters[] = ['range' => ['occurred_at' => ['lte' => $data['to'].'T23:59:59.999Z']]];
        }
        $result = $this->http()->post($this->index('audits').'/_search', [
            'from' => ($page - 1) * $size, 'size' => $size, 'track_total_hits' => true,
            'query' => ['bool' => ['filter' => $filters]],
            'sort' => [['occurred_at' => 'desc'], ['sort_key' => 'asc']],
            'aggs' => ['all_events' => ['global' => (object) []]],
        ])->throw()->json();
        if ($result['timed_out'] || $result['_shards']['failed']
            || $result['aggregations']['all_events']['doc_count'] !== OperationsAudit::count() + AuditLog::count()) {
            return null;
        }

        return ['total' => $result['hits']['total']['value'], 'ids' => array_column($result['hits']['hits'], '_id')];
    }
}
