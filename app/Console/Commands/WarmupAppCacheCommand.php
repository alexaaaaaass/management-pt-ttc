<?php

namespace App\Console\Commands;

use App\Support\AppCache;
use Illuminate\Console\Command;

class WarmupAppCacheCommand extends Command
{
    protected $signature = 'ttc:cache-warmup {--flush : Kosongkan cache TTC terlebih dahulu sebelum warmup}';

    protected $description = 'Pre-warm cache navigation badge, data master (COA, Supplier, Payroll Setting), dan Filament Shield permissions.';

    public function handle(): int
    {
        if ($this->option('flush')) {
            AppCache::flushAll();
            $this->info('Cache TTC lama berhasil dibersihkan.');
        }

        $store = config('cache.default');
        $this->info("Melakukan warmup cache TTC pada driver [{$store}]...");

        $stats = AppCache::warmupAll();

        $rows = [];
        foreach ($stats as $key => $val) {
            $rows[] = [$key, (string) $val];
        }

        $this->table(['Cache Entry', 'Loaded / Count'], $rows);
        $this->info('Warmup cache TTC selesai.');

        return self::SUCCESS;
    }
}
