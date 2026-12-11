<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use MongoDB\Laravel\Relations\BelongsToMany;

use function Illuminate\Support\enum_value;

/**
 * many-to-many giữ nguyên mô hình bảng pivot của SQL: mỗi cặp là một document trong collection pivot
 * (course_topic, lesson_prerequisites, vocabulary_deck_vocabulary...). Đây cũng là dạng dữ liệu mà
 * `nosql:import-legacy-sql` chép sang, nên relation phải đọc/ghi đúng collection đó (BelongsToMany gốc của
 * laravel-mongodb lại nhúng mảng id vào hai phía và bỏ qua collection pivot + cột pivot như sort_order).
 *
 * Hỗ trợ: lazy/eager load, withCount, attach/detach/sync/updateExistingPivot, withPivot + orderByPivot (ghi cột
 * pivot, sắp xếp theo cột pivot). Không hỗ trợ whereHas()/has() trên relation này (xem getHasCompareKey).
 */
class MongoPivotBelongsToMany extends BelongsToMany
{
    /** @var list<array<string,mixed>>|null hàng pivot của lần eager load hiện tại */
    private ?array $eagerRows = null;

    private ?string $orderPivotColumn = null;

    private bool $orderPivotDesc = false;

    public static function make(Model $parent, string $related, string $collection, string $foreignPivotKey, string $relatedPivotKey, string $relation): static
    {
        $instance = (fn () => $this->newRelatedInstance($related))->call($parent);

        return new static($instance->newQuery(), $parent, $collection, $foreignPivotKey, $relatedPivotKey, $parent->getKeyName(), $instance->getKeyName(), $relation);
    }

    private function pivot(): Builder
    {
        return DB::connection($this->parent->getConnectionName())->table($this->table);
    }

    private function key(mixed $id): mixed
    {
        return is_string($id) && ctype_digit($id) ? (int) $id : $id;
    }

    /** @return list<array<string,mixed>> */
    private function rowsFor(array $parentKeys): array
    {
        if ($parentKeys === []) {
            return [];
        }
        $rows = $this->pivot()->whereIn($this->foreignPivotKey, $parentKeys)->get()->map(fn ($r) => (array) $r)->all();
        if ($this->orderPivotColumn) {
            $column = $this->orderPivotColumn;
            usort($rows, fn ($a, $b) => ($a[$column] <=> $b[$column]) * ($this->orderPivotDesc ? -1 : 1));
        }

        return $rows;
    }

    protected function setWhere()
    {
        $parentKey = $this->parent->{$this->parentKey};
        $ids = $parentKey === null ? [] : array_column($this->rowsFor([$parentKey]), $this->relatedPivotKey);
        $this->query->whereIn($this->relatedKey, $ids);

        return $this;
    }

    public function addEagerConstraints(array $models)
    {
        $this->eagerRows = $this->rowsFor($this->getKeys($models, $this->parentKey));
        $this->query->whereIn($this->relatedKey, array_values(array_unique(array_column($this->eagerRows, $this->relatedPivotKey))));
    }

    protected function buildDictionary(Collection $results)
    {
        $byKey = $results->keyBy(fn ($model) => $this->getDictionaryKey($model->{$this->relatedKey}));
        $dictionary = [];
        foreach ($this->eagerRows ?? [] as $row) {
            $related = $byKey[$this->getDictionaryKey($row[$this->relatedPivotKey])] ?? null;
            if ($related) {
                $dictionary[$this->getDictionaryKey($row[$this->foreignPivotKey])][] = $related;
            }
        }

        return $dictionary;
    }

    public function get($columns = ['*'])
    {
        $models = parent::get($columns);
        $parentKey = $this->parent->{$this->parentKey};
        if (! $this->orderPivotColumn || $this->eagerRows !== null || $parentKey === null) {
            return $models;
        }
        $position = array_flip(array_map(fn ($id) => (string) $id, array_column($this->rowsFor([$parentKey]), $this->relatedPivotKey)));

        return $models->sortBy(fn ($m) => $position[(string) $m->{$this->relatedKey}] ?? PHP_INT_MAX)->values();
    }

    public function orderByPivot($column, $direction = 'asc')
    {
        $this->orderPivotColumn = $column;
        $this->orderPivotDesc = strtolower((string) enum_value($direction)) === 'desc';

        return $this;
    }

    public function orderByPivotDesc($column)
    {
        return $this->orderByPivot($column, 'desc');
    }

    public function attach($id, array $attributes = [], $touch = true)
    {
        $parentKey = $this->parent->{$this->parentKey};
        foreach ($this->formatRecordsList($this->parseIds($id)) as $relatedId => $recordAttributes) {
            $this->upsertPivot($parentKey, $this->key($relatedId), $attributes + $recordAttributes);
        }
        $touch && $this->touchIfTouching();
    }

    /** @return bool true khi tạo hàng pivot mới */
    private function upsertPivot(mixed $parentKey, mixed $relatedId, array $attributes): bool
    {
        $existing = $this->pivot()->where($this->foreignPivotKey, $parentKey)->where($this->relatedPivotKey, $relatedId);
        if ($existing->exists()) {
            $attributes && $existing->update($attributes);

            return false;
        }
        $this->pivot()->insert([$this->foreignPivotKey => $parentKey, $this->relatedPivotKey => $relatedId] + $attributes);

        return true;
    }

    public function detach($ids = null, $touch = true)
    {
        $query = $this->pivot()->where($this->foreignPivotKey, $this->parent->{$this->parentKey});
        if ($ids !== null) {
            $ids = array_map($this->key(...), array_values($this->parseIds($ids)));
            if ($ids === []) {
                return 0;
            }
            $query->whereIn($this->relatedPivotKey, $ids);
        }
        $deleted = $query->delete();
        $touch && $deleted && $this->touchIfTouching();

        return $deleted;
    }

    public function sync($ids, $detaching = true)
    {
        $changes = ['attached' => [], 'detached' => [], 'updated' => []];
        $records = [];
        foreach ($this->formatRecordsList($this->parseIds($ids)) as $id => $attributes) {
            $records[$this->key($id)] = $attributes;
        }
        $parentKey = $this->parent->{$this->parentKey};
        $current = array_map($this->key(...), array_column($this->rowsFor([$parentKey]), $this->relatedPivotKey));

        $detach = array_values(array_diff($current, array_keys($records)));
        if ($detaching && $detach) {
            $this->detach($detach, false);
            $changes['detached'] = $detach;
        }
        foreach ($records as $id => $attributes) {
            if ($this->upsertPivot($parentKey, $id, $attributes)) {
                $changes['attached'][] = $id;
            } elseif ($attributes) {
                $changes['updated'][] = $id;
            }
        }
        ($changes['attached'] || $changes['detached'] || $changes['updated']) && $this->touchIfTouching();

        return $changes;
    }

    public function updateExistingPivot($id, array $attributes, $touch = true)
    {
        return $this->pivot()->where($this->foreignPivotKey, $this->parent->{$this->parentKey})
            ->where($this->relatedPivotKey, $this->key($this->parseId($id)))->update($attributes);
    }

    /** Có chủ đích: whereHas() dựa trên mảng id nhúng của laravel-mongodb, không đúng với collection pivot. */
    public function getHasCompareKey()
    {
        throw new LogicException("whereHas()/has() is not supported on pivot-collection relation [{$this->relationName}]: query the '{$this->table}' collection explicitly.");
    }
}
