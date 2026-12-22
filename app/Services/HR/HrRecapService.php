<?php

namespace App\Services\HR;

use App\Models\BonusKaryawan;
use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\HrPayrollSetting;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\MasterDepartemen;
use App\Models\PayrollBorongan;
use App\Models\PengPinjaman;
use App\Models\PotTunjangan;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class HrRecapService
{
    public const BULAN_OPTIONS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    /**
     * Resolusi window tanggal fleksibel untuk seluruh perekapan HRD:
     * - semua: tanpa batasan tanggal
     * - tahunan: 1 Jan s/d 31 Des tahun terpilih
     * - bulan: awal s/d akhir bulan terpilih (atau mengikuti rentang cut-off HRD bila diaktifkan)
     * - tanggal: tanggal_dari s/d tanggal_sampai kustom
     */
    public function resolveDateWindow(array $filters, string $defaultMode = 'bulan'): array
    {
        $mode = (string) ($filters['mode_periode'] ?? $defaultMode);
        $tahun = (int) ($filters['tahun'] ?? now()->year);
        $bulan = max(1, min(12, (int) ($filters['bulan'] ?? now()->month)));

        if ($mode === 'semua') {
            return [
                'mode'      => 'semua',
                'tahun'     => $tahun,
                'bulan'     => $bulan,
                'start'     => null,
                'end'       => null,
                'start_str' => null,
                'end_str'   => null,
                'label'     => 'Semua Periode',
                'slug'      => 'Semua',
            ];
        }

        if ($mode === 'cutoff') {
            $range = app(AttendanceService::class)->getPeriodDateRange($tahun, $bulan);
            $anchor = Carbon::create($tahun, $bulan, 1);

            return [
                'mode'      => 'cutoff',
                'tahun'     => $tahun,
                'bulan'     => $bulan,
                'start'     => $range['start'],
                'end'       => $range['end'],
                'start_str' => $range['start']->toDateString(),
                'end_str'   => $range['end']->toDateString(),
                'label'     => "Cut-off {$anchor->translatedFormat('F Y')} ({$range['label']})",
                'slug'      => 'cutoff_' . $anchor->format('Y-m'),
            ];
        }

        if ($mode === 'tahunan' || $mode === 'tahun') {
            $start = Carbon::create($tahun, 1, 1)->startOfDay();
            $end = Carbon::create($tahun, 12, 31)->endOfDay();

            return [
                'mode'      => 'tahunan',
                'tahun'     => $tahun,
                'bulan'     => $bulan,
                'start'     => $start,
                'end'       => $end,
                'start_str' => $start->toDateString(),
                'end_str'   => $end->toDateString(),
                'label'     => "Tahun {$tahun} (01 Jan – 31 Des {$tahun})",
                'slug'      => (string) $tahun,
            ];
        }

        if ($mode === 'tanggal') {
            $rawStart = $filters['tanggal_dari'] ?? null;
            $rawEnd = $filters['tanggal_sampai'] ?? null;
            $start = filled($rawStart) ? Carbon::parse($rawStart)->startOfDay() : Carbon::create($tahun, $bulan, 1)->startOfMonth();
            $end = filled($rawEnd) ? Carbon::parse($rawEnd)->endOfDay() : $start->copy()->endOfMonth();

            if ($end->lessThan($start)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }

            return [
                'mode'      => 'tanggal',
                'tahun'     => $start->year,
                'bulan'     => $start->month,
                'start'     => $start,
                'end'       => $end,
                'start_str' => $start->toDateString(),
                'end_str'   => $end->toDateString(),
                'label'     => $start->format('d M Y') . ' – ' . $end->format('d M Y'),
                'slug'      => $start->format('Ymd') . '_' . $end->format('Ymd'),
            ];
        }

        $anchor = Carbon::create($tahun, $bulan, 1);
        $start = $anchor->copy()->startOfMonth()->startOfDay();
        $end = $anchor->copy()->endOfMonth()->endOfDay();
        $bulanLabel = (self::BULAN_OPTIONS[$bulan] ?? $anchor->translatedFormat('F')) . " {$tahun}";

        return [
            'mode'      => 'bulan',
            'tahun'     => $tahun,
            'bulan'     => $bulan,
            'start'     => $start,
            'end'       => $end,
            'start_str' => $start->toDateString(),
            'end_str'   => $end->toDateString(),
            'label'     => "{$bulanLabel} ({$start->format('d M')} – {$end->format('d M Y')})",
            'slug'      => $anchor->format('Y-m'),
        ];
    }

    /**
     * Terapkan filter rentang overlapping tanggal (tanggal_mulai..tanggal_selesai) bila window aktif.
     */
    protected function applyOverlapRange(Builder $query, string $startCol, string $endCol, array $window): void
    {
        if (! $window['start_str'] || ! $window['end_str']) {
            return;
        }

        $s = $window['start_str'];
        $e = $window['end_str'];

        $query->where(function (Builder $q) use ($startCol, $endCol, $s, $e) {
            $q->whereBetween($startCol, [$s, $e])
                ->orWhereBetween($endCol, [$s, $e])
                ->orWhere(function (Builder $sub) use ($startCol, $endCol, $s, $e) {
                    $sub->whereDate($startCol, '<=', $s)->whereDate($endCol, '>=', $e);
                });
        });
    }

    protected function resolveDepartmentName(?int $departemenId): string
    {
        if (! $departemenId) {
            return 'Semua Departemen';
        }

        return MasterDepartemen::find($departemenId)?->nama_departemen ?: 'Departemen #' . $departemenId;
    }

    /**
     * Rekap Cuti Tahunan + Tracking Pengajuan Cuti pada periode pilihan (tahunan / bulan / tanggal kustom).
     */
    public function getCutiRecap(array $filters): array
    {
        $tahun = (int) ($filters['tahun'] ?? now()->year);
        $filters['tahun'] = $tahun;
        $window = $this->resolveDateWindow($filters, 'tahunan');

        // Saat mode tanggal kustom dipakai, gunakan tahun awal rentang untuk kuota tahunan bila tahun tidak dikunci
        if ($window['mode'] === 'tanggal' && empty($filters['tahun_explicit'])) {
            $tahun = $window['tahun'];
        }

        $departemenId = filled($filters['departemen_id'] ?? null) ? (int) $filters['departemen_id'] : null;
        $jenisCuti = filled($filters['jenis_cuti'] ?? null) ? (string) $filters['jenis_cuti'] : null;
        $statusFilter = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;

        $kuota = (int) (HrPayrollSetting::current()->kuota_cuti_tahunan ?: 12);

        $karyawans = Karyawan::with('departemen')
            ->where('status_pegawai', 'Aktif')
            ->when($departemenId, fn (Builder $q) => $q->where('departemen_id', $departemenId))
            ->orderBy('nama')
            ->get();

        // Kuota tahunan: menghitung seluruh Cuti Tahunan pada tahun acuan yang tidak Rejected
        $usedTahunanByKaryawan = Cuti::query()
            ->where('jenis_cuti', 'Cuti Tahunan')
            ->whereYear('tanggal_mulai', $tahun)
            ->where(function (Builder $q) {
                $q->whereNull('status')->orWhere('status', '!=', 'Rejected');
            })
            ->selectRaw('karyawan_id, COALESCE(SUM(jumlah_hari), 0) as total_hari')
            ->groupBy('karyawan_id')
            ->pluck('total_hari', 'karyawan_id');

        // Pengajuan cuti sesuai periode & filter yang dipilih user untuk tracking & PDF
        $pengajuanQuery = Cuti::with(['karyawan.departemen'])
            ->when($departemenId, fn (Builder $q) => $q->whereHas('karyawan', fn (Builder $k) => $k->where('departemen_id', $departemenId)))
            ->when($jenisCuti, fn (Builder $q) => $q->where('jenis_cuti', $jenisCuti))
            ->when($statusFilter, fn (Builder $q) => $q->where('status', $statusFilter));

        $this->applyOverlapRange($pengajuanQuery, 'tanggal_mulai', 'tanggal_selesai', $window);

        $pengajuanList = $pengajuanQuery->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
        $periodeByKaryawan = $pengajuanList
            ->filter(fn (Cuti $c) => $statusFilter ? true : ($c->status !== 'Rejected'))
            ->groupBy('karyawan_id')
            ->map(fn ($grp) => [
                'hari'  => (int) $grp->sum('jumlah_hari'),
                'kali'  => $grp->count(),
            ]);

        $rows = [];
        $totHak = 0;
        $totUsedTahunan = 0;
        $totSisa = 0;
        $totPeriodeHari = 0;

        foreach ($karyawans as $k) {
            $used = (int) ($usedTahunanByKaryawan[$k->id] ?? 0);
            $sisa = max(0, $kuota - $used);
            $perHari = (int) ($periodeByKaryawan[$k->id]['hari'] ?? 0);
            $perKali = (int) ($periodeByKaryawan[$k->id]['kali'] ?? 0);

            $rows[] = [
                'karyawan_id'       => $k->id,
                'nama'              => $k->nama,
                'nip'               => $k->nip,
                'departemen'        => $k->departemen?->nama_departemen ?: '-',
                'jabatan'           => $k->jabatan ?: '-',
                'kuota'             => $kuota,
                'digunakan'         => $used,
                'sisa'              => $sisa,
                'digunakan_periode' => $perHari,
                'jumlah_pengajuan'  => $perKali,
            ];

            $totHak += $kuota;
            $totUsedTahunan += $used;
            $totSisa += $sisa;
            $totPeriodeHari += $perHari;
        }

        return [
            'tahun'            => $tahun,
            'kuota'            => $kuota,
            'window'           => $window,
            'periode_label'    => $window['label'],
            'departemen_label' => $this->resolveDepartmentName($departemenId),
            'jenis_label'      => $jenisCuti ?: 'Semua Jenis Cuti',
            'status_label'     => $statusFilter ?: 'Semua (Non-Rejected di Kuota)',
            'rows'             => $rows,
            'pengajuan'        => $pengajuanList,
            'summary'          => [
                'karyawan'          => count($rows),
                'total_hak'         => $totHak,
                'total_digunakan'   => $totUsedTahunan,
                'total_sisa'        => $totSisa,
                'hari_periode'      => $totPeriodeHari,
                'pengajuan_periode' => $pengajuanList->count(),
            ],
        ];
    }

    /**
     * Rekap Pinjaman / Kasbon & Cicilan per Periode.
     */
    public function getPinjamanRecap(array $filters): array
    {
        $window = $this->resolveDateWindow($filters, 'semua');
        $departemenId = filled($filters['departemen_id'] ?? null) ? (int) $filters['departemen_id'] : null;
        $statusApproval = filled($filters['status_approval'] ?? null) ? (string) $filters['status_approval'] : null;
        $statusLunas = filled($filters['status_lunas'] ?? null) ? (string) $filters['status_lunas'] : null;

        $query = PengPinjaman::with(['karyawan.departemen', 'pembayaran'])
            ->when($departemenId, fn (Builder $q) => $q->whereHas('karyawan', fn (Builder $k) => $k->where('departemen_id', $departemenId)))
            ->when($statusApproval, fn (Builder $q) => $q->where('status', $statusApproval));

        if ($window['start_str'] && $window['end_str']) {
            $s = $window['start_str'];
            $e = $window['end_str'];
            $query->whereBetween('tanggal_pengajuan', [$s, $e]);
        }

        $items = $query->orderByDesc('tanggal_pengajuan')->orderByDesc('id')->get();

        $rows = [];
        $totPinjaman = 0.0;
        $totBayar = 0.0;
        $totBayarPeriode = 0.0;
        $totSisa = 0.0;
        $cntLunas = 0;
        $cntBelum = 0;

        foreach ($items as $item) {
            $totalPembayaran = (float) $item->pembayaran->sum('nominal_pembayaran');
            $sisa = max(0.0, round((float) $item->nilai_pinjaman - $totalPembayaran, 2));
            $isLunas = $sisa <= 0.01;

            if ($statusLunas === 'LUNAS' && ! $isLunas) {
                continue;
            }
            if ($statusLunas === 'BELUM_LUNAS' && $isLunas) {
                continue;
            }

            $bayarPeriode = $window['start_str'] && $window['end_str']
                ? (float) $item->pembayaran->filter(function ($p) use ($window) {
                    $tgl = $p->tanggal_pembayaran ? Carbon::parse($p->tanggal_pembayaran)->toDateString() : null;

                    return $tgl && $tgl >= $window['start_str'] && $tgl <= $window['end_str'];
                })->sum('nominal_pembayaran')
                : $totalPembayaran;

            $rows[] = [
                'id'               => $item->id,
                'nomor_bukti'      => $item->nomor_bukti,
                'karyawan_nama'    => $item->karyawan?->nama ?? '-',
                'karyawan_nip'     => $item->karyawan?->nip ?: '-',
                'departemen'       => $item->karyawan?->departemen?->nama_departemen ?: '-',
                'tanggal_pengajuan'=> $item->tanggal_pengajuan,
                'jangka_waktu'     => (int) $item->jangka_waktu,
                'cicilan_per_bulan'=> (float) $item->cicilan_per_bulan,
                'nilai_pinjaman'   => (float) $item->nilai_pinjaman,
                'total_terbayar'   => $totalPembayaran,
                'bayar_periode'    => $bayarPeriode,
                'sisa'             => $sisa,
                'is_lunas'         => $isLunas,
                'status_approval'  => $item->status ?: 'Pending',
                'is_disbursed'     => (bool) $item->is_disbursed,
                'keperluan'        => $item->keperluan_pinjaman,
                'model'            => $item,
            ];

            $totPinjaman += (float) $item->nilai_pinjaman;
            $totBayar += $totalPembayaran;
            $totBayarPeriode += $bayarPeriode;
            $totSisa += $sisa;
            if ($isLunas) {
                $cntLunas++;
            } else {
                $cntBelum++;
            }
        }

        return [
            'window'           => $window,
            'periode_label'    => $window['label'],
            'departemen_label' => $this->resolveDepartmentName($departemenId),
            'status_lunas'     => $statusLunas ?: 'Semua Status',
            'status_approval'  => $statusApproval ?: 'Semua Approval',
            'rows'             => $rows,
            'summary'          => [
                'jumlah'          => count($rows),
                'lunas'           => $cntLunas,
                'belum_lunas'     => $cntBelum,
                'total_pinjaman'  => round($totPinjaman, 2),
                'total_terbayar'  => round($totBayar, 2),
                'bayar_periode'   => round($totBayarPeriode, 2),
                'total_sisa'      => round($totSisa, 2),
            ],
        ];
    }

    /**
     * Rekap Payroll (mendukung 1 periode 'YYYY-MM', rentang periode_dari..periode_sampai, atau rentang tanggal bayar).
     */
    public function getPayrollRecap(array $filters): array
    {
        $periode = filled($filters['periode'] ?? null) ? (string) $filters['periode'] : null;
        $periodeDari = filled($filters['periode_dari'] ?? null) ? (string) $filters['periode_dari'] : null;
        $periodeSampai = filled($filters['periode_sampai'] ?? null) ? (string) $filters['periode_sampai'] : null;
        $tanggalDari = filled($filters['tanggal_dari'] ?? null) ? (string) $filters['tanggal_dari'] : null;
        $tanggalSampai = filled($filters['tanggal_sampai'] ?? null) ? (string) $filters['tanggal_sampai'] : null;
        $tipe = filled($filters['tipe'] ?? null) ? (string) $filters['tipe'] : null;
        $status = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;
        $departemenId = filled($filters['departemen_id'] ?? null) ? (int) $filters['departemen_id'] : null;

        // Backward compatible default ketika tidak ada filter rentang yang diisi
        if (! $periode && ! $periodeDari && ! $periodeSampai && ! $tanggalDari && ! $tanggalSampai) {
            $periode = now()->format('Y-m');
        }

        if ($periodeDari && $periodeSampai && $periodeSampai < $periodeDari) {
            [$periodeDari, $periodeSampai] = [$periodeSampai, $periodeDari];
        }
        if ($tanggalDari && $tanggalSampai && $tanggalSampai < $tanggalDari) {
            [$tanggalDari, $tanggalSampai] = [$tanggalSampai, $tanggalDari];
        }

        $query = Gaji::with(['karyawan.departemen', 'accountKas'])
            ->when($periode && ! $periodeDari && ! $periodeSampai, fn (Builder $q) => $q->where('periode', $periode))
            ->when($periodeDari, fn (Builder $q) => $q->where('periode', '>=', $periodeDari))
            ->when($periodeSampai, fn (Builder $q) => $q->where('periode', '<=', $periodeSampai))
            ->when($tanggalDari, fn (Builder $q) => $q->whereDate('tanggal_pembayaran', '>=', $tanggalDari))
            ->when($tanggalSampai, fn (Builder $q) => $q->whereDate('tanggal_pembayaran', '<=', $tanggalSampai))
            ->when($tipe, fn (Builder $q) => $q->where('tipe_payroll', $tipe))
            ->when($status, fn (Builder $q) => $q->where('status', $status))
            ->when($departemenId, fn (Builder $q) => $q->whereHas('karyawan', fn (Builder $k) => $k->where('departemen_id', $departemenId)))
            ->orderBy('periode')
            ->orderBy('id');

        $rows = $query->get();

        if ($periodeDari || $periodeSampai) {
            $periodeLabel = ($periodeDari ?: 'Awal') . ' s/d ' . ($periodeSampai ?: 'Sekarang');
            $slug = ($periodeDari ?: 'awal') . '_' . ($periodeSampai ?: 'sekarang');
        } elseif ($tanggalDari || $tanggalSampai) {
            $periodeLabel = 'Tgl Bayar ' . ($tanggalDari ?: '...') . ' s/d ' . ($tanggalSampai ?: '...');
            $slug = 'tgl_' . ($tanggalDari ?: 'awal') . '_' . ($tanggalSampai ?: 'akhir');
        } else {
            $periodeLabel = $periode ?: now()->format('Y-m');
            $slug = $periodeLabel;
        }

        return [
            'rows'             => $rows,
            'periode'          => $periodeLabel,
            'slug'             => $slug,
            'tipe'             => $tipe ?: 'Semua Skema',
            'status'           => $status ?: 'Semua Status',
            'departemen_label' => $this->resolveDepartmentName($departemenId),
        ];
    }

    /**
     * Rekap Multi-Batch Payroll Borongan per Periode.
     */
    public function getBoronganRecap(array $filters): array
    {
        $window = $this->resolveDateWindow($filters, 'bulan');
        $status = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;

        $query = PayrollBorongan::with(['items.karyawan', 'accountKas'])
            ->when($status, fn (Builder $q) => $q->where('status', $status));

        if ($window['mode'] === 'bulan') {
            $ym = $window['slug'];
            $query->where(function (Builder $q) use ($ym, $window) {
                $q->where('periode', $ym)
                    ->orWhere(function (Builder $sub) use ($window) {
                        $this->applyOverlapRange($sub, 'tanggal_mulai', 'tanggal_selesai', $window);
                    });
            });
        } elseif ($window['start_str'] && $window['end_str']) {
            $this->applyOverlapRange($query, 'tanggal_mulai', 'tanggal_selesai', $window);
        }

        $batches = $query->orderByDesc('tanggal_selesai')->orderByDesc('id')->get();

        return [
            'window'        => $window,
            'periode_label' => $window['label'],
            'status_label'  => $status ?: 'Semua Status',
            'batches'       => $batches,
            'summary'       => [
                'jumlah_batch'  => $batches->count(),
                'total_pekerja' => $batches->sum(fn (PayrollBorongan $b) => $b->items->count()),
                'upah_borongan' => (float) $batches->sum('total_gaji_borongan'),
                'tunjangan'     => (float) $batches->sum('total_tunjangan'),
                'potongan'      => (float) $batches->sum('total_potongan'),
                'grand_total'   => (float) $batches->sum('grand_total'),
            ],
        ];
    }

    /**
     * Rekap Aktivitas HRD generik untuk Izin, Cuti, Lembur, Pinjaman, Bonus, dan Potongan Tunjangan per Periode.
     */
    public function getAktivitasRecap(string $type, array $filters): array
    {
        $window = $this->resolveDateWindow($filters, 'bulan');
        $status = filled($filters['status'] ?? null) ? (string) $filters['status'] : null;
        $departemenId = filled($filters['departemen_id'] ?? null) ? (int) $filters['departemen_id'] : null;
        $karyawanId = filled($filters['karyawan_id'] ?? null) ? (int) $filters['karyawan_id'] : null;

        $titles = [
            'cuti'          => 'Rekap Pengajuan Cuti Karyawan',
            'izin'          => 'Rekap Izin, Sakit & Scorsing Karyawan',
            'lembur'        => 'Rekap Lembur (Overtime) Karyawan',
            'pinjaman'      => 'Rekap Pengajuan Pinjaman Karyawan',
            'bonus'         => 'Rekap Bonus Karyawan',
            'pot_tunjangan' => 'Rekap Potongan Tunjangan Karyawan',
        ];

        $applyMemberFilter = function (Builder $q) use ($departemenId, $karyawanId) {
            $q->when($karyawanId, fn (Builder $b) => $b->where('karyawan_id', $karyawanId))
                ->when($departemenId, fn (Builder $b) => $b->whereHas('karyawan', fn (Builder $k) => $k->where('departemen_id', $departemenId)));
        };

        $items = match ($type) {
            'cuti' => (function () use ($applyMemberFilter, $status, $window) {
                $q = Cuti::with('karyawan.departemen')->when($status, fn (Builder $b) => $b->where('status', $status));
                $applyMemberFilter($q);
                $this->applyOverlapRange($q, 'tanggal_mulai', 'tanggal_selesai', $window);

                return $q->orderByDesc('tanggal_mulai')->orderByDesc('id')->get();
            })(),
            'izin' => (function () use ($applyMemberFilter, $status, $window) {
                $q = Izin::with('karyawan.departemen')->when($status, fn (Builder $b) => $b->where('status', $status));
                $applyMemberFilter($q);
                if ($window['start_str'] && $window['end_str']) {
                    $q->whereBetween('tanggal_izin', [$window['start_str'], $window['end_str']]);
                }

                return $q->orderByDesc('tanggal_izin')->orderByDesc('id')->get();
            })(),
            'lembur' => (function () use ($applyMemberFilter, $status, $window) {
                $q = Lembur::with('karyawan.departemen')->when($status, fn (Builder $b) => $b->where('status', $status));
                $applyMemberFilter($q);
                if ($window['start_str'] && $window['end_str']) {
                    $q->whereBetween('tanggal_lembur', [$window['start_str'], $window['end_str']]);
                }

                return $q->orderByDesc('tanggal_lembur')->orderByDesc('id')->get();
            })(),
            'pinjaman' => (function () use ($applyMemberFilter, $status, $window) {
                $q = PengPinjaman::with(['karyawan.departemen', 'pembayaran'])->when($status, fn (Builder $b) => $b->where('status', $status));
                $applyMemberFilter($q);
                if ($window['start_str'] && $window['end_str']) {
                    $q->whereBetween('tanggal_pengajuan', [$window['start_str'], $window['end_str']]);
                }

                return $q->orderByDesc('tanggal_pengajuan')->orderByDesc('id')->get();
            })(),
            'bonus' => (function () use ($applyMemberFilter, $window) {
                $q = BonusKaryawan::with('karyawan.departemen');
                $applyMemberFilter($q);
                if ($window['mode'] === 'bulan') {
                    $q->where(function (Builder $b) use ($window) {
                        $b->where('periode', $window['slug'])
                            ->orWhereBetween('tanggal_bonus', [$window['start_str'], $window['end_str']]);
                    });
                } elseif ($window['start_str'] && $window['end_str']) {
                    $q->whereBetween('tanggal_bonus', [$window['start_str'], $window['end_str']]);
                }

                return $q->orderByDesc('tanggal_bonus')->orderByDesc('id')->get();
            })(),
            'pot_tunjangan' => (function () use ($applyMemberFilter, $window) {
                $q = PotTunjangan::with('karyawan.departemen');
                $applyMemberFilter($q);
                if ($window['mode'] === 'bulan') {
                    $q->where('periode_payroll', 'like', "%{$window['slug']}%");
                } elseif ($window['mode'] === 'tahunan') {
                    $q->where('periode_payroll', 'like', "{$window['tahun']}-%");
                } elseif ($window['start_str'] && $window['end_str']) {
                    $ymStart = substr($window['start_str'], 0, 7);
                    $ymEnd = substr($window['end_str'], 0, 7);
                    $q->where(function (Builder $b) use ($ymStart, $ymEnd, $window) {
                        $b->where(function (Builder $p) use ($ymStart, $ymEnd) {
                            $p->where('periode_payroll', '>=', $ymStart)->where('periode_payroll', '<=', $ymEnd);
                        })->orWhereBetween('created_at', [$window['start'], $window['end']]);
                    });
                }

                return $q->orderByDesc('periode_payroll')->orderByDesc('id')->get();
            })(),
            default => collect(),
        };

        return [
            'type'             => $type,
            'title'            => $titles[$type] ?? 'Rekap Aktivitas HRD',
            'window'           => $window,
            'periode_label'    => $window['label'],
            'departemen_label' => $this->resolveDepartmentName($departemenId),
            'status_label'     => $status ?: 'Semua Status',
            'items'            => $items,
        ];
    }
}
