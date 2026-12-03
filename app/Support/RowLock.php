<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Check, then change" is only safe if nothing can change the row in between.
 * Call this first inside a DB::transaction(): it locks the model's row until
 * commit and reloads it, so a second device or person waiting on the same
 * record then sees what the first one did.
 */
class RowLock
{
    public static function fresh(Model $model): void
    {
        $current = $model->newQueryWithoutScopes()
            ->whereKey($model->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $model->setRawAttributes($current->getAttributes(), true);
        $model->unsetRelations();
    }

    /** One caller at a time (until commit) for things like "next number = count + 1". */
    public static function named(string $name): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [$name]);
    }
}
