<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Process\Process;

class OptimizeProductionCommand extends Command
{
    protected $signature = 'ttc:optimize {--clear : Bersihkan semua cache terlebih dahulu sebelum optimasi}';

    protected $description = 'Optimasi satu perintah untuk production TTC ERP (config, route, icons, view, event, Filament components, dan AppCache warmup).';

    public function handle(): int
    {
        $startedAt = microtime(true);
        $registered = array_keys(Artisan::all());
        $results = [];
        $hasFailure = false;

        if ($this->option('clear')) {
            $this->info('Membersihkan cache lama...');
            $this->runSubcommand(['optimize:clear'], $results, $hasFailure);
        }

        // Urutan kritis: icons:cache HARUS sebelum view:cache dan tiap step dijalankan pada
        // proses PHP bersih agar manifest config & blade-icons yang baru selalu terbaca utuh.
        $steps = [
            ['config:cache'],
            ['route:cache'],
            ['icons:cache'],
            ['view:cache'],
            ['event:cache'],
            ['filament:cache-components'],
            ['ttc:cache-warmup', '--flush'],
        ];

        foreach ($steps as $args) {
            $cmd = $args[0];
            if (! in_array($cmd, $registered, true)) {
                $results[] = [$cmd, 'SKIPPED (tidak tersedia)'];
                continue;
            }

            $this->runSubcommand($args, $results, $hasFailure);
        }

        $totalMs = round((microtime(true) - $startedAt) * 1000, 1);
        $this->newLine();
        $this->table(['Optimization Step', 'Status'], $results);

        if ($hasFailure) {
            $this->error("Optimasi selesai dengan peringatan/error ({$totalMs} ms).");

            return self::FAILURE;
        }

        $this->info("Optimasi production TTC selesai dalam {$totalMs} ms.");

        return self::SUCCESS;
    }

    /**
     * @param  array<int, string>  $artisanArgs
     * @param  array<int, array{0: string, 1: string}>  $results
     */
    protected function runSubcommand(array $artisanArgs, array &$results, bool &$hasFailure): void
    {
        $t0 = microtime(true);
        $process = new Process(
            array_merge([PHP_BINARY, base_path('artisan')], $artisanArgs),
            base_path(),
            null,
            null,
            120
        );
        $process->run();
        $ms = round((microtime(true) - $t0) * 1000, 1);

        $label = implode(' ', $artisanArgs);
        if ($process->isSuccessful()) {
            $results[] = [$label, "OK ({$ms} ms)"];
        } else {
            $hasFailure = true;
            $err = trim($process->getErrorOutput() ?: $process->getOutput());
            $firstLine = strtok($err, "\r\n") ?: 'unknown error';
            $results[] = [$label, "FAILED ({$firstLine})"];
        }
    }
}
