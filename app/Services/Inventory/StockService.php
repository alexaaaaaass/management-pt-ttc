<?php

namespace App\Services\Inventory;

use App\Models\FinishGoodItem;
use App\Models\MasterItem;
use App\Models\MaterialStock;
use App\Support\TaxType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    /**
     * Ambil stok yang tersedia untuk dijual/dipakai (on_hand - allocation) per jalur pajak (PPN / NON_PPN).
     */
    public function getAvailableStock(int $itemId, string $taxType = TaxType::PPN): float
    {
        $taxType = TaxType::assertValid($taxType);

        $stock = MaterialStock::where('item_id', $itemId)
            ->where('tax_type', $taxType)
            ->first();

        if (! $stock) {
            return 0.0;
        }

        return max(0.0, (float) ($stock->on_hand - $stock->allocation));
    }

    /**
     * Ringkasan stok PPN, Non-PPN, dan total gabungan untuk 1 item material.
     *
     * @return array{ppn_on_hand: float, ppn_available: float, non_ppn_on_hand: float, non_ppn_available: float, total_on_hand: float, total_available: float}
     */
    public function getStockSummary(int $itemId): array
    {
        $rows = MaterialStock::where('item_id', $itemId)->get()->keyBy('tax_type');
        $ppn = $rows->get(TaxType::PPN);
        $nonPpn = $rows->get(TaxType::NON_PPN);

        $ppnOnHand = (float) ($ppn?->on_hand ?? 0);
        $ppnAvail = max(0.0, $ppnOnHand - (float) ($ppn?->allocation ?? 0));
        $nonOnHand = (float) ($nonPpn?->on_hand ?? 0);
        $nonAvail = max(0.0, $nonOnHand - (float) ($nonPpn?->allocation ?? 0));

        return [
            'ppn_on_hand'       => $ppnOnHand,
            'ppn_available'     => $ppnAvail,
            'non_ppn_on_hand'   => $nonOnHand,
            'non_ppn_available' => $nonAvail,
            'total_on_hand'     => round($ppnOnHand + $nonOnHand, 2),
            'total_available'   => round($ppnAvail + $nonAvail, 2),
        ];
    }

    /**
     * Cek ketersediaan stok material untuk jumlah yang dibutuhkan pada jalur pajak tertentu.
     */
    public function hasSufficientStock(int $itemId, float $qtyRequired, string $taxType = TaxType::PPN): bool
    {
        return $this->getAvailableStock($itemId, $taxType) >= $qtyRequired;
    }

    /**
     * Tambah stok (Barang Masuk / Pembelian / Retur Masuk / Pembatalan Pengiriman).
     */
    public function increaseStock(
        int $itemId,
        float $qty,
        ?Model $reference = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity penambahan stok harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $qty, $reference, $remarks, $taxType) {
            $stock = MaterialStock::firstOrCreate(
                ['item_id' => $itemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'allocation' => 0]
            );

            $stock = MaterialStock::where('id', $stock->id)->lockForUpdate()->first();

            $before = (float) $stock->on_hand;
            $after = round($before + $qty, 2);

            $stock->update([
                'on_hand' => $after,
            ]);

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'IN',
                qty: $qty,
                before: $before,
                after: $after,
                remarks: $remarks ?: 'Penambahan Stok Material (' . TaxType::label($taxType) . ')',
                referenceType: $reference ? get_class($reference) : null,
                referenceId: $reference?->getKey(),
                taxType: $taxType
            );

            return $stock;
        });
    }

    /**
     * Kurangi stok (Pengiriman / Pemakaian Produksi / Retur Keluar) secara ketat sesuai jalur pajak.
     */
    public function decreaseStock(
        int $itemId,
        float $qty,
        ?Model $reference = null,
        ?string $remarks = null,
        bool $allowNegative = false,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity pengurangan stok harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $qty, $reference, $remarks, $allowNegative, $taxType) {
            $stock = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            $taxLabel = TaxType::label($taxType);
            $otherTax = $taxType === TaxType::PPN ? TaxType::NON_PPN : TaxType::PPN;
            $otherLabel = TaxType::label($otherTax);

            if (! $stock) {
                if (! $allowNegative) {
                    $item = MasterItem::find($itemId);
                    $namaItem = $item?->nama_master_item ?? "ID {$itemId}";
                    $otherStock = (float) (MaterialStock::where('item_id', $itemId)->where('tax_type', $otherTax)->value('on_hand') ?? 0);
                    $hint = $otherStock > 0
                        ? " (Stok {$otherLabel}: {$otherStock} — tidak dapat digunakan untuk transaksi {$taxLabel})"
                        : '';
                    throw new InvalidArgumentException("Stok {$taxLabel} untuk material '{$namaItem}' belum tersedia di gudang{$hint}.");
                }

                $stock = MaterialStock::create([
                    'item_id'    => $itemId,
                    'tax_type'   => $taxType,
                    'on_hand'    => 0,
                    'allocation' => 0,
                ]);
            }

            $before = (float) $stock->on_hand;

            if (! $allowNegative && $qty > $before) {
                $item = MasterItem::find($itemId);
                $namaItem = $item?->nama_master_item ?? "ID {$itemId}";
                $otherStock = (float) (MaterialStock::where('item_id', $itemId)->where('tax_type', $otherTax)->value('on_hand') ?? 0);
                $hint = $otherStock > 0
                    ? " (Stok {$otherLabel}: {$otherStock} — tidak dapat dipakai lintas jalur pajak)"
                    : '';
                throw new InvalidArgumentException("Stok {$taxLabel} '{$namaItem}' tidak mencukupi. Butuh: {$qty}, Tersedia {$taxLabel}: {$before}{$hint}.");
            }

            $after = round($before - $qty, 2);

            $stock->update([
                'on_hand' => $after,
            ]);

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'OUT',
                qty: $qty,
                before: $before,
                after: $after,
                remarks: $remarks ?: "Pengeluaran Stok Material ({$taxLabel})",
                referenceType: $reference ? get_class($reference) : null,
                referenceId: $reference?->getKey(),
                taxType: $taxType
            );

            return $stock;
        });
    }

    /**
     * Pindahkan stok on_hand ke alokasi subcount (Kirim Bahan ke Subcount/Makloon) per jalur pajak.
     */
    public function allocateStock(
        int $itemId,
        float $qty,
        ?Model $reference = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity alokasi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $qty, $reference, $remarks, $taxType) {
            $stock = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            $taxLabel = TaxType::label($taxType);

            if (! $stock || (float) $stock->on_hand < $qty) {
                $item = MasterItem::find($itemId);
                $namaItem = $item?->nama_master_item ?? "ID {$itemId}";
                $current = (float) ($stock?->on_hand ?? 0);
                $otherTax = $taxType === TaxType::PPN ? TaxType::NON_PPN : TaxType::PPN;
                $otherAvail = $this->getAvailableStock($itemId, $otherTax);
                $hint = $otherAvail > 0
                    ? ' (Stok ' . TaxType::label($otherTax) . ": {$otherAvail} — tidak boleh dipakai lintas jalur pajak)"
                    : '';
                throw new InvalidArgumentException("Stok {$taxLabel} '{$namaItem}' tidak mencukupi untuk dialokasikan ke subcount. Butuh: {$qty}, Sisa {$taxLabel}: {$current}{$hint}.");
            }

            $before = (float) $stock->on_hand;
            $after = round($before - $qty, 2);

            $stock->decrement('on_hand', $qty);
            $stock->increment('allocation', $qty);

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'ALLOCATE',
                qty: $qty,
                before: $before,
                after: $after,
                remarks: $remarks ?: "Alokasi Pengeluaran Bahan Subcount ({$taxLabel})",
                referenceType: $reference ? get_class($reference) : null,
                referenceId: $reference?->getKey(),
                taxType: $taxType
            );

            return $stock->fresh();
        });
    }

    /**
     * Lepas alokasi subcount saat barang kembali dari subcount vendor.
     */
    public function releaseAllocation(
        int $itemId,
        float $qty,
        ?Model $reference = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        return DB::transaction(function () use ($itemId, $qty, $taxType) {
            $stock = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            if ($stock && (float) $stock->allocation > 0) {
                $stock->decrement('allocation', min((float) $stock->allocation, $qty));
            }

            return $stock
                ? $stock->fresh()
                : MaterialStock::firstOrCreate(
                    ['item_id' => $itemId, 'tax_type' => $taxType],
                    ['on_hand' => 0, 'allocation' => 0]
                );
        });
    }

    /**
     * Kembalikan alokasi subcount kembali ke on_hand (Batal / Hapus Subcount Out).
     */
    public function deallocateStock(
        int $itemId,
        float $qty,
        ?Model $reference = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity dealokasi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $qty, $reference, $remarks, $taxType) {
            $stock = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                return MaterialStock::create([
                    'item_id'    => $itemId,
                    'tax_type'   => $taxType,
                    'on_hand'    => $qty,
                    'allocation' => 0,
                ]);
            }

            $before = (float) $stock->on_hand;
            $after = round($before + $qty, 2);

            $stock->increment('on_hand', $qty);
            $stock->decrement('allocation', min((float) $stock->allocation, $qty));

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'IN',
                qty: $qty,
                before: $before,
                after: $after,
                remarks: $remarks ?: 'Pengembalian Alokasi Subcount Batal (' . TaxType::label($taxType) . ')',
                referenceType: $reference ? get_class($reference) : null,
                referenceId: $reference?->getKey(),
                taxType: $taxType
            );

            return $stock->fresh();
        });
    }

    /**
     * Kembalikan alokasi ke vendor jika Subcount In dibatalkan / dihapus.
     */
    public function restoreAllocation(
        int $itemId,
        float $qty,
        string $taxType = TaxType::PPN
    ): MaterialStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity alokasi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $qty, $taxType) {
            $stock = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            if ($stock) {
                $stock->increment('allocation', $qty);
            }

            return $stock
                ? $stock->fresh()
                : MaterialStock::create([
                    'item_id'    => $itemId,
                    'tax_type'   => $taxType,
                    'on_hand'    => 0,
                    'allocation' => $qty,
                ]);
        });
    }

    /**
     * Reklasifikasi Stok 1 Arah: HANYA diperbolehkan PPN -> NON_PPN (khusus Finance / Super Admin).
     * Arah NON_PPN -> PPN dilarang keras secara sistem karena tidak memiliki Faktur Pajak Masukan.
     *
     * @return array{source: MaterialStock, target: MaterialStock}
     */
    public function reclassifyStock(
        int $itemId,
        string $fromTaxType,
        string $toTaxType,
        float $qty,
        string $reason,
        string $referenceType = 'TAX_RECLASSIFICATION'
    ): array {
        $fromTax = TaxType::assertValid($fromTaxType);
        $toTax = TaxType::assertValid($toTaxType);

        if ($fromTax === $toTax) {
            throw new InvalidArgumentException('Jalur pajak asal dan tujuan tidak boleh sama.');
        }

        if ($fromTax === TaxType::NON_PPN && $toTax === TaxType::PPN) {
            throw new InvalidArgumentException('Reklasifikasi dari NPN ke PPN dilarang oleh sistem karena material NPN tidak memiliki Faktur Pajak Masukan.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan reklasifikasi stok wajib diisi untuk jejak audit.');
        }

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity reklasifikasi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($itemId, $fromTax, $toTax, $qty, $reason, $referenceType) {
            $source = MaterialStock::where('item_id', $itemId)
                ->where('tax_type', $fromTax)
                ->lockForUpdate()
                ->first();

            $available = $source ? max(0.0, (float) $source->on_hand - (float) $source->allocation) : 0.0;
            if (! $source || $qty > $available) {
                $item = MasterItem::find($itemId);
                $namaItem = $item?->nama_master_item ?? "ID {$itemId}";
                throw new InvalidArgumentException(
                    "Stok bebas PPN untuk '{$namaItem}' tidak mencukupi. Tersedia bebas (non-alokasi): {$available}, diminta: {$qty}."
                );
            }

            $target = MaterialStock::firstOrCreate(
                ['item_id' => $itemId, 'tax_type' => $toTax],
                ['on_hand' => 0, 'allocation' => 0]
            );
            $target = MaterialStock::where('id', $target->id)->lockForUpdate()->first();

            $srcBefore = (float) $source->on_hand;
            $srcAfter = round($srcBefore - $qty, 2);
            $source->update(['on_hand' => $srcAfter]);

            $tgtBefore = (float) $target->on_hand;
            $tgtAfter = round($tgtBefore + $qty, 2);
            $target->update(['on_hand' => $tgtAfter]);

            $prefix = $referenceType === 'OPENING_BALANCE_SPLIT'
                ? 'Pecah Saldo Awal (PPN -> NPN)'
                : 'Reklasifikasi 1 Arah (PPN -> NPN)';

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'RECLASSIFY_OUT',
                qty: -$qty,
                before: $srcBefore,
                after: $srcAfter,
                remarks: "{$prefix}: {$reason}",
                referenceType: $referenceType,
                referenceId: $source->id,
                taxType: $fromTax
            );

            RecordMaterialMovement::record(
                itemId: $itemId,
                movementType: 'RECLASSIFY_IN',
                qty: $qty,
                before: $tgtBefore,
                after: $tgtAfter,
                remarks: "{$prefix}: {$reason}",
                referenceType: $referenceType,
                referenceId: $target->id,
                taxType: $toTax
            );

            return [
                'source' => $source->fresh(),
                'target' => $target->fresh(),
            ];
        });
    }

    /**
     * Pecah Saldo Awal (Opsi 3A): memindahkan sebagian saldo PPN (default migrasi) ke Non-PPN
     * tanpa mengubah total fisik material di gudang.
     *
     * @return array{source: MaterialStock, target: MaterialStock}
     */
    public function splitOpeningBalance(
        int $itemId,
        float $qtyToNonPpn,
        string $reason = 'Pecah saldo awal migrasi PPN / NPN'
    ): array {
        return $this->reclassifyStock(
            itemId: $itemId,
            fromTaxType: TaxType::PPN,
            toTaxType: TaxType::NON_PPN,
            qty: $qtyToNonPpn,
            reason: $reason,
            referenceType: 'OPENING_BALANCE_SPLIT'
        );
    }

    /**
     * Validasi ketersediaan BOM untuk FinishGoodItem tertentu terhadap Qty Order per jalur pajak.
     */
    public function checkBomShortages(int $finishGoodItemId, float $orderQty, string $taxType = TaxType::PPN): array
    {
        $taxType = TaxType::assertValid($taxType);
        $finishGood = FinishGoodItem::with(['materials.material.satuan', 'materials.satuan'])->find($finishGoodItemId);

        if (! $finishGood || ! $finishGood->materials) {
            return [];
        }

        $shortages = [];

        foreach ($finishGood->materials as $bom) {
            $kebutuhan = round($bom->calculateGrossRequirementInStockUnit($orderQty), 4);
            $available = $this->getAvailableStock($bom->master_item_id, $taxType);

            if ($kebutuhan > $available) {
                $shortages[] = [
                    'material_id'   => $bom->master_item_id,
                    'nama_material' => $bom->material?->nama_master_item ?? 'Material #' . $bom->master_item_id,
                    'tax_type'      => $taxType,
                    'kebutuhan'     => $kebutuhan,
                    'waste'         => (float) ($bom->waste ?? 0),
                    'tersedia'      => $available,
                    'kekurangan'    => round($kebutuhan - $available, 4),
                ];
            }
        }

        return $shortages;
    }
}
