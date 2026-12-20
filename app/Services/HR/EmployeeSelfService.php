<?php

namespace App\Services\HR;

use App\Filament\Admin\Pages\HrdApprovalPage;
use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\HariLibur;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengPinjaman;
use App\Models\User;
use App\Support\AppCache;
use App\Support\MoneyHelper;
use Carbon\Carbon;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class EmployeeSelfService
{
    /**
     * Daftar jenis izin yang BOLEH diajukan secara mandiri oleh karyawan.
     * Jenis `alpha` & `scorsing` sengaja diblokir karena merupakan catatan kedisiplinan HRD.
     */
    public const EMPLOYEE_IZIN_OPTIONS = [
        'sakit_surat_dokter'  => 'Sakit (Dengan Surat Dokter)',
        'sakit'               => 'Sakit (Tanpa Surat Dokter)',
        'terlambat'           => 'Izin Datang Terlambat',
        'meninggalkan_kantor' => 'Izin Meninggalkan Kantor',
        'pulang_awal'         => 'Izin Pulang Awal',
        'dinas_luar'          => 'Dinas Luar',
    ];

    public const JENIS_CUTI_OPTIONS = [
        'Cuti Tahunan'    => 'Cuti Tahunan',
        'Cuti Menikah'    => 'Cuti Menikah',
        'Cuti Melahirkan' => 'Cuti Melahirkan',
        'Cuti Sakit'      => 'Cuti Sakit',
        'Cuti Khusus'     => 'Cuti Khusus',
    ];

    public function getKaryawanForUser(?User $user): ?Karyawan
    {
        if (! $user) {
            return null;
        }

        return Karyawan::with(['departemen', 'shift'])
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * Ringkasan KPI pribadi untuk Dashboard Karyawan & Portal ESS (cached 60s per karyawan).
     */
    public function getEmployeeOverview(Karyawan $karyawan): array
    {
        return AppCache::rememberEmployeeOverview((int) $karyawan->id, function () use ($karyawan): array {
            return $this->computeEmployeeOverview($karyawan);
        });
    }

    protected function computeEmployeeOverview(Karyawan $karyawan): array
    {
        $now = now();
        $today = $now->toDateString();
        $attendanceService = app(AttendanceService::class);
        $leaveQuota = $attendanceService->getRemainingAnnualLeave($karyawan->id, $now->year);
        $periodRange = $attendanceService->getPeriodDateRange($now->year, $now->month);
        $periodStartStr = $periodRange['start']->toDateString();
        $periodEndStr = $periodRange['end']->toDateString();

        // Kehadiran periode cut-off berjalan (sargable range agar memakai idx_absensis_kar_scan)
        $scanRows = Absensi::where('karyawan_id', $karyawan->id)
            ->whereBetween('tanggal_scan', [$periodStartStr . ' 00:00:00', $periodEndStr . ' 23:59:59'])
            ->orderBy('tanggal_scan')
            ->get(['tanggal_scan']);

        $daysPresent = $scanRows
            ->groupBy(fn ($r) => Carbon::parse($r->tanggal_scan)->toDateString())
            ->count();

        // Ambil scan hari ini langsung dari koleksi in-memory jika masuk rentang periode (hemat 1 query)
        if ($today >= $periodStartStr && $today <= $periodEndStr) {
            $todayScans = $scanRows->filter(
                fn ($r) => Carbon::parse($r->tanggal_scan)->toDateString() === $today
            )->values();
        } else {
            $todayScans = Absensi::where('karyawan_id', $karyawan->id)
                ->whereBetween('tanggal_scan', [$today . ' 00:00:00', $today . ' 23:59:59'])
                ->orderBy('tanggal_scan')
                ->get(['tanggal_scan']);
        }

        $todayCheckIn = $todayScans->first()
            ? Carbon::parse($todayScans->first()->tanggal_scan)->format('H:i')
            : null;
        $todayCheckOut = $todayScans->count() > 1
            ? Carbon::parse($todayScans->last()->tanggal_scan)->format('H:i')
            : null;

        // Hitung pengajuan pending milik karyawan sendiri
        $pendingCuti = Cuti::where('karyawan_id', $karyawan->id)->where('status', 'Pending')->count();
        $pendingIzin = Izin::where('karyawan_id', $karyawan->id)->where('status', 'Pending')->count();
        $pendingLembur = Lembur::where('karyawan_id', $karyawan->id)->where('status', 'Pending')->count();
        $pendingPinjaman = PengPinjaman::where('karyawan_id', $karyawan->id)->where('status', 'Pending')->count();

        // Izin / Sakit periode ini (sargable date range)
        $izinCountPeriod = Izin::where('karyawan_id', $karyawan->id)
            ->whereBetween('tanggal_izin', [$periodStartStr, $periodEndStr])
            ->where('status', 'Approved')
            ->count();

        // Slip gaji terakhir yang sudah Approved / Paid (jangan bocorkan Draft)
        $latestSlip = Gaji::where('karyawan_id', $karyawan->id)
            ->whereIn('status', ['Approved', 'Paid'])
            ->orderByDesc('periode')
            ->orderByDesc('id')
            ->first();

        // Sisa kasbon / pinjaman aktif
        $activeLoans = PengPinjaman::with('pembayaran')
            ->where('karyawan_id', $karyawan->id)
            ->where('status', 'Approved')
            ->get();

        $sisaKasbon = round($activeLoans->sum(fn (PengPinjaman $p) => $p->sisa_pinjaman), 2);

        // Info masa kontrak
        $contractDaysLeft = null;
        if ($karyawan->tangal_akhir_kontrak && $karyawan->masa_kontrak !== 'TETAP') {
            $contractDaysLeft = (int) $now->copy()->startOfDay()->diffInDays(
                Carbon::parse($karyawan->tangal_akhir_kontrak)->startOfDay(),
                false
            );
        }

        // Hari libur mendatang (maks 4)
        $upcomingHolidays = HariLibur::whereDate('tanggal_libur', '>=', $now->toDateString())
            ->orderBy('tanggal_libur')
            ->limit(4)
            ->get()
            ->map(fn (HariLibur $h) => [
                'tanggal'    => $h->tanggal_libur?->format('d M Y') ?? '-',
                'keterangan' => $h->keterangan,
            ])
            ->all();

        // Timeline 6 pengajuan terakhir gabungan (Cuti, Izin, Lembur, Pinjaman)
        $recentRequests = $this->getRecentCombinedRequests($karyawan->id, 6);

        return [
            'karyawan'             => $karyawan,
            'leave_quota'          => $leaveQuota,
            'period_start'         => $periodRange['start']->format('d M Y'),
            'period_end'           => $periodRange['end']->format('d M Y'),
            'days_present'         => $daysPresent,
            'izin_period_count'    => $izinCountPeriod,
            'today_check_in'       => $todayCheckIn,
            'today_check_out'      => $todayCheckOut,
            'pending_cuti'         => $pendingCuti,
            'pending_izin'         => $pendingIzin,
            'pending_lembur'       => $pendingLembur,
            'pending_pinjaman'     => $pendingPinjaman,
            'total_pending'        => $pendingCuti + $pendingIzin + $pendingLembur + $pendingPinjaman,
            'latest_slip'          => $latestSlip,
            'sisa_kasbon'          => $sisaKasbon,
            'contract_days_left'   => $contractDaysLeft,
            'upcoming_holidays'    => $upcomingHolidays,
            'recent_requests'      => $recentRequests,
        ];
    }

    /**
     * Ambil daftar pengajuan terbaru lintas Cuti, Izin/Sakit, Lembur, dan Pinjaman untuk timeline pribadi.
     */
    public function getRecentCombinedRequests(int $karyawanId, int $limit = 6): array
    {
        $items = collect();

        foreach (Cuti::where('karyawan_id', $karyawanId)->latest('id')->limit($limit)->get() as $c) {
            $items->push([
                'type'       => 'cuti',
                'type_label' => $c->jenis_cuti ?: 'Cuti',
                'detail'     => ($c->tanggal_mulai?->format('d M') ?? '-') . ' – ' . ($c->tanggal_selesai?->format('d M Y') ?? '-') . " ({$c->jumlah_hari} hari)",
                'keterangan' => $c->keterangan ?: '-',
                'status'     => $c->status ?: 'Pending',
                'catatan'    => $c->catatan_approval,
                'created_at' => $c->created_at?->timestamp ?? 0,
                'date_label' => $c->created_at?->format('d M Y') ?? '-',
            ]);
        }

        foreach (Izin::where('karyawan_id', $karyawanId)->latest('id')->limit($limit)->get() as $iz) {
            $label = Izin::JENIS_OPTIONS[$iz->jenis_izin] ?? ucfirst((string) $iz->jenis_izin);
            $items->push([
                'type'       => 'izin',
                'type_label' => $label,
                'detail'     => $iz->tanggal_izin?->format('d M Y') ?? '-',
                'keterangan' => $iz->keterangan ?: '-',
                'status'     => $iz->status ?: 'Pending',
                'catatan'    => $iz->catatan_approval,
                'created_at' => $iz->created_at?->timestamp ?? 0,
                'date_label' => $iz->created_at?->format('d M Y') ?? '-',
            ]);
        }

        foreach (Lembur::where('karyawan_id', $karyawanId)->latest('id')->limit($limit)->get() as $l) {
            $items->push([
                'type'       => 'lembur',
                'type_label' => 'Lembur',
                'detail'     => ($l->tanggal_lembur?->format('d M Y') ?? '-') . " · {$l->durasi_lembur} jam",
                'keterangan' => $l->keterangan ?: '-',
                'status'     => $l->status ?: 'Pending',
                'catatan'    => $l->catatan_approval,
                'created_at' => $l->created_at?->timestamp ?? 0,
                'date_label' => $l->created_at?->format('d M Y') ?? '-',
            ]);
        }

        foreach (PengPinjaman::where('karyawan_id', $karyawanId)->latest('id')->limit($limit)->get() as $p) {
            $items->push([
                'type'       => 'pinjaman',
                'type_label' => 'Kasbon / Pinjaman',
                'detail'     => 'Rp ' . number_format((float) $p->nilai_pinjaman, 0, ',', '.') . " ({$p->jangka_waktu} bln)",
                'keterangan' => $p->keperluan_pinjaman ?: '-',
                'status'     => $p->status ?: 'Pending',
                'catatan'    => $p->catatan_approval,
                'created_at' => $p->created_at?->timestamp ?? 0,
                'date_label' => $p->created_at?->format('d M Y') ?? '-',
            ]);
        }

        return $items->sortByDesc('created_at')->take($limit)->values()->all();
    }

    public function submitCuti(Karyawan $karyawan, array $data): Cuti
    {
        $mulai = Carbon::parse($data['tanggal_mulai'])->startOfDay();
        $selesai = Carbon::parse($data['tanggal_selesai'])->startOfDay();

        if ($selesai->lt($mulai)) {
            throw ValidationException::withMessages([
                'tanggal_selesai' => 'Tanggal selesai cuti tidak boleh lebih awal dari tanggal mulai.',
            ]);
        }

        $jumlahHari = (int) ($mulai->diffInDays($selesai) + 1);
        $jenisCuti = (string) ($data['jenis_cuti'] ?? 'Cuti Tahunan');

        if (! array_key_exists($jenisCuti, self::JENIS_CUTI_OPTIONS)) {
            throw ValidationException::withMessages([
                'jenis_cuti' => 'Jenis cuti tidak valid.',
            ]);
        }

        if ($jenisCuti === 'Cuti Tahunan') {
            $quota = app(AttendanceService::class)->getRemainingAnnualLeave($karyawan->id, $mulai->year);
            if ($jumlahHari > (int) $quota['sisa']) {
                throw ValidationException::withMessages([
                    'tanggal_selesai' => "Sisa kuota Cuti Tahunan {$mulai->year} Anda tinggal {$quota['sisa']} hari (pengajuan: {$jumlahHari} hari).",
                ]);
            }
        }

        $cuti = Cuti::create([
            'karyawan_id'     => $karyawan->id,
            'jenis_cuti'      => $jenisCuti,
            'tanggal_mulai'   => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'jumlah_hari'     => $jumlahHari,
            'lampiran'        => $data['lampiran'] ?? null,
            'keterangan'      => $data['keterangan'] ?? null,
            'status'          => 'Pending',
        ]);

        $this->notifyHrdNewRequest(
            $karyawan,
            "Pengajuan {$jenisCuti} Baru",
            "{$karyawan->nama} mengajukan {$jenisCuti} ({$jumlahHari} hari: {$mulai->format('d/m/Y')} – {$selesai->format('d/m/Y')})."
        );

        return $cuti;
    }

    public function submitIzin(Karyawan $karyawan, array $data): Izin
    {
        $jenisIzin = (string) ($data['jenis_izin'] ?? '');
        if (! array_key_exists($jenisIzin, self::EMPLOYEE_IZIN_OPTIONS)) {
            throw ValidationException::withMessages([
                'jenis_izin' => 'Jenis izin yang dipilih tidak diizinkan untuk pengajuan mandiri karyawan.',
            ]);
        }

        $tanggal = Carbon::parse($data['tanggal_izin'])->toDateString();

        $izin = Izin::create([
            'karyawan_id'  => $karyawan->id,
            'tanggal_izin' => $tanggal,
            'jenis_izin'   => $jenisIzin,
            'jam_mulai'    => $data['jam_mulai'] ?? null,
            'jam_selesai'  => $data['jam_selesai'] ?? null,
            'lampiran'     => $data['lampiran'] ?? null,
            'keterangan'   => $data['keterangan'] ?? null,
            'status'       => 'Pending',
        ]);

        $label = self::EMPLOYEE_IZIN_OPTIONS[$jenisIzin];
        $this->notifyHrdNewRequest(
            $karyawan,
            "Pengajuan {$label}",
            "{$karyawan->nama} mengajukan {$label} untuk tanggal " . Carbon::parse($tanggal)->format('d/m/Y') . '.'
        );

        return $izin;
    }

    public function submitLembur(Karyawan $karyawan, array $data): Lembur
    {
        $tanggal = Carbon::parse($data['tanggal_lembur'])->toDateString();
        $jamMulai = (string) ($data['jam_mulai'] ?? '17:00');
        $jamSelesai = (string) ($data['jam_selesai'] ?? '19:00');

        $start = Carbon::parse("{$tanggal} {$jamMulai}");
        $end = Carbon::parse("{$tanggal} {$jamSelesai}");
        if ($end->lte($start)) {
            $end->addDay();
        }
        $durasi = round($start->diffInMinutes($end) / 60, 2);

        if ($durasi <= 0 || $durasi > 16) {
            throw ValidationException::withMessages([
                'jam_selesai' => 'Durasi lembur harus antara 0.5 jam hingga 16 jam.',
            ]);
        }

        $lembur = Lembur::create([
            'kode_lembur'    => 'AUTO',
            'karyawan_id'    => $karyawan->id,
            'kode_gudang'    => 'TTC',
            'tanggal_lembur' => $tanggal,
            'jam_mulai'      => $jamMulai,
            'jam_selesai'    => $jamSelesai,
            'durasi_lembur'  => $durasi,
            'keterangan'     => $data['keterangan'] ?? null,
            'status'         => 'Pending',
        ]);

        $this->notifyHrdNewRequest(
            $karyawan,
            'Pengajuan Lembur Baru',
            "{$karyawan->nama} mengajukan lembur {$durasi} jam pada " . Carbon::parse($tanggal)->format('d/m/Y') . " ({$jamMulai}–{$jamSelesai})."
        );

        return $lembur;
    }

    public function submitPinjaman(Karyawan $karyawan, array $data): PengPinjaman
    {
        $nominal = round((float) (MoneyHelper::clean($data['nilai_pinjaman'] ?? 0) ?? 0), 2);
        $tenor = max(1, (int) ($data['jangka_waktu'] ?? 1));

        if ($nominal <= 0) {
            throw ValidationException::withMessages([
                'nilai_pinjaman' => 'Nominal pinjaman/kasbon harus lebih besar dari Rp 0.',
            ]);
        }

        $cicilan = round($nominal / $tenor, 2);

        $pinjaman = PengPinjaman::create([
            'nomor_bukti'        => 'AUTO',
            'karyawan_id'        => $karyawan->id,
            'kode_gudang'        => 'TTC',
            'tanggal_pengajuan'  => now()->toDateString(),
            'nilai_pinjaman'     => $nominal,
            'jangka_waktu'       => $tenor,
            'cicilan_per_bulan'  => $cicilan,
            'keperluan_pinjaman' => $data['keperluan_pinjaman'] ?? null,
            'status'             => 'Pending',
            'is_disbursed'       => false,
            'post_to_ledger'     => false,
        ]);

        $this->notifyHrdNewRequest(
            $karyawan,
            'Pengajuan Kasbon / Pinjaman Baru',
            "{$karyawan->nama} mengajukan kasbon sebesar Rp " . number_format($nominal, 0, ',', '.') . " (tenor {$tenor} bulan)."
        );

        return $pinjaman;
    }

    /**
     * Karyawan hanya boleh membatalkan pengajuan MILIKNYA SENDIRI yang masih berstatus Pending.
     */
    public function cancelOwnPendingRequest(Karyawan $karyawan, string $type, int $id): bool
    {
        $model = match ($type) {
            'cuti'     => Cuti::where('id', $id)->where('karyawan_id', $karyawan->id)->first(),
            'izin'     => Izin::where('id', $id)->where('karyawan_id', $karyawan->id)->first(),
            'lembur'   => Lembur::where('id', $id)->where('karyawan_id', $karyawan->id)->first(),
            'pinjaman' => PengPinjaman::where('id', $id)->where('karyawan_id', $karyawan->id)->first(),
            default    => null,
        };

        if (! $model || $model->status !== 'Pending') {
            return false;
        }

        return (bool) $model->delete();
    }

    protected function notifyHrdNewRequest(Karyawan $karyawan, string $title, string $body): void
    {
        try {
            $recipients = User::role(['hrd', 'super_admin'])
                ->where('id', '!=', $karyawan->user_id ?? 0)
                ->get();

            if ($recipients->isEmpty()) {
                return;
            }

            $notif = Notification::make()
                ->title($title)
                ->body($body)
                ->warning();

            if (class_exists(HrdApprovalPage::class)) {
                $notif->actions([
                    NotificationAction::make('review')
                        ->label('Review di Approval HRD')
                        ->url(HrdApprovalPage::getUrl())
                        ->markAsRead(),
                ]);
            }

            $notif->sendToDatabase($recipients);
        } catch (\Throwable) {
            // Jangan batalkan transaksi jika tabel/driver notifikasi bermasalah
        }
    }
}
