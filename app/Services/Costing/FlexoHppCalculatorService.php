<?php

namespace App\Services\Costing;

use App\Models\FinishGoodItem;
use App\Models\MasterPrinting;
use App\Services\Pracetak\PracetakCostingService;
use App\Support\MoneyHelper;

class FlexoHppCalculatorService
{
    /**
     * Default constants untuk Mesin Flexo Zonten TTC (Satuan Dimensi: CM)
     */
    public const DEFAULT_MESIN = 'Flexo Zonten';
    public const DEFAULT_REPEAT_CYLINDER = 41.28;  // cm (standar zonten 412.75 mm = 41.28 cm)
    public const DEFAULT_ALLOWANCE_PANJANG = 0.3;   // cm (3 mm)
    public const DEFAULT_ALLOWANCE_LEBAR = 0.3;     // cm (3 mm)
    public const DEFAULT_ALLOWANCE_WEB = 2.0;       // cm (20 mm)
    public const DEFAULT_WASTE_SETTING = 40.0;      // meter
    public const DEFAULT_WASTE_PERSEN = 10.0;       // %
    public const DEFAULT_KECEPATAN_CETAK = 100.0;   // meter/menit
    public const DEFAULT_WAKTU_SETUP = 60.0;        // menit
    public const DEFAULT_JUMLAH_WARNA = 8;
    public const DEFAULT_GRAMATUR = 230.0;          // gsm
    public const DEFAULT_HARGA_BAHAN = 10000.0;     // Rp/kg
    public const DEFAULT_HARGA_BAHAN_PER_METER = 0.0; // Rp/m

    /**
     * Bangun payload material BOM dari FinishGoodItem untuk modal HPP (anti dobel hitung kertas utama).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function buildBomMaterialsPayload(?FinishGoodItem $finishGood): array
    {
        if (! $finishGood) {
            return [];
        }

        $materials = $finishGood->relationLoaded('materials')
            ? $finishGood->materials->loadMissing(['material.satuan', 'satuan'])
            : $finishGood->materials()->with(['material.satuan', 'satuan'])->get();

        $rows = [];
        foreach ($materials as $bom) {
            if (! $bom->material) {
                continue;
            }

            $isMainPaper = (bool) $bom->is_kertas_utama;
            $qtyPerEtiket = round((float) ($bom->qty ?? 0), 6);
            $factorToStock = $bom->getUnitConversionFactorToStock();
            $hargaPerBomUnit = (float) $bom->material->resolved_hpp_price * $factorToStock;

            $rows[] = [
                'master_item_id' => $bom->master_item_id,
                'nama_material' => $bom->material->nama_master_item ?? '-',
                'satuan' => $bom->resolved_satuan_name,
                'qty_per_etiket' => $qtyPerEtiket,
                'waste' => round((float) ($bom->waste ?? 0), 2),
                'harga_satuan' => round($hargaPerBomUnit, 4),
                'harga_source' => $bom->material->hpp_price_source,
                'is_kertas_utama' => $isMainPaper,
                'include_in_hpp' => ! $isMainPaper,
                'is_qty_missing' => $qtyPerEtiket <= 0,
            ];
        }

        return $rows;
    }

    /**
     * Cari mesin printing aktif default yang sudah memiliki konfigurasi tarif atau penyusutan.
     */
    public static function resolveDefaultPrintingMachine(): ?MasterPrinting
    {
        return MasterPrinting::query()
            ->where('status', true)
            ->orderByRaw('(CASE WHEN nilai_perolehan > 0 OR tarif_penyusutan_per_jam_override > 0 OR biaya_listrik_per_jam > 0 OR biaya_operator_per_jam > 0 THEN 0 ELSE 1 END)')
            ->orderBy('id')
            ->first();
    }

    /**
     * Hitung kalkulasi layout, kebutuhan bahan kertas, material BOM pendukung, biaya operasional & penyusutan mesin,
     * biaya plate prepress, overhead, dan HPP lengkap.
     * Satuan dimensi menggunakan centimeter (cm).
     *
     * @param  array<string, mixed>  $data  Input parameter kalkulasi
     * @param  float  $targetOrder  Target jumlah pesanan (pcs)
     * @return array<string, mixed>  Hasil kalkulasi komprehensif
     */
    public function calculate(array $data, float $targetOrder): array
    {
        $targetOrder = max(1.0, (float) $targetOrder);

        // A. Spesifikasi order & layout (cm)
        $panjangEtiket = max(0.0, (float) ($data['panjang_etiket_jadi'] ?? 0));
        $lebarEtiket = max(0.0, (float) ($data['lebar_etiket_jadi'] ?? 0));
        $allowancePanjang = isset($data['lebihan_cetak_panjang']) ? (float) $data['lebihan_cetak_panjang'] : self::DEFAULT_ALLOWANCE_PANJANG;
        $allowanceLebar = isset($data['lebihan_cetak_lebar']) ? (float) $data['lebihan_cetak_lebar'] : self::DEFAULT_ALLOWANCE_LEBAR;
        $allowanceWeb = isset($data['lebihan_lebar_bahan']) ? (float) $data['lebihan_lebar_bahan'] : self::DEFAULT_ALLOWANCE_WEB;
        $repeatCylinder = (float) ($data['repeat_cylinder'] ?? self::DEFAULT_REPEAT_CYLINDER);

        // Auto-normalize jika nilai input masih berupa mm (data lama)
        if ($panjangEtiket > 50) {
            $panjangEtiket /= 10.0;
        }
        if ($lebarEtiket > 50) {
            $lebarEtiket /= 10.0;
        }
        if ($repeatCylinder > 100) {
            $repeatCylinder /= 10.0;
        }
        if ($allowancePanjang > 1.5) {
            $allowancePanjang /= 10.0;
        }
        if ($allowanceLebar > 1.5) {
            $allowanceLebar /= 10.0;
        }
        if ($allowanceWeb > 10) {
            $allowanceWeb /= 10.0;
        }

        if ($repeatCylinder <= 0) {
            $repeatCylinder = self::DEFAULT_REPEAT_CYLINDER;
        }

        $etiketSepanjangRepeat = max(1, (int) ($data['jumlah_etiket_sepanjang_repeat'] ?? 2));
        $jalurMelintang = max(1, (int) ($data['jumlah_etiket_sepanjang_lebar'] ?? 2));

        // Rumus Layout (semua dalam cm)
        $lebarBahan = ($lebarEtiket + $allowanceLebar) * $jalurMelintang + $allowanceWeb; // cm
        $panjangCetakPitch = $panjangEtiket + $allowancePanjang; // cm
        $panjangKebutuhanRepeat = $etiketSepanjangRepeat * $panjangCetakPitch; // cm
        $sisaRepeat = $repeatCylinder - $panjangKebutuhanRepeat; // cm
        $statusPanjangRepeat = ($sisaRepeat >= 0) ? 'MUAT SECARA MATEMATIS' : 'TIDAK MUAT (OVERSIZE)';

        // B. Kebutuhan bahan utama (kertas)
        $etiketPerRepeat = $etiketSepanjangRepeat * $jalurMelintang;
        $repeatDibutuhkan = (int) ceil($targetOrder / max(1, $etiketPerRepeat));
        $panjangProduksiTeoritis = ($repeatDibutuhkan * $repeatCylinder) / 100.0; // meter

        $wasteSetting = isset($data['waste_setting']) ? (float) $data['waste_setting'] : self::DEFAULT_WASTE_SETTING;
        $wastePersenRaw = isset($data['waste_tambahan_persen']) ? (float) $data['waste_tambahan_persen'] : self::DEFAULT_WASTE_PERSEN;
        $wastePersenRatio = ($wastePersenRaw > 1) ? ($wastePersenRaw / 100.0) : $wastePersenRaw;
        $wasteTambahanMeter = $panjangProduksiTeoritis * $wastePersenRatio;

        $totalPanjangBahan = $panjangProduksiTeoritis + $wasteSetting + $wasteTambahanMeter; // meter
        $gramatur = isset($data['gramatur_kertas']) ? (float) $data['gramatur_kertas'] : self::DEFAULT_GRAMATUR;

        $beratBahanTeoritis = $totalPanjangBahan * ($lebarBahan / 100.0) * ($gramatur / 1000.0); // kg
        $kgPerMeter = ($lebarBahan / 100.0) * ($gramatur / 1000.0); // kg/meter

        $hargaBahanPerKg = isset($data['harga_bahan_per_kg']) ? (float) (MoneyHelper::clean($data['harga_bahan_per_kg']) ?? 0) : 0.0;
        $hargaBahanPerMeter = isset($data['harga_bahan_per_meter']) ? (float) (MoneyHelper::clean($data['harga_bahan_per_meter']) ?? 0) : 0.0;
        $basisHarga = $data['basis_harga_bahan'] ?? ($hargaBahanPerMeter > 0 && $hargaBahanPerKg <= 0 ? 'meter' : 'kg');

        if ($basisHarga === 'meter' && $hargaBahanPerMeter > 0) {
            $biayaBahan = $totalPanjangBahan * $hargaBahanPerMeter;
            $hargaBahanPerKg = $kgPerMeter > 0 ? ($hargaBahanPerMeter / $kgPerMeter) : 0.0;
        } else {
            if ($hargaBahanPerKg <= 0 && $hargaBahanPerMeter <= 0) {
                $hargaBahanPerKg = self::DEFAULT_HARGA_BAHAN;
            }
            if ($hargaBahanPerKg > 0) {
                $biayaBahan = $beratBahanTeoritis * $hargaBahanPerKg;
                $hargaBahanPerMeter = $kgPerMeter * $hargaBahanPerKg;
            } else {
                $biayaBahan = $totalPanjangBahan * $hargaBahanPerMeter;
                $hargaBahanPerKg = $kgPerMeter > 0 ? ($hargaBahanPerMeter / $kgPerMeter) : 0.0;
            }
        }

        $biayaBahanPerEtiket = $targetOrder > 0 ? ($biayaBahan / $targetOrder) : 0.0;

        // B2. Material BOM Pendukung (Non-Kertas Utama, anti dobel hitung dengan Kertas Flexo)
        $bomInput = is_array($data['bom_materials'] ?? null) ? $data['bom_materials'] : [];
        $bomSummary = [];
        $biayaBomPendukung = 0.0;
        $bomZeroQtyCount = 0;

        foreach ($bomInput as $row) {
            if (! is_array($row)) {
                continue;
            }

            $isKertasUtama = (bool) ($row['is_kertas_utama'] ?? false);
            $includeInHpp = array_key_exists('include_in_hpp', $row)
                ? (bool) $row['include_in_hpp']
                : ! $isKertasUtama;

            $qtyPerEtiket = max(0.0, (float) ($row['qty_per_etiket'] ?? 0));
            $wastePct = max(0.0, (float) ($row['waste'] ?? 0));
            $hargaSatuan = max(0.0, (float) (MoneyHelper::clean($row['harga_satuan'] ?? 0) ?? 0));

            if ($qtyPerEtiket <= 0) {
                $bomZeroQtyCount++;
            }

            $qtyNetto = $targetOrder * $qtyPerEtiket;
            $qtyBruto = $qtyNetto * (1.0 + ($wastePct / 100.0));
            $countedInHpp = $includeInHpp && ! $isKertasUtama;
            $subtotal = $countedInHpp ? ($qtyBruto * $hargaSatuan) : 0.0;

            $biayaBomPendukung += $subtotal;

            $bomSummary[] = [
                'master_item_id' => $row['master_item_id'] ?? null,
                'nama_material' => (string) ($row['nama_material'] ?? '-'),
                'satuan' => (string) ($row['satuan'] ?? 'unit'),
                'qty_per_etiket' => round($qtyPerEtiket, 6),
                'waste' => round($wastePct, 2),
                'qty_netto' => round($qtyNetto, 4),
                'qty_bruto' => round($qtyBruto, 4),
                'harga_satuan' => round($hargaSatuan, 2),
                'is_kertas_utama' => $isKertasUtama,
                'include_in_hpp' => $countedInHpp,
                'subtotal' => round($subtotal, 2),
            ];
        }

        $biayaBomPerEtiket = $targetOrder > 0 ? ($biayaBomPendukung / $targetOrder) : 0.0;

        // C. Biaya mesin printing, proses mesin lanjutan, penyusutan mesin, tinta manual & plate prepress
        $selectedPrinting = ! empty($data['master_printing_id'])
            ? MasterPrinting::find($data['master_printing_id'])
            : null;

        $kecepatanCetak = array_key_exists('kecepatan_cetak', $data) && $data['kecepatan_cetak'] !== null && $data['kecepatan_cetak'] !== ''
            ? (float) $data['kecepatan_cetak']
            : (($selectedPrinting && (float) $selectedPrinting->kecepatan_standar > 0)
                ? (float) $selectedPrinting->kecepatan_standar
                : self::DEFAULT_KECEPATAN_CETAK);
        if ($kecepatanCetak <= 0) {
            $kecepatanCetak = self::DEFAULT_KECEPATAN_CETAK;
        }

        $waktuSetup = array_key_exists('waktu_setup', $data) && $data['waktu_setup'] !== null && $data['waktu_setup'] !== ''
            ? (float) $data['waktu_setup']
            : (($selectedPrinting && (float) $selectedPrinting->waktu_setup_default > 0)
                ? (float) $selectedPrinting->waktu_setup_default
                : self::DEFAULT_WAKTU_SETUP);

        $waktuCetak = $totalPanjangBahan / $kecepatanCetak; // menit
        $totalWaktuMesin = $waktuSetup + $waktuCetak;      // menit
        $jamMesinPrinting = $totalWaktuMesin / 60.0;

        $tarifMesinPerJam = array_key_exists('tarif_mesin_per_jam', $data) && $data['tarif_mesin_per_jam'] !== null && $data['tarif_mesin_per_jam'] !== ''
            ? max(0.0, (float) (MoneyHelper::clean($data['tarif_mesin_per_jam']) ?? 0))
            : ($selectedPrinting ? (float) $selectedPrinting->tarif_operasional_per_jam : 0.0);

        $tarifPenyusutanPerJam = array_key_exists('tarif_penyusutan_per_jam', $data) && $data['tarif_penyusutan_per_jam'] !== null && $data['tarif_penyusutan_per_jam'] !== ''
            ? max(0.0, (float) (MoneyHelper::clean($data['tarif_penyusutan_per_jam']) ?? 0))
            : ($selectedPrinting ? (float) $selectedPrinting->penyusutan_per_jam : 0.0);

        $biayaMesinPrinting = $jamMesinPrinting * $tarifMesinPerJam;
        $biayaPenyusutanPrinting = $jamMesinPrinting * $tarifPenyusutanPerJam;

        // Proses Mesin Lanjutan (Die Making, Finishing, dll.)
        $extraMachinesInput = is_array($data['extra_machines'] ?? null) ? $data['extra_machines'] : [];
        $extraMachinesSummary = [];
        $biayaMesinLanjutan = 0.0;
        $biayaPenyusutanLanjutan = 0.0;
        $totalJamMesinLanjutan = 0.0;

        foreach ($extraMachinesInput as $em) {
            if (! is_array($em)) {
                continue;
            }

            $kapasitasPerJam = max(0.0, (float) ($em['kapasitas_per_jam'] ?? 0));
            $setupMenit = max(0.0, (float) ($em['waktu_setup_menit'] ?? 0));
            $durasiInput = max(0.0, (float) ($em['durasi_jam'] ?? 0));

            $durasiJam = $durasiInput > 0
                ? $durasiInput
                : ($kapasitasPerJam > 0 ? (($targetOrder / $kapasitasPerJam) + ($setupMenit / 60.0)) : 0.0);

            $opsPerJam = max(0.0, (float) (MoneyHelper::clean($em['tarif_operasional_per_jam'] ?? 0) ?? 0));
            $depPerJam = max(0.0, (float) (MoneyHelper::clean($em['tarif_penyusutan_per_jam'] ?? 0) ?? 0));

            $rowOps = $durasiJam * $opsPerJam;
            $rowDep = $durasiJam * $depPerJam;

            $biayaMesinLanjutan += $rowOps;
            $biayaPenyusutanLanjutan += $rowDep;
            $totalJamMesinLanjutan += $durasiJam;

            $extraMachinesSummary[] = [
                'station' => (string) ($em['station'] ?? 'manual'),
                'machine_id' => $em['machine_id'] ?? null,
                'nama_mesin' => (string) ($em['nama_mesin'] ?? 'Proses Lanjutan'),
                'kapasitas_per_jam' => round($kapasitasPerJam, 2),
                'waktu_setup_menit' => round($setupMenit, 2),
                'durasi_jam' => round($durasiJam, 2),
                'tarif_operasional_per_jam' => round($opsPerJam, 2),
                'tarif_penyusutan_per_jam' => round($depPerJam, 2),
                'biaya_operasional' => round($rowOps, 2),
                'biaya_penyusutan' => round($rowDep, 2),
            ];
        }

        $biayaMesinTotal = $biayaMesinPrinting + $biayaMesinLanjutan;
        $biayaPenyusutanTotal = $biayaPenyusutanPrinting + $biayaPenyusutanLanjutan;

        $biayaTintaTotal = max(0.0, (float) (MoneyHelper::clean($data['biaya_tinta_total'] ?? 0) ?? 0));
        $biayaTenagaKerja = max(0.0, (float) (MoneyHelper::clean($data['biaya_tenaga_kerja'] ?? 0) ?? 0));

        // Integrasi Estimasi Plate Prepress (Plate Baru / Repeat Order / Manual)
        $plateMode = $data['plate_mode'] ?? 'manual';
        $plateChargeMode = $data['plate_charge_mode'] ?? 'include_in_hpp';
        $plateMarginPersen = max(0.0, (float) ($data['plate_margin_persen'] ?? 0));
        $plateBiayaDesign = max(0.0, (float) (MoneyHelper::clean($data['plate_biaya_design'] ?? 0) ?? 0));
        $plateBiayaProve = max(0.0, (float) (MoneyHelper::clean($data['plate_biaya_prove'] ?? 0) ?? 0));
        $plateTarifProses = max(0.0, (float) (MoneyHelper::clean($data['plate_tarif_proses'] ?? 0) ?? 0));
        $biayaPlateInput = max(0.0, (float) (MoneyHelper::clean($data['biaya_plate'] ?? 0) ?? 0));

        $plateCalc = app(PracetakCostingService::class)->estimatePlateCost([
            'plate_mode'               => $plateMode,
            'master_material_plate_id' => $data['master_material_plate_id'] ?? null,
            'lebar_bahan'              => $lebarBahan,
            'repeat_cylinder'          => $repeatCylinder,
            'plate_margin_potong_cm'   => $data['plate_margin_potong_cm'] ?? PracetakCostingService::DEFAULT_MARGIN_PLATE_CM,
            'plate_jumlah_warna'       => $data['plate_jumlah_warna'] ?? 4,
            'plate_toleransi_persen'   => $data['plate_toleransi_persen'] ?? PracetakCostingService::DEFAULT_TOLERANSI_RUSAK_PERSEN,
            'plate_biaya_design'       => $plateBiayaDesign,
            'plate_biaya_prove'        => $plateBiayaProve,
            'plate_tarif_proses'       => $plateTarifProses,
            'plate_margin_persen'      => $plateMarginPersen,
            'biaya_plate'              => $biayaPlateInput,
        ]);

        $biayaPlateHpp = (float) $plateCalc['plate_estimasi_hpp'];
        $biayaPlateJual = (float) $plateCalc['plate_estimasi_harga_jual'];

        if ($plateChargeMode === 'separate_charge') {
            $biayaPlateMasukHpp = 0.0;
            $biayaPlateTerpisah = $biayaPlateJual;
        } else {
            $biayaPlateMasukHpp = $biayaPlateHpp;
            $biayaPlateTerpisah = 0.0;
        }

        $biayaProsesCetakTotal = $biayaMesinTotal + $biayaPenyusutanTotal + $biayaTintaTotal + $biayaPlateMasukHpp + $biayaTenagaKerja;
        $biayaProsesPerEtiket = $targetOrder > 0 ? ($biayaProsesCetakTotal / $targetOrder) : 0.0;

        // D. Overhead & Ringkasan HPP + Margin
        $overheadMode = ($data['overhead_mode'] ?? 'nominal') === 'persen' ? 'persen' : 'nominal';
        $overheadPersen = max(0.0, (float) ($data['overhead_persen'] ?? 0));
        $subtotalBiayaLangsung = $biayaBahan + $biayaBomPendukung + $biayaProsesCetakTotal;

        if ($overheadMode === 'persen') {
            $biayaOverhead = $subtotalBiayaLangsung * ($overheadPersen / 100.0);
        } else {
            $biayaOverhead = max(0.0, (float) (MoneyHelper::clean($data['biaya_overhead'] ?? 0) ?? 0));
        }

        $totalBiayaOrder = $subtotalBiayaLangsung + $biayaOverhead;
        $hppPerEtiket = $targetOrder > 0 ? ($totalBiayaOrder / $targetOrder) : 0.0;

        $marginPersenRaw = (float) ($data['margin_persen'] ?? 0);
        $marginRatio = ($marginPersenRaw > 1) ? ($marginPersenRaw / 100.0) : $marginPersenRaw;
        $hargaJualIndikatif = $hppPerEtiket * (1.0 + $marginRatio);
        $totalPenjualanDenganPlate = ($hargaJualIndikatif * $targetOrder) + $biayaPlateTerpisah;

        // Breakdown komposisi HPP untuk audit & transparansi
        $rawComponents = [
            ['key' => 'bahan_utama', 'label' => 'Bahan Utama (Kertas Flexo)', 'total' => $biayaBahan],
            ['key' => 'bom_pendukung', 'label' => 'Material BOM Pendukung (Non-Kertas)', 'total' => $biayaBomPendukung],
            ['key' => 'tinta_tambahan', 'label' => 'Tinta / Bahan Tambahan Manual', 'total' => $biayaTintaTotal],
            ['key' => 'operasional_mesin', 'label' => 'Biaya Operasional Mesin (Printing + Lanjutan)', 'total' => $biayaMesinTotal],
            ['key' => 'penyusutan_mesin', 'label' => 'Biaya Penyusutan Mesin (Depresiasi)', 'total' => $biayaPenyusutanTotal],
            ['key' => 'plate_prepress', 'label' => 'Biaya Plate / Prepress (Masuk HPP)', 'total' => $biayaPlateMasukHpp],
            ['key' => 'tenaga_kerja', 'label' => 'Tenaga Kerja Tambahan', 'total' => $biayaTenagaKerja],
            ['key' => 'overhead', 'label' => 'Overhead Pabrik & Biaya Lain', 'total' => $biayaOverhead],
        ];

        $hppBreakdown = [];
        foreach ($rawComponents as $comp) {
            $amount = (float) $comp['total'];
            $hppBreakdown[] = [
                'key' => $comp['key'],
                'label' => $comp['label'],
                'total' => round($amount, 2),
                'per_etiket' => $targetOrder > 0 ? round($amount / $targetOrder, 4) : 0.0,
                'persen' => $totalBiayaOrder > 0 ? round(($amount / $totalBiayaOrder) * 100.0, 2) : 0.0,
            ];
        }

        return [
            // Section A: Layout (Satuan CM)
            'panjang_etiket_jadi' => round($panjangEtiket, 2),
            'lebar_etiket_jadi' => round($lebarEtiket, 2),
            'lebihan_cetak_panjang' => round($allowancePanjang, 2),
            'lebihan_cetak_lebar' => round($allowanceLebar, 2),
            'lebihan_lebar_bahan' => round($allowanceWeb, 2),
            'jumlah_etiket_sepanjang_repeat' => $etiketSepanjangRepeat,
            'repeat_cylinder' => round($repeatCylinder, 2),
            'jumlah_etiket_sepanjang_lebar' => $jalurMelintang,
            'lebar_bahan' => round($lebarBahan, 2),
            'panjang_cetak_pitch' => round($panjangCetakPitch, 2),
            'panjang_kebutuhan_per_repeat' => round($panjangKebutuhanRepeat, 2),
            'sisa_repeat' => round($sisaRepeat, 2),
            'status_panjang_repeat' => $statusPanjangRepeat,

            // Section B: Bahan Kertas & BOM Pendukung
            'target_order' => (int) $targetOrder,
            'etiket_per_repeat' => $etiketPerRepeat,
            'repeat_yang_dibutuhkan' => $repeatDibutuhkan,
            'panjang_produksi_teoritis' => round($panjangProduksiTeoritis, 2),
            'waste_setting' => round($wasteSetting, 2),
            'waste_tambahan_persen' => round($wastePersenRaw, 2),
            'waste_tambahan_meter' => round($wasteTambahanMeter, 2),
            'total_panjang_bahan' => round($totalPanjangBahan, 2),
            'total_panjang_kebutuhan_bahan' => round($totalPanjangBahan, 2),
            'gramatur_kertas' => round($gramatur, 2),
            'berat_bahan_teoritis' => round($beratBahanTeoritis, 3),
            'harga_bahan_per_kg' => round($hargaBahanPerKg, 2),
            'harga_bahan_per_meter' => round($hargaBahanPerMeter, 2),
            'basis_harga_bahan' => $basisHarga,
            'biaya_bahan' => round($biayaBahan, 2),
            'biaya_bahan_per_etiket' => round($biayaBahanPerEtiket, 4),
            'biaya_bom_pendukung' => round($biayaBomPendukung, 2),
            'biaya_bom_per_etiket' => round($biayaBomPerEtiket, 4),
            'bom_zero_qty_count' => $bomZeroQtyCount,
            'bom_materials_summary' => $bomSummary,

            // Section C: Mesin Printing, Proses Lanjutan, Penyusutan & Plate
            'master_printing_id' => $data['master_printing_id'] ?? null,
            'kecepatan_cetak' => round($kecepatanCetak, 2),
            'waktu_setup' => round($waktuSetup, 2),
            'waktu_cetak' => round($waktuCetak, 2),
            'total_waktu_mesin' => round($totalWaktuMesin, 2),
            'tarif_mesin_per_jam' => round($tarifMesinPerJam, 2),
            'tarif_penyusutan_per_jam' => round($tarifPenyusutanPerJam, 2),
            'biaya_mesin_printing' => round($biayaMesinPrinting, 2),
            'biaya_penyusutan_printing' => round($biayaPenyusutanPrinting, 2),
            'biaya_mesin_lanjutan' => round($biayaMesinLanjutan, 2),
            'biaya_penyusutan_lanjutan' => round($biayaPenyusutanLanjutan, 2),
            'total_jam_mesin_lanjutan' => round($totalJamMesinLanjutan, 2),
            'extra_machines_summary' => $extraMachinesSummary,
            'biaya_mesin' => round($biayaMesinTotal, 2),
            'biaya_penyusutan' => round($biayaPenyusutanTotal, 2),
            'biaya_tinta_total' => round($biayaTintaTotal, 2),
            'biaya_plate' => round($biayaPlateHpp, 2),
            'biaya_plate_masuk_hpp' => round($biayaPlateMasukHpp, 2),
            'biaya_plate_terpisah' => round($biayaPlateTerpisah, 2),
            'plate_mode' => $plateMode,
            'plate_charge_mode' => $plateChargeMode,
            'plate_margin_persen' => round($plateMarginPersen, 2),
            'master_material_plate_id' => $data['master_material_plate_id'] ?? null,
            'plate_archive_id' => $data['plate_archive_id'] ?? null,
            'plate_jumlah_warna' => (int) ($data['plate_jumlah_warna'] ?? 4),
            'plate_margin_potong_cm' => (float) ($data['plate_margin_potong_cm'] ?? PracetakCostingService::DEFAULT_MARGIN_PLATE_CM),
            'plate_toleransi_persen' => (float) ($data['plate_toleransi_persen'] ?? PracetakCostingService::DEFAULT_TOLERANSI_RUSAK_PERSEN),
            'plate_biaya_design' => round($plateBiayaDesign, 2),
            'plate_biaya_prove' => round($plateBiayaProve, 2),
            'plate_tarif_proses' => round($plateTarifProses, 2),
            'plate_panjang_mm' => $plateCalc['plate_panjang_mm'],
            'plate_lebar_mm' => $plateCalc['plate_lebar_mm'],
            'plate_luas_total_cm2' => $plateCalc['plate_luas_total_cm2'],
            'plate_estimasi_sheet' => $plateCalc['plate_estimasi_sheet'],
            'plate_harga_per_sheet' => $plateCalc['plate_harga_per_sheet'],
            'plate_estimasi_material' => $plateCalc['plate_estimasi_material'],
            'plate_estimasi_proses' => $plateCalc['plate_estimasi_proses'],
            'plate_estimasi_hpp' => $plateCalc['plate_estimasi_hpp'],
            'plate_estimasi_harga_jual' => $plateCalc['plate_estimasi_harga_jual'],
            'biaya_tenaga_kerja' => round($biayaTenagaKerja, 2),
            'biaya_proses_cetak_total' => round($biayaProsesCetakTotal, 2),
            'biaya_proses_per_etiket' => round($biayaProsesPerEtiket, 4),

            // Section D: Overhead, Ringkasan HPP & Margin
            'overhead_mode' => $overheadMode,
            'overhead_persen' => round($overheadPersen, 2),
            'biaya_overhead' => round($biayaOverhead, 2),
            'subtotal_biaya_langsung' => round($subtotalBiayaLangsung, 2),
            'total_biaya_order' => round($totalBiayaOrder, 2),
            'total_tagihan_order_estimasi' => round($totalPenjualanDenganPlate, 2),
            'terbilang_total_biaya' => MoneyHelper::terbilang($totalBiayaOrder + $biayaPlateTerpisah),
            'hpp_per_etiket' => round($hppPerEtiket, 2),
            'margin_persen' => round($marginPersenRaw, 2),
            'harga_jual_indikatif' => round($hargaJualIndikatif, 2),
            'hpp_breakdown' => $hppBreakdown,
        ];
    }
}
