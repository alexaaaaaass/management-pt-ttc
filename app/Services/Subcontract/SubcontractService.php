<?php

namespace App\Services\Subcontract;

use App\Models\MasterItem;
use App\Models\MasterSpk;
use App\Models\SubcountIn;
use App\Models\SubcountInItem;
use App\Models\SubcountOut;
use App\Models\SubcountOutItem;
use App\Services\Inventory\FinishGoodStockService;
use App\Services\Inventory\StockService;
use App\Support\MoneyHelper;
use App\Support\TaxType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubcontractService
{
    public function __construct(
        protected StockService $stockService,
        protected FinishGoodStockService $finishGoodStockService
    ) {}

    /**
     * Generate Nomor Surat Jalan Subcount Out (SUB-OUT/m-Y/000001)
     */
    public function generateSubcountOutNumber(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $period = $date->format('m-Y');

        $last = SubcountOut::where('surat_jalan_subcount', 'like', "SUB-OUT/{$period}/%")
            ->orderByDesc('id')
            ->first();

        $nextNumber = 1;
        if ($last && preg_match('/SUB-OUT\/' . preg_quote($period, '/') . '\/(\d+)$/', $last->surat_jalan_subcount, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $count = SubcountOut::whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
            $nextNumber = $count + 1;
        }

        return 'SUB-OUT/' . $period . '/' . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Generate Nomor Subcount In (SUB-IN/m-Y/000001)
     */
    public function generateSubcountInNumber(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $period = $date->format('m-Y');

        $last = SubcountIn::where('no_subcount', 'like', "SUB-IN/{$period}/%")
            ->orderByDesc('id')
            ->first();

        $nextNumber = 1;
        if ($last && preg_match('/SUB-IN\/' . preg_quote($period, '/') . '\/(\d+)$/', $last->no_subcount, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $count = SubcountIn::whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();
            $nextNumber = $count + 1;
        }

        return 'SUB-IN/' . $period . '/' . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Hitung sisa quantity yang belum diterima dari Subcount Out tertentu
     */
    public function calculateOutstandingQty(int $subcountOutId, ?int $itemAsalId = null, ?int $spkId = null): float
    {
        $outQuery = SubcountOutItem::where('subcount_out_id', $subcountOutId);
        if ($itemAsalId) {
            $outQuery->where('item_id', $itemAsalId);
        } elseif ($spkId) {
            $outQuery->where('spk_id', $spkId);
        }
        $totalSent = (float) $outQuery->sum('qty');

        $inQuery = SubcountInItem::where('subcount_out_id', $subcountOutId);
        if ($itemAsalId) {
            $inQuery->where('item_asal_id', $itemAsalId);
        } elseif ($spkId) {
            $inQuery->where('spk_id', $spkId);
        }
        $totalConsumed = (float) $inQuery
            ->selectRaw('COALESCE(SUM(COALESCE(NULLIF(qty_asal_dipakai, 0), qty_diterima)), 0) as total')
            ->value('total');

        return max(0.0, round($totalSent - $totalConsumed, 2));
    }

    /**
     * Buat transaksi Subcount Out dan alokasikan stok material
     */
    public function createSubcountOut(array $data): SubcountOut
    {
        return DB::transaction(function () use ($data) {
            $itemsData = $data['items'] ?? [];
            if (empty($itemsData)) {
                throw ValidationException::withMessages([
                    'items' => 'Form items Subcount Out tidak boleh kosong.',
                ]);
            }

            // Tentukan tax_type Subcount Out: jika ada item terikat SPK, wajib seragam dan mewarisi dari SPK
            $spkTaxTypes = [];
            foreach ($itemsData as $item) {
                if (! empty($item['spk_id'])) {
                    $spk = MasterSpk::with('salesOrder')->find((int) $item['spk_id']);
                    if ($spk) {
                        $spkTaxTypes[] = $spk->resolved_tax_type;
                    }
                }
            }
            $uniqueSpkTax = array_values(array_unique($spkTaxTypes));
            if (count($uniqueSpkTax) > 1) {
                throw ValidationException::withMessages([
                    'items' => 'Dalam 1 dokumen Subcount Out tidak boleh mencampur SPK PPN dan SPK Non-PPN.',
                ]);
            }

            $taxType = ! empty($uniqueSpkTax)
                ? $uniqueSpkTax[0]
                : TaxType::normalize($data['tax_type'] ?? null);
            $data['tax_type'] = $taxType;
            $taxLabel = TaxType::label($taxType);

            // Validasi ketersediaan stok terlebih dahulu untuk semua item material pada jalur pajak yang sesuai
            foreach ($itemsData as $index => $item) {
                $sumberItem = $item['sumber_item'] ?? null;
                $itemId = $item['item_id'] ?? null;
                $qty = (float) ($item['qty'] ?? 0);

                if ($sumberItem === 'material' && $itemId) {
                    if ($qty <= 0) {
                        throw ValidationException::withMessages([
                            "items.{$index}.qty" => 'Quantity material harus lebih besar dari 0.',
                        ]);
                    }

                    if (! $this->stockService->hasSufficientStock((int) $itemId, $qty, $taxType)) {
                        $material = MasterItem::find($itemId);
                        $nama = $material?->nama_master_item ?? "Item #{$itemId}";
                        $available = $this->stockService->getAvailableStock((int) $itemId, $taxType);
                        $otherTax = $taxType === TaxType::PPN ? TaxType::NON_PPN : TaxType::PPN;
                        $otherAvail = $this->stockService->getAvailableStock((int) $itemId, $otherTax);
                        $hint = $otherAvail > 0
                            ? ' (Stok ' . TaxType::label($otherTax) . ": {$otherAvail} — tidak boleh dipakai lintas jalur pajak)"
                            : '';
                        throw ValidationException::withMessages([
                            "items.{$index}.qty" => "Stok {$taxLabel} material '{$nama}' tidak mencukupi untuk dikirim ke subcount. Butuh: {$qty}, Tersedia {$taxLabel}: {$available}{$hint}.",
                        ]);
                    }
                }
            }

            if (empty($data['surat_jalan_subcount']) || $data['surat_jalan_subcount'] === 'AUTO') {
                $data['surat_jalan_subcount'] = $this->generateSubcountOutNumber();
            }

            unset($data['items']);
            /** @var SubcountOut $subcountOut */
            $subcountOut = SubcountOut::create($data);

            // Simpan items dan lakukan alokasi stok sesuai jalur pajak
            foreach ($itemsData as $item) {
                $item['harga_jasa'] = round((float) (MoneyHelper::clean($item['harga_jasa'] ?? 0) ?? 0), 2);
                $createdItem = $subcountOut->items()->create($item);

                if (($item['sumber_item'] ?? null) === 'material' && ! empty($item['item_id']) && (float) $item['qty'] > 0) {
                    $this->stockService->allocateStock(
                        itemId: (int) $item['item_id'],
                        qty: (float) $item['qty'],
                        reference: $subcountOut,
                        remarks: "Alokasi Subcount Out - {$subcountOut->surat_jalan_subcount} [{$taxLabel}]",
                        taxType: $taxType
                    );
                }
            }

            return $subcountOut->load('items');
        });
    }

    /**
     * Hapus Subcount Out dengan proteksi riwayat penerimaan dan rollback alokasi stok
     */
    public function deleteSubcountOut(SubcountOut $subcountOut): bool
    {
        return DB::transaction(function () use ($subcountOut) {
            if ($subcountOut->subcountInItems()->exists()) {
                throw new \Exception('Tidak dapat menghapus Subcount Out karena sudah memiliki catatan penerimaan (Subcount In).');
            }

            $subcountOut->loadMissing('items');

            // Kembalikan alokasi material ke on_hand pada jalur pajak yang sama
            $taxType = $subcountOut->resolved_tax_type;
            foreach ($subcountOut->items as $item) {
                if ($item->sumber_item === 'material' && $item->item_id && (float) $item->qty > 0) {
                    $this->stockService->deallocateStock(
                        itemId: (int) $item->item_id,
                        qty: (float) $item->qty,
                        reference: $subcountOut,
                        remarks: 'Rollback Hapus Subcount Out - ' . $subcountOut->surat_jalan_subcount,
                        taxType: $taxType
                    );
                }
            }

            $subcountOut->items()->delete();
            return (bool) $subcountOut->delete();
        });
    }

    /**
     * Cek apakah Subcount Out dapat dihapus
     */
    public function canDeleteSubcountOut(SubcountOut $subcountOut): bool
    {
        return ! $subcountOut->subcountInItems()->exists();
    }

    /**
     * Buat transaksi Subcount In, tambah stok item hasil dan lepas alokasi item asal
     */
    public function createSubcountIn(array $data): SubcountIn
    {
        return DB::transaction(function () use ($data) {
            $itemsData = $data['items'] ?? [];
            if (empty($itemsData)) {
                throw ValidationException::withMessages([
                    'items' => 'Item Subcount In tidak boleh kosong.',
                ]);
            }

            // Validasi setiap item (validasi sisa pakai qty_asal_dipakai dalam satuan asal,
            // sehingga qty_diterima bebas memakai satuan/konversi berbeda seperti Lembar -> Pcs atau menyertakan waste)
            $consumedAccumulator = [];

            foreach ($itemsData as $index => $item) {
                $qtyDiterima = round((float) (MoneyHelper::clean($item['qty_diterima'] ?? 0) ?? 0), 2);
                $qtyWaste = max(0.0, round((float) (MoneyHelper::clean($item['qty_waste'] ?? 0) ?? 0), 2));
                $rawAsalDipakai = $item['qty_asal_dipakai'] ?? null;
                $qtyAsalDipakai = ($rawAsalDipakai !== null && $rawAsalDipakai !== '')
                    ? round((float) (MoneyHelper::clean($rawAsalDipakai) ?? 0), 2)
                    : round($qtyDiterima + $qtyWaste, 2);

                if ($qtyDiterima <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty_diterima" => 'Quantity hasil bagus diterima harus lebih besar dari 0.',
                    ]);
                }

                if ($qtyAsalDipakai <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.qty_asal_dipakai" => 'Quantity bahan asal terpakai harus lebih besar dari 0.',
                    ]);
                }

                $subcountOutId = $item['subcount_out_id'] ?? $data['subcount_out_id'] ?? null;
                $itemAsalId = ! empty($item['item_asal_id']) ? (int) $item['item_asal_id'] : null;
                $spkId = ! empty($item['spk_id']) ? (int) $item['spk_id'] : null;

                if ($subcountOutId && ($itemAsalId || $spkId)) {
                    $accKey = "{$subcountOutId}:{$itemAsalId}:{$spkId}";
                    $consumedAccumulator[$accKey] = round(($consumedAccumulator[$accKey] ?? 0.0) + $qtyAsalDipakai, 2);

                    $outstanding = $this->calculateOutstandingQty((int) $subcountOutId, $itemAsalId, $spkId);
                    if ($consumedAccumulator[$accKey] > $outstanding + 0.001) {
                        $namaAsal = $item['nama_item_asal'] ?? null;
                        if (! $namaAsal && $itemAsalId) {
                            $materialAsal = MasterItem::find($itemAsalId);
                            $namaAsal = $materialAsal?->nama_master_item ?? "Item #{$itemAsalId}";
                        }
                        $namaAsal = $namaAsal ?: 'Item Subcount';
                        throw ValidationException::withMessages([
                            "items.{$index}.qty_asal_dipakai" => "Qty bahan asal terpakai ({$consumedAccumulator[$accKey]}) melebihi sisa di vendor ({$outstanding}) untuk '{$namaAsal}'.",
                        ]);
                    }
                }
            }

            if (empty($data['no_subcount']) || $data['no_subcount'] === 'AUTO') {
                $data['no_subcount'] = $this->generateSubcountInNumber();
            }

            $headerOutId = ! empty($data['subcount_out_id'])
                ? (int) $data['subcount_out_id']
                : (! empty($itemsData[0]['subcount_out_id']) ? (int) $itemsData[0]['subcount_out_id'] : null);

            if ($headerOutId) {
                $data['subcount_out_id'] = $headerOutId;
                $parentOut = SubcountOut::find($headerOutId);
                if (empty($data['supplier_id']) && $parentOut) {
                    $data['supplier_id'] = $parentOut->supplier_id;
                }
                if ($parentOut) {
                    $data['tax_type'] = $parentOut->resolved_tax_type;
                }
            } else {
                $data['tax_type'] = TaxType::normalize($data['tax_type'] ?? null);
            }

            unset($data['items']);
            /** @var SubcountIn $subcountIn */
            $subcountIn = SubcountIn::create($data);
            $taxType = $subcountIn->resolved_tax_type;
            $taxLabel = TaxType::label($taxType);

            // Simpan items dan mutasi stok
            foreach ($itemsData as $item) {
                if (empty($item['subcount_out_id']) && $headerOutId) {
                    $item['subcount_out_id'] = $headerOutId;
                }

                $qtyDiterima = round((float) (MoneyHelper::clean($item['qty_diterima'] ?? 0) ?? 0), 2);
                $qtyWaste = max(0.0, round((float) (MoneyHelper::clean($item['qty_waste'] ?? 0) ?? 0), 2));
                $rawAsalDipakai = $item['qty_asal_dipakai'] ?? null;
                $qtyAsalDipakai = ($rawAsalDipakai !== null && $rawAsalDipakai !== '')
                    ? round((float) (MoneyHelper::clean($rawAsalDipakai) ?? 0), 2)
                    : round($qtyDiterima + $qtyWaste, 2);

                $tipeHasil = $item['tipe_hasil'] ?? 'material';
                $itemHasilId = ! empty($item['item_hasil_id']) ? (int) $item['item_hasil_id'] : null;
                $finishGoodItemId = ! empty($item['finish_good_item_id']) ? (int) $item['finish_good_item_id'] : null;
                $spkId = ! empty($item['spk_id']) ? (int) $item['spk_id'] : null;
                $itemAsalId = ! empty($item['item_asal_id']) ? (int) $item['item_asal_id'] : null;

                // Resolve satuan asal & satuan hasil secara otomatis bila belum terisi eksplisit
                $satuanAsalId = ! empty($item['satuan_asal_id']) ? (int) $item['satuan_asal_id'] : null;
                if (! $satuanAsalId && ! empty($item['subcount_out_id']) && $itemAsalId) {
                    $satuanAsalId = SubcountOutItem::where('subcount_out_id', (int) $item['subcount_out_id'])
                        ->where('item_id', $itemAsalId)
                        ->value('satuan_id')
                        ?: MasterItem::where('id', $itemAsalId)->value('satuan_id');
                } elseif (! $satuanAsalId && $itemAsalId) {
                    $satuanAsalId = MasterItem::where('id', $itemAsalId)->value('satuan_id');
                }

                $satuanHasilId = ! empty($item['satuan_hasil_id']) ? (int) $item['satuan_hasil_id'] : null;
                if (! $satuanHasilId && $tipeHasil === 'material' && $itemHasilId) {
                    $satuanHasilId = MasterItem::where('id', $itemHasilId)->value('satuan_id');
                }
                if (! $satuanHasilId) {
                    $satuanHasilId = $satuanAsalId;
                }

                $payload = [
                    'subcount_out_id'     => $item['subcount_out_id'] ?? null,
                    'tipe_hasil'          => $tipeHasil,
                    'spk_id'              => $spkId,
                    'item_asal_id'        => $itemAsalId,
                    'item_hasil_id'       => $tipeHasil === 'material' ? $itemHasilId : null,
                    'finish_good_item_id' => $tipeHasil === 'finish_good' ? $finishGoodItemId : null,
                    'qty_dikirim'         => round((float) (MoneyHelper::clean($item['qty_dikirim'] ?? 0) ?? 0), 2),
                    'qty_asal_dipakai'    => $qtyAsalDipakai,
                    'satuan_asal_id'      => $satuanAsalId,
                    'qty_diterima'        => $qtyDiterima,
                    'qty_waste'           => $qtyWaste,
                    'satuan_hasil_id'     => $satuanHasilId,
                    'keterangan'          => $item['keterangan'] ?? null,
                ];

                $subcountIn->items()->create($payload);

                // 1. Tambah stok barang hasil HANYA sejumlah qty hasil bagus pada jalur pajak yang sama
                if ($tipeHasil === 'finish_good' && $finishGoodItemId && $qtyDiterima > 0) {
                    $this->finishGoodStockService->increaseStock(
                        finishGoodItemId: $finishGoodItemId,
                        qty: $qtyDiterima,
                        reference: $subcountIn,
                        source: 'SUBCOUNT_IN',
                        spkId: $spkId,
                        remarks: "Penerimaan Subcount In (Barang Jadi) - {$subcountIn->no_subcount} [{$taxLabel}]",
                        taxType: $taxType
                    );
                } elseif ($tipeHasil === 'material' && $itemHasilId && $qtyDiterima > 0) {
                    $this->stockService->increaseStock(
                        itemId: $itemHasilId,
                        qty: $qtyDiterima,
                        reference: $subcountIn,
                        remarks: "Penerimaan Subcount In - {$subcountIn->no_subcount} [{$taxLabel}]",
                        taxType: $taxType
                    );
                }

                // 2. Lepas alokasi material asal sejumlah qty_asal_dipakai pada jalur pajak yang sama
                if ($itemAsalId && $qtyAsalDipakai > 0) {
                    $this->stockService->releaseAllocation(
                        itemId: $itemAsalId,
                        qty: $qtyAsalDipakai,
                        reference: $subcountIn,
                        remarks: 'Pelepasan Alokasi Subcount In - ' . $subcountIn->no_subcount,
                        taxType: $taxType
                    );
                }
            }

            return $subcountIn->load('items');
        });
    }

    /**
     * Hapus Subcount In dengan rollback mutasi stok item hasil dan alokasi item asal
     */
    public function deleteSubcountIn(SubcountIn $subcountIn): bool
    {
        return DB::transaction(function () use ($subcountIn) {
            if ($subcountIn->poBilling()->exists()) {
                throw new \Exception('Tidak dapat menghapus Subcount In karena sudah memiliki Tagihan Vendor (Billing). Hapus tagihan terlebih dahulu.');
            }

            $subcountIn->loadMissing(['items', 'subcountOut']);
            $taxType = $subcountIn->resolved_tax_type;

            foreach ($subcountIn->items as $item) {
                $qtyDiterima = (float) ($item->qty_diterima ?? 0);
                $tipeHasil = $item->tipe_hasil ?: 'material';

                if ($tipeHasil === 'finish_good' && $item->finish_good_item_id && $qtyDiterima > 0) {
                    $this->finishGoodStockService->decreaseStock(
                        finishGoodItemId: (int) $item->finish_good_item_id,
                        qty: $qtyDiterima,
                        reference: $subcountIn,
                        source: 'SUBCOUNT_IN',
                        spkId: $item->spk_id,
                        remarks: 'Rollback Hapus Subcount In - ' . $subcountIn->no_subcount,
                        allowNegative: true,
                        taxType: $taxType
                    );
                } elseif ($item->item_hasil_id && $qtyDiterima > 0) {
                    $this->stockService->decreaseStock(
                        itemId: (int) $item->item_hasil_id,
                        qty: $qtyDiterima,
                        reference: $subcountIn,
                        remarks: 'Rollback Hapus Subcount In - ' . $subcountIn->no_subcount,
                        allowNegative: true,
                        taxType: $taxType
                    );
                }

                $qtyAsalDipakai = $item->effective_qty_asal_dipakai;
                if ($item->item_asal_id && $qtyAsalDipakai > 0) {
                    $this->stockService->restoreAllocation(
                        itemId: (int) $item->item_asal_id,
                        qty: $qtyAsalDipakai,
                        taxType: $taxType
                    );
                }
            }

            $subcountIn->items()->delete();
            return (bool) $subcountIn->delete();
        });
    }

    /**
     * Cek apakah Subcount In dapat dihapus
     */
    public function canDeleteSubcountIn(SubcountIn $subcountIn): bool
    {
        return ! $subcountIn->poBilling()->exists();
    }
}
