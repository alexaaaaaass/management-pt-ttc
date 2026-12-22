<x-filament-panels::page>
    @php
        $recap = $this->getRecapData();
        $depts = $this->getDepartemens();
        $tahunList = range(now()->year - 3, now()->year + 1);
        $bulanNama = \App\Services\HR\HrRecapService::BULAN_OPTIONS;
    @endphp

    <style>
        .rct-page { display: flex; flex-direction: column; gap: 16px; }
        .rct-bar {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 14px 18px;
            display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px;
        }
        .dark .rct-bar, .dark .rct-card, .dark .rct-kpi {
            background: #18181b; border-color: rgba(255,255,255,0.09); color: #f8fafc;
        }
        .rct-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
        .rct-field { display: flex; flex-direction: column; gap: 4px; }
        .rct-field label { font-size: 11.5px; font-weight: 500; color: #64748b; }
        .dark .rct-field label { color: #94a3b8; }
        .rct-select, .rct-date {
            border: 1px solid #d1d5db; background-color: #f8fafc; color: #0f172a;
            border-radius: 8px; padding: 7px 11px; font-size: 12.5px; font-weight: 500;
        }
        .rct-select {
            appearance: none !important;
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2394a3b8' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.75' d='M6 8l4 4 4-4'/%3e%3c/svg%3e") !important;
            background-position: right 0.55rem center !important;
            background-repeat: no-repeat !important;
            background-size: 1.05em 1.05em !important;
            padding-right: 32px !important;
            cursor: pointer;
        }
        .dark .rct-select, .dark .rct-date {
            background-color: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.12); color: #f8fafc;
        }
        .rct-pill {
            display: inline-flex; align-items: center; padding: 5px 10px; border-radius: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; font-size: 12px; color: #475569;
        }
        .dark .rct-pill { background: rgba(255,255,255,0.05); border-color: rgba(255,255,255,0.1); color: #cbd5e1; }
        .rct-kpi-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 1100px) { .rct-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .rct-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .rct-kpi { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 13px 15px; }
        .rct-kpi-lbl { font-size: 11.5px; color: #64748b; }
        .rct-kpi-val { margin-top: 6px; font-size: 20px; font-weight: 700; font-variant-numeric: tabular-nums; }
        .rct-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
        .rct-card-head {
            padding: 13px 18px; border-bottom: 1px solid #f1f5f9;
            display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px;
        }
        .dark .rct-card-head { border-color: rgba(255,255,255,0.07); }
    </style>

    <div class="rct-page">
        <div class="rct-bar">
            <div class="rct-filters">
                <div class="rct-field">
                    <label>Mode Periode</label>
                    <select wire:model.live="modePeriode" class="rct-select">
                        <option value="tahunan">Setahun Penuh</option>
                        <option value="bulan">Per Bulan</option>
                        <option value="cutoff">Cut-off HRD (26–25)</option>
                        <option value="tanggal">Rentang Tanggal Kustom</option>
                    </select>
                </div>

                @if($this->modePeriode !== 'tanggal')
                    @if(in_array($this->modePeriode, ['bulan', 'cutoff'], true))
                        <div class="rct-field">
                            <label>Bulan</label>
                            <select wire:model.live="bulan" class="rct-select">
                                @foreach($bulanNama as $num => $nm)
                                    <option value="{{ $num }}">{{ $nm }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="rct-field">
                        <label>Tahun</label>
                        <select wire:model.live="tahun" class="rct-select">
                            @foreach($tahunList as $yr)
                                <option value="{{ $yr }}">{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div class="rct-field">
                        <label>Dari Tanggal</label>
                        <input type="date" wire:model.live="tanggalDari" class="rct-date">
                    </div>
                    <div class="rct-field">
                        <label>Sampai Tanggal</label>
                        <input type="date" wire:model.live="tanggalSampai" class="rct-date">
                    </div>
                    <div class="rct-field">
                        <label>Acuan Kuota Thn</label>
                        <select wire:model.live="tahun" class="rct-select">
                            @foreach($tahunList as $yr)
                                <option value="{{ $yr }}">{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="rct-field">
                    <label>Departemen</label>
                    <select wire:model.live="departemenId" class="rct-select">
                        <option value="">Semua Departemen</option>
                        @foreach($depts as $d)
                            <option value="{{ $d->id }}">{{ $d->nama_departemen }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rct-field">
                    <label>Jenis Cuti (Track)</label>
                    <select wire:model.live="jenisCuti" class="rct-select">
                        <option value="">Semua Jenis Cuti</option>
                        <option value="Cuti Tahunan">Cuti Tahunan</option>
                        <option value="Cuti Menikah">Cuti Menikah</option>
                        <option value="Cuti Melahirkan">Cuti Melahirkan</option>
                        <option value="Cuti Sakit">Cuti Sakit</option>
                        <option value="Cuti Khusus">Cuti Khusus</option>
                    </select>
                </div>

                <div class="rct-field">
                    <label>Status</label>
                    <select wire:model.live="statusFilter" class="rct-select">
                        <option value="">Semua Status</option>
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="Rejected">Rejected</option>
                    </select>
                </div>
            </div>

            <div class="rct-pill">
                Track: <strong class="ml-1">{{ $recap['periode_label'] }}</strong>
            </div>
        </div>

        <div class="rct-kpi-grid">
            <div class="rct-kpi">
                <div class="rct-kpi-lbl">Karyawan Aktif</div>
                <div class="rct-kpi-val">{{ $recap['summary']['karyawan'] }}</div>
            </div>
            <div class="rct-kpi">
                <div class="rct-kpi-lbl">Kuota Tahunan ({{ $recap['tahun'] }})</div>
                <div class="rct-kpi-val">{{ $recap['kuota'] }} <span class="text-xs font-normal opacity-70">hr/org</span></div>
            </div>
            <div class="rct-kpi">
                <div class="rct-kpi-lbl">Terpakai Setahun</div>
                <div class="rct-kpi-val text-amber-600 dark:text-amber-400">{{ $recap['summary']['total_digunakan'] }} <span class="text-xs font-normal">hr</span></div>
            </div>
            <div class="rct-kpi">
                <div class="rct-kpi-lbl">Sisa Kuota Total</div>
                <div class="rct-kpi-val text-emerald-600 dark:text-emerald-400">{{ $recap['summary']['total_sisa'] }} <span class="text-xs font-normal">hr</span></div>
            </div>
            <div class="rct-kpi">
                <div class="rct-kpi-lbl">Cuti Periode Dipilih</div>
                <div class="rct-kpi-val text-blue-600 dark:text-blue-400">{{ $recap['summary']['hari_periode'] }} <span class="text-xs font-normal">hr ({{ $recap['summary']['pengajuan_periode'] }} dok)</span></div>
            </div>
        </div>

        <div class="rct-card">
            <div class="rct-card-head">
                <div>
                    <h3 class="font-semibold text-sm">Rekap Kuota &amp; Pemakaian Cuti per Karyawan</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Kuota tahunan tidak menghitung Cuti berstatus Rejected; kolom Terpakai Periode mengikuti filter periode aktif.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-gray-600 dark:text-gray-400 font-semibold text-xs uppercase tracking-wider">
                            <th class="text-left p-3">Nama Karyawan</th>
                            <th class="text-left p-3">Departemen / Jabatan</th>
                            <th class="text-center p-3">Hak Cuti ({{ $recap['tahun'] }})</th>
                            <th class="text-center p-3">Terpakai Setahun</th>
                            <th class="text-center p-3">Terpakai Periode</th>
                            <th class="text-center p-3">Sisa Kuota</th>
                            <th class="text-center p-3">Status Kuota</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($recap['rows'] as $row)
                            <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30 transition-colors">
                                <td class="p-3 font-semibold text-gray-900 dark:text-white">
                                    {{ $row['nama'] }}
                                    <div class="text-xs font-normal text-gray-400">NIP: {{ $row['nip'] ?: '-' }}</div>
                                </td>
                                <td class="p-3 text-xs text-gray-600 dark:text-gray-400">
                                    {{ $row['departemen'] }}
                                    <div class="text-gray-400">{{ $row['jabatan'] }}</div>
                                </td>
                                <td class="p-3 text-center font-medium">{{ $row['kuota'] }} Hari</td>
                                <td class="p-3 text-center font-medium text-amber-600 dark:text-amber-400">{{ $row['digunakan'] }} Hari</td>
                                <td class="p-3 text-center font-semibold text-blue-600 dark:text-blue-400">{{ $row['digunakan_periode'] }} Hari</td>
                                <td class="p-3 text-center font-bold text-base {{ $row['sisa'] > 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                                    {{ $row['sisa'] }} Hari
                                </td>
                                <td class="p-3 text-center">
                                    @if($row['sisa'] > 3)
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300">Tersedia</span>
                                    @elseif($row['sisa'] > 0)
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-950 dark:text-yellow-300">Menipis</span>
                                    @else
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300">Habis</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-6 text-center text-gray-400">Belum ada data karyawan aktif pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rct-card">
            <div class="rct-card-head">
                <h3 class="font-semibold text-sm">Riwayat Pengajuan Cuti Periode: {{ $recap['periode_label'] }}</h3>
                <span class="rct-pill">{{ $recap['pengajuan']->count() }} pengajuan</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-gray-600 dark:text-gray-400 font-semibold text-xs uppercase tracking-wider">
                            <th class="text-left p-3">Karyawan</th>
                            <th class="text-left p-3">Departemen</th>
                            <th class="text-left p-3">Jenis Cuti</th>
                            <th class="text-center p-3">Tanggal Cuti</th>
                            <th class="text-center p-3">Hari</th>
                            <th class="text-center p-3">Status</th>
                            <th class="text-left p-3">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse($recap['pengajuan'] as $p)
                            <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30">
                                <td class="p-3 font-semibold">{{ $p->karyawan?->nama ?? '-' }}</td>
                                <td class="p-3 text-xs text-gray-500">{{ $p->karyawan?->departemen?->nama_departemen ?? '-' }}</td>
                                <td class="p-3 text-xs font-medium">{{ $p->jenis_cuti }}</td>
                                <td class="p-3 text-center text-xs">{{ optional($p->tanggal_mulai)->format('d/m/Y') }} – {{ optional($p->tanggal_selesai)->format('d/m/Y') }}</td>
                                <td class="p-3 text-center font-semibold">{{ $p->jumlah_hari }} Hr</td>
                                <td class="p-3 text-center">
                                    @php $st = $p->status ?: 'Pending'; @endphp
                                    <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-medium {{ $st === 'Approved' ? 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300' : ($st === 'Rejected' ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-950 dark:text-yellow-300') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                <td class="p-3 text-xs text-gray-500">{{ $p->keterangan ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-6 text-center text-gray-400">Tidak ada pengajuan cuti pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
