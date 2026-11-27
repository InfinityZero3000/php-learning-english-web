<?php

namespace App\Support;

use MongoDB\Driver\Exception\RuntimeException as DriverRuntimeException;
use MongoDB\Laravel\Connection;

/** Same connection, but DB::table() / validation rules (exists, unique) use the integer-id aware builder. */
class MongoConnection extends Connection
{
    /**
     * MongoDB has no savepoints: a nested DB::transaction() joins the outer transaction (an exception still
     * propagates to the outer one, which aborts everything).
     * Note: a failed write (e.g. duplicate key) aborts the whole server-side transaction, so catch-and-continue
     * inside a transaction does not work — check for the conflicting document *before* writing instead.
     */
    public function transaction(\Closure $callback, $attempts = 1, array $options = []): mixed
    {
        if ($this->transactions > 0) {
            return $callback($this);
        }

        // A WriteConflict (another transaction holds the document — see MongoQueryBuilder::getFresh) is Mongo's
        // version of waiting for a row lock: rerun the whole callback on a fresh snapshot, with a short backoff.
        // Fixed 8 tries (~1s worst case); raise if contention on hot documents shows up in logs.
        $tries = max((int) $attempts, 8);
        for ($try = 1; ; $try++) {
            try {
                return parent::transaction($callback, 1, $options);
            } catch (DriverRuntimeException $e) {
                if ($try >= $tries || ! $e->hasErrorLabel('TransientTransactionError')) {
                    throw $e;
                }
                usleep(random_int(5_000, 20_000) * $try);
            }
        }
    }

    public function table($table, $as = null)
    {
        return (new MongoQueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor()))->from($table);
    }
}
