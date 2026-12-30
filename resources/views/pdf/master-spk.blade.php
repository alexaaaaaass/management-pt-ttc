<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>SPK - {{ $spk->no_spk }}</title>
    <style>
        @page {
            margin: 18px 24px;
        }

        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.6px;
            color: #111827;
            line-height: 1.38;
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            font-size: 8.3px;
            vertical-align: top;
        }

        .box {
            border: 1px solid #334155;
            padding: 8px 10px;
            margin-bottom: 8px;
        }

        .company-name {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 2px 0;
        }

        .company-info {
            font-size: 8px;
            color: #475569;
            line-height: 1.38;
        }

        .title-box {
            background: #eef4fc;
            border: 1px solid #bfdbfe;
            border-radius: 4px;
            padding: 6px 8px;
            text-align: center;
        }

        .title-label {
            font-size: 8.2px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #1e3a8a;
        }

        .title-number {
            margin-top: 2px;
            font-size: 10.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .title-sub {
            margin-top: 2px;
            font-size: 7.8px;
            color: #475569;
        }

        .no-border td {
            border: none;
            padding: 2px 4px;
        }

        .section-title {
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: #0f172a;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-bottom: none;
            padding: 4.5px 7px;
            margin-top: 8px;
        }

        .meta-label {
            font-weight: bold;
            color: #334155;
            background: #f8fafc;
        }

        .tbl-head th {
            background: #1f4e78;
            color: #ffffff;
            text-align: center;
            font-weight: bold;
            border-color: #1f4e78;
            font-size: 8.1px;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-muted { color: #64748b; }
        .fw-bold { font-weight: bold; }

        .kpi-table {
            margin-top: 0;
        }

        .kpi-table td {
            text-align: center;
            padding: 5px 4px;
            background: #ffffff;
        }

        .kpi-lbl {
            font-size: 7.4px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .kpi-val {
            margin-top: 2px;
            font-size: 9.8px;
            font-weight: bold;
            color: #0f172a;
        }

        .badge {
            display: inline-block;
            padding: 1.5px 6px;
            border-radius: 3px;
            font-size: 7.5px;
            font-weight: bold;
            background: #e2e8f0;
            color: #1e293b;
        }

        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-warn { background: #fef3c7; color: #92400e; }
        .badge-info { background: #dbeafe; color: #1e40af; }

        .note-box {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 5px 7px;
            font-size: 8.1px;
            margin-top: 6px;
        }

        .sig-table {
            margin-top: 18px;
        }

        .sig-table td {
            border: none;
            text-align: center;
            font-size: 8.2px;
            padding: 3px 6px;
            width: 25%;
        }

        .sig-space {
            height: 44px;
        }

        .sig-line {
            border-top: 1px solid #334155;
            display: inline-block;
            min-width: 96px;
            padding-top: 2px;
            color: #475569;
            font-size: 7.8px;
        }

        .footer-note {
            margin-top: 10px;
            font-size: 7.3px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
@php
    $so = $spk->salesOrder;
    $itemable = $so?->itemable;
    $customer = $so?->customer;
    $taxLabel = \App\Support\TaxType::label($spk->resolved_tax_type);

    $productName = $itemable?->nama_barang
        ?? $itemable?->nama_master_item
        ?? $so?->product_name
        ?? '-';
    $productCode = $itemable?->kode_material_produk
        ?? $so?->kode_material
        ?? '-';

    $orderQty = (int) $spk->order_qty;
    $soTotalQty = (int) ($so?->qty ?? $orderQty);
    $bufferStockQty = (int) ($so?->qty_from_stock ?? 0);

    $jenis = $so?->effective_jenis ?? ($itemable?->jenis ?? '-');
    $komponen = $so?->effective_komponen ?? ($itemable?->komponen ?? '-');
    $isi = $so?->effective_isi ?? ($itemable?->isi ?? '-');
    $warna = $so?->effective_warna ?? ($itemable?->warna ?? '-');
    $finishing = $so?->effective_finishing ?? ($itemable?->finishing ?? '-');
    $kertasSpec = $spk->spesifikasi_kertas ?: ($so?->effective_kertas ?? ($itemable?->spesifikasi_kertas ?? '-'));

    $upParts = [];
    if (filled($spk->up_satu)) { $upParts[] = 'Total/Repeat: ' . $spk->up_satu; }
    if (filled($spk->up_dua)) { $upParts[] = 'Arah Repeat: ' . $spk->up_dua; }
    if (filled($spk->up_tiga)) { $upParts[] = 'Lebar/Lane: ' . $spk->up_tiga; }
    $upSummary = ! empty($upParts) ? implode('  |  ', $upParts) : '-';

    $bomMaterials = ($itemable instanceof \App\Models\FinishGoodItem)
        ? $itemable->materials
        : collect();

    $fmtInt = fn ($v) => number_format((float) $v, 0, ',', '.');
    $fmtDec = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $fmtBomQty = fn ($v) => (float) $v > 0 ? rtrim(rtrim(number_format((float) $v, 6, ',', '.'), '0'), ',') : '0';
    $fmtDate = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d-m-Y') : '-';

    $statusBadgeClass = $spk->status === 'FINISH' ? 'badge-ok' : 'badge-warn';

    $stationRows = [];
    if ($spk->pracetaks->isNotEmpty()) {
        $stationRows[] = [
            'stasiun' => 'Pra Cetak (Plate)',
            'batch'   => $spk->pracetaks->count(),
            'baik'    => $fmtInt($spk->pracetaks->sum('hasil_baik')),
            'rusak'   => $fmtInt($spk->pracetaks->sum('hasil_rusak')),
            'waste'   => '-',
            'info'    => $spk->pracetaks->pluck('nama_plat')->filter()->unique()->implode(', ') ?: '-',
        ];
    }
    if ($spk->printings->isNotEmpty()) {
        $unit = $spk->printings->first()?->satuan_unit ?? '';
        $isDone = $spk->printings->contains('status_laporan', 'selesai');
        $stationRows[] = [
            'stasiun' => 'Printing',
            'batch'   => $spk->printings->count(),
            'baik'    => trim($fmtInt($spk->printings->sum('hasil_baik')) . ' ' . $unit),
            'rusak'   => trim($fmtInt($spk->printings->sum('hasil_rusak')) . ' ' . $unit),
            'waste'   => trim($fmtInt($spk->printings->sum('semi_waste')) . ' ' . $unit),
            'info'    => ($isDone ? 'Selesai' : 'Parsial') . ' (' . $spk->printings->count() . ' lap.)',
        ];
    }
    if ($spk->diemakings->isNotEmpty()) {
        $unit = $spk->diemakings->first()?->satuan_unit ?? '';
        $isDone = $spk->diemakings->contains('status_laporan', 'selesai');
        $stationRows[] = [
            'stasiun' => 'Die Making',
            'batch'   => $spk->diemakings->count(),
            'baik'    => trim($fmtInt($spk->diemakings->sum('hasil_baik')) . ' ' . $unit),
            'rusak'   => trim($fmtInt($spk->diemakings->sum('hasil_rusak')) . ' ' . $unit),
            'waste'   => trim($fmtInt($spk->diemakings->sum('semi_waste')) . ' ' . $unit),
            'info'    => ($isDone ? 'Selesai' : 'Parsial') . ' (' . $spk->diemakings->count() . ' lap.)',
        ];
    }
    if ($spk->finishings->isNotEmpty()) {
        $unit = $spk->finishings->first()?->satuan_unit ?? '';
        $isDone = $spk->finishings->contains('status_laporan', 'selesai');
        $stationRows[] = [
            'stasiun' => 'Finishing',
            'batch'   => $spk->finishings->count(),
            'baik'    => trim($fmtInt($spk->finishings->sum('hasil_baik')) . ' ' . $unit),
            'rusak'   => trim($fmtInt($spk->finishings->sum('hasil_rusak')) . ' ' . $unit),
            'waste'   => trim($fmtInt($spk->finishings->sum('semi_waste')) . ' ' . $unit),
            'info'    => ($isDone ? 'Selesai' : 'Parsial') . ' (' . $spk->finishings->count() . ' lap.)',
        ];
    }
    if ($spk->subcountOutItems->isNotEmpty()) {
        $vendors = $spk->subcountOutItems
            ->map(fn ($it) => $it->subcountOut?->supplier?->nama_supplier)
            ->filter()
            ->unique()
            ->implode(', ');
        $stationRows[] = [
            'stasiun' => 'Subcount / Maklon',
            'batch'   => $spk->subcountOutItems->count(),
            'baik'    => $fmtInt($spk->subcountInItems->sum('qty_diterima')) . ' diterima',
            'rusak'   => '-',
            'waste'   => '-',
            'info'    => $vendors ?: 'Vendor Subcount',
        ];
    }
@endphp

{{-- KOP SURAT (Logo TTC di kiri atas) --}}
<div class="box">
    <table class="no-border">
        <tr>
            <td width="11%" class="text-center" style="vertical-align: middle;">
                @if(file_exists(public_path('images/logo.png')))
                    <img src="{{ public_path('images/logo.png') }}" width="46" alt="Logo TTC">
                @endif
            </td>
            <td width="55%" style="vertical-align: middle;">
                <div class="company-name">PT. TEKNOGRAFI TRI CAWANASKA</div>
                <div class="company-info">
                    Pergudangan Sentra Singosari, Ardimulyo, Singosari, Malang<br>
                    Email: teknografitricawanaska@gmail.com | Telp: +62895 3391 07709
                </div>
            </td>
            <td width="34%" style="vertical-align: middle;">
                <div class="title-box">
                    <div class="title-label">SURAT PERINTAH KERJA (SPK)</div>
                    <div class="title-number">{{ $spk->no_spk }}</div>
                    <div class="title-sub">{{ $spk->status }} · {{ $taxLabel }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

{{-- 1. INFORMASI ORDER & JADWAL --}}
<div class="section-title" style="margin-top: 0;">1. Informasi Order &amp; Jadwal Produksi</div>
<table>
    <tr>
        <td width="18%" class="meta-label">No. SPK</td>
        <td width="32%" class="fw-bold">{{ $spk->no_spk }}</td>
        <td width="18%" class="meta-label">Kode IK</td>
        <td width="32%">{{ $spk->kode_ik ?: '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">No. Sales Order</td>
        <td>{{ $so?->no_sales_order ?? '-' }}</td>
        <td class="meta-label">No. PO Customer</td>
        <td>{{ $so?->no_po_customer ?: '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Customer</td>
        <td class="fw-bold">{{ $customer?->nama_customer ?? '-' }}</td>
        <td class="meta-label">Tanggal PO</td>
        <td>{{ $fmtDate($spk->tanggal_po ?? $so?->tanggal_po) }}</td>
    </tr>
    <tr>
        <td class="meta-label">Nama Produk</td>
        <td class="fw-bold">{{ $productName }}</td>
        <td class="meta-label">Estimasi Selesai</td>
        <td class="fw-bold">{{ $fmtDate($spk->tanggal_estimasi_selesai) }}</td>
    </tr>
    <tr>
        <td class="meta-label">Kode Produk</td>
        <td>{{ $productCode }}</td>
        <td class="meta-label">Toleransi Kirim</td>
        <td>{{ isset($so?->toleransi_pengiriman) ? $so->toleransi_pengiriman . ' %' : '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Qty Wajib Produksi</td>
        <td>
            <span class="fw-bold">{{ $fmtInt($orderQty) }} pcs</span>
            @if($so?->fulfillment_type === 'PARTIAL_STOCK' && $bufferStockQty > 0)
                <span class="text-muted">(Total SO {{ $fmtInt($soTotalQty) }} · Buffer {{ $fmtInt($bufferStockQty) }})</span>
            @endif
        </td>
        <td class="meta-label">Status / Jalur</td>
        <td>
            <span class="badge {{ $statusBadgeClass }}">{{ $spk->status }}</span>
            <span class="badge badge-info">{{ $taxLabel }}</span>
        </td>
    </tr>
    <tr>
        <td class="meta-label">Mode Pengerjaan</td>
        <td>{{ $spk->execution_mode }}</td>
        <td class="meta-label">Rencana Produksi</td>
        <td>{{ $spk->production_plan ?: '-' }}</td>
    </tr>
</table>

{{-- 2. SPESIFIKASI PRODUK & TEKNIS CETAK --}}
<div class="section-title">2. Spesifikasi Produk &amp; Teknis Cetak</div>
<table>
    <tr>
        <td width="18%" class="meta-label">Jenis / Komponen</td>
        <td width="32%">{{ $jenis }} / {{ $komponen }}</td>
        <td width="18%" class="meta-label">Isi / Tipe Order</td>
        <td width="32%">{{ $isi }} · {{ $so?->tipe_pesanan ?: '-' }}</td>
    </tr>
    <tr>
        <td class="meta-label">Warna Cetak</td>
        <td>{{ $warna }}</td>
        <td class="meta-label">Finishing</td>
        <td>{{ $finishing }}</td>
    </tr>
    <tr>
        <td class="meta-label">Ukuran Potong / Jadi</td>
        <td class="fw-bold">{{ $spk->ukuran_potong ?: ($itemable?->ukuran_potong ?? '-') }}</td>
        <td class="meta-label">Ukuran Cetak (Web × Repeat)</td>
        <td class="fw-bold">{{ $spk->ukuran_cetak ?: ($itemable?->ukuran_cetak ?? '-') }}</td>
    </tr>
    <tr>
        <td class="meta-label">Susunan UP</td>
        <td colspan="3">{{ $upSummary }}</td>
    </tr>
    <tr>
        <td class="meta-label">Spesifikasi Kertas / Material</td>
        <td colspan="3">{{ $kertasSpec }}</td>
    </tr>
    @if(filled($so?->catatan) || filled($so?->catatan_colour_range) || filled($itemable?->deskripsi))
        <tr>
            <td class="meta-label">Catatan / Deskripsi</td>
            <td colspan="3">
                @if(filled($itemable?->deskripsi))
                    <div><b>Deskripsi:</b> {{ $itemable->deskripsi }}</div>
                @endif
                @if(filled($so?->catatan))
                    <div><b>Catatan Order:</b> {{ $so->catatan }}</div>
                @endif
                @if(filled($so?->catatan_colour_range))
                    <div><b>Colour Range:</b> {{ $so->catatan_colour_range }}</div>
                @endif
            </td>
        </tr>
    @endif
</table>

{{-- 3. BILL OF MATERIAL (KEBUTUHAN BAHAN BAKU) --}}
<div class="section-title">3. Bill of Material (Kebutuhan Bahan Baku · Stok {{ $taxLabel }})</div>
<table>
    <thead>
        <tr class="tbl-head">
            <th width="4%">No</th>
            <th width="13%">Kode Item</th>
            <th>Nama Material</th>
            <th width="13%">Departemen</th>
            <th width="11%">Qty / Etiket</th>
            <th width="8%">Waste</th>
            <th width="13%">Kebutuhan Bruto</th>
            <th width="8%">Satuan</th>
            <th width="13%">Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @forelse($bomMaterials as $bom)
            @php
                $mat = $bom->material;
                $unitQty = (float) ($bom->qty ?? 0);
                $wastePct = (float) ($bom->waste ?? 0);
                $estTotal = $bom->calculateGrossRequirement((float) $orderQty);
            @endphp
            <tr>
                <td class="text-center">{{ $loop->iteration }}</td>
                <td>{{ $mat?->kode_master_item ?: '-' }}</td>
                <td class="fw-bold">{{ $mat?->nama_master_item ?: '-' }}</td>
                <td>{{ $bom->departemen?->nama_departemen ?: '-' }}</td>
                <td class="text-right">{{ $fmtBomQty($unitQty) }}</td>
                <td class="text-right">{{ $wastePct > 0 ? $fmtDec($wastePct) . '%' : '0%' }}</td>
                <td class="text-right fw-bold">{{ $fmtDec($estTotal) }}</td>
                <td class="text-center">{{ $bom->resolved_satuan_name }}</td>
                <td>{{ $bom->keterangan ?: '-' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="9" class="text-center text-muted">Belum ada rincian Bill of Material terdaftar pada produk ini.</td>
            </tr>
        @endforelse
    </tbody>
</table>

{{-- 4. RINGKASAN PROGRES PRODUKSI & PENGIRIMAN --}}
<div class="section-title">4. Ringkasan Progres Produksi &amp; Pengiriman</div>
<table class="kpi-table">
    <tr>
        <td width="16.6%">
            <div class="kpi-lbl">Target Order</div>
            <div class="kpi-val">{{ $fmtInt($orderQty) }}</div>
        </td>
        <td width="16.6%">
            <div class="kpi-lbl">Finishing Baik</div>
            <div class="kpi-val">{{ $fmtInt($spk->total_finishing_good) }}</div>
        </td>
        <td width="16.6%">
            <div class="kpi-lbl">Packing Baik</div>
            <div class="kpi-val">{{ $fmtInt($spk->total_good_packed) }}</div>
        </td>
        <td width="16.6%">
            <div class="kpi-lbl">Terkirim (SJ)</div>
            <div class="kpi-val">{{ $fmtInt($spk->total_shipped) }}</div>
        </td>
        <td width="16.6%">
            <div class="kpi-lbl">Siap Kirim</div>
            <div class="kpi-val">{{ $fmtInt($spk->on_hand_stock) }}</div>
        </td>
        <td width="17%">
            <div class="kpi-lbl">Progres</div>
            <div class="kpi-val">{{ number_format((float) $spk->completion_rate, 1, ',', '.') }}%</div>
        </td>
    </tr>
</table>

@if(! empty($stationRows))
    <div class="section-title">5. Ringkasan Realisasi Per Stasiun</div>
    <table>
        <thead>
            <tr class="tbl-head">
                <th width="20%">Stasiun</th>
                <th width="9%">Batch</th>
                <th width="16%">Hasil Baik</th>
                <th width="14%">Hasil Rusak</th>
                <th width="14%">Semi Waste</th>
                <th>Keterangan / Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($stationRows as $row)
                <tr>
                    <td class="fw-bold">{{ $row['stasiun'] }}</td>
                    <td class="text-center">{{ $row['batch'] }}</td>
                    <td class="text-right fw-bold">{{ $row['baik'] }}</td>
                    <td class="text-right">{{ $row['rusak'] }}</td>
                    <td class="text-right">{{ $row['waste'] }}</td>
                    <td>{{ $row['info'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- TANDA TANGAN --}}
<table class="sig-table">
    <tr>
        <td>Dibuat Oleh,</td>
        <td>Diperiksa Oleh,</td>
        <td>Diketahui Oleh,</td>
        <td>Disetujui Oleh,</td>
    </tr>
    <tr>
        <td class="sig-space"></td>
        <td class="sig-space"></td>
        <td class="sig-space"></td>
        <td class="sig-space"></td>
    </tr>
    <tr>
        <td><span class="sig-line">PPIC</span></td>
        <td><span class="sig-line">Kabag Produksi</span></td>
        <td><span class="sig-line">Gudang / QC</span></td>
        <td><span class="sig-line">Pimpinan</span></td>
    </tr>
</table>

<div class="footer-note">
    Dicetak melalui Sistem ERP PT. Teknografi Tri Cawanaska · {{ now()->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i') }} WIB
</div>

</body>
</html>
