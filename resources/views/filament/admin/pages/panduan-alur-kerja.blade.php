<x-filament-panels::page>
    @php
        $guide = $this->guideData;
        $divisions = $guide['divisions'];
        $current = $guide['current'];
        $chain = $guide['chain'];
        $userDivKey = $guide['userDivisionKey'];
    @endphp

    <style>
        .wk-wrap {
            --wk-bg: #ffffff;
            --wk-sub: #f8fafc;
            --wk-border: #e2e8f0;
            --wk-text: #0f172a;
            --wk-muted: #64748b;
            --wk-accent: #2563eb;
            --wk-accent-soft: rgba(37, 99, 235, 0.12);
            --wk-emerald: #059669;
            --wk-emerald-soft: rgba(16, 185, 129, 0.14);
            --wk-amber: #d97706;
            --wk-amber-soft: rgba(245, 158, 11, 0.14);
            display: flex;
            flex-direction: column;
            gap: 16px;
            color: var(--wk-text);
        }
        .dark .wk-wrap {
            --wk-bg: #18181b;
            --wk-sub: rgba(255, 255, 255, 0.03);
            --wk-border: rgba(255, 255, 255, 0.10);
            --wk-text: #f8fafc;
            --wk-muted: #94a3b8;
            --wk-accent: #60a5fa;
            --wk-accent-soft: rgba(59, 130, 246, 0.18);
            --wk-emerald: #34d399;
            --wk-emerald-soft: rgba(16, 185, 129, 0.18);
            --wk-amber: #fbbf24;
            --wk-amber-soft: rgba(245, 158, 11, 0.18);
        }
        .wk-card {
            background: var(--wk-bg);
            border: 1px solid var(--wk-border);
            border-radius: 14px;
            padding: 16px 18px;
        }
        .wk-hero {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .wk-title { font-size: 1.15rem; font-weight: 800; line-height: 1.3; }
        .wk-subtitle { font-size: 0.84rem; color: var(--wk-muted); margin-top: 4px; }
        .wk-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .wk-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid var(--wk-border);
            background: var(--wk-sub);
            color: var(--wk-text);
            cursor: pointer;
        }
        .wk-btn-primary {
            background: var(--wk-accent);
            border-color: var(--wk-accent);
            color: #ffffff;
        }
        .wk-chain-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }
        .wk-chain-item {
            background: var(--wk-sub);
            border: 1px solid var(--wk-border);
            border-radius: 10px;
            padding: 10px 12px;
            text-align: left;
            cursor: pointer;
            transition: border-color .15s ease;
        }
        .wk-chain-item.is-active {
            border-color: var(--wk-accent);
            background: var(--wk-accent-soft);
        }
        .wk-chain-num {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--wk-accent);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .wk-chain-div { font-size: 0.85rem; font-weight: 700; margin-top: 2px; }
        .wk-chain-doc { font-size: 0.74rem; color: var(--wk-muted); margin-top: 3px; line-height: 1.35; }
        .wk-tabs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
            gap: 8px;
        }
        .wk-tab-btn {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            padding: 9px 11px;
            border-radius: 10px;
            border: 1px solid var(--wk-border);
            background: var(--wk-sub);
            color: var(--wk-text);
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            text-align: left;
        }
        .wk-tab-btn.is-active {
            background: var(--wk-accent);
            border-color: var(--wk-accent);
            color: #ffffff;
        }
        .wk-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 700;
            background: var(--wk-accent-soft);
            color: var(--wk-accent);
        }
        .wk-badge-emerald { background: var(--wk-emerald-soft); color: var(--wk-emerald); }
        .wk-badge-amber { background: var(--wk-amber-soft); color: var(--wk-amber); }
        .wk-handoff-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }
        .wk-handoff-box {
            border-radius: 10px;
            padding: 11px 13px;
            background: var(--wk-sub);
            border: 1px solid var(--wk-border);
            font-size: 0.82rem;
            line-height: 1.45;
        }
        .wk-step-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 12px;
        }
        .wk-step {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 14px;
            border-radius: 12px;
            border: 1px solid var(--wk-border);
            background: var(--wk-sub);
        }
        .wk-step-left {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            flex: 1 1 300px;
            min-width: 0;
        }
        .wk-step-no {
            flex-shrink: 0;
            width: 30px;
            height: 30px;
            border-radius: 999px;
            background: var(--wk-accent);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.82rem;
            font-weight: 800;
        }
        .wk-step-title { font-size: 0.92rem; font-weight: 700; }
        .wk-step-menu { font-size: 0.75rem; font-weight: 600; color: var(--wk-accent); margin-top: 2px; }
        .wk-step-desc { font-size: 0.82rem; color: var(--wk-muted); margin-top: 5px; line-height: 1.45; }
        .wk-step-out { font-size: 0.76rem; color: var(--wk-emerald); font-weight: 600; margin-top: 5px; }
        .wk-rules-list {
            margin: 8px 0 0;
            padding-left: 18px;
            font-size: 0.82rem;
            color: var(--wk-text);
            line-height: 1.55;
        }
        @media print {
            .wk-no-print { display: none !important; }
            .wk-card { border-color: #cbd5e1; break-inside: avoid; }
        }
    </style>

    <div class="wk-wrap">
        {{-- Header & Quick Export --}}
        <div class="wk-card wk-hero">
            <div>
                <div class="wk-title">Panduan Alur Kerja ERP Per Divisi</div>
                <div class="wk-subtitle">
                    Divisi Anda saat ini:
                    <strong>{{ $guide['userDivisionName'] }}</strong>
                    — pilih tab divisi di bawah untuk melihat urutan kerja harian dan menu yang harus dibuka.
                </div>
            </div>
            <div class="wk-actions wk-no-print">
                <a href="{{ route('panduan.alur-kerja.pdf', ['divisi' => $current['key'], 'download' => 1]) }}"
                   class="wk-btn wk-btn-primary">
                    Download PDF Divisi Ini
                </a>
                <a href="{{ route('panduan.alur-kerja.pdf', ['divisi' => 'all', 'download' => 1]) }}"
                   class="wk-btn">
                    Download PDF Semua Divisi (Lengkap)
                </a>
                <button type="button" onclick="window.print()" class="wk-btn">
                    Cetak Halaman
                </button>
            </div>
        </div>

        {{-- Alur End-to-End Lintas Divisi --}}
        <div class="wk-card">
            <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px;">
                <span style="font-size:0.9rem; font-weight:700;">Alur Besar Sistem (End-to-End Lintas Divisi)</span>
                <span class="wk-badge">Klik tahap mana saja untuk membuka SOP divisinya</span>
            </div>
            <div class="wk-chain-grid">
                @foreach ($chain as $c)
                    <button type="button"
                            wire:click="selectDivision('{{ $c['role'] }}')"
                            class="wk-chain-item {{ $current['key'] === $c['role'] ? 'is-active' : '' }}">
                        <div class="wk-chain-num">Tahap {{ $c['step'] }}</div>
                        <div class="wk-chain-div">{{ $c['division'] }}</div>
                        <div class="wk-chain-doc">{{ $c['doc'] }}</div>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Pemilih Tab 11 Divisi --}}
        <div class="wk-card wk-no-print">
            <div style="font-size:0.82rem; font-weight:700; color:var(--wk-muted); margin-bottom:8px;">
                PILIH DIVISI / PERAN PENGGUNA
            </div>
            <div class="wk-tabs-grid">
                @foreach ($divisions as $key => $div)
                    <button type="button"
                            wire:click="selectDivision('{{ $key }}')"
                            class="wk-tab-btn {{ $current['key'] === $key ? 'is-active' : '' }}">
                        <span>{{ $div['short'] }}</span>
                        @if ($key === $userDivKey)
                            <span class="wk-badge wk-badge-emerald" style="{{ $current['key'] === $key ? 'background:rgba(255,255,255,0.25);color:#fff;' : '' }}">
                                Anda
                            </span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Detail Alur Kerja Divisi Terpilih --}}
        <div class="wk-card">
            <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px;">
                <div>
                    <div style="font-size:1.1rem; font-weight:800;">{{ $current['name'] }}</div>
                    <div style="font-size:0.84rem; color:var(--wk-muted); margin-top:4px; line-height:1.45;">
                        {{ $current['summary'] }}
                    </div>
                </div>
                <span class="wk-badge">{{ $current['role_badge'] }}</span>
            </div>

            <div class="wk-handoff-grid">
                <div class="wk-handoff-box">
                    <span class="wk-badge">Input Dari Divisi Sebelumnya</span>
                    <div style="margin-top:6px;">{{ $current['handoff_in'] }}</div>
                </div>
                <div class="wk-handoff-box">
                    <span class="wk-badge wk-badge-emerald">Output Ke Divisi Berikutnya</span>
                    <div style="margin-top:6px;">{{ $current['handoff_out'] }}</div>
                </div>
            </div>

            <div style="margin-top:16px; font-size:0.9rem; font-weight:700;">
                Urutan Langkah Kerja ({{ count($current['steps']) }} Langkah)
            </div>
            <div class="wk-step-list">
                @foreach ($current['steps'] as $step)
                    <div class="wk-step">
                        <div class="wk-step-left">
                            <div class="wk-step-no">{{ $step['no'] }}</div>
                            <div>
                                <div class="wk-step-title">{{ $step['title'] }}</div>
                                <div class="wk-step-menu">Menu: {{ $step['menu'] }}</div>
                                <div class="wk-step-desc">{{ $step['detail'] }}</div>
                                <div class="wk-step-out">Hasil: {{ $step['output'] }}</div>
                            </div>
                        </div>
                        @if (! empty($step['slug']))
                            <div class="wk-no-print">
                                <a href="{{ url('/admin/' . $step['slug']) }}" class="wk-btn">
                                    Buka Menu →
                                </a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if (! empty($current['rules']))
                <div style="margin-top:16px; padding:12px 14px; border-radius:10px; background:var(--wk-amber-soft);">
                    <span class="wk-badge wk-badge-amber">Aturan Penting Divisi Ini</span>
                    <ul class="wk-rules-list">
                        @foreach ($current['rules'] as $rule)
                            <li>{{ $rule }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
