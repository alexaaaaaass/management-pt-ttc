<x-filament-panels::page>
    @php
        $d = $this->portalData;
        $fmtRp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $statusClass = fn (?string $s) => match ($s) {
            'Approved', 'Paid' => 'ess-badge-emerald',
            'Rejected'         => 'ess-badge-rose',
            default            => 'ess-badge-amber',
        };
    @endphp

    <style>
        .ess-wrap {
            --ess-surface: #ffffff;
            --ess-surface-sub: #f8fafc;
            --ess-border: #e5e7eb;
            --ess-text: #0f172a;
            --ess-muted: #64748b;
            --ess-blue: #2563eb;
            --ess-emerald: #059669;
            --ess-amber: #d97706;
            --ess-rose: #e11d48;
            display: flex;
            flex-direction: column;
            gap: 16px;
            color: var(--ess-text);
        }
        .dark .ess-wrap {
            --ess-surface: #18181b;
            --ess-surface-sub: rgba(255, 255, 255, 0.03);
            --ess-border: rgba(255, 255, 255, 0.09);
            --ess-text: #f8fafc;
            --ess-muted: #94a3b8;
            --ess-blue: #60a5fa;
            --ess-emerald: #34d399;
            --ess-amber: #fbbf24;
            --ess-rose: #fb7185;
        }
        .ess-card {
            background: var(--ess-surface);
            border: 1px solid var(--ess-border);
            border-radius: 14px;
            overflow: hidden;
        }
        .ess-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 12px;
        }
        .ess-kpi {
            background: var(--ess-surface);
            border: 1px solid var(--ess-border);
            border-radius: 12px;
            padding: 14px 16px;
        }
        .ess-kpi-label { font-size: 11.5px; font-weight: 500; color: var(--ess-muted); text-transform: uppercase; letter-spacing: .04em; }
        .ess-kpi-val { font-size: 21px; font-weight: 500; letter-spacing: -0.015em; margin-top: 6px; font-variant-numeric: tabular-nums; }
        .ess-kpi-sub { font-size: 12px; font-weight: 400; color: var(--ess-muted); margin-top: 4px; }
        .ess-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--ess-border);
            background: var(--ess-surface-sub);
        }
        .ess-tab {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            border: 1px solid transparent;
            color: var(--ess-muted);
            background: transparent;
            cursor: pointer;
            transition: all .15s ease;
        }
        .ess-tab:hover { color: var(--ess-text); background: var(--ess-surface); }
        .ess-tab.is-active {
            background: #2563eb;
            color: #ffffff;
        }
        .ess-tab-cnt {
            font-size: 11px;
            padding: 1px 6px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.2);
        }
        .ess-tab.is-active .ess-tab-cnt { background: rgba(255, 255, 255, 0.22); color: #fff; }
        .ess-table-wrap { overflow-x: auto; }
        .ess-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .ess-table th {
            text-align: left;
            padding: 11px 14px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--ess-muted);
            border-bottom: 1px solid var(--ess-border);
            background: var(--ess-surface-sub);
        }
        .ess-table td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--ess-border);
            vertical-align: middle;
        }
        .ess-table tr:last-child td { border-bottom: none; }
        .ess-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
        }
        .ess-badge-emerald { background: rgba(16, 185, 129, 0.14); color: var(--ess-emerald); }
        .ess-badge-amber { background: rgba(245, 158, 11, 0.14); color: var(--ess-amber); }
        .ess-badge-rose { background: rgba(244, 63, 94, 0.14); color: var(--ess-rose); }
        .ess-btn-sm {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid var(--ess-border);
            background: var(--ess-surface-sub);
            color: var(--ess-text);
            cursor: pointer;
            text-decoration: none;
        }
        .ess-btn-sm:hover { border-color: var(--ess-blue); color: var(--ess-blue); }
        .ess-btn-danger { color: var(--ess-rose); }
        .ess-btn-danger:hover { border-color: var(--ess-rose); color: var(--ess-rose); }
        .ess-empty { padding: 36px 20px; text-align: center; color: var(--ess-muted); font-size: 13px; }
        .ess-wrap { min-width: 0; max-width: 100%; }
        .ess-table-wrap { max-width: 100%; -webkit-overflow-scrolling: touch; }
        @media (max-width: 1024px) {
            .ess-kpi-val { font-size: 18.5px; }
        }
        @media (max-width: 640px) {
            .ess-kpi-grid { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
            .ess-kpi { padding: 12px 14px; }
            .ess-kpi-label { font-size: 10.5px; }
            .ess-kpi-val { font-size: 16.5px; overflow-wrap: anywhere; }
            .ess-kpi-sub { font-size: 11px; }
            .ess-tabs {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 6px;
                padding: 10px 12px;
                overflow-x: visible;
            }
            .ess-tab {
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
            .ess-table { font-size: 12px; }
            .ess-table th, .ess-table td { padding: 10px 11px; }
        }
    </style>

    <div class="ess-wrap">
        @if (! ($d['linked'] ?? false))
            <div class="ess-card" style="padding: 28px; text-align: center;">
                <div style="font-size: 16px; font-weight: 700; margin-bottom: 6px;">Akun Anda Belum Terhubung ke Data Karyawan</div>
                <p style="font-size: 13px; color: var(--ess-muted); max-width: 520px; margin: 0 auto 14px;">
                    Hubungi tim HRD untuk menautkan akun login <strong>{{ auth()->user()?->email }}</strong> ke profil Master Karyawan agar fitur pengajuan cuti, sakit/izin, lembur, absensi, dan slip gaji aktif.
                </p>
                @if (auth()->user()?->hasAnyRole(['super_admin', 'hrd']))
                    <a href="{{ url('/admin/karyawans') }}" class="ess-btn-sm" style="background:#2563eb;color:#fff;border-color:#2563eb;padding:8px 16px;">
                        Buka Master Karyawan &rarr;
                    </a>
                @endif
            </div>
        @else
            @php
                $ov = $d['overview'];
                $k = $ov['karyawan'];
                $lq = $ov['leave_quota'];
            @endphp

            {{-- 4 Personal KPI Summary Cards --}}
            <div class="ess-kpi-grid">
                <div class="ess-kpi">
                    <div class="ess-kpi-label">Sisa Cuti Tahunan {{ now()->year }}</div>
                    <div class="ess-kpi-val" style="color: var(--ess-blue);">{{ $lq['sisa'] }} <span style="font-size: 13px; font-weight: 600; color: var(--ess-muted);">/ {{ $lq['kuota'] }} hari</span></div>
                    <div class="ess-kpi-sub">Terpakai {{ $lq['digunakan'] }} hari · {{ $k->departemen?->nama_departemen ?? '-' }}</div>
                </div>

                <div class="ess-kpi">
                    <div class="ess-kpi-label">Kehadiran Periode Ini</div>
                    <div class="ess-kpi-val" style="color: var(--ess-emerald);">{{ $ov['days_present'] }} <span style="font-size: 13px; font-weight: 600; color: var(--ess-muted);">hari</span></div>
                    <div class="ess-kpi-sub">
                        {{ $ov['period_start'] }} – {{ $ov['period_end'] }}
                        @if ($ov['today_check_in']) · Masuk {{ $ov['today_check_in'] }} @endif
                    </div>
                </div>

                <div class="ess-kpi">
                    <div class="ess-kpi-label">Menunggu Approval HRD</div>
                    <div class="ess-kpi-val" style="color: {{ $ov['total_pending'] > 0 ? 'var(--ess-amber)' : 'var(--ess-text)' }};">{{ $ov['total_pending'] }} <span style="font-size: 13px; font-weight: 600; color: var(--ess-muted);">pengajuan</span></div>
                    <div class="ess-kpi-sub">Cuti {{ $ov['pending_cuti'] }} · Izin {{ $ov['pending_izin'] }} · Lembur {{ $ov['pending_lembur'] }} · Kasbon {{ $ov['pending_pinjaman'] }}</div>
                </div>

                <div class="ess-kpi">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <div class="ess-kpi-label">Slip Gaji Terakhir</div>
                        <button type="button" wire:click="toggleSalary" class="ess-btn-sm" style="padding:2px 8px;font-size:11px;">
                            {{ $this->showSalary ? 'Sembunyikan' : 'Tampilkan' }}
                        </button>
                    </div>
                    @if ($ov['latest_slip'])
                        <div class="ess-kpi-val" style="color: var(--ess-emerald);">
                            {{ $this->showSalary ? $fmtRp($ov['latest_slip']->gaji_bersih) : 'Rp •••••••' }}
                        </div>
                        <div class="ess-kpi-sub">Periode {{ $ov['latest_slip']->periode }} · {{ $ov['latest_slip']->status }}</div>
                    @else
                        <div class="ess-kpi-val" style="font-size: 16px; color: var(--ess-muted);">Belum tersedia</div>
                        <div class="ess-kpi-sub">Slip tampil setelah disetujui HRD</div>
                    @endif
                </div>
            </div>

            {{-- Main 6-Tab Workspace --}}
            <div class="ess-card">
                <div class="ess-tabs" role="tablist">
                    <button type="button" wire:click="setTab('cuti')" class="ess-tab {{ $this->activeTab === 'cuti' ? 'is-active' : '' }}">
                        <span>Cuti Saya</span><span class="ess-tab-cnt">{{ $d['cutis']->count() }}</span>
                    </button>
                    <button type="button" wire:click="setTab('izin')" class="ess-tab {{ $this->activeTab === 'izin' ? 'is-active' : '' }}">
                        <span>Izin &amp; Sakit</span><span class="ess-tab-cnt">{{ $d['izins']->count() }}</span>
                    </button>
                    <button type="button" wire:click="setTab('lembur')" class="ess-tab {{ $this->activeTab === 'lembur' ? 'is-active' : '' }}">
                        <span>Lembur Saya</span><span class="ess-tab-cnt">{{ $d['lemburs']->count() }}</span>
                    </button>
                    <button type="button" wire:click="setTab('pinjaman')" class="ess-tab {{ $this->activeTab === 'pinjaman' ? 'is-active' : '' }}">
                        <span>Kasbon / Pinjaman</span><span class="ess-tab-cnt">{{ $d['pinjamans']->count() }}</span>
                    </button>
                    <button type="button" wire:click="setTab('absensi')" class="ess-tab {{ $this->activeTab === 'absensi' ? 'is-active' : '' }}">
                        <span>Absensi Saya</span><span class="ess-tab-cnt">{{ count($d['absensi_logs']) }}</span>
                    </button>
                    <button type="button" wire:click="setTab('slip_gaji')" class="ess-tab {{ $this->activeTab === 'slip_gaji' ? 'is-active' : '' }}">
                        <span>Slip Gaji Saya</span><span class="ess-tab-cnt">{{ $d['slips']->count() }}</span>
                    </button>
                </div>

                @if ($this->activeTab === 'cuti')
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>Jenis Cuti</th>
                                    <th>Tanggal</th>
                                    <th>Durasi</th>
                                    <th>Keterangan</th>
                                    <th>Lampiran</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['cutis'] as $row)
                                    <tr>
                                        <td style="font-weight:600;">{{ $row->jenis_cuti }}</td>
                                        <td>{{ $row->tanggal_mulai?->format('d/m/Y') }} – {{ $row->tanggal_selesai?->format('d/m/Y') }}</td>
                                        <td>{{ $row->jumlah_hari }} hari</td>
                                        <td style="color: var(--ess-muted); max-width: 280px;">
                                            {{ $row->keterangan ?: '-' }}
                                            @if ($row->catatan_approval)
                                                <div style="font-size:11.5px;color:var(--ess-blue);margin-top:2px;">Catatan HRD: {{ $row->catatan_approval }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($row->lampiran)
                                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($row->lampiran) }}" target="_blank" class="ess-btn-sm">Lihat</a>
                                            @else
                                                <span style="color:var(--ess-muted);">-</span>
                                            @endif
                                        </td>
                                        <td><span class="ess-badge {{ $statusClass($row->status) }}">{{ $row->status ?: 'Pending' }}</span></td>
                                        <td style="text-align:right;">
                                            @if (($row->status ?: 'Pending') === 'Pending')
                                                <button type="button" wire:click="cancelRequest('cuti', {{ $row->id }})" wire:confirm="Batalkan pengajuan cuti ini?" class="ess-btn-sm ess-btn-danger">Batalkan</button>
                                            @else
                                                <span style="font-size:11.5px;color:var(--ess-muted);">{{ $row->approved_by ?: '-' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="ess-empty">Belum ada riwayat pengajuan cuti. Gunakan tombol <strong>Ajukan Cuti</strong> di kanan atas.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                @elseif ($this->activeTab === 'izin')
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>Jenis Izin / Sakit</th>
                                    <th>Tanggal</th>
                                    <th>Jam</th>
                                    <th>Keterangan</th>
                                    <th>Surat Dokter / Bukti</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['izins'] as $row)
                                    <tr>
                                        <td style="font-weight:600;">{{ \App\Models\Izin::JENIS_OPTIONS[$row->jenis_izin] ?? $row->jenis_izin }}</td>
                                        <td>{{ $row->tanggal_izin?->format('d/m/Y') }}</td>
                                        <td>{{ $row->jam_mulai ? ($row->jam_mulai . ($row->jam_selesai ? ' – ' . $row->jam_selesai : '')) : '-' }}</td>
                                        <td style="color: var(--ess-muted); max-width: 280px;">{{ $row->keterangan ?: '-' }}</td>
                                        <td>
                                            @if ($row->lampiran)
                                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($row->lampiran) }}" target="_blank" class="ess-btn-sm">Lihat Bukti</a>
                                            @else
                                                <span style="color:var(--ess-muted);">-</span>
                                            @endif
                                        </td>
                                        <td><span class="ess-badge {{ $statusClass($row->status) }}">{{ $row->status ?: 'Pending' }}</span></td>
                                        <td style="text-align:right;">
                                            @if (($row->status ?: 'Pending') === 'Pending')
                                                <button type="button" wire:click="cancelRequest('izin', {{ $row->id }})" wire:confirm="Batalkan pengajuan izin/sakit ini?" class="ess-btn-sm ess-btn-danger">Batalkan</button>
                                            @else
                                                <span style="font-size:11.5px;color:var(--ess-muted);">{{ $row->approved_by ?: '-' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="ess-empty">Belum ada riwayat pengajuan izin atau sakit.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                @elseif ($this->activeTab === 'lembur')
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Tanggal</th>
                                    <th>Jam Lembur</th>
                                    <th>Durasi</th>
                                    <th>Pekerjaan</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['lemburs'] as $row)
                                    <tr>
                                        <td style="font-weight:600;color:var(--ess-blue);">{{ $row->kode_lembur }}</td>
                                        <td>{{ $row->tanggal_lembur?->format('d/m/Y') }}</td>
                                        <td>{{ $row->jam_mulai }} – {{ $row->jam_selesai }}</td>
                                        <td style="font-weight:600;">{{ $row->durasi_lembur }} jam</td>
                                        <td style="color: var(--ess-muted);">{{ $row->keterangan ?: '-' }}</td>
                                        <td><span class="ess-badge {{ $statusClass($row->status) }}">{{ $row->status ?: 'Pending' }}</span></td>
                                        <td style="text-align:right;">
                                            @if (($row->status ?: 'Pending') === 'Pending')
                                                <button type="button" wire:click="cancelRequest('lembur', {{ $row->id }})" wire:confirm="Batalkan pengajuan lembur ini?" class="ess-btn-sm ess-btn-danger">Batalkan</button>
                                            @else
                                                <span style="font-size:11.5px;color:var(--ess-muted);">{{ $row->approved_by ?: '-' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="ess-empty">Belum ada riwayat pengajuan lembur.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                @elseif ($this->activeTab === 'pinjaman')
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>No. Bukti</th>
                                    <th>Tgl Pengajuan</th>
                                    <th style="text-align:right;">Nominal</th>
                                    <th style="text-align:right;">Cicilan / Bln</th>
                                    <th style="text-align:right;">Sisa Pinjaman</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['pinjamans'] as $row)
                                    <tr>
                                        <td style="font-weight:600;color:var(--ess-blue);">{{ $row->nomor_bukti }}</td>
                                        <td>{{ $row->tanggal_pengajuan?->format('d/m/Y') }}</td>
                                        <td style="text-align:right;font-weight:600;">{{ $fmtRp($row->nilai_pinjaman) }}</td>
                                        <td style="text-align:right;">{{ $fmtRp($row->cicilan_per_bulan) }} ({{ $row->jangka_waktu }}x)</td>
                                        <td style="text-align:right;font-weight:700;color:var(--ess-rose);">{{ $fmtRp($row->sisa_pinjaman) }}</td>
                                        <td><span class="ess-badge {{ $statusClass($row->status) }}">{{ $row->status ?: 'Pending' }}</span></td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <a href="{{ route('hrd.pinjaman.preview', $row) }}" target="_blank" class="ess-btn-sm">PDF</a>
                                            @if (($row->status ?: 'Pending') === 'Pending')
                                                <button type="button" wire:click="cancelRequest('pinjaman', {{ $row->id }})" wire:confirm="Batalkan pengajuan kasbon ini?" class="ess-btn-sm ess-btn-danger">Batalkan</button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="ess-empty">Belum ada riwayat pengajuan kasbon / pinjaman.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                @elseif ($this->activeTab === 'absensi')
                    <div style="padding:12px 16px;border-bottom:1px solid var(--ess-border);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                        <div style="font-size:12.5px;color:var(--ess-muted);">
                            Periode Cut-off: <strong style="color:var(--ess-text);">{{ $d['absensi_period'] }}</strong>
                        </div>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <select wire:model.live="absensiBulan" style="padding:5px 10px;border-radius:8px;border:1px solid var(--ess-border);background:var(--ess-surface);color:var(--ess-text);font-size:12.5px;">
                                @foreach (range(1, 12) as $m)
                                    <option value="{{ $m }}">{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                                @endforeach
                            </select>
                            <select wire:model.live="absensiTahun" style="padding:5px 10px;border-radius:8px;border:1px solid var(--ess-border);background:var(--ess-surface);color:var(--ess-text);font-size:12.5px;">
                                @foreach (range(now()->year - 1, now()->year + 1) as $y)
                                    <option value="{{ $y }}">{{ $y }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Jam Masuk (Tap Awal)</th>
                                    <th>Jam Pulang (Tap Akhir)</th>
                                    <th>Jumlah Scan</th>
                                    <th>Mesin Fingerprint</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['absensi_logs'] as $log)
                                    <tr>
                                        <td style="font-weight:600;">{{ $log['tanggal'] }}</td>
                                        <td style="color:var(--ess-emerald);font-weight:600;">{{ $log['masuk'] }}</td>
                                        <td style="color:var(--ess-blue);font-weight:600;">{{ $log['pulang'] }}</td>
                                        <td>{{ $log['scan_cnt'] }}x</td>
                                        <td style="color:var(--ess-muted);">{{ $log['mesin'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="ess-empty">Belum ada data log fingerprint pada periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                @else
                    <div style="padding:12px 16px;border-bottom:1px solid var(--ess-border);display:flex;align-items:center;justify-content:space-between;">
                        <span style="font-size:12.5px;color:var(--ess-muted);">Menampilkan slip gaji pribadi yang sudah disetujui / dibayarkan HRD.</span>
                        <button type="button" wire:click="toggleSalary" class="ess-btn-sm">
                            {{ $this->showSalary ? 'Sembunyikan Nominal' : 'Tampilkan Nominal' }}
                        </button>
                    </div>
                    <div class="ess-table-wrap">
                        <table class="ess-table">
                            <thead>
                                <tr>
                                    <th>Kode Slip</th>
                                    <th>Periode</th>
                                    <th>Tgl Bayar</th>
                                    <th style="text-align:right;">Pendapatan</th>
                                    <th style="text-align:right;">Potongan</th>
                                    <th style="text-align:right;">Take Home Pay</th>
                                    <th>Status</th>
                                    <th style="text-align:right;">PDF</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($d['slips'] as $slip)
                                    <tr>
                                        <td style="font-weight:600;color:var(--ess-blue);">{{ $slip->kode_slip }}</td>
                                        <td style="font-weight:600;">{{ $slip->periode }}</td>
                                        <td>{{ $slip->tanggal_pembayaran?->format('d/m/Y') ?: '-' }}</td>
                                        <td style="text-align:right;">{{ $this->showSalary ? $fmtRp($slip->total_pendapatan) : 'Rp •••••••' }}</td>
                                        <td style="text-align:right;color:var(--ess-rose);">{{ $this->showSalary ? $fmtRp($slip->total_potongan) : 'Rp •••••••' }}</td>
                                        <td style="text-align:right;font-weight:700;color:var(--ess-emerald);">{{ $this->showSalary ? $fmtRp($slip->gaji_bersih) : 'Rp •••••••' }}</td>
                                        <td><span class="ess-badge {{ $statusClass($slip->status) }}">{{ $slip->status }}</span></td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <a href="{{ route('hrd.slip-gaji.preview', $slip) }}" target="_blank" class="ess-btn-sm">Preview</a>
                                            <a href="{{ route('hrd.slip-gaji.download', $slip) }}" class="ess-btn-sm">Download</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="ess-empty">Belum ada slip gaji yang diterbitkan untuk akun Anda.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
