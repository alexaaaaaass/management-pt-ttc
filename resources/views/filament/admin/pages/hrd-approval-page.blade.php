<x-filament-panels::page>
    @php
        $counts = $this->getCounts();
        $recap = $this->getActiveRecap();
        $items = $recap['items']->take(300);
        $depts = $this->getDepartemens();
        $bulanNama = \App\Services\HR\HrRecapService::BULAN_OPTIONS;
        $tabs = [
            'cuti'     => ['label' => 'Cuti', 'create' => url('/admin/cutis/create')],
            'izin'     => ['label' => 'Izin, Sakit & Scorsing', 'create' => url('/admin/izins/create')],
            'lembur'   => ['label' => 'Lembur', 'create' => url('/admin/lemburs/create')],
            'pinjaman' => ['label' => 'Pinjaman Karyawan', 'create' => url('/admin/peng-pinjamen/create')],
        ];
        $activeMeta = $tabs[$this->activeTab] ?? $tabs['cuti'];
    @endphp

    <style>
        .apv-page {
            --apv-surface: #ffffff;
            --apv-surface-subtle: #f8fafc;
            --apv-border: #e5e7eb;
            --apv-border-subtle: #f1f5f9;
            --apv-text: #0f172a;
            --apv-text-secondary: #475569;
            --apv-text-muted: #64748b;
            --apv-hover: #f8fafc;
            --apv-tab-bg: #f1f5f9;
            --apv-tab-fg: #475569;
            --apv-tab-hover-bg: #e2e8f0;
            --apv-tab-active-bg: #2563eb;
            --apv-tab-active-fg: #ffffff;
            --apv-toggle-track: #cbd5e1;
            --apv-toggle-active: #2563eb;
            --apv-badge-ok-bg: #ecfdf5;
            --apv-badge-ok-fg: #047857;
            --apv-badge-rej-bg: #fef2f2;
            --apv-badge-rej-fg: #b91c1c;
            --apv-badge-pend-bg: #fffbeb;
            --apv-badge-pend-fg: #b45309;
            --apv-btn-ok-bg: #ecfdf5;
            --apv-btn-ok-fg: #047857;
            --apv-btn-ok-border: #a7f3d0;
            --apv-btn-rej-bg: #fef2f2;
            --apv-btn-rej-fg: #b91c1c;
            --apv-btn-rej-border: #fecaca;

            display: flex;
            flex-direction: column;
            gap: 16px;
            color: var(--apv-text);
        }

        .dark .apv-page {
            --apv-surface: #18181b;
            --apv-surface-subtle: rgba(255, 255, 255, 0.03);
            --apv-border: rgba(255, 255, 255, 0.09);
            --apv-border-subtle: rgba(255, 255, 255, 0.06);
            --apv-text: #f8fafc;
            --apv-text-secondary: #cbd5e1;
            --apv-text-muted: #94a3b8;
            --apv-hover: rgba(255, 255, 255, 0.03);
            --apv-tab-bg: rgba(255, 255, 255, 0.05);
            --apv-tab-fg: #cbd5e1;
            --apv-tab-hover-bg: rgba(255, 255, 255, 0.1);
            --apv-tab-active-bg: #2563eb;
            --apv-tab-active-fg: #ffffff;
            --apv-toggle-track: rgba(255, 255, 255, 0.16);
            --apv-toggle-active: #3b82f6;
            --apv-badge-ok-bg: rgba(16, 185, 129, 0.14);
            --apv-badge-ok-fg: #6ee7b7;
            --apv-badge-rej-bg: rgba(244, 63, 94, 0.14);
            --apv-badge-rej-fg: #fda4af;
            --apv-badge-pend-bg: rgba(245, 158, 11, 0.14);
            --apv-badge-pend-fg: #fcd34d;
            --apv-btn-ok-bg: rgba(16, 185, 129, 0.15);
            --apv-btn-ok-fg: #6ee7b7;
            --apv-btn-ok-border: rgba(16, 185, 129, 0.3);
            --apv-btn-rej-bg: rgba(244, 63, 94, 0.14);
            --apv-btn-rej-fg: #fda4af;
            --apv-btn-rej-border: rgba(244, 63, 94, 0.3);
        }

        .apv-toolbar {
            background: var(--apv-surface);
            border: 1px solid var(--apv-border);
            border-radius: 12px;
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .apv-tabs {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .apv-tab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 13px;
            border-radius: 8px;
            border: none;
            font-size: 12.5px;
            font-weight: 500;
            cursor: pointer;
            background: var(--apv-tab-bg);
            color: var(--apv-tab-fg);
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .apv-tab:hover {
            background: var(--apv-tab-hover-bg);
            color: var(--apv-text);
        }

        .apv-tab.is-active {
            background: var(--apv-tab-active-bg);
            color: var(--apv-tab-active-fg);
            font-weight: 600;
        }

        .apv-tab-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 18px;
            height: 18px;
            padding: 0 5px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
            background: #f59e0b;
            color: #ffffff;
            font-variant-numeric: tabular-nums;
        }

        .apv-tab.is-active .apv-tab-badge {
            background: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }

        .apv-filter-toggle {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--apv-text-secondary);
            cursor: pointer;
            user-select: none;
        }

        .apv-filter-toggle input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .apv-switch {
            position: relative;
            width: 34px;
            height: 20px;
            border-radius: 999px;
            background: var(--apv-toggle-track);
            transition: background-color 0.15s ease;
            flex-shrink: 0;
        }

        .apv-switch::after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 999px;
            background: #ffffff;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
            transition: transform 0.15s ease;
        }

        .apv-filter-toggle input:checked + .apv-switch {
            background: var(--apv-toggle-active);
        }

        .apv-filter-toggle input:checked + .apv-switch::after {
            transform: translateX(14px);
        }

        .apv-card {
            background: var(--apv-surface);
            border: 1px solid var(--apv-border);
            border-radius: 12px;
            overflow: hidden;
        }

        .apv-filter-bar {
            background: var(--apv-surface);
            border: 1px solid var(--apv-border);
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 10px;
        }
        .apv-filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
        }
        .apv-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .apv-field label {
            font-size: 11px;
            font-weight: 500;
            color: var(--apv-text-muted);
        }
        .apv-input {
            background-color: var(--apv-surface-subtle);
            border: 1px solid var(--apv-border);
            color: var(--apv-text);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.3;
        }
        select.apv-input {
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
        .apv-dept-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            background: var(--apv-tab-bg);
            color: var(--apv-text-secondary);
            border: 1px solid var(--apv-border);
            white-space: nowrap;
        }
        .apv-period-pill {
            font-size: 12px;
            color: var(--apv-text-secondary);
            background: var(--apv-surface-subtle);
            border: 1px solid var(--apv-border);
            padding: 5px 10px;
            border-radius: 8px;
        }

        .apv-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table.apv-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }

        table.apv-table thead th {
            background: var(--apv-surface-subtle);
            color: var(--apv-text-muted);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 12px 18px;
            border-bottom: 1px solid var(--apv-border);
            white-space: nowrap;
        }

        table.apv-table tbody td {
            padding: 14px 18px;
            border-bottom: 1px solid var(--apv-border-subtle);
            vertical-align: middle;
            color: var(--apv-text);
        }

        table.apv-table tbody tr:last-child td {
            border-bottom: none;
        }

        table.apv-table tbody tr:hover td {
            background: var(--apv-hover);
        }

        .apv-emp-name {
            font-weight: 600;
            color: var(--apv-text);
        }

        .apv-sub {
            margin-top: 2px;
            font-size: 11.5px;
            color: var(--apv-text-muted);
        }

        .apv-detail-title {
            font-weight: 600;
            color: var(--apv-text);
        }

        .apv-note {
            font-size: 12.5px;
            color: var(--apv-text-secondary);
        }

        .apv-status {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
        }

        .apv-status.is-approved {
            background: var(--apv-badge-ok-bg);
            color: var(--apv-badge-ok-fg);
        }

        .apv-status.is-rejected {
            background: var(--apv-badge-rej-bg);
            color: var(--apv-badge-rej-fg);
        }

        .apv-status.is-pending {
            background: var(--apv-badge-pend-bg);
            color: var(--apv-badge-pend-fg);
        }

        .apv-actions {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .apv-act-btn {
            display: inline-flex;
            align-items: center;
            padding: 5px 11px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.15s ease;
        }

        .apv-act-btn:hover {
            opacity: 0.85;
        }

        .apv-act-approve {
            background: var(--apv-btn-ok-bg);
            color: var(--apv-btn-ok-fg);
            border: 1px solid var(--apv-btn-ok-border);
        }

        .apv-act-reject {
            background: var(--apv-btn-rej-bg);
            color: var(--apv-btn-rej-fg);
            border: 1px solid var(--apv-btn-rej-border);
        }

        .apv-empty {
            padding: 40px 20px;
            text-align: center;
        }

        .apv-empty-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--apv-text);
        }

        .apv-empty-sub {
            margin-top: 4px;
            font-size: 12px;
            color: var(--apv-text-muted);
        }

        .apv-empty-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-top: 12px;
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            background: var(--apv-tab-bg);
            color: var(--apv-text);
            border: 1px solid var(--apv-border);
            text-decoration: none;
            transition: background-color 0.15s ease;
        }

        .apv-empty-link:hover {
            background: var(--apv-tab-hover-bg);
        }

        .apv-filter-bar {
            background: var(--apv-surface);
            border: 1px solid var(--apv-border);
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 10px;
        }
        .apv-filter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
        }
        .apv-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .apv-field label {
            font-size: 11px;
            font-weight: 500;
            color: var(--apv-text-muted);
        }
        .apv-input {
            background-color: var(--apv-surface-subtle);
            border: 1px solid var(--apv-border);
            color: var(--apv-text);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.3;
        }
        select.apv-input {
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
        .apv-dept-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            background: var(--apv-tab-bg);
            color: var(--apv-text-secondary);
            border: 1px solid var(--apv-border);
            white-space: nowrap;
        }
        .apv-period-pill {
            font-size: 12px;
            color: var(--apv-text-secondary);
            background: var(--apv-surface-subtle);
            border: 1px solid var(--apv-border);
            padding: 5px 10px;
            border-radius: 8px;
        }

        .apv-table-wrap {
            max-width: 100%;
            -webkit-overflow-scrolling: touch;
        }

        @media (max-width: 640px) {
            .apv-toolbar { padding: 10px 12px; gap: 8px; }
            .apv-tabs {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 6px;
                width: 100%;
                overflow-x: visible;
                padding-bottom: 0;
            }
            .apv-tab {
                min-width: 0;
                width: 100%;
                justify-content: center;
                text-align: center;
                white-space: normal;
                flex-wrap: wrap;
                gap: 4px;
                padding: 7px 8px;
                font-size: 11px;
                line-height: 1.25;
            }
            table.apv-table { font-size: 12px; }
            table.apv-table thead th,
            table.apv-table tbody td { padding: 10px 12px; }
        }
    </style>

    <div class="apv-page">
        <div class="apv-toolbar">
            <div class="apv-tabs">
                @foreach($tabs as $key => $meta)
                    <button
                        type="button"
                        wire:click="setTab('{{ $key }}')"
                        class="apv-tab {{ $this->activeTab === $key ? 'is-active' : '' }}"
                    >
                        <span>{{ $meta['label'] }}</span>
                        @if(($counts[$key] ?? 0) > 0)
                            <span class="apv-tab-badge">{{ $counts[$key] }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            <label class="apv-filter-toggle">
                <input type="checkbox" wire:model.live="onlyPending">
                <span class="apv-switch" aria-hidden="true"></span>
                <span>Hanya yang Pending</span>
            </label>
        </div>

        <div class="apv-filter-bar">
            <div class="apv-filter-group">
                <div class="apv-field">
                    <label>Mode Periode</label>
                    <select wire:model.live="modePeriode" class="apv-input">
                        <option value="semua">Semua Periode</option>
                        <option value="bulan">Per Bulan</option>
                        <option value="cutoff">Cut-off HRD (26–25)</option>
                        <option value="tahunan">Per Tahun</option>
                        <option value="tanggal">Rentang Tanggal Kustom</option>
                    </select>
                </div>

                @if(in_array($this->modePeriode, ['bulan', 'cutoff'], true))
                    <div class="apv-field">
                        <label>Bulan</label>
                        <select wire:model.live="bulan" class="apv-input">
                            @foreach($bulanNama as $num => $nm)
                                <option value="{{ $num }}">{{ $nm }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if(in_array($this->modePeriode, ['bulan', 'cutoff', 'tahunan'], true))
                    <div class="apv-field">
                        <label>Tahun</label>
                        <select wire:model.live="tahun" class="apv-input">
                            @foreach(range(now()->year - 3, now()->year + 1) as $yr)
                                <option value="{{ $yr }}">{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif($this->modePeriode === 'tanggal')
                    <div class="apv-field">
                        <label>Dari Tanggal</label>
                        <input type="date" wire:model.live="tanggalDari" class="apv-input">
                    </div>
                    <div class="apv-field">
                        <label>Sampai Tanggal</label>
                        <input type="date" wire:model.live="tanggalSampai" class="apv-input">
                    </div>
                @endif

                <div class="apv-field">
                    <label>Departemen</label>
                    <select wire:model.live="departemenId" class="apv-input">
                        <option value="">Semua Departemen</option>
                        @foreach($depts as $d)
                            <option value="{{ $d->id }}">{{ $d->nama_departemen }}</option>
                        @endforeach
                    </select>
                </div>

                @if(! $this->onlyPending)
                    <div class="apv-field">
                        <label>Status</label>
                        <select wire:model.live="statusFilter" class="apv-input">
                            <option value="">Semua Status</option>
                            <option value="Pending">Pending</option>
                            <option value="Approved">Approved</option>
                            <option value="Rejected">Rejected</option>
                        </select>
                    </div>
                @endif
            </div>

            <div class="apv-period-pill">
                Track: <strong>{{ $recap['periode_label'] }}</strong> · {{ $recap['items']->count() }} data
            </div>
        </div>

        <div class="apv-card">
            <div class="apv-table-wrap">
                <table class="apv-table">
                    <thead>
                        <tr>
                            <th style="text-align: left;">Karyawan</th>
                            <th style="text-align: left;">Departemen</th>
                            <th style="text-align: left;">Detail Pengajuan</th>
                            <th style="text-align: left;">Keterangan</th>
                            <th style="text-align: center;">Status</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            @php
                                $st = $item->status ?: 'Approved';
                                $statusCls = match ($st) {
                                    'Approved' => 'is-approved',
                                    'Rejected' => 'is-rejected',
                                    default    => 'is-pending',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="apv-emp-name">{{ $item->karyawan?->nama ?? '-' }}</div>
                                    <div class="apv-sub">NIP: {{ $item->karyawan?->nip ?: '-' }}</div>
                                </td>
                                <td>
                                    <span class="apv-dept-badge">{{ $item->karyawan?->departemen?->nama_departemen ?: 'Belum Diatur' }}</span>
                                    @if($item->karyawan?->jabatan)
                                        <div class="apv-sub">{{ $item->karyawan->jabatan }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if($this->activeTab === 'cuti')
                                        <div class="apv-detail-title">{{ $item->jenis_cuti }} · {{ $item->jumlah_hari }} hari</div>
                                        <div class="apv-sub">{{ optional($item->tanggal_mulai)->format('d/m/Y') }} – {{ optional($item->tanggal_selesai)->format('d/m/Y') }}</div>
                                    @elseif($this->activeTab === 'izin')
                                        <div class="apv-detail-title">{{ \App\Models\Izin::JENIS_OPTIONS[$item->jenis_izin] ?? $item->jenis_izin }}</div>
                                        <div class="apv-sub">Tanggal: {{ optional($item->tanggal_izin)->format('d/m/Y') }}</div>
                                    @elseif($this->activeTab === 'lembur')
                                        <div class="apv-detail-title">{{ $item->kode_lembur }} · {{ $item->durasi_lembur }} jam</div>
                                        <div class="apv-sub">{{ optional($item->tanggal_lembur)->format('d/m/Y') }} ({{ $item->jam_mulai }}–{{ $item->jam_selesai }})</div>
                                    @else
                                        <div class="apv-detail-title">{{ $item->nomor_bukti }} · Rp {{ number_format((float) $item->nilai_pinjaman, 0, ',', '.') }}</div>
                                        <div class="apv-sub">Tenor {{ $item->jangka_waktu }} bln (Rp {{ number_format((float) $item->cicilan_per_bulan, 0, ',', '.') }}/bln)</div>
                                    @endif
                                </td>
                                <td class="apv-note">
                                    {{ $this->activeTab === 'pinjaman' ? ($item->keperluan_pinjaman ?: '-') : ($item->keterangan ?: '-') }}
                                </td>
                                <td style="text-align: center;">
                                    <span class="apv-status {{ $statusCls }}">{{ $st }}</span>
                                    @if($item->approved_by)
                                        <div class="apv-sub">{{ $item->approved_by }}</div>
                                    @endif
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <div class="apv-actions">
                                        @if($st !== 'Approved')
                                            <button
                                                type="button"
                                                wire:click="approveItem('{{ $this->activeTab }}', {{ $item->id }})"
                                                class="apv-act-btn apv-act-approve"
                                            >
                                                Approve
                                            </button>
                                        @endif
                                        @if($st !== 'Rejected')
                                            <button
                                                type="button"
                                                wire:click="rejectItem('{{ $this->activeTab }}', {{ $item->id }})"
                                                class="apv-act-btn apv-act-reject"
                                            >
                                                Reject
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="apv-empty">
                                    <div class="apv-empty-title">Belum ada pengajuan {{ strtolower($activeMeta['label']) }}</div>
                                    <div class="apv-empty-sub">
                                        {{ $this->onlyPending ? 'Semua pengajuan pada tab ini sudah diproses.' : 'Data pengajuan yang masuk akan tampil di sini untuk persetujuan.' }}
                                    </div>
                                    <a href="{{ $activeMeta['create'] }}" class="apv-empty-link">
                                        + Buat Pengajuan {{ $activeMeta['label'] }}
                                    </a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
