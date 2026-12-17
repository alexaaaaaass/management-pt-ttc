<x-filament-panels::page>
    @php
        $data = $this->reportData;
        $fmt = fn ($val, $dec = 2) => 'Rp ' . number_format((float) $val, $dec, ',', '.');
        $fmt0 = fn ($val) => 'Rp ' . number_format((float) $val, 0, ',', '.');
        $openDocsCount = count($data['open_invoices']) + count($data['open_po_billings']) + count($data['open_employee_loans'] ?? []);
    @endphp

    @include('filament.admin.partials.finance-report-styles')

    <div class="fr-page">
        @include('filament.admin.partials.finance-report-tabs')

        {{-- Compact Cut-Off & Tab Control Bar --}}
        <div class="fr-bar">
            <div class="fr-bar-group">
                <span class="fr-bar-label">Posisi per Tanggal</span>
                <input type="date" wire:model.live="asOfDate" class="fr-input" />
            </div>

            <div class="fr-bar-group">
                <button type="button" wire:click="setPresetDate('today')" class="fr-chip-btn">Hari Ini</button>
                <button type="button" wire:click="setPresetDate('end_of_month')" class="fr-chip-btn">Akhir Bulan Ini</button>
                <button type="button" wire:click="setPresetDate('last_month')" class="fr-chip-btn">Akhir Bulan Lalu</button>
                <button type="button" wire:click="setPresetDate('end_of_year')" class="fr-chip-btn">Akhir Tahun 2026</button>
            </div>
        </div>

        {{-- 4 Executive KPI Cards --}}
        <div class="fr-kpi-grid">
            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-rose);"></span>
                        <span class="fr-kpi-label">Pinjaman Pihak Berelasi</span>
                    </div>
                    <span class="fr-pill fr-p-rose">{{ count($data['pinjaman_ledger_rows']) }} tx</span>
                </div>
                <div class="fr-kpi-val" style="color: {{ (float) $data['total_pinjaman'] > 0 ? 'var(--fr-rose)' : 'var(--fr-text)' }};">
                    {{ $fmt($data['total_pinjaman']) }}
                </div>
                <div class="fr-kpi-sub">Pinjaman PT Indigama / relasi non-kas (Akun 201.105 / 202.xxx)</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-amber);"></span>
                        <span class="fr-kpi-label">Total Kewajiban Ledger</span>
                    </div>
                    <span class="fr-pill fr-p-amber">{{ count($data['hutang_ops_items']) }} akun</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-amber);">{{ $fmt($data['total_kewajiban_ledger']) }}</div>
                <div class="fr-kpi-sub">Pinjaman + utang usaha/operasional ({{ $fmt0($data['total_hutang_ops']) }})</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-emerald);"></span>
                        <span class="fr-kpi-label">Total Piutang Ledger</span>
                    </div>
                    <span class="fr-pill fr-p-emerald">{{ count($data['piutang_items']) }} akun</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-emerald);">{{ $fmt($data['total_piutang_ledger']) }}</div>
                <div class="fr-kpi-sub">Piutang usaha (101.2xx) &amp; kasbon karyawan (602.101)</div>
            </div>

            <div class="fr-kpi">
                <div class="fr-kpi-top">
                    <div class="fr-kpi-head">
                        <span class="fr-dot" style="background: var(--fr-blue);"></span>
                        <span class="fr-kpi-label">Tagihan Belum Lunas (AR)</span>
                    </div>
                    <span class="fr-pill fr-p-blue">{{ $openDocsCount }} dok</span>
                </div>
                <div class="fr-kpi-val" style="color: var(--fr-blue);">{{ $fmt0($data['total_open_invoice_ar']) }}</div>
                <div class="fr-kpi-sub">{{ count($data['open_invoices']) }} Invoice AR · {{ count($data['open_po_billings']) }} Tagihan AP ({{ $fmt0($data['total_open_po_ap']) }})</div>
            </div>
        </div>

        {{-- Subtle Audit Alert (only when anomalies exist) --}}
        @if (! empty($data['anomalies']))
            <div class="fr-alert fr-alert-amber">
                <div style="font-weight: 600; margin-bottom: 4px;">Catatan Audit — Akun Hutang Bersaldo Minus ({{ count($data['anomalies']) }} akun)</div>
                <ul style="margin: 0 0 0 18px; padding: 0;">
                    @foreach ($data['anomalies'] as $an)
                        <li><strong>{{ $an['kode_akun'] }} {{ $an['nama_akun'] }}</strong> ({{ $fmt($an['saldo']) }}): {{ $an['pesan'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Focused 4-Tab Workspace Card --}}
        <div class="fr-card">
            <div class="fr-card-head">
                <div class="fr-seg" role="tablist">
                    <button type="button" wire:click="setTab('hutang_ops')" class="fr-seg-btn {{ $this->activeTab === 'hutang_ops' ? 'is-active' : '' }}">
                        <span>Utang Usaha &amp; Operasional</span>
                        <span class="fr-seg-count">{{ count($data['hutang_ops_items']) }}</span>
                    </button>
                    <button type="button" wire:click="setTab('monitoring')" class="fr-seg-btn {{ $this->activeTab === 'monitoring' ? 'is-active' : '' }}">
                        <span>Tagihan AR / AP</span>
                        <span class="fr-seg-count">{{ $openDocsCount }}</span>
                    </button>
                    <button type="button" wire:click="setTab('piutang')" class="fr-seg-btn {{ $this->activeTab === 'piutang' ? 'is-active' : '' }}">
                        <span>Piutang Buku Besar</span>
                        <span class="fr-seg-count">{{ count($data['piutang_items']) }}</span>
                    </button>
                    <button type="button" wire:click="setTab('pinjaman')" class="fr-seg-btn {{ $this->activeTab === 'pinjaman' ? 'is-active' : '' }}">
                        <span>Pinjaman Relasi</span>
                        <span class="fr-seg-count">{{ count($data['pinjaman_items']) }}</span>
                    </button>
                </div>

                @if ($this->activeTab === 'monitoring')
                    <div class="fr-bar-group fr-hide-print">
                        <a href="{{ url('/admin/invoices') }}" class="fr-chip-btn">Modul Invoices</a>
                        <a href="{{ url('/admin/po-billings') }}" class="fr-chip-btn">Modul PO Billing</a>
                    </div>
                @elseif ($this->activeTab === 'hutang_ops')
                    <span class="fr-pill fr-p-amber">Netto: {{ $fmt($data['total_hutang_ops']) }}</span>
                @elseif ($this->activeTab === 'piutang')
                    <span class="fr-pill fr-p-emerald">Total: {{ $fmt($data['total_piutang_ledger']) }}</span>
                @else
                    <span class="fr-pill fr-p-rose">Sisa: {{ $fmt($data['total_pinjaman']) }}</span>
                @endif
            </div>

            {{-- TAB 1: UTANG USAHA & OPERASIONAL --}}
            @if ($this->activeTab === 'hutang_ops')
                <div class="fr-table-wrap">
                    <table class="fr-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Kode COA</th>
                                <th style="text-align: left;">Nama Akun Kewajiban</th>
                                <th style="text-align: left;">Kategori</th>
                                <th style="text-align: center;">Mutasi</th>
                                <th style="text-align: right;">Hutang Timbul</th>
                                <th style="text-align: right;">Pembayaran</th>
                                <th style="text-align: right;">Saldo Akhir</th>
                                <th style="text-align: right;" class="fr-hide-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data['hutang_ops_items'] as $item)
                                <tr>
                                    <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                    <td style="font-weight: 600;">{{ $item['nama_akun'] }}</td>
                                    <td class="fr-t-muted">{{ $item['kategori'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $item['tx_count'] }}x</td>
                                    <td style="text-align: right;">{{ $fmt($item['total_hutang']) }}</td>
                                    <td style="text-align: right;" class="{{ $item['total_bayar'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $fmt($item['total_bayar']) }}</td>
                                    <td style="text-align: right;" class="{{ $item['is_anomaly'] ? 'fr-t-rose' : 'fr-t-amber' }}">
                                        {{ $fmt($item['sisa_hutang']) }}
                                        @if ($item['is_anomaly']) <span class="fr-pill fr-p-rose" style="margin-left: 4px;">Minus</span> @endif
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;" class="fr-hide-print">
                                        <a href="{{ url('/admin/coa-ledgers?coa_id=' . $item['coa_id']) }}" class="fr-act-link">Buku Besar &rarr;</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="fr-empty">Tidak ada saldo utang usaha / operasional pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

            {{-- TAB 2: MONITORING TAGIHAN AR / AP --}}
            @elseif ($this->activeTab === 'monitoring')
                <div class="fr-table-wrap">
                    <table class="fr-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Jenis</th>
                                <th style="text-align: left;">No. Dokumen</th>
                                <th style="text-align: left;">Customer / Supplier</th>
                                <th style="text-align: center;">Tgl Dokumen</th>
                                <th style="text-align: center;">Jatuh Tempo</th>
                                <th style="text-align: right;">Total Tagihan</th>
                                <th style="text-align: right;">Terbayar</th>
                                <th style="text-align: right;">Sisa Tagihan</th>
                                <th style="text-align: center;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data['open_invoices'] as $inv)
                                <tr>
                                    <td><span class="fr-pill fr-p-blue">Piutang AR</span></td>
                                    <td class="fr-t-blue">{{ $inv['kode_invoice'] }}</td>
                                    <td style="font-weight: 600;">{{ $inv['customer'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $inv['tanggal_invoice'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $inv['tanggal_jatuh_tempo'] }}</td>
                                    <td style="text-align: right;">{{ $fmt0($inv['grand_total']) }}</td>
                                    <td style="text-align: right;" class="{{ $inv['total_payment'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $fmt0($inv['total_payment']) }}</td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt0($inv['sisa_tagihan']) }}</td>
                                    <td style="text-align: center;">
                                        <span class="fr-pill {{ $inv['status'] === 'Partial' ? 'fr-p-amber' : 'fr-p-rose' }}">{{ $inv['status'] }}</span>
                                    </td>
                                </tr>
                            @endforeach

                            @foreach ($data['open_po_billings'] as $bill)
                                <tr>
                                    <td>
                                        @if (($bill['source_type'] ?? 'PO_LPB') === 'SUBCOUNT_IN')
                                            <span class="fr-pill fr-p-amber">Subcount AP</span>
                                        @elseif (($bill['source_type'] ?? 'PO_LPB') === 'VENDOR_JASA')
                                            <span class="fr-pill fr-p-violet">Vendor Jasa AP</span>
                                        @else
                                            <span class="fr-pill fr-p-rose">Hutang AP</span>
                                        @endif
                                    </td>
                                    <td class="fr-t-rose">{{ $bill['kode_tagihan'] }}</td>
                                    <td style="font-weight: 600;">{{ $bill['supplier'] }} <span class="fr-t-muted">({{ $bill['ref_label'] ?? ('PO: ' . ($bill['no_po'] ?? '-')) }})</span></td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $bill['tanggal_transaksi'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $bill['tanggal_jatuh_tempo'] }}</td>
                                    <td style="text-align: right;">{{ $fmt0($bill['grand_total']) }}</td>
                                    <td style="text-align: right;" class="{{ $bill['total_payment'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $fmt0($bill['total_payment']) }}</td>
                                    <td style="text-align: right;" class="fr-t-rose">{{ $fmt0($bill['sisa_tagihan']) }}</td>
                                    <td style="text-align: center;"><span class="fr-pill fr-p-rose">{{ $bill['status'] }}</span></td>
                                </tr>
                            @endforeach

                            @foreach ($data['open_employee_loans'] ?? [] as $loan)
                                <tr>
                                    <td><span class="fr-pill fr-p-violet">Kasbon HRD</span></td>
                                    <td class="fr-t-violet">{{ $loan['nomor_bukti'] }}</td>
                                    <td style="font-weight: 600;">{{ $loan['karyawan'] }} <span class="fr-t-muted">({{ $fmt0($loan['cicilan']) }}/bln)</span></td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $loan['tanggal'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">Potong Gaji</td>
                                    <td style="text-align: right;">{{ $fmt0($loan['nilai_pinjaman']) }}</td>
                                    <td style="text-align: right;" class="{{ $loan['total_terbayar'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $fmt0($loan['total_terbayar']) }}</td>
                                    <td style="text-align: right;" class="fr-t-violet">{{ $fmt0($loan['sisa_pinjaman']) }}</td>
                                    <td style="text-align: center;">
                                        <span class="fr-pill {{ $loan['is_disbursed'] ? 'fr-p-emerald' : 'fr-p-amber' }}">
                                            {{ $loan['is_disbursed'] ? 'Cair' : 'Belum Cair' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach

                            @if ($openDocsCount === 0)
                                <tr><td colspan="9" class="fr-empty">Seluruh Invoice AR, Tagihan Supplier/Vendor, dan Kasbon Karyawan sudah lunas.</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>

            {{-- TAB 3: PIUTANG BUKU BESAR --}}
            @elseif ($this->activeTab === 'piutang')
                <div class="fr-table-wrap">
                    <table class="fr-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Kode COA</th>
                                <th style="text-align: left;">Nama Akun Piutang</th>
                                <th style="text-align: left;">Kategori</th>
                                <th style="text-align: center;">Mutasi</th>
                                <th style="text-align: right;">Piutang Baru</th>
                                <th style="text-align: right;">Pelunasan</th>
                                <th style="text-align: right;">Sisa Piutang</th>
                                <th style="text-align: right;" class="fr-hide-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data['piutang_items'] as $item)
                                <tr>
                                    <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                    <td style="font-weight: 600;">{{ $item['nama_akun'] }}</td>
                                    <td class="fr-t-muted">{{ $item['kategori'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $item['tx_count'] }}x</td>
                                    <td style="text-align: right;" class="fr-t-blue">{{ $fmt($item['total_piutang']) }}</td>
                                    <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($item['total_lunas']) }}</td>
                                    <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($item['sisa_piutang']) }}</td>
                                    <td style="text-align: right; white-space: nowrap;" class="fr-hide-print">
                                        <a href="{{ url('/admin/coa-ledgers?coa_id=' . $item['coa_id']) }}" class="fr-act-link">Buku Besar &rarr;</a>
                                        <a href="{{ route('finance.report.general-ledger.preview', ['start_date' => '2025-01-01', 'end_date' => $this->asOfDate, 'coa_id' => $item['coa_id']]) }}" target="_blank" class="fr-act-link">PDF</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="fr-empty">Belum ada saldo piutang di Buku Besar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if (! empty($data['piutang_ledger_rows']))
                    <div class="fr-card-head" style="border-top: 1px solid var(--fr-border);">
                        <div class="fr-card-title" style="font-size: 13px;">Histori Mutasi Piutang ({{ count($data['piutang_ledger_rows']) }} baris)</div>
                    </div>
                    <div class="fr-table-wrap">
                        <table class="fr-table">
                            <thead>
                                <tr>
                                    <th style="text-align: center; width: 44px;">No</th>
                                    <th style="text-align: center;">Tanggal</th>
                                    <th style="text-align: left;">Referensi</th>
                                    <th style="text-align: left;">Akun COA</th>
                                    <th style="text-align: left;">Keterangan</th>
                                    <th style="text-align: right;">Piutang Baru</th>
                                    <th style="text-align: right;">Pelunasan</th>
                                    <th style="text-align: right;">Saldo Berjalan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($data['piutang_ledger_rows'] as $i => $row)
                                    <tr>
                                        <td style="text-align: center;" class="fr-t-muted">{{ $i + 1 }}</td>
                                        <td style="text-align: center;" class="fr-t-muted">{{ $row['tanggal'] }}</td>
                                        <td class="fr-t-blue">{{ $row['reference_no'] }}</td>
                                        <td><span class="fr-code">{{ $row['kode_akun'] }}</span> <span style="margin-left: 4px;">{{ $row['nama_akun'] }}</span></td>
                                        <td style="color: var(--fr-text-secondary);">{{ $row['remarks'] }}</td>
                                        <td style="text-align: right;" class="{{ $row['tambah_piutang'] > 0 ? 'fr-t-blue' : 'fr-t-muted' }}">{{ $row['tambah_piutang'] > 0 ? $fmt($row['tambah_piutang']) : '—' }}</td>
                                        <td style="text-align: right;" class="{{ $row['lunas_piutang'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $row['lunas_piutang'] > 0 ? $fmt($row['lunas_piutang']) : '—' }}</td>
                                        <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($row['saldo_berjalan']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

            {{-- TAB 4: PINJAMAN PIHAK BERELASI --}}
            @else
                <div style="padding: 14px 18px 0;">
                    <div class="fr-alert fr-alert-blue">
                        <strong>Alur pencatatan pinjaman relasi:</strong> Talangan non-kas dicatat di <em>Jurnal Memorial</em> (Debit Aset/Biaya ↔ Kredit <em>201.105 Pinjaman / Hutang ke PT Indigama</em>), sedangkan pelunasan cicilan dicatat di <em>Transaksi Bank (Bank Keluar)</em> dengan akun lawan <em>201.105</em>.
                    </div>
                </div>

                <div class="fr-table-wrap" style="margin-top: 12px;">
                    <table class="fr-table">
                        <thead>
                            <tr>
                                <th style="text-align: left;">Kode COA</th>
                                <th style="text-align: left;">Nama Akun Pinjaman</th>
                                <th style="text-align: center;">Mutasi</th>
                                <th style="text-align: right;">Total Pinjaman</th>
                                <th style="text-align: right;">Cicilan Dibayar</th>
                                <th style="text-align: right;">Sisa Pinjaman</th>
                                <th style="text-align: right;" class="fr-hide-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($data['pinjaman_items'] as $item)
                                <tr>
                                    <td><span class="fr-code">{{ $item['kode_akun'] }}</span></td>
                                    <td style="font-weight: 600;">{{ $item['nama_akun'] }}</td>
                                    <td style="text-align: center;" class="fr-t-muted">{{ $item['tx_count'] }}x</td>
                                    <td style="text-align: right;" class="fr-t-rose">{{ $fmt($item['total_pinjam']) }}</td>
                                    <td style="text-align: right;" class="fr-t-emerald">{{ $fmt($item['total_bayar']) }}</td>
                                    <td style="text-align: right;" class="fr-t-rose">{{ $fmt($item['sisa_hutang']) }}</td>
                                    <td style="text-align: right; white-space: nowrap;" class="fr-hide-print">
                                        <a href="{{ url('/admin/coa-ledgers?coa_id=' . $item['coa_id']) }}" class="fr-act-link">Buku Besar &rarr;</a>
                                        <a href="{{ route('finance.report.general-ledger.preview', ['start_date' => '2025-01-01', 'end_date' => $this->asOfDate, 'coa_id' => $item['coa_id']]) }}" target="_blank" class="fr-act-link">PDF</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="fr-empty">Belum ada mutasi pinjaman pihak berelasi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if (! empty($data['pinjaman_ledger_rows']))
                    <div class="fr-card-head" style="border-top: 1px solid var(--fr-border);">
                        <div class="fr-card-title" style="font-size: 13px;">Histori Transaksi Pinjaman ({{ count($data['pinjaman_ledger_rows']) }} baris)</div>
                    </div>
                    <div class="fr-table-wrap">
                        <table class="fr-table">
                            <thead>
                                <tr>
                                    <th style="text-align: center; width: 44px;">No</th>
                                    <th style="text-align: center;">Tanggal</th>
                                    <th style="text-align: left;">Referensi</th>
                                    <th style="text-align: center;">Sumber</th>
                                    <th style="text-align: left;">Uraian</th>
                                    <th style="text-align: right;">Pinjaman Masuk</th>
                                    <th style="text-align: right;">Cicilan</th>
                                    <th style="text-align: right;">Sisa Saldo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($data['pinjaman_ledger_rows'] as $i => $row)
                                    @php
                                        $loanSrcPill = match ($row['ref_type'] ?? '') {
                                            'TRANS_BANK_MASUK', 'TRANS_KAS_MASUK', 'INV_PAYMENT' => 'fr-p-emerald',
                                            'TRANS_BANK_KELUAR', 'PO_BILLING', 'PO_BILL_PAY'     => 'fr-p-rose',
                                            'TRANS_KAS_KELUAR', 'OPERASIONAL_PAY'                => 'fr-p-amber',
                                            default                                              => 'fr-p-violet',
                                        };
                                    @endphp
                                    <tr>
                                        <td style="text-align: center;" class="fr-t-muted">{{ $i + 1 }}</td>
                                        <td style="text-align: center;" class="fr-t-muted">{{ $row['tanggal'] }}</td>
                                        <td class="fr-t-blue">{{ $row['reference_no'] }}</td>
                                        <td style="text-align: center;"><span class="fr-pill {{ $loanSrcPill }}">{{ $row['ref_label'] }}</span></td>
                                        <td style="color: var(--fr-text-secondary);">{{ $row['remarks'] }}</td>
                                        <td style="text-align: right;" class="{{ $row['tambah_hutang'] > 0 ? 'fr-t-rose' : 'fr-t-muted' }}">{{ $row['tambah_hutang'] > 0 ? $fmt($row['tambah_hutang']) : '—' }}</td>
                                        <td style="text-align: right;" class="{{ $row['bayar_hutang'] > 0 ? 'fr-t-emerald' : 'fr-t-muted' }}">{{ $row['bayar_hutang'] > 0 ? $fmt($row['bayar_hutang']) : '—' }}</td>
                                        <td style="text-align: right;" class="fr-t-rose">{{ $fmt($row['saldo_berjalan']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="5" style="color: var(--fr-text-secondary);">Total Pinjaman Relasi</td>
                                    <td style="text-align: right;" class="fr-t-rose">{{ $fmt(collect($data['pinjaman_ledger_rows'])->sum('tambah_hutang')) }}</td>
                                    <td style="text-align: right;" class="fr-t-emerald">{{ $fmt(collect($data['pinjaman_ledger_rows'])->sum('bayar_hutang')) }}</td>
                                    <td style="text-align: right;" class="fr-t-rose">{{ $fmt($data['total_pinjaman']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            @endif
        </div>

        @include('filament.admin.partials.finance-bank-balances-card', ['bankSummary' => $data['cash_bank_summary'] ?? null])
    </div>
</x-filament-panels::page>
