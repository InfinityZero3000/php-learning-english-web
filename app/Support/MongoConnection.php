<?php

namespace App\Support;

use MongoDB\Driver\Exception\RuntimeException as DriverRuntimeException;
use MongoDB\Laravel\Connection;
use Throwable;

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
            } catch (Throwable $e) {
                // The library only resets its own bookkeeping when it exhausts retries, so an exception thrown
                // with attempts=1 leaves transactions=1 and a dangling pending record in Laravel's manager. Every
                // later transaction on this connection would then run as "nested" without a real session, and its
                // afterCommit callbacks (e.g. the Redis leaderboard observer) would never fire.
                $this->transactions = 0;
                $this->transactionsManager?->rollback($this->getName(), 0);

                if (! $e instanceof DriverRuntimeException || $try >= $tries || ! $e->hasErrorLabel('TransientTransactionError')) {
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
