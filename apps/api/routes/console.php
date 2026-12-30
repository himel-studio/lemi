<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    if (config('cache.default') !== 'database') {
        return;
    }

    $connection = config('cache.stores.database.connection');
    $table = (string) config('cache.stores.database.table', 'cache');
    $batchSize = 1000;
    $maxIterations = 25;

    for ($iteration = 0; $iteration < $maxIterations; $iteration++) {
        $now = time();

        $keys = DB::connection($connection)
            ->table($table)
            ->where('expiration', '<=', $now)
            ->limit($batchSize)
            ->pluck('key')
            ->all();

        if ($keys === []) {
            break;
        }

        DB::connection($connection)
            ->table($table)
            ->whereIn('key', $keys)
            ->where('expiration', '<=', $now)
            ->delete();

        if (count($keys) < $batchSize) {
            break;
        }
    }
})->name('cache:prune-expired-database-entries')->everyFifteenMinutes();
