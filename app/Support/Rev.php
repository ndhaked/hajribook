<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The global sync revision (API.md §4.3). Every server-side change to a synced row gets a new,
 * higher rev, so the contractor's phone picks it up on its next /sync/pull.
 */
class Rev
{
    public static function next(): int
    {
        return (int) DB::table('sync_revs')->insertGetId([]);
    }
}
