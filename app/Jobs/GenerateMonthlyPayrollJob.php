<?php

namespace App\Jobs;

use App\Models\Gaji;
use App\Models\Karyawan;
use App\Services\HR\PayrollService;
use App\Support\AppCache;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateMonthlyPayrollJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $generatedCount = 0;

    public function __construct(
        public readonly string $periode,
        public readonly string $tipeGaji,
        public readonly string $tanggalMulai,
        public readonly string $tanggalSelesai,
        public readonly string $tanggalPembayaran,
        public readonly ?int $requestedByUserId = null,
    ) {}

    public function handle(PayrollService $service): int
    {
        $query = Karyawan::where('status_pegawai', 'Aktif');
        if ($this->tipeGaji === 'ALL') {
            $query->whereIn('tipe_gaji', ['Bulanan', 'Harian', 'Freelance']);
        } else {
            $query->where('tipe_gaji', $this->tipeGaji);
        }

        $karyawans = $query->get();

        // Hindari N+1 query: ambil daftar karyawan Bulanan yang sudah punya slip periode ini dalam 1 query
        $existingBulananIds = Gaji::where('periode', $this->periode)
            ->where('tipe_payroll', 'Bulanan')
            ->pluck('karyawan_id')
            ->flip()
            ->all();

        $count = 0;

        foreach ($karyawans as $k) {
            if (strcasecmp((string) $k->tipe_gaji, 'Bulanan') === 0 && isset($existingBulananIds[$k->id])) {
                continue;
            }

            $calc = $service->calculateEmployeePayroll(
                $k->id,
                $this->periode,
                $this->tanggalMulai,
                $this->tanggalSelesai
            );
            $calc['tanggal_pembayaran'] = $this->tanggalPembayaran;
            $calc['status'] = 'Draft';
            $calc['metode_pembayaran'] = 'Transfer Bank';
            $calc['post_to_ledger'] = false;

            $service->recordPayroll($calc);
            $count++;
        }

        $this->generatedCount = $count;
        AppCache::forgetFinanceHrdBadge();

        Log::info('GenerateMonthlyPayrollJob selesai', [
            'periode'   => $this->periode,
            'tipe_gaji' => $this->tipeGaji,
            'generated' => $count,
            'user_id'   => $this->requestedByUserId,
        ]);

        return $count;
    }
}
