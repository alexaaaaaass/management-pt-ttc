<x-filament-panels::page>
    @php
        $recap = $this->getRecapData();
        $depts = $this->getDepartemens();
        $bulanNama = \App\Services\HR\HrRecapService::BULAN_OPTIONS;
        $hasPeriod = ! empty($recap['window']['start_str']);
        $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    @endphp

    <style>
        .rpj-page { display: flex; flex-direction: column; gap: 16px; }
        .rpj-bar, .rpj-card, .rpj-kpi {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
        }
        .dark .rpj-bar, .dark .rpj-card, .dark .rpj-kpi {
            background: #18181b; border-color: rgba(255,255,255,0.09); color: #f8fafc;
        }
        .rpj-bar { padding: 14px 18px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; }
        .rpj-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
        .rpj-field { display: flex; flex-direction: column; gap: 4px; }
        .rpj-field label { font-size: 11.5px; font-weight: 500; color: #64748b; }
        .dark .rpj-field label { color: #94a3b8; }
        .rpj-select, .rpj-date {
            border: 1px solid #d1d5db; background-color: #f8fafc; color: #0f172a;
            border-radius: 8px; padding: 7px 11px; font-size: 12.5px; font-weight: 500;
        }
        .rpj-select {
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
        .dark .rpj-select, .dark .rpj-date {
            background-color: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.12); color: #f8fafc;
        }
        .rpj-pill {
            display: inline-flex; align-items: center; padding: 5px 10px; border-radius: 8px;
            background: #f8fafc; border: 1px solid #e2e8f0; font-size: 12px; color: #475569;
        }
        .dark .rpj-pill { background: rgba(255,255,255,0.05); border-color: rgba(255,255,255,0.1); color: #cbd5e1; }
        .rpj-kpi-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 1100px) { .rpj-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .rpj-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .rpj-kpi { padding: 13px 15px; }
        .rpj-kpi-lbl { font-size: 11.5px; color: #64748b; }
        .rpj-kpi-val { margin-top: 6px; font-size: 17px; font-weight: 700; font-variant-numeric: tabular-nums; }
    </style>

    <div class="rpj-page">
        <div class="rpj-bar">
            <div class="rpj-filters">
                <div class="rpj-field">
                    <label>Mode Periode</label>
                    <select wire:model.live="modePeriode" class="rpj-select">
                        <option value="semua">Semua Periode</option>
                        <option value="bulan">Per Bulan</option>
                        <option value="cutoff">Cut-off HRD (26–25)</option>
                        <option value="tahunan">Setahun Penuh</option>
                        <option value="tanggal">Rentang Tanggal Kustom</option>
                    </select>
                </div>

                @if(in_array($this->modePeriode, ['bulan', 'cutoff'], true))
                    <div class="rpj-field">
                        <label>Bulan</label>
                        <select wire:model.live="bulan" class="rpj-select">
                            @foreach($bulanNama as $num => $nm)
                                <option value="{{ $num }}">{{ $nm }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if(in_array($this->modePeriode, ['bulan', 'cutoff', 'tahunan'], true))
                    <div class="rpj-field">
                        <label>Tahun</label>
                        <select wire:model.live="tahun" class="rpj-select">
                            @foreach(range(now()->year - 3, now()->year + 1) as $yr)
                                <option value="{{ $yr }}">{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif($this->modePeriode === 'tanggal')
                    <div class="rpj-field">
                        <label>Dari Tanggal</label>
                        <input type="date" wire:model.live="tanggalDari" class="rpj-date">
                    </div>
                    <div class="rpj-field">
                        <label>Sampai Tanggal</label>
                        <input type="date" wire:model.live="tanggalSampai" class="rpj-date">
                    </div>
                @endif

                <div class="rpj-field">
                    <label>Departemen</label>
                    <select wire:model.live="departemenId" class="rpj-select">
                        <option value="">Semua Departemen</option>
                        @foreach($depts as $d)
                            <option value="{{ $d->id }}">{{ $d->nama_departemen }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rpj-field">
                    <label>Status Pelunasan</label>
                    <select wire:model.live="statusLunas" class="rpj-select">
                        <option value="">Semua Status</option>
                        <option value="BELUM_LUNAS">Belum Lunas</option>
                        <option value="LUNAS">Lunas</option>
                    </select>
                </div>

                <div class="rpj-field">
                    <label>Approval</label>
                    <select wire:model.live="statusApproval" class="rpj-select">
                        <option value="">Semua Approval</option>
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="Rejected">Rejected</option>
                    </select>
                </div>
            </div>

            <div class="rpj-pill">
                Periode: <strong class="ml-1">{{ $recap['periode_label'] }}</strong>
            </div>
        </div>

        <div class="rpj-kpi-grid">
            <div class="rpj-kpi">
                <div class="rpj-kpi-lbl">Jumlah Pinjaman</div>
                <div class="rpj-kpi-val">{{ $recap['summary']['jumlah'] }} <span class="text-xs font-normal opacity-70">dok ({{ $recap['summary']['belum_lunas'] }} blm lunas)</span></div>
            </div>
            <div class="rpj-kpi">
                <div class="rpj-kpi-lbl">Total Pinjaman</div>
                <div class="rpj-kpi-val">{{ $fmt($recap['summary']['total_pinjaman']) }}</div>
            </div>
            <div class="rpj-kpi">
                <div class="rpj-kpi-lbl">{{ $hasPeriod ? 'Cicilan Masuk Periode Ini' : 'Total Terbayar' }}</div>
                <div class="rpj-kpi-val text-blue-600 dark:text-blue-400">{{ $fmt($hasPeriod ? $recap['summary']['bayar_periode'] : $recap['summary']['total_terbayar']) }}</div>
            </div>
            <div class="rpj-kpi">
                <div class="rpj-kpi-lbl">Total Terbayar Kumulatif</div>
                <div class="rpj-kpi-val text-emerald-600 dark:text-emerald-400">{{ $fmt($recap['summary']['total_terbayar']) }}</div>
            </div>
            <div class="rpj-kpi">
                <div class="rpj-kpi-lbl">Total Sisa Piutang</div>
                <div class="rpj-kpi-val text-red-600 dark:text-red-400">{{ $fmt($recap['summary']['total_sisa']) }}</div>
            </div>
        </div>

        <div class="rpj-card overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 text-gray-600 dark:text-gray-300 font-semibold text-xs uppercase">
                        <th class="p-3 text-left">No. Bukti</th>
                        <th class="p-3 text-left">Nama Karyawan</th>
                        <th class="p-3 text-center">Tgl Pengajuan</th>
                        <th class="p-3 text-right">Total Pinjaman</th>
                        @if($hasPeriod)
                            <th class="p-3 text-right">Bayar Periode</th>
                        @endif
                        <th class="p-3 text-right">Terbayar</th>
                        <th class="p-3 text-right">Sisa Pinjaman</th>
                        <th class="p-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($recap['rows'] as $row)
                        <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-700/30">
                            <td class="p-3 font-mono font-semibold text-primary-600 dark:text-primary-400">
                                {{ $row['nomor_bukti'] }}
                                <div class="text-xs font-sans text-gray-400">{{ $row['status_approval'] }}</div>
                            </td>
                            <td class="p-3 font-semibold text-gray-900 dark:text-white">
                                {{ $row['karyawan_nama'] }}
                                <div class="text-xs font-normal text-gray-400">{{ $row['departemen'] }}</div>
                            </td>
                            <td class="p-3 text-center text-gray-600 dark:text-gray-300">
                                {{ $row['tanggal_pengajuan'] ? \Carbon\Carbon::parse($row['tanggal_pengajuan'])->format('d/m/Y') : '-' }}
                            </td>
                            <td class="p-3 text-right text-gray-800 dark:text-gray-200">{{ $fmt($row['nilai_pinjaman']) }}</td>
                            @if($hasPeriod)
                                <td class="p-3 text-right text-blue-600 dark:text-blue-400">{{ $fmt($row['bayar_periode']) }}</td>
                            @endif
                            <td class="p-3 text-right text-emerald-600 dark:text-emerald-400">{{ $fmt($row['total_terbayar']) }}</td>
                            <td class="p-3 text-right font-bold {{ $row['is_lunas'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">
                                {{ $fmt($row['sisa']) }}
                            </td>
                            <td class="p-3 text-center">
                                @if($row['is_lunas'])
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">Lunas</span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300">Belum Lunas</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $hasPeriod ? 8 : 7 }}" class="p-6 text-center text-gray-400">Belum ada data pinjaman karyawan pada filter periode ini.</td>
                        </tr>
                    @endforelse
                    @if(! empty($recap['rows']))
                        <tr class="bg-gray-50 dark:bg-gray-900/60 font-bold border-t-2 border-gray-200 dark:border-gray-700">
                            <td colspan="3" class="p-3 text-center">TOTAL ({{ $recap['summary']['jumlah'] }} DATA)</td>
                            <td class="p-3 text-right">{{ $fmt($recap['summary']['total_pinjaman']) }}</td>
                            @if($hasPeriod)
                                <td class="p-3 text-right text-blue-600 dark:text-blue-400">{{ $fmt($recap['summary']['bayar_periode']) }}</td>
                            @endif
                            <td class="p-3 text-right text-emerald-600 dark:text-emerald-400">{{ $fmt($recap['summary']['total_terbayar']) }}</td>
                            <td class="p-3 text-right text-red-600 dark:text-red-400">{{ $fmt($recap['summary']['total_sisa']) }}</td>
                            <td></td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
