<x-filament-panels::page>
    @php
        $ctx = $this->dashboardContext;
        $ess = $ctx['ess'] ?? null;
        $k = $ctx['karyawan'] ?? null;
        $fmtRp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $accentColor = fn (string $a) => match ($a) {
            'emerald' => 'var(--ad-emerald)',
            'amber'   => 'var(--ad-amber)',
            'rose'    => 'var(--ad-rose)',
            'violet'  => 'var(--ad-violet)',
            default   => 'var(--ad-blue)',
        };
        $statusBadge = fn (?string $s) => match ($s) {
            'Approved', 'Paid' => 'ad-pill-emerald',
            'Rejected'         => 'ad-pill-rose',
            default            => 'ad-pill-amber',
        };
    @endphp

    <style>
        .ad-wrap {
            --ad-surface: #ffffff;
            --ad-surface-sub: #f8fafc;
            --ad-border: #e5e7eb;
            --ad-text: #0f172a;
            --ad-muted: #64748b;
            --ad-blue: #2563eb;
            --ad-emerald: #059669;
            --ad-amber: #d97706;
            --ad-rose: #e11d48;
            --ad-violet: #7c3aed;
            display: flex;
            flex-direction: column;
            gap: 16px;
            color: var(--ad-text);
        }
        .dark .ad-wrap {
            --ad-surface: #18181b;
            --ad-surface-sub: rgba(255, 255, 255, 0.03);
            --ad-border: rgba(255, 255, 255, 0.09);
            --ad-text: #f8fafc;
            --ad-muted: #94a3b8;
            --ad-blue: #60a5fa;
            --ad-emerald: #34d399;
            --ad-amber: #fbbf24;
            --ad-rose: #fb7185;
            --ad-violet: #a78bfa;
        }
        .ad-hero {
            background: var(--ad-surface);
            border: 1px solid var(--ad-border);
            border-radius: 14px;
            padding: 18px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }
        .ad-hero-title { font-size: 20px; font-weight: 800; letter-spacing: -0.01em; }
        .ad-hero-meta { font-size: 12.5px; color: var(--ad-muted); margin-top: 4px; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
        .ad-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            background: rgba(37, 99, 235, 0.12);
            color: var(--ad-blue);
        }
        .ad-pill-emerald { background: rgba(16, 185, 129, 0.14); color: var(--ad-emerald); }
        .ad-pill-amber { background: rgba(245, 158, 11, 0.14); color: var(--ad-amber); }
        .ad-pill-rose { background: rgba(244, 63, 94, 0.14); color: var(--ad-rose); }
        .ad-grid-4 {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
        }
        .ad-kpi {
            background: var(--ad-surface);
            border: 1px solid var(--ad-border);
            border-radius: 12px;
            padding: 14px 16px;
            text-decoration: none;
            color: inherit;
            display: block;
            transition: border-color .15s ease, transform .15s ease;
        }
        a.ad-kpi:hover { border-color: var(--ad-blue); transform: translateY(-1px); }
        .ad-kpi-label { font-size: 11.5px; font-weight: 500; color: var(--ad-muted); text-transform: uppercase; letter-spacing: .04em; }
        .ad-kpi-val { font-size: 21px; font-weight: 500; letter-spacing: -0.015em; margin-top: 6px; font-variant-numeric: tabular-nums; }
        .ad-kpi-sub { font-size: 12px; font-weight: 400; color: var(--ad-muted); margin-top: 4px; }
        .ad-chips { display: flex; flex-wrap: wrap; gap: 8px; }
        .ad-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 9px;
            border: 1px solid var(--ad-border);
            background: var(--ad-surface);
            color: var(--ad-text);
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            transition: all .15s ease;
        }
        .ad-chip:hover { border-color: var(--ad-blue); color: var(--ad-blue); }
        .ad-chip-primary { background: #2563eb; border-color: #2563eb; color: #ffffff; }
        .ad-chip-primary:hover { background: #1d4ed8; color: #ffffff; }
        .ad-2col {
            display: grid;
            grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
            gap: 14px;
        }
        @media (max-width: 960px) { .ad-2col { grid-template-columns: 1fr; } }
        .ad-card {
            background: var(--ad-surface);
            border: 1px solid var(--ad-border);
            border-radius: 14px;
            overflow: hidden;
        }
        .ad-card-head {
            padding: 13px 16px;
            border-bottom: 1px solid var(--ad-border);
            background: var(--ad-surface-sub);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 13.5px;
            font-weight: 700;
        }
        .ad-list-item {
            padding: 11px 16px;
            border-bottom: 1px solid var(--ad-border);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 12px;
            font-size: 13px;
        }
        .ad-list-item:last-child { border-bottom: none; }
        .ad-wrap { min-width: 0; max-width: 100%; }
        @media (max-width: 1024px) {
            .ad-hero-title { font-size: 18px; }
            .ad-kpi-val { font-size: 18.5px; }
        }
        @media (max-width: 640px) {
            .ad-hero { padding: 14px 15px; }
            .ad-hero-title { font-size: 15.5px; }
            .ad-hero-meta { font-size: 11.5px; }
            .ad-grid-4 { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
            .ad-kpi { padding: 12px 14px; }
            .ad-kpi-label { font-size: 10.5px; }
            .ad-kpi-val { font-size: 16.5px; overflow-wrap: anywhere; }
            .ad-kpi-sub { font-size: 11px; }
            .ad-chip { font-size: 11.5px; padding: 6px 10px; }
            .ad-card-head { padding: 11px 14px; flex-wrap: wrap; font-size: 12.5px; }
            .ad-list-item { padding: 10px 14px; font-size: 12px; }
        }
    </style>

    <div class="ad-wrap">
        {{-- LAPISAN 1: Personal Identity & Greeting Header (Unik untuk Setiap Karyawan) --}}
        <div class="ad-hero">
            <div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                    <span
                        class="ad-hero-title"
                        x-data="{
                            greeting: @js($ctx['greeting'] ?? 'Halo'),
                            timer: null,
                            syncGreeting() {
                                const h = new Date().getHours();
                                this.greeting = (h >= 4 && h < 11)
                                    ? 'Selamat Pagi'
                                    : (h >= 11 && h < 15)
                                        ? 'Selamat Siang'
                                        : (h >= 15 && h < 18)
                                            ? 'Selamat Sore'
                                            : 'Selamat Malam';
                            },
                            init() {
                                this.syncGreeting();
                                this.timer = setInterval(() => this.syncGreeting(), 60000);
                            },
                            destroy() {
                                if (this.timer) clearInterval(this.timer);
                            }
                        }"
                    ><span x-text="greeting">{{ $ctx['greeting'] ?? 'Halo' }}</span>, {{ $ctx['user_name'] ?? auth()->user()?->name }}</span>
                    <span class="ad-pill">{{ $ctx['role_label'] ?? 'Karyawan' }}</span>
                    @if ($ess && $ess['today_check_in'])
                        <span class="ad-pill ad-pill-emerald">● Hadir · Masuk {{ $ess['today_check_in'] }}</span>
                    @endif
                    @if ($ess && $ess['contract_days_left'] !== null && $ess['contract_days_left'] <= 30)
                        <span class="ad-pill ad-pill-rose">
                            {{ $ess['contract_days_left'] >= 0 ? "Kontrak tersisa {$ess['contract_days_left']} hari" : 'Masa kontrak berakhir' }}
                        </span>
                    @endif
                </div>
                <div class="ad-hero-meta">
                    @if ($k)
                        <span>NIP: <strong style="color:var(--ad-text);">{{ $k->nip ?: '-' }}</strong></span>
                        <span>·</span>
                        <span>{{ $k->jabatan ?: 'Staff' }} — {{ $k->departemen?->nama_departemen ?: 'PT TTC' }}</span>
                        @if ($k->shift)
                            <span>·</span>
                            <span>Shift: {{ $k->shift->nama }} ({{ substr((string) $k->shift->jam_masuk, 0, 5) }}–{{ substr((string) $k->shift->jam_pulang, 0, 5) }})</span>
                        @endif
                    @else
                        <span>{{ auth()->user()?->email }} · {{ now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H:i') }} WIB</span>
                    @endif
                </div>
            </div>
            <div>
                <a href="{{ \App\Filament\Admin\Pages\PanduanAlurKerjaPage::getUrl() }}" class="ad-chip">
                    Alur Kerja Divisi →
                </a>
            </div>
        </div>

        {{-- LAPISAN 2A: FULL EMPLOYEE SELF-SERVICE DASHBOARD (untuk role `karyawan` saja) --}}
        @if ($ctx['is_ess_only'] ?? false)
            @if ($ess)
                @php $lq = $ess['leave_quota']; @endphp
                <div class="ad-grid-4">
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'cuti']) }}" class="ad-kpi">
                        <div class="ad-kpi-label">Sisa Cuti Tahunan {{ now()->year }}</div>
                        <div class="ad-kpi-val" style="color:var(--ad-blue);">{{ $lq['sisa'] }} <span style="font-size:13px;font-weight:600;color:var(--ad-muted);">/ {{ $lq['kuota'] }} hari</span></div>
                        <div class="ad-kpi-sub">Terpakai {{ $lq['digunakan'] }} hari tahun ini</div>
                    </a>

                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'absensi']) }}" class="ad-kpi">
                        <div class="ad-kpi-label">Kehadiran Periode Ini</div>
                        <div class="ad-kpi-val" style="color:var(--ad-emerald);">{{ $ess['days_present'] }} <span style="font-size:13px;font-weight:600;color:var(--ad-muted);">hari</span></div>
                        <div class="ad-kpi-sub">{{ $ess['period_start'] }} – {{ $ess['period_end'] }}</div>
                    </a>

                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'cuti']) }}" class="ad-kpi">
                        <div class="ad-kpi-label">Pengajuan Pending HRD</div>
                        <div class="ad-kpi-val" style="color:{{ $ess['total_pending'] > 0 ? 'var(--ad-amber)' : 'var(--ad-text)' }};">{{ $ess['total_pending'] }} <span style="font-size:13px;font-weight:600;color:var(--ad-muted);">dok</span></div>
                        <div class="ad-kpi-sub">Cuti {{ $ess['pending_cuti'] }} · Izin {{ $ess['pending_izin'] }} · Lembur {{ $ess['pending_lembur'] }}</div>
                    </a>

                    <div class="ad-kpi">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                            <div class="ad-kpi-label">Slip Gaji Terakhir</div>
                            <button type="button" wire:click="toggleSalary" style="font-size:11px;font-weight:600;color:var(--ad-blue);background:transparent;border:none;cursor:pointer;">
                                {{ $this->showSalary ? 'Sembunyikan' : 'Tampilkan' }}
                            </button>
                        </div>
                        @if ($ess['latest_slip'])
                            <div class="ad-kpi-val" style="color:var(--ad-emerald);">
                                {{ $this->showSalary ? $fmtRp($ess['latest_slip']->gaji_bersih) : 'Rp •••••••' }}
                            </div>
                            <div class="ad-kpi-sub">
                                Periode {{ $ess['latest_slip']->periode }} ·
                                <a href="{{ route('hrd.slip-gaji.preview', $ess['latest_slip']) }}" target="_blank" style="color:var(--ad-blue);font-weight:600;">Download PDF</a>
                            </div>
                        @else
                            <div class="ad-kpi-val" style="font-size:16px;color:var(--ad-muted);">Belum ada slip</div>
                            <div class="ad-kpi-sub">Tampil setelah disetujui HRD</div>
                        @endif
                    </div>
                </div>

                {{-- Aksi Cepat 1-Klik ESS --}}
                <div class="ad-chips">
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'cuti']) }}" class="ad-chip">+ Ajukan Cuti</a>
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'izin']) }}" class="ad-chip">+ Lapor Sakit / Izin</a>
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'lembur']) }}" class="ad-chip">+ Ajukan Lembur</a>
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'pinjaman']) }}" class="ad-chip">+ Ajukan Kasbon</a>
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'absensi']) }}" class="ad-chip">Riwayat Absensi</a>
                    <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl(['tab' => 'slip_gaji']) }}" class="ad-chip">Arsip Slip Gaji</a>
                </div>

                <div class="ad-2col">
                    <div class="ad-card">
                        <div class="ad-card-head">
                            <span>Riwayat Pengajuan Terakhir Saya</span>
                            <a href="{{ \App\Filament\Admin\Pages\PortalKaryawanPage::getUrl() }}" style="font-size:12px;color:var(--ad-blue);text-decoration:none;">Lihat Semua &rarr;</a>
                        </div>
                        @forelse ($ess['recent_requests'] as $req)
                            <div class="ad-list-item">
                                <div>
                                    <div style="font-weight:600;">{{ $req['type_label'] }} <span style="font-weight:400;color:var(--ad-muted);">· {{ $req['detail'] }}</span></div>
                                    <div style="font-size:12px;color:var(--ad-muted);margin-top:2px;">{{ \Illuminate\Support\Str::limit($req['keterangan'], 75) }}</div>
                                </div>
                                <span class="ad-pill {{ $statusBadge($req['status']) }}">{{ $req['status'] }}</span>
                            </div>
                        @empty
                            <div style="padding:28px 16px;text-align:center;color:var(--ad-muted);font-size:13px;">
                                Belum ada pengajuan cuti, izin/sakit, lembur, atau kasbon.
                            </div>
                        @endforelse
                    </div>

                    <div class="ad-card">
                        <div class="ad-card-head">
                            <span>Info Pribadi &amp; Hari Libur Mendatang</span>
                        </div>
                        <div class="ad-list-item">
                            <span style="color:var(--ad-muted);">Sisa Kasbon Aktif</span>
                            <strong style="color:{{ $ess['sisa_kasbon'] > 0 ? 'var(--ad-rose)' : 'var(--ad-emerald)' }};">{{ $fmtRp($ess['sisa_kasbon']) }}</strong>
                        </div>
                        <div class="ad-list-item">
                            <span style="color:var(--ad-muted);">Status Kepegawaian</span>
                            <strong>{{ \App\Models\Karyawan::MASA_KONTRAK_SHORT[$k->masa_kontrak ?? ''] ?? ($k->status_pegawai ?: 'Aktif') }}</strong>
                        </div>
                        @forelse ($ess['upcoming_holidays'] as $hol)
                            <div class="ad-list-item">
                                <span style="font-weight:600;">{{ $hol['keterangan'] }}</span>
                                <span class="ad-pill">{{ $hol['tanggal'] }}</span>
                            </div>
                        @empty
                            <div class="ad-list-item" style="color:var(--ad-muted);">Belum ada jadwal hari libur mendatang.</div>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="ad-card" style="padding:24px;text-align:center;">
                    <div style="font-weight:700;font-size:15px;">Profil Karyawan Belum Ditautkan</div>
                    <p style="font-size:13px;color:var(--ad-muted);margin-top:6px;">Silakan hubungi HRD untuk menautkan akun <strong>{{ auth()->user()?->email }}</strong> ke data Master Karyawan.</p>
                </div>
            @endif

        {{-- LAPISAN 2B: ROLE-SPECIFIC DIVISION / EXECUTIVE WORKSPACE --}}
        @else
            @if (! empty($ctx['kpis']))
                <div class="ad-grid-4">
                    @foreach ($ctx['kpis'] as $kpi)
                        <a href="{{ $kpi['url'] ?? '#' }}" class="ad-kpi">
                            <div class="ad-kpi-label">{{ $kpi['label'] }}</div>
                            <div class="ad-kpi-val" style="color: {{ $accentColor($kpi['accent'] ?? 'blue') }};">{{ $kpi['value'] }}</div>
                            <div class="ad-kpi-sub">{{ $kpi['sub'] }}</div>
                        </a>
                    @endforeach
                </div>
            @endif

            @if (! empty($ctx['shortcuts']))
                <div class="ad-chips">
                    @foreach ($ctx['shortcuts'] as $sc)
                        <a href="{{ $sc['url'] }}" class="ad-chip">{{ $sc['label'] }} &rarr;</a>
                    @endforeach
                </div>
            @endif

            {{-- Widget Grafik & Monitoring Bawaan Sesuai Role --}}
            @php $visibleWidgets = $this->getVisibleWidgets(); @endphp
            @if (! empty($visibleWidgets))
                <x-filament-widgets::widgets
                    :columns="$this->getColumns()"
                    :data="['page' => static::class]"
                    :widgets="$visibleWidgets"
                />
            @endif
        @endif
    </div>
</x-filament-panels::page>
