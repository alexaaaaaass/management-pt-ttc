<?php

namespace App\Services\Inventory;

use App\Models\FinishGoodItem;
use App\Models\FinishGoodMovement;
use App\Models\FinishGoodStock;
use App\Models\Packaging;
use App\Models\SuratJalan;
use App\Support\TaxType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinishGoodStockService
{
    /**
     * Ambil stok fisik barang jadi di gudang (on_hand) per jalur pajak.
     */
    public function getAvailableStock(int $finishGoodItemId, string $taxType = TaxType::PPN): float
    {
        $taxType = TaxType::assertValid($taxType);

        $stock = FinishGoodStock::where('finish_good_item_id', $finishGoodItemId)
            ->where('tax_type', $taxType)
            ->first();

        if (! $stock) {
            return 0.0;
        }

        return max(0.0, (float) $stock->on_hand);
    }

    /**
     * Ambil sisa Buffer Stock bebas yang belum dikunci oleh Sales Order lain (on_hand - reserved) per jalur pajak.
     */
    public function getFreeBufferStock(int $finishGoodItemId, string $taxType = TaxType::PPN): float
    {
        $taxType = TaxType::assertValid($taxType);

        $stock = FinishGoodStock::where('finish_good_item_id', $finishGoodItemId)
            ->where('tax_type', $taxType)
            ->first();

        if (! $stock) {
            return 0.0;
        }

        return max(0.0, (float) $stock->on_hand - (float) ($stock->reserved ?? 0));
    }

    /**
     * Kunci / alokasikan Buffer Stock untuk Sales Order (Make-to-Stock) sesuai jalur pajak.
     */
    public function reserveStock(int $finishGoodItemId, float $qty, string $taxType = TaxType::PPN): FinishGoodStock
    {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity alokasi/reservasi stok harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($finishGoodItemId, $qty, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'reserved' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();
            $free = max(0.0, (float) $stock->on_hand - (float) ($stock->reserved ?? 0));

            if ($qty > $free) {
                $fg = FinishGoodItem::find($finishGoodItemId);
                $nama = $fg?->nama_barang ?? "ID {$finishGoodItemId}";
                $label = TaxType::label($taxType);
                throw new InvalidArgumentException("Buffer stock {$label} bebas '{$nama}' tidak mencukupi untuk dialokasikan. Tersedia bebas {$label}: " . number_format($free, 0, ',', '.') . ' pcs, dibutuhkan: ' . number_format($qty, 0, ',', '.') . ' pcs.');
            }

            $stock->update([
                'reserved' => round((float) ($stock->reserved ?? 0) + $qty, 2),
            ]);

            return $stock;
        });
    }

    /**
     * Lepaskan alokasi Buffer Stock (saat Surat Jalan dikirim atau Sales Order dibatalkan).
     */
    public function releaseReservedStock(int $finishGoodItemId, float $qty, string $taxType = TaxType::PPN): FinishGoodStock
    {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            return FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'reserved' => 0, 'blocked' => 0]
            );
        }

        return DB::transaction(function () use ($finishGoodItemId, $qty, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'reserved' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();
            $stock->update([
                'reserved' => max(0.0, round((float) ($stock->reserved ?? 0) - $qty, 2)),
            ]);

            return $stock;
        });
    }

    /**
     * Cek apakah stok barang jadi mencukupi untuk dikirim pada jalur pajak tertentu.
     */
    public function hasSufficientStock(int $finishGoodItemId, float $qtyRequired, string $taxType = TaxType::PPN): bool
    {
        return $this->getAvailableStock($finishGoodItemId, $taxType) >= $qtyRequired;
    }

    /**
     * Tambah stok barang jadi siap kirim (Packaging Selesai / Subcount In Barang Jadi / Rollback Surat Jalan).
     */
    public function increaseStock(
        int $finishGoodItemId,
        float $qty,
        ?Model $reference = null,
        string $source = 'PACKAGING',
        ?int $spkId = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): FinishGoodStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity penambahan stok barang jadi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($finishGoodItemId, $qty, $reference, $source, $spkId, $remarks, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();

            $before = (float) $stock->on_hand;
            $after = round($before + $qty, 2);

            $stock->update([
                'on_hand' => $after,
            ]);

            FinishGoodMovement::create([
                'finish_good_item_id' => $finishGoodItemId,
                'tax_type'            => $taxType,
                'spk_id'              => $spkId,
                'movement_type'       => 'IN',
                'source'              => $source,
                'qty'                 => $qty,
                'before_stock'        => $before,
                'after_stock'         => $after,
                'reference_type'      => $reference ? get_class($reference) : null,
                'reference_id'        => $reference?->getKey(),
                'user_id'             => auth()->id(),
                'remarks'             => $remarks ?: 'Penambahan Stok Barang Jadi (' . TaxType::label($taxType) . ')',
            ]);

            return $stock;
        });
    }

    /**
     * Kurangi stok barang jadi (Pengiriman Surat Jalan / Rollback Packaging / Rollback Subcount In).
     */
    public function decreaseStock(
        int $finishGoodItemId,
        float $qty,
        ?Model $reference = null,
        string $source = 'SURAT_JALAN',
        ?int $spkId = null,
        ?string $remarks = null,
        bool $allowNegative = false,
        string $taxType = TaxType::PPN
    ): FinishGoodStock {
        $taxType = TaxType::assertValid($taxType);

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity pengurangan stok barang jadi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($finishGoodItemId, $qty, $reference, $source, $spkId, $remarks, $allowNegative, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();

            $before = (float) $stock->on_hand;
            $label = TaxType::label($taxType);

            if (! $allowNegative && $qty > $before) {
                $fg = FinishGoodItem::find($finishGoodItemId);
                $nama = $fg?->nama_barang ?? "ID {$finishGoodItemId}";
                $otherTax = $taxType === TaxType::PPN ? TaxType::NON_PPN : TaxType::PPN;
                $otherOnHand = $this->getAvailableStock($finishGoodItemId, $otherTax);
                $hint = $otherOnHand > 0
                    ? ' (Stok ' . TaxType::label($otherTax) . ': ' . number_format($otherOnHand, 0, ',', '.') . ' pcs — tidak dapat dipakai lintas jalur pajak)'
                    : '';
                throw new InvalidArgumentException("Stok barang jadi {$label} '{$nama}' tidak mencukupi. Tersedia {$label}: " . number_format($before, 0, ',', '.') . ' pcs, dibutuhkan: ' . number_format($qty, 0, ',', '.') . " pcs{$hint}.");
            }

            $after = round($before - $qty, 2);

            $stock->update([
                'on_hand' => $after,
            ]);

            FinishGoodMovement::create([
                'finish_good_item_id' => $finishGoodItemId,
                'tax_type'            => $taxType,
                'spk_id'              => $spkId,
                'movement_type'       => 'OUT',
                'source'              => $source,
                'qty'                 => $qty,
                'before_stock'        => $before,
                'after_stock'         => $after,
                'reference_type'      => $reference ? get_class($reference) : null,
                'reference_id'        => $reference?->getKey(),
                'user_id'             => auth()->id(),
                'remarks'             => $remarks ?: "Pengeluaran Stok Barang Jadi ({$label})",
            ]);

            return $stock;
        });
    }

    /**
     * Catat penambahan stok blokir dari Packaging jenis 'blokir'.
     */
    public function increaseBlockedStock(
        int $finishGoodItemId,
        float $qty,
        ?Model $reference = null,
        ?int $spkId = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): FinishGoodStock {
        $taxType = TaxType::assertValid($taxType);

        return DB::transaction(function () use ($finishGoodItemId, $qty, $reference, $spkId, $remarks, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();
            $stock->update([
                'blocked' => round((float) $stock->blocked + $qty, 2),
            ]);

            FinishGoodMovement::create([
                'finish_good_item_id' => $finishGoodItemId,
                'tax_type'            => $taxType,
                'spk_id'              => $spkId,
                'movement_type'       => 'BLOCK',
                'source'              => 'PACKAGING',
                'qty'                 => $qty,
                'before_stock'        => (float) $stock->on_hand,
                'after_stock'         => (float) $stock->on_hand,
                'reference_type'      => $reference ? get_class($reference) : null,
                'reference_id'        => $reference?->getKey(),
                'user_id'             => auth()->id(),
                'remarks'             => $remarks ?: 'Barang Jadi Diblokir (QC Hold)',
            ]);

            return $stock;
        });
    }

    /**
     * Kurangi stok blokir (saat Packaging jenis 'blokir' dihapus/diedit).
     */
    public function decreaseBlockedStock(
        int $finishGoodItemId,
        float $qty,
        ?Model $reference = null,
        ?int $spkId = null,
        ?string $remarks = null,
        string $taxType = TaxType::PPN
    ): FinishGoodStock {
        $taxType = TaxType::assertValid($taxType);

        return DB::transaction(function () use ($finishGoodItemId, $qty, $taxType) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();
            $stock->update([
                'blocked' => max(0.0, round((float) $stock->blocked - $qty, 2)),
            ]);

            return $stock;
        });
    }

    /**
     * Penyesuaian stok manual (Stock Opname / Adjustment) pada jalur pajak tertentu.
     */
    public function adjustStock(
        int $finishGoodItemId,
        float $newOnHand,
        ?string $remarks = null,
        string $taxType = TaxType::PPN,
        ?float $newBlocked = null
    ): FinishGoodStock {
        $taxType = TaxType::assertValid($taxType);

        return DB::transaction(function () use ($finishGoodItemId, $newOnHand, $remarks, $taxType, $newBlocked) {
            $stock = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $taxType],
                ['on_hand' => 0, 'blocked' => 0]
            );

            $stock = FinishGoodStock::where('id', $stock->id)->lockForUpdate()->first();

            $before = (float) $stock->on_hand;
            $targetOnHand = max(0.0, round($newOnHand, 2));
            $diff = round($targetOnHand - $before, 2);

            $beforeBlocked = (float) ($stock->blocked ?? 0);
            $targetBlocked = $newBlocked !== null ? max(0.0, round($newBlocked, 2)) : $beforeBlocked;
            $blockedDiff = round($targetBlocked - $beforeBlocked, 2);

            $stock->update([
                'on_hand' => $targetOnHand,
                'blocked' => $targetBlocked,
            ]);

            if ($diff != 0.0 || $blockedDiff != 0.0) {
                $parts = [];
                if ($diff != 0.0) {
                    $parts[] = 'On Hand: ' . ($diff > 0 ? "+{$diff}" : "{$diff}");
                }
                if ($blockedDiff != 0.0) {
                    $parts[] = 'Blocked: ' . ($blockedDiff > 0 ? "+{$blockedDiff}" : "{$blockedDiff}");
                }

                FinishGoodMovement::create([
                    'finish_good_item_id' => $finishGoodItemId,
                    'tax_type'            => $taxType,
                    'spk_id'              => null,
                    'movement_type'       => 'ADJUSTMENT',
                    'source'              => 'MANUAL_ADJUSTMENT',
                    'qty'                 => abs($diff != 0.0 ? $diff : $blockedDiff),
                    'before_stock'        => $before,
                    'after_stock'         => $targetOnHand,
                    'reference_type'      => FinishGoodStock::class,
                    'reference_id'        => $stock->id,
                    'user_id'             => auth()->id(),
                    'remarks'             => ($remarks ?: 'Penyesuaian Stok Manual') . ' (' . implode(', ', $parts) . ')',
                ]);
            }

            return $stock;
        });
    }

    /**
     * Reklasifikasi 1 Arah Stok Barang Jadi: HANYA PPN -> NON_PPN (atau Pecah Saldo Awal).
     */
    public function reclassifyStock(
        int $finishGoodItemId,
        string $fromTaxType,
        string $toTaxType,
        float $qty,
        string $reason,
        string $source = 'TAX_RECLASSIFICATION'
    ): array {
        $fromTax = TaxType::assertValid($fromTaxType);
        $toTax = TaxType::assertValid($toTaxType);

        if ($fromTax === $toTax) {
            throw new InvalidArgumentException('Jalur pajak asal dan tujuan tidak boleh sama.');
        }

        if ($fromTax === TaxType::NON_PPN && $toTax === TaxType::PPN) {
            throw new InvalidArgumentException('Reklasifikasi barang jadi dari NPN ke PPN dilarang oleh sistem.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan reklasifikasi stok wajib diisi.');
        }

        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity reklasifikasi harus lebih besar dari 0.');
        }

        return DB::transaction(function () use ($finishGoodItemId, $fromTax, $toTax, $qty, $reason, $source) {
            $src = FinishGoodStock::where('finish_good_item_id', $finishGoodItemId)
                ->where('tax_type', $fromTax)
                ->lockForUpdate()
                ->first();

            $free = $src ? max(0.0, (float) $src->on_hand - (float) ($src->reserved ?? 0)) : 0.0;
            if (! $src || $qty > $free) {
                throw new InvalidArgumentException("Buffer stock bebas PPN tidak mencukupi. Tersedia bebas: {$free} pcs, diminta: {$qty} pcs.");
            }

            $tgt = FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $finishGoodItemId, 'tax_type' => $toTax],
                ['on_hand' => 0, 'reserved' => 0, 'blocked' => 0]
            );
            $tgt = FinishGoodStock::where('id', $tgt->id)->lockForUpdate()->first();

            $srcBefore = (float) $src->on_hand;
            $srcAfter = round($srcBefore - $qty, 2);
            $src->update(['on_hand' => $srcAfter]);

            $tgtBefore = (float) $tgt->on_hand;
            $tgtAfter = round($tgtBefore + $qty, 2);
            $tgt->update(['on_hand' => $tgtAfter]);

            $label = $source === 'OPENING_BALANCE_SPLIT'
                ? 'Pecah Saldo Awal FG (PPN -> NPN)'
                : 'Reklasifikasi 1 Arah FG (PPN -> NPN)';

            FinishGoodMovement::create([
                'finish_good_item_id' => $finishGoodItemId,
                'tax_type'            => $fromTax,
                'movement_type'       => 'OUT',
                'source'              => $source,
                'qty'                 => $qty,
                'before_stock'        => $srcBefore,
                'after_stock'         => $srcAfter,
                'reference_type'      => FinishGoodStock::class,
                'reference_id'        => $src->id,
                'user_id'             => auth()->id(),
                'remarks'             => "{$label}: {$reason}",
            ]);

            FinishGoodMovement::create([
                'finish_good_item_id' => $finishGoodItemId,
                'tax_type'            => $toTax,
                'movement_type'       => 'IN',
                'source'              => $source,
                'qty'                 => $qty,
                'before_stock'        => $tgtBefore,
                'after_stock'         => $tgtAfter,
                'reference_type'      => FinishGoodStock::class,
                'reference_id'        => $tgt->id,
                'user_id'             => auth()->id(),
                'remarks'             => "{$label}: {$reason}",
            ]);

            return ['source' => $src->fresh(), 'target' => $tgt->fresh()];
        });
    }

    /**
     * Sinkronisasi histori Packaging, Subcount In (Barang Jadi), dan Surat Jalan ke FinishGoodStock.
     */
    public function syncExistingStock(): int
    {
        return DB::transaction(function () {
            $count = 0;

            foreach (FinishGoodItem::all() as $fg) {
                FinishGoodStock::firstOrCreate(
                    ['finish_good_item_id' => $fg->id, 'tax_type' => TaxType::PPN],
                    ['on_hand' => 0, 'blocked' => 0]
                );
                $count++;
            }

            $packagings = Packaging::with('spk.salesOrder')->orderBy('id')->get();
            foreach ($packagings as $pkg) {
                $fgId = $pkg->spk?->salesOrder?->itemable_id;
                $itemableType = $pkg->spk?->salesOrder?->itemable_type;
                $taxType = $pkg->spk?->resolved_tax_type ?? TaxType::PPN;

                if (! $fgId || ($itemableType && $itemableType !== FinishGoodItem::class)) {
                    continue;
                }

                $alreadyRecorded = FinishGoodMovement::where('reference_type', Packaging::class)
                    ->where('reference_id', $pkg->id)
                    ->exists();

                if (! $alreadyRecorded && (float) $pkg->grand_total > 0) {
                    if ($pkg->jenis_transfer === 'blokir') {
                        $this->increaseBlockedStock(
                            finishGoodItemId: (int) $fgId,
                            qty: (float) $pkg->grand_total,
                            reference: $pkg,
                            spkId: $pkg->spk_id,
                            remarks: 'Hasil Packaging (Blokir) - ' . $pkg->kode_packaging,
                            taxType: $taxType
                        );
                    } else {
                        $this->increaseStock(
                            finishGoodItemId: (int) $fgId,
                            qty: (float) $pkg->grand_total,
                            reference: $pkg,
                            source: 'PACKAGING',
                            spkId: $pkg->spk_id,
                            remarks: 'Hasil Packaging Produksi - ' . $pkg->kode_packaging,
                            taxType: $taxType
                        );
                    }
                }
            }

            $suratJalans = SuratJalan::with(['salesOrder', 'spk'])->orderBy('id')->get();
            foreach ($suratJalans as $sj) {
                if ($sj->salesOrder?->mode !== 'SPK') {
                    continue;
                }

                $fgId = $sj->salesOrder?->itemable_id;
                if (! $fgId || (float) $sj->qty_pengiriman <= 0) {
                    continue;
                }

                $alreadyRecorded = FinishGoodMovement::where('reference_type', SuratJalan::class)
                    ->where('reference_id', $sj->id)
                    ->exists();

                if (! $alreadyRecorded) {
                    $this->decreaseStock(
                        finishGoodItemId: (int) $fgId,
                        qty: (float) $sj->qty_pengiriman,
                        reference: $sj,
                        source: 'SURAT_JALAN',
                        spkId: $sj->spk_id,
                        remarks: 'Pengiriman Surat Jalan - ' . $sj->kode_surat_jalan,
                        allowNegative: true,
                        taxType: $sj->resolved_tax_type
                    );
                }
            }

            return $count;
        });
    }
}
