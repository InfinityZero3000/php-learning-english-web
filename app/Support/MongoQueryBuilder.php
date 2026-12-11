<?php

namespace App\Support;

use App\Models\MongoDocument;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Stringable;
use MongoDB\Laravel\Query\Builder;

/**
 * Ids are sequential integers (see MongoDocument::nextId) but arrive from URLs/requests as digit strings,
 * so `{lesson}` route binding, find('5'), whereKey('5'), where('lesson_id', '5') and the `exists:` validation
 * rule must match integer values. SQL did this coercion implicitly.
 */
class MongoQueryBuilder extends Builder
{
    /** *_id columns that hold strings (opaque external/idempotency/target ids) and must never be coerced. */
    private const STRING_ID_COLUMNS = ['external_id', 'google_id', 'request_id', 'target_id', 'subject_id', 'notification_key'];

    /** Collections that keep Mongo-generated/own string ids (not integer sequences). */
    private const NO_SEQUENCE = ['counters', 'sessions', 'cache', 'cache_locks', 'migrations', 'failed_jobs', 'jobs', 'job_batches', 'password_reset_tokens'];

    public function insert(array $values)
    {
        return parent::insert($this->withSequentialIds($values));
    }

    public function insertGetId(array $values, $sequence = null)
    {
        return parent::insertGetId($this->withSequentialIds([$values])[0], $sequence);
    }

    /** DB::table()->insert() bypasses models, so give rows the same integer ids models get. */
    private function withSequentialIds(array $values): array
    {
        if ($values === [] || in_array($this->from, self::NO_SEQUENCE, true)) {
            return $values;
        }
        $isBatch = array_is_list($values) && is_array($values[0] ?? null);
        $rows = $isBatch ? $values : [$values];
        foreach ($rows as &$row) {
            if (! array_key_exists('_id', $row) && ! array_key_exists('id', $row)) {
                $row['_id'] = MongoDocument::nextId($this->from);
            }
        }

        return $isBatch ? $rows : $rows[0];
    }

    /**
     * Mongo has no SELECT ... FOR UPDATE. Inside a transaction, *writing* a document is what makes a concurrent
     * transaction that writes it too fail with WriteConflict (retried by MongoConnection::transaction, which plays
     * the role of SQL's lock wait). So lockForUpdate() touches the matched documents before reading them;
     * $set + $unset leaves the stored document unchanged. Outside a transaction it is a no-op, as in SQL autocommit.
     * Ceiling: like SQL row locks it cannot lock documents that do not exist yet — unique indexes cover that case.
     */
    public function getFresh($columns = [], $returnLazy = false)
    {
        if ($this->lock === true && $this->connection->getSession()?->isInTransaction()) {
            $target = clone $this;
            $target->lock = null;
            (clone $target)->update(['$set' => ['_lock' => true]]);
            $target->update(['$unset' => ['_lock' => '']]);
        }

        return parent::getFresh($columns, $returnLazy);
    }

    public function convertKey($id)
    {
        if (is_string($id) && ctype_digit($id) && strlen($id) !== 24) {
            return (int) $id;
        }

        return parent::convertKey($id);
    }

    public function where($column, $operator = null, $value = null, $boolean = 'and')
    {
        if (is_string($column) && $this->isIntegerIdColumn($column)) {
            if (func_num_args() === 2) {
                $operator = $this->coerce($operator);
            } else {
                $value = $this->coerce($value);
            }
        }

        // $request->string() hands over Illuminate Stringable; BSON would store/match it as a document, not a string.
        $operator = $operator instanceof Stringable ? (string) $operator : $operator;
        $value = $value instanceof Stringable ? (string) $value : $value;

        return parent::where($column, $operator, $value, $boolean);
    }

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if (is_string($column) && $this->isIntegerIdColumn($column) && is_array($values)) {
            $values = array_map(fn ($v) => $this->coerce($v), $values);
        }

        return parent::whereIn($column, $values, $boolean, $not);
    }

    /** Eloquent's whereKey([...]) calls this for int key types; the driver throws, whereIn is the Mongo equivalent. */
    public function whereIntegerInRaw($column, $values, $boolean = 'and', $not = false)
    {
        return $this->whereIn($column, $values instanceof Arrayable ? $values->toArray() : $values, $boolean, $not);
    }

    private function isIntegerIdColumn(string $column): bool
    {
        return $column === 'id' || $column === '_id'
            || (str_ends_with($column, '_id') && ! in_array($column, self::STRING_ID_COLUMNS, true));
    }

    private function coerce(mixed $value): mixed
    {
        return is_string($value) && ctype_digit($value) && strlen($value) !== 24 ? (int) $value : $value;
    }
}
