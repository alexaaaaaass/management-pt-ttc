<x-filament::page>

@php
    $invoice = (isset($this) && isset($this->record)) ? $this->record : ($record ?? $invoice);
    $invoice->loadMissing([
        'items',
        'customer',
        'creator',
        'approver',
        'logs.user',
        'salesOrder.customer',
        'salesOrder.itemable',
        'suratJalan.salesOrder.customer',
        'suratJalan.salesOrder.itemable',
        'suratJalan.spk',
        'payments.metodeBayar',
        'payments.coa',
        'payments.karyawan',
        'payments.creator',
    ]);

    $auditTimeline = $invoice->buildAuditTimeline();
    $tzWib = config('app.timezone', 'Asia/Jakarta') ?: 'Asia/Jakarta';
    $issuedAtLabel = $invoice->created_at
        ? \Carbon\Carbon::parse($invoice->created_at)->timezone($tzWib)->locale('id')->translatedFormat('d M Y · H:i') . ' WIB'
        : ($invoice->tanggal_invoice ? \Carbon\Carbon::parse($invoice->tanggal_invoice)->locale('id')->translatedFormat('d M Y') : '-');
    $approvedAtLabel = $invoice->approved_at
        ? \Carbon\Carbon::parse($invoice->approved_at)->timezone($tzWib)->locale('id')->translatedFormat('d M Y · H:i') . ' WIB'
        : null;

    $sj = $invoice->suratJalan;
    $so = $invoice->salesOrder ?? $sj?->salesOrder;

    $totalPaid = (float) (
        $invoice->total_payment > 0
            ? $invoice->total_payment
            : (($invoice->uang_muka ?? 0) + ($invoice->payments->where('status', 'SUCCESS')->sum('nominal_bayar') ?? 0))
    );

    $spk = $sj?->spk;
    $customer = $invoice->customer ?? $so?->customer;

    $diskonNominal = (($invoice->subtotal ?? 0) * ($invoice->diskon ?? 0)) / 100;
    $ppnNominal = (($invoice->subtotal ?? 0) * ($invoice->ppn ?? 0)) / 100;
@endphp

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- LEFT COLUMN --}}
    <div class="lg:col-span-2 space-y-6">

        {{-- HEADER SECTION --}}
        <x-filament::section>
            <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-6">
                {{-- Info Utama --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 class="text-lg sm:text-2xl md:text-3xl font-bold tracking-tight text-gray-900 dark:text-white">
                            Invoice {{ $invoice->kode_invoice }}
                        </h1>
                        <x-filament::badge
                            :color="match($invoice->status){
                                'Paid' => 'success',
                                'Partial' => 'warning',
                                'Unpaid' => 'danger',
                                'Cancelled' => 'gray',
                                default => 'gray',
                            }"
                            size="md"
                        >
                            {{ strtoupper($invoice->status ?? 'DRAFT') }}
                        </x-filament::badge>
                        <x-filament::badge
                            :color="$invoice->is_approved ? 'success' : 'gray'"
                            size="md"
                        >
                            {{ $invoice->is_approved ? 'APPROVED' : 'MENUNGGU APPROVAL' }}
                        </x-filament::badge>
                    </div>

                    <p class="text-gray-500">
                        Detail Informasi Tagihan & Transaksi
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 sm:gap-6 mt-6">
                <div>
                    <p class="text-sm text-gray-500">No Invoice</p>
                    <p class="font-bold">{{ $invoice->kode_invoice }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">No Surat Jalan</p>
                    <p class="font-bold">{{ $sj?->kode_surat_jalan ?? '-' }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Tanggal Invoice</p>
                    <p class="font-bold">
                        {{ \Carbon\Carbon::parse($invoice->tanggal_invoice)->format('d/m/Y') }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">No SPK</p>
                    <p class="font-bold">{{ $spk?->no_spk ?? '-' }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Jatuh Tempo</p>
                    <p class="font-bold">
                        {{ \Carbon\Carbon::parse($invoice->tanggal_jatuh_tempo)->format('d/m/Y') }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">No Sales Order</p>
                    <p class="font-bold">{{ $so?->no_sales_order ?? '-' }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Diterbitkan Oleh</p>
                    <p class="font-semibold text-gray-900 dark:text-white">{{ $invoice->issuer_name }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 tabular-nums">{{ $issuedAtLabel }}</p>
                </div>

                <div class="sm:col-span-2">
                    <p class="text-sm text-gray-500">Approval Invoice</p>
                    @if ($invoice->is_approved)
                        <p class="font-semibold text-emerald-700 dark:text-emerald-400">
                            Disetujui oleh {{ $invoice->approver?->name ?: 'Direktur / Super Admin' }}
                        </p>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 tabular-nums">
                            {{ $approvedAtLabel }}@if($invoice->approval_note) · {{ $invoice->approval_note }}@endif
                        </p>
                    @else
                        <p class="font-medium text-gray-600 dark:text-gray-300">Menunggu Approval Direktur / Super Admin</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Soft approval — cetak PDF & pembayaran tetap dapat berjalan</p>
                    @endif
                </div>
            </div>
        </x-filament::section>

        {{-- CUSTOMER & TUJUAN --}}
        <x-filament::section>
            <h2 class="text-base sm:text-xl font-bold mb-5">
                Customer & Tujuan
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6">
                <div>
                    <p class="text-sm text-gray-500">Nama Customer</p>
                    <p class="font-bold">{{ $customer?->nama_customer ?? '-' }}</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Alamat Tujuan</p>
                    <p class="font-bold">{{ $sj?->alamat_tujuan ?? '-' }}</p>
                </div>
            </div>
        </x-filament::section>

        {{-- ITEM --}}
        <x-filament::section>
            <h2 class="text-base sm:text-xl font-bold mb-5">
                Rincian Item Barang
            </h2>

            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left py-3">Nama Barang</th>
                            <th class="text-center py-3">Qty</th>
                            <th class="text-right py-3">Harga Satuan</th>
                            <th class="text-right py-3">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @if($invoice->items && $invoice->items->isNotEmpty())
                            @foreach($invoice->items as $it)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-3 font-semibold">
                                        <div>{{ $it->item ?: '-' }}</div>
                                        <div class="text-xs text-gray-500 font-normal">
                                            {{ implode(' • ', array_filter([$it->jenis, $it->komponen, $it->kertas, $it->finishing], fn ($v) => $v && $v !== '-')) }}
                                        </div>
                                    </td>
                                    <td class="text-center py-3">
                                        {{ number_format((float) $it->qty, 0, ',', '.') }}
                                    </td>
                                    <td class="text-right py-3">
                                        Rp {{ number_format((float) $it->harga, 0, ',', '.') }}
                                    </td>
                                    <td class="text-right font-bold py-3">
                                        Rp {{ number_format((float) $it->total, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        @else
                            <tr>
                                <td class="py-4 font-semibold">
                                    {{ $so?->itemable?->nama_barang ?? $so?->product_name ?? '-' }}
                                </td>
                                <td class="text-center">
                                    {{ number_format($so?->qty ?? $sj?->qty_pengiriman ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="text-right">
                                    Rp {{ number_format($so?->harga_pcs ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="text-right font-bold">
                                    Rp {{ number_format($invoice->subtotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- RIWAYAT TRANSAKSI PEMBAYARAN (DP & PELUNASAN) --}}
        <x-filament::section>
            <style>
                .inv-proof-btn {
                    display: inline-flex;
                    align-items: center;
                    gap: 5px;
                    padding: 3px 9px;
                    font-size: 12px;
                    font-weight: 500;
                    border-radius: 6px;
                    border: 1px solid #e5e7eb;
                    background: #ffffff;
                    color: #374151;
                    text-decoration: none;
                    cursor: pointer;
                    transition: border-color 0.15s ease, background-color 0.15s ease;
                    white-space: nowrap;
                }
                .inv-proof-btn:hover {
                    border-color: #9ca3af;
                    background: #f9fafb;
                }
                .dark .inv-proof-btn {
                    border-color: rgba(255, 255, 255, 0.14);
                    background: rgba(255, 255, 255, 0.04);
                    color: #e5e7eb;
                }
                .dark .inv-proof-btn:hover {
                    border-color: rgba(255, 255, 255, 0.28);
                    background: rgba(255, 255, 255, 0.08);
                }
                .inv-proof-attach {
                    font-size: 12px;
                    color: #9ca3af;
                    text-decoration: none;
                    white-space: nowrap;
                    transition: color 0.15s ease;
                }
                .inv-proof-attach:hover {
                    color: #4b5563;
                    text-decoration: underline;
                }
                .dark .inv-proof-attach {
                    color: #6b7280;
                }
                .dark .inv-proof-attach:hover {
                    color: #d1d5db;
                }
                .inv-proof-backdrop {
                    position: fixed;
                    inset: 0;
                    z-index: 60;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                    background: rgba(15, 23, 42, 0.72);
                }
                .inv-proof-dialog {
                    width: 100%;
                    max-width: 760px;
                    border-radius: 10px;
                    border: 1px solid #e5e7eb;
                    background: #ffffff;
                    overflow: hidden;
                    box-shadow: 0 20px 45px rgba(0, 0, 0, 0.25);
                }
                .dark .inv-proof-dialog {
                    border-color: rgba(255, 255, 255, 0.12);
                    background: #18181b;
                }
                .inv-proof-head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    padding: 14px 18px;
                    border-bottom: 1px solid #e5e7eb;
                }
                .dark .inv-proof-head {
                    border-bottom-color: rgba(255, 255, 255, 0.1);
                }
                .inv-proof-body {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 18px;
                    background: #f8fafc;
                    max-height: 76vh;
                    overflow: auto;
                }
                .dark .inv-proof-body {
                    background: #09090b;
                }
                .inv-proof-img {
                    max-width: 100%;
                    max-height: 70vh;
                    border-radius: 6px;
                    object-fit: contain;
                }
            </style>

            <div
                x-data="{ proofModal: null }"
                @keydown.escape.window="proofModal = null"
            >
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                    <div>
                        <h2 class="text-base sm:text-xl font-bold text-gray-900 dark:text-white">
                            Rincian Transaksi Pembayaran (DP & Pelunasan)
                        </h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            Riwayat pembayaran transaksi yang masuk untuk invoice ini
                        </p>
                    </div>

                    @if($invoice->sisa_tagihan > 0)
                        <div>
                            <a
                                href="{{ \App\Filament\Admin\Resources\InvPaymentResource::getUrl('create', ['invoice' => $invoice->id]) }}"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-white bg-primary-600 rounded-lg hover:bg-primary-500 transition shadow-sm"
                            >
                                <x-heroicon-m-plus class="w-4 h-4" />
                                Tambah Pembayaran / DP
                            </a>
                        </div>
                    @endif
                </div>

                @php
                    $canEditPaymentProof = auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance'])
                        || auth()->user()?->can('update_inv::payment');
                @endphp

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 font-semibold bg-gray-50 dark:bg-gray-800/40">
                                <th class="text-left py-3 px-3">No</th>
                                <th class="text-left py-3 px-3">Tanggal Bayar</th>
                                <th class="text-left py-3 px-3">Metode Bayar</th>
                                <th class="text-left py-3 px-3">Akun Kas / Bank</th>
                                <th class="text-left py-3 px-3">Diterima Oleh</th>
                                <th class="text-left py-3 px-3">Keterangan</th>
                                <th class="text-center py-3 px-3">Bukti</th>
                                <th class="text-center py-3 px-3">Status</th>
                                <th class="text-right py-3 px-3">Nominal Bayar</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse($invoice->payments as $index => $payment)
                                @php
                                    $tglBayarFormatted = \Carbon\Carbon::parse($payment->tanggal_bayar)->format('d/m/Y');
                                    $nominalFormatted = 'Rp ' . number_format((float) $payment->nominal_bayar, 0, ',', '.');
                                    $proofMeta = trim($tglBayarFormatted . ' · ' . $nominalFormatted . ($payment->metodeBayar?->metode_pembayaran ? ' · ' . $payment->metodeBayar->metode_pembayaran : ''));
                                @endphp
                                <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-800/20">
                                    <td class="py-3 px-3 font-medium">{{ $index + 1 }}</td>
                                    <td class="py-3 px-3 font-medium">
                                        {{ $tglBayarFormatted }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200">
                                            {{ $payment->metodeBayar?->metode_pembayaran ?? '-' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-gray-700 dark:text-gray-300">
                                        {{ $payment->coa?->nama_akun ?? '-' }}
                                    </td>
                                    <td class="py-3 px-3 text-gray-700 dark:text-gray-300">
                                        {{ $payment->karyawan?->nama ?? '-' }}
                                    </td>
                                    <td class="py-3 px-3 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $payment->keterangan ?: '-' }}
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        @if($payment->hasProof())
                                            @if($payment->isProofPdf())
                                                <a
                                                    href="{{ $payment->proofUrl() }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inv-proof-btn"
                                                >
                                                    <x-heroicon-o-document-text class="w-3.5 h-3.5" />
                                                    <span>PDF</span>
                                                </a>
                                            @else
                                                <button
                                                    type="button"
                                                    class="inv-proof-btn"
                                                    x-on:click="proofModal = {{ \Illuminate\Support\Js::from([
                                                        'url' => $payment->proofUrl(),
                                                        'downloadUrl' => $payment->proofDownloadUrl(),
                                                        'subtitle' => $proofMeta,
                                                    ]) }}"
                                                >
                                                    <x-heroicon-o-photo class="w-3.5 h-3.5" />
                                                    <span>Lihat</span>
                                                </button>
                                            @endif
                                        @elseif($canEditPaymentProof)
                                            <a
                                                href="{{ \App\Filament\Admin\Resources\InvPaymentResource::getUrl('edit', ['record' => $payment->id]) }}"
                                                class="inv-proof-attach"
                                                title="Lengkapi foto / PDF bukti pembayaran"
                                            >
                                                + Lampirkan
                                            </a>
                                        @else
                                            <span class="text-xs text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <x-filament::badge
                                            :color="match($payment->status){
                                                'SUCCESS' => 'success',
                                                'PENDING' => 'warning',
                                                'FAILED' => 'danger',
                                                default => 'gray',
                                            }"
                                            size="sm"
                                        >
                                            {{ $payment->status ?? 'SUCCESS' }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="py-3 px-3 text-right font-bold text-gray-900 dark:text-white">
                                        {{ $nominalFormatted }}
                                    </td>
                                </tr>
                            @empty
                                @if(($invoice->uang_muka ?? 0) > 0)
                                    <tr class="hover:bg-gray-50/50 dark:hover:bg-gray-800/20">
                                        <td class="py-3 px-3 font-medium">1</td>
                                        <td class="py-3 px-3 font-medium">
                                            {{ \Carbon\Carbon::parse($invoice->tanggal_invoice)->format('d/m/Y') }}
                                        </td>
                                        <td class="py-3 px-3">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">
                                                Uang Muka (DP)
                                            </span>
                                        </td>
                                        <td class="py-3 px-3 text-gray-500">-</td>
                                        <td class="py-3 px-3 text-gray-500">-</td>
                                        <td class="py-3 px-3 text-xs text-gray-500">Dicatat saat pembuatan invoice</td>
                                        <td class="py-3 px-3 text-center text-xs text-gray-400">—</td>
                                        <td class="py-3 px-3 text-center">
                                            <x-filament::badge color="success" size="sm">SUCCESS</x-filament::badge>
                                        </td>
                                        <td class="py-3 px-3 text-right font-bold text-gray-900 dark:text-white">
                                            Rp {{ number_format($invoice->uang_muka, 0, ',', '.') }}
                                        </td>
                                    </tr>
                                @else
                                    <tr>
                                        <td colspan="9" class="text-center py-8 text-gray-400">
                                            Belum ada riwayat transaksi pembayaran / DP untuk invoice ini.
                                        </td>
                                    </tr>
                                @endif
                            @endforelse
                        </tbody>
                        @if($invoice->payments->count() > 0 || ($invoice->uang_muka ?? 0) > 0)
                            <tfoot>
                                <tr class="border-t-2 border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-800/60 font-bold">
                                    <td colspan="8" class="py-3 px-3 text-right text-gray-700 dark:text-gray-300">
                                        Total Pembayaran Masuk (DP + Pelunasan):
                                    </td>
                                    <td class="py-3 px-3 text-right text-success-600 dark:text-success-400 text-base">
                                        Rp {{ number_format($totalPaid, 0, ',', '.') }}
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                {{-- Lightbox Preview Foto Bukti Pembayaran --}}
                <div
                    x-cloak
                    x-show="proofModal !== null"
                    x-transition.opacity.duration.150ms
                    class="inv-proof-backdrop"
                    @click.self="proofModal = null"
                >
                    <div class="inv-proof-dialog" x-show="proofModal !== null">
                        <div class="inv-proof-head">
                            <div>
                                <div class="text-sm font-semibold text-gray-900 dark:text-white">
                                    Bukti Pembayaran Customer
                                </div>
                                <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5" x-text="proofModal?.subtitle"></div>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;">
                                <a
                                    :href="proofModal?.downloadUrl"
                                    class="inv-proof-btn"
                                >
                                    <x-heroicon-o-arrow-down-tray class="w-3.5 h-3.5" />
                                    <span>Unduh</span>
                                </a>
                                <a
                                    :href="proofModal?.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inv-proof-btn"
                                >
                                    <x-heroicon-o-arrow-top-right-on-square class="w-3.5 h-3.5" />
                                    <span>Tab Baru</span>
                                </a>
                                <button
                                    type="button"
                                    class="inv-proof-btn"
                                    @click="proofModal = null"
                                    aria-label="Tutup"
                                >
                                    <x-heroicon-m-x-mark class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                        <div class="inv-proof-body">
                            <img
                                :src="proofModal?.url"
                                alt="Bukti Pembayaran"
                                class="inv-proof-img"
                            >
                        </div>
                    </div>
                </div>
            </div>
        </x-filament::section>

        {{-- RIWAYAT & AUDIT LOG INVOICE (MINIMALIS TIMELINE) --}}
        <x-filament::section>
            <style>
                .inv-tl-list {
                    position: relative;
                    list-style: none;
                    margin: 0;
                    padding: 0 0 0 22px;
                    border-left: 1px solid #e5e7eb;
                    margin-left: 6px;
                }
                .dark .inv-tl-list {
                    border-left-color: rgba(255, 255, 255, 0.12);
                }
                .inv-tl-item {
                    position: relative;
                    padding-bottom: 18px;
                }
                .inv-tl-item:last-child {
                    padding-bottom: 0;
                }
                .inv-tl-dot {
                    box-sizing: border-box;
                    position: absolute;
                    left: -28px;
                    top: 4px;
                    width: 11px;
                    height: 11px;
                    border-radius: 999px;
                    border: 2px solid #ffffff;
                }
                .dark .inv-tl-dot {
                    border-color: #18181b;
                }
                .inv-tl-dot.tone-blue { background: #3b82f6; }
                .inv-tl-dot.tone-emerald { background: #10b981; }
                .inv-tl-dot.tone-amber { background: #f59e0b; }
                .inv-tl-dot.tone-rose { background: #f43f5e; }
                .inv-tl-dot.tone-gray { background: #94a3b8; }
                .inv-tl-head {
                    display: flex;
                    flex-wrap: wrap;
                    align-items: baseline;
                    justify-content: space-between;
                    gap: 4px 12px;
                }
                .inv-tl-title {
                    font-size: 13.5px;
                    font-weight: 600;
                    color: #0f172a;
                }
                .dark .inv-tl-title { color: #f8fafc; }
                .inv-tl-time {
                    font-size: 11.5px;
                    color: #64748b;
                    font-variant-numeric: tabular-nums;
                    white-space: nowrap;
                }
                .dark .inv-tl-time { color: #94a3b8; }
                .inv-tl-meta {
                    margin-top: 3px;
                    font-size: 12.5px;
                    line-height: 1.45;
                    color: #475569;
                }
                .dark .inv-tl-meta { color: #cbd5e1; }
                .inv-tl-actor {
                    font-weight: 600;
                    color: #0f172a;
                }
                .dark .inv-tl-actor { color: #f1f5f9; }
            </style>

            <div class="flex flex-wrap items-center justify-between gap-2 mb-5">
                <div>
                    <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white">
                        Riwayat &amp; Log Aktivitas Invoice
                    </h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        Jejak penerbitan, persetujuan, perubahan, dan pembayaran invoice
                    </p>
                </div>
                <span class="text-xs font-medium text-gray-500 dark:text-gray-400 tabular-nums">
                    {{ count($auditTimeline) }} aktivitas
                </span>
            </div>

            @if (count($auditTimeline) > 0)
                <ol class="inv-tl-list">
                    @foreach ($auditTimeline as $entry)
                        <li class="inv-tl-item">
                            <span class="inv-tl-dot tone-{{ $entry['tone'] ?? 'gray' }}"></span>

                            <div class="inv-tl-head">
                                <span class="inv-tl-title">{{ $entry['title'] }}</span>
                                <time class="inv-tl-time">{{ $entry['timestamp'] }}</time>
                            </div>

                            <div class="inv-tl-meta">
                                <span>Oleh <span class="inv-tl-actor">{{ $entry['actor'] }}</span></span>
                                @if (! empty($entry['description']))
                                    <span style="opacity: 0.45; margin: 0 5px;">·</span>
                                    <span>{{ $entry['description'] }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="text-sm text-gray-400 text-center py-4">Belum ada catatan aktivitas.</p>
            @endif
        </x-filament::section>

    </div>

    {{-- RIGHT COLUMN --}}
    <div class="space-y-6">

        {{-- RINGKASAN BIAYA --}}
        <x-filament::section>
            <div class="mb-6">
                <h2 class="text-base sm:text-xl font-bold text-gray-900 dark:text-white">
                    Ringkasan Biaya
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                    Informasi total tagihan invoice
                </p>
            </div>

            <div class="space-y-4">
                {{-- SUBTOTAL --}}
                <div class="flex justify-between items-center text-sm">
                    <span class="text-gray-600 dark:text-gray-300">Subtotal</span>
                    <span class="font-semibold text-gray-900 dark:text-white">
                        Rp {{ number_format($invoice->subtotal,0,',','.') }}
                    </span>
                </div>

                {{-- POTONGAN NOMINAL --}}
                @if(($invoice->potongan ?? 0) > 0)
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-danger-600">Diskon / Potongan (Rp)</span>
                        <span class="font-semibold text-danger-600">
                            - Rp {{ number_format($invoice->potongan,0,',','.') }}
                        </span>
                    </div>
                @endif

                {{-- DISKON --}}
                @if(($invoice->diskon ?? 0) > 0)
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-danger-600">Diskon ({{ $invoice->diskon }}%)</span>
                        <span class="font-semibold text-danger-600">
                            - Rp {{ number_format($diskonNominal,0,',','.') }}
                        </span>
                    </div>
                @endif

                {{-- PPN --}}
                @if(($invoice->ppn ?? 0) > 0)
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-600 dark:text-gray-300">PPN ({{ $invoice->ppn }}%)</span>
                        <span class="font-semibold text-gray-900 dark:text-white">
                            + Rp {{ number_format($ppnNominal,0,',','.') }}
                        </span>
                    </div>
                @endif

                {{-- ONGKIR --}}
                @if(($invoice->ongkir ?? 0) > 0)
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-gray-600 dark:text-gray-300">Ongkir</span>
                        <span class="font-semibold text-gray-900 dark:text-white">
                            + Rp {{ number_format($invoice->ongkir,0,',','.') }}
                        </span>
                    </div>
                @endif

                {{-- GRAND TOTAL --}}
                <div class="border-t border-gray-200 dark:border-gray-700 pt-4">
                    <div class="flex justify-between items-center">
                        <span class="text-base font-bold text-gray-900 dark:text-white">
                            GRAND TOTAL
                        </span>
                        <span class="text-lg sm:text-2xl font-bold text-primary-600">
                            Rp {{ number_format($invoice->grand_total,0,',','.') }}
                        </span>
                    </div>
                </div>

                {{-- DP / PEMBAYARAN MASUK --}}
                <div class="flex justify-between items-center pt-3 border-t border-dashed border-gray-200 dark:border-gray-700">
                    <span class="text-sm font-medium text-emerald-600 dark:text-emerald-400">
                        DP / Sudah Dibayar
                    </span>
                    <span class="text-base font-bold text-emerald-600 dark:text-emerald-400">
                        - Rp {{ number_format($totalPaid,0,',','.') }}
                    </span>
                </div>

                {{-- SISA TAGIHAN --}}
                <div class="flex justify-between items-center pt-2">
                    <span class="text-base font-bold text-gray-900 dark:text-white">
                        Sisa Tagihan
                    </span>
                    <span class="text-base sm:text-xl font-extrabold {{ $invoice->sisa_tagihan <= 0 ? 'text-success-600 dark:text-success-400' : 'text-danger-600 dark:text-danger-400' }}">
                        Rp {{ number_format($invoice->sisa_tagihan,0,',','.') }}
                    </span>
                </div>
            </div>
        </x-filament::section>

        {{-- STATUS PEMBAYARAN & SISA TAGIHAN CARD --}}
        <x-filament::section>
            <div class="flex justify-between items-center mb-4">
                <span class="text-sm font-semibold text-gray-500 uppercase tracking-wider">
                    Total DP / Terbayar
                </span>
                <span class="text-base sm:text-lg font-bold text-emerald-600 dark:text-emerald-400">
                    Rp {{ number_format($totalPaid,0,',','.') }}
                </span>
            </div>

            @if(($invoice->uang_muka ?? 0) > 0 && $invoice->payments->count() > 0)
                <div class="text-xs text-gray-500 mb-4 space-y-1 bg-gray-50 dark:bg-gray-800 p-2.5 rounded-lg border border-gray-100 dark:border-gray-800">
                    <div class="flex justify-between">
                        <span>Uang Muka Awal:</span>
                        <span>Rp {{ number_format($invoice->uang_muka, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>Pembayaran Inv Payment:</span>
                        <span>Rp {{ number_format($invoice->payments->sum('nominal_bayar'), 0, ',', '.') }}</span>
                    </div>
                </div>
            @endif

            {{-- CARD SISA TAGIHAN --}}
            <div class="
                rounded-2xl
                border
                {{ $invoice->sisa_tagihan <= 0 ? 'border-success-300 bg-success-50 dark:bg-success-950/50' : 'border-amber-300 bg-amber-50 dark:bg-amber-950/50' }}
                p-6
                text-center
            ">
                <p class="
                    text-xs
                    tracking-widest
                    uppercase
                    font-semibold
                    {{ $invoice->sisa_tagihan <= 0 ? 'text-success-700 dark:text-success-300' : 'text-amber-800 dark:text-amber-300' }}
                ">
                    {{ $invoice->sisa_tagihan <= 0 ? 'Tagihan Telah Lunas' : 'Sisa Tagihan Yang Harus Dibayar' }}
                </p>

                <p class="
                    text-xl sm:text-3xl
                    font-extrabold
                    mt-2
                    {{ $invoice->sisa_tagihan <= 0 ? 'text-success-600 dark:text-success-400' : 'text-danger-600 dark:text-danger-400' }}
                ">
                    Rp {{ number_format($invoice->sisa_tagihan,0,',','.') }}
                </p>

                <div class="mt-4">
                    <x-filament::badge
                        :color="match($invoice->status){
                            'Paid' => 'success',
                            'Partial' => 'warning',
                            'Unpaid' => 'danger',
                            default => 'gray',
                        }"
                        size="md"
                    >
                        STATUS: {{ strtoupper($invoice->status ?? 'UNPAID') }}
                    </x-filament::badge>
                </div>
            </div>

            @if($invoice->sisa_tagihan > 0)
                <div class="mt-5">
                    <a
                        href="{{ \App\Filament\Admin\Resources\InvPaymentResource::getUrl('create', ['invoice' => $invoice->id]) }}"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold text-white bg-primary-600 rounded-lg hover:bg-primary-500 transition shadow"
                    >
                        <x-heroicon-m-credit-card class="w-4 h-4" />
                        Input Pembayaran / Pelunasan
                    </a>
                </div>
            @endif
        </x-filament::section>

    </div>
</div>

</x-filament::page>
