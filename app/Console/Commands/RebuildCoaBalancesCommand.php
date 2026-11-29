<?php

namespace App\Console\Commands;

use App\Services\Finance\CoaMonthlyBalanceService;
use Illuminate\Console\Command;

class RebuildCoaBalancesCommand extends Command
{
    protected $signature = 'ttc:rebuild-coa-balances';

    protected $description = 'Bangun ulang materialized table coa_monthly_balances dari seluruh mutasi coa_movements.';

    public function handle(CoaMonthlyBalanceService $service): int
    {
        $this->info('Membangun ulang ringkasan saldo bulanan COA (coa_monthly_balances)...');
        $count = $service->rebuildAll();
        $this->info("Selesai! {$count} baris ringkasan (COA × Bulan) berhasil disinkronkan.");

        return self::SUCCESS;
    }
}
