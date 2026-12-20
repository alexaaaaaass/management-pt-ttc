<?php

namespace App\Services\Finance;

use App\Models\MasterSupplier;
use App\Models\PenerimaanBarang;
use App\Models\PoBilling;
use App\Models\SubcountIn;
use App\Support\MoneyHelper;
use App\Support\TaxType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PoBillingService
{
    /**
     * Generate Kode Tagihan Supplier / Subcount (BILL-Ymd-001)
     */
    public function generateKodeTagihan(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $dateStr = $date->format('Ymd');

        $last = PoBilling::where('kode_tagihan', 'like', "BILL-{$dateStr}-%")
            ->orderByDesc('id')
            ->first();

        $nextNumber = 1;
        if ($last && preg_match('/BILL-' . $dateStr . '-(\d+)$/', $last->kode_tagihan, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $count = PoBilling::whereDate('created_at', $date->toDateString())->count();
            $nextNumber = $count + 1;
        }

        return "BILL-{$dateStr}-" . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Susun draft baris tagihan jasa dari dokumen Subcount In.
     * Otomatis menarik qty diterima, link SPK/FG/Material, dan estimasi harga_jasa dari Subcount Out bila tersedia.
     */
    public function buildSubcountDraftItems(SubcountIn $subcountIn): array
    {
        $subcountIn->loadMissing([
            'subcountOut.items',
            'items.spk.salesOrder',
            'items.finishGoodItem',
            'items.itemHasil',
            'items.itemAsal',
            'items.subcountOut.items',
        ]);

        $outItems = $subcountIn->resolved_subcount_out?->items ?? collect();
        $draft = [];

        foreach ($subcountIn->items->values() as $idx => $inItem) {
            $matchedOut = null;
            if ($inItem->spk_id) {
                $matchedOut = $outItems->firstWhere('spk_id', $inItem->spk_id);
            }
            if (! $matchedOut && $inItem->item_asal_id) {
                $matchedOut = $outItems->firstWhere('item_id', $inItem->item_asal_id);
            }
            if (! $matchedOut) {
                $matchedOut = $outItems->get($idx);
            }

            $baseName = $inItem->finishGoodItem?->nama_barang
                ?? $inItem->itemHasil?->nama_master_item
                ?? $inItem->itemAsal?->nama_master_item
                ?? $matchedOut?->nama_produk
                ?? $inItem->spk?->salesOrder?->product_name
                ?? 'Jasa Subcount';

            $spkNo = $inItem->spk?->no_spk;
            $itemName = $spkNo ? "{$baseName} — SPK {$spkNo}" : $baseName;

            $qty = round((float) ($inItem->qty_diterima ?? 0), 2);
            $harga = round((float) ($matchedOut?->harga_jasa ?? 0), 2);
            $subtotal = round($qty * $harga, 2);

            $draft[] = [
                'item_id'             => $inItem->item_hasil_id ?: $inItem->item_asal_id,
                'subcount_in_item_id' => $inItem->id,
                'spk_id'              => $inItem->spk_id,
                'finish_good_item_id' => $inItem->finish_good_item_id,
                'item_name'           => $itemName,
                'qty'                 => $qty,
                'harga'               => $harga,
                'diskon'              => 0.0,
                'subtotal'            => $subtotal,
            ];
        }

        return $draft;
    }

    /**
     * Kalkulasi total barang/jasa (DPP), PPN, PPh 23, ongkir, DP, dan grand total netto tagihan.
     */
    public function calculateTotals(
        array $items,
        float $ppn = 0.0,
        float $ongkir = 0.0,
        float $dp = 0.0,
        float $pph23 = 0.0
    ): array {
        $totalBarang = 0.0;

        foreach ($items as $item) {
            $qty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
            $harga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
            $diskon = (float) ($item['diskon'] ?? 0);

            $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);
            $totalBarang += $subtotal;
        }

        $totalBarang = round($totalBarang, 2);
        $ppn = max(0.0, round($ppn, 2));
        $ongkir = max(0.0, round($ongkir, 2));
        $dp = max(0.0, round($dp, 2));
        $pph23 = max(0.0, round($pph23, 2));
        $grandTotal = max(0.0, round($totalBarang + $ppn + $ongkir - $pph23 - $dp, 2));

        return [
            'total_barang' => $totalBarang,
            'ppn'          => $ppn,
            'pph23'        => $pph23,
            'ongkir'       => $ongkir,
            'dp'           => $dp,
            'grand_total'  => $grandTotal,
        ];
    }

    protected function validateAndNormalizeDp(array $totals, array &$data): void
    {
        $dp = (float) ($totals['dp'] ?? 0);
        $maxDp = max(0.0, round(
            (float) ($totals['total_barang'] ?? 0)
            + (float) ($totals['ppn'] ?? 0)
            + (float) ($totals['ongkir'] ?? 0)
            - (float) ($totals['pph23'] ?? 0),
            2
        ));

        if ($dp > $maxDp + 0.01) {
            throw ValidationException::withMessages([
                'dp' => 'Uang Muka / DP tidak boleh melebihi total tagihan setelah PPh 23 (Rp ' . number_format($maxDp, 0, ',', '.') . ').',
            ]);
        }

        if ($dp <= 0) {
            $data['coa_dp_id'] = null;
            $data['bukti_dp'] = null;
        } elseif (! empty($data['coa_dp_id'])) {
            $data['coa_dp_id'] = (int) $data['coa_dp_id'];
        }
    }

    /**
     * Buat Tagihan baru dari LPB (PO) atau dari Penerimaan Subcount (Subcount In).
     */
    public function createBilling(array $data): PoBilling
    {
        return DB::transaction(function () use ($data) {
            $sourceType = $data['source_type']
                ?? (! empty($data['subcount_in_id']) ? PoBilling::SOURCE_SUBCOUNT_IN : PoBilling::SOURCE_PO_LPB);

            if (! in_array($sourceType, [PoBilling::SOURCE_PO_LPB, PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true)) {
                throw ValidationException::withMessages([
                    'source_type' => 'Sumber tagihan tidak valid.',
                ]);
            }

            $data['source_type'] = $sourceType;
            $itemsData = $data['items'] ?? [];
            unset($data['items']);

            if ($sourceType === PoBilling::SOURCE_VENDOR_JASA) {
                $supplierId = $data['supplier_id'] ?? null;
                if (! $supplierId) {
                    throw ValidationException::withMessages([
                        'supplier_id' => 'Vendor Jasa harus dipilih.',
                    ]);
                }

                $supplier = MasterSupplier::findOrFail($supplierId);
                $coaBebanId = ! empty($data['coa_beban_id'])
                    ? (int) $data['coa_beban_id']
                    : $supplier->default_coa_beban_id;

                if (! $coaBebanId) {
                    throw ValidationException::withMessages([
                        'coa_beban_id' => 'Akun COA Beban Jasa harus dipilih.',
                    ]);
                }

                if (empty($itemsData)) {
                    throw ValidationException::withMessages([
                        'items' => 'Rincian pekerjaan / jasa tidak boleh kosong.',
                    ]);
                }

                $data['penerimaan_barang_id'] = null;
                $data['purchase_order_id'] = null;
                $data['subcount_in_id'] = null;
                $data['subcount_out_id'] = null;
                $data['supplier_id'] = $supplier->id;
                $data['coa_beban_id'] = $coaBebanId;

                $baseTotals = $this->calculateTotals(items: $itemsData);
                $dpp = $baseTotals['total_barang'];

                $ppnRate = isset($data['ppn_rate']) && $data['ppn_rate'] !== ''
                    ? (float) $data['ppn_rate']
                    : ($supplier->is_pkp ? 11.0 : 0.0);
                $ppn = round($dpp * ($ppnRate / 100), 2);

                $pph23Rate = isset($data['pph23_rate']) && $data['pph23_rate'] !== ''
                    ? (float) $data['pph23_rate']
                    : (float) ($supplier->default_pph23_rate ?? 0);
                $pph23 = $pph23Rate > 0
                    ? round($dpp * ($pph23Rate / 100), 2)
                    : (float) (MoneyHelper::clean($data['pph23'] ?? 0) ?? 0);

                $ongkir = (float) (MoneyHelper::clean($data['ongkir'] ?? 0) ?? 0);
                $dp = (float) (MoneyHelper::clean($data['dp'] ?? 0) ?? 0);

                $totals = $this->calculateTotals(
                    items: $itemsData,
                    ppn: $ppn,
                    ongkir: $ongkir,
                    dp: $dp,
                    pph23: $pph23
                );

                if (empty($data['kode_tagihan']) || $data['kode_tagihan'] === 'AUTO') {
                    $data['kode_tagihan'] = $this->generateKodeTagihan();
                }
                $data['periode'] = $data['periode'] ?? now()->year;
                $data['total_barang'] = $totals['total_barang'];
                $data['ppn_rate'] = $ppnRate;
                $data['ppn'] = $totals['ppn'];
                $data['pph23_rate'] = $pph23Rate;
                $data['pph23'] = $totals['pph23'];
                $data['ongkir'] = $totals['ongkir'];
                $data['dp'] = $totals['dp'];
                $data['grand_total'] = $totals['grand_total'];
                $this->validateAndNormalizeDp($totals, $data);

                /** @var PoBilling $billing */
                $billing = PoBilling::create($data);

                foreach (array_values($itemsData) as $item) {
                    $qty = (float) (MoneyHelper::clean($item['qty'] ?? 1) ?? 1);
                    $harga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
                    $diskon = (float) ($item['diskon'] ?? 0);
                    $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);

                    $billing->items()->create([
                        'item_id'   => null,
                        'item_name' => trim((string) ($item['item_name'] ?? 'Jasa Vendor')) ?: 'Jasa Vendor',
                        'qty'       => $qty,
                        'harga'     => $harga,
                        'diskon'    => $diskon,
                        'subtotal'  => $subtotal,
                    ]);
                }

                app(TreasuryService::class)->syncPoBilling($billing);

                return $billing->load('items');
            }

            if ($sourceType === PoBilling::SOURCE_SUBCOUNT_IN) {
                $subcountInId = $data['subcount_in_id'] ?? null;
                if (! $subcountInId) {
                    throw ValidationException::withMessages([
                        'subcount_in_id' => 'Penerimaan Subcount (Subcount In) harus dipilih.',
                    ]);
                }

                if (PoBilling::where('subcount_in_id', $subcountInId)->exists()) {
                    throw ValidationException::withMessages([
                        'subcount_in_id' => 'Subcount In ini sudah memiliki Tagihan Vendor (Billing).',
                    ]);
                }

                $subcountIn = SubcountIn::with([
                    'supplier',
                    'subcountOut.supplier',
                    'subcountOut.items',
                    'items.spk.salesOrder',
                    'items.finishGoodItem',
                    'items.itemHasil',
                    'items.itemAsal',
                ])->findOrFail($subcountInId);

                $supplierId = $data['supplier_id'] ?? $subcountIn->resolved_supplier?->id;
                if (! $supplierId) {
                    throw ValidationException::withMessages([
                        'supplier_id' => 'Vendor Subcount tidak ditemukan pada dokumen Subcount In.',
                    ]);
                }

                $data['penerimaan_barang_id'] = null;
                $data['purchase_order_id'] = null;
                $data['subcount_in_id'] = $subcountIn->id;
                $data['subcount_out_id'] = $data['subcount_out_id'] ?? $subcountIn->resolved_subcount_out?->id;
                $data['supplier_id'] = $supplierId;

                if (empty($itemsData)) {
                    $itemsData = $this->buildSubcountDraftItems($subcountIn);
                }

                if (empty($itemsData)) {
                    throw ValidationException::withMessages([
                        'items' => 'Rincian item jasa Subcount tidak boleh kosong.',
                    ]);
                }

                $baseTotals = $this->calculateTotals(items: $itemsData);
                $dpp = $baseTotals['total_barang'];

                $ppnRate = isset($data['ppn_rate']) && $data['ppn_rate'] !== ''
                    ? (float) $data['ppn_rate']
                    : TaxType::defaultPpnRate($subcountIn->resolved_tax_type);
                $ppn = round($dpp * ($ppnRate / 100), 2);

                $pph23Rate = isset($data['pph23_rate']) && $data['pph23_rate'] !== ''
                    ? (float) $data['pph23_rate']
                    : 0.0;
                $pph23 = $pph23Rate > 0
                    ? round($dpp * ($pph23Rate / 100), 2)
                    : (float) (MoneyHelper::clean($data['pph23'] ?? 0) ?? 0);

                $ongkir = (float) (MoneyHelper::clean($data['ongkir'] ?? 0) ?? 0);
                $dp = (float) (MoneyHelper::clean($data['dp'] ?? 0) ?? 0);

                $totals = $this->calculateTotals(
                    items: $itemsData,
                    ppn: $ppn,
                    ongkir: $ongkir,
                    dp: $dp,
                    pph23: $pph23
                );

                if (empty($data['kode_tagihan']) || $data['kode_tagihan'] === 'AUTO') {
                    $data['kode_tagihan'] = $this->generateKodeTagihan();
                }
                $data['periode'] = $data['periode'] ?? now()->year;
                $data['total_barang'] = $totals['total_barang'];
                $data['ppn_rate'] = $ppnRate ?? 0.0;
                $data['ppn'] = $totals['ppn'];
                $data['pph23_rate'] = $pph23Rate;
                $data['pph23'] = $totals['pph23'];
                $data['ongkir'] = $totals['ongkir'];
                $data['dp'] = $totals['dp'];
                $data['grand_total'] = $totals['grand_total'];
                $this->validateAndNormalizeDp($totals, $data);

                /** @var PoBilling $billing */
                $billing = PoBilling::create($data);

                $inItemsList = $subcountIn->items->values();
                foreach (array_values($itemsData) as $idx => $item) {
                    $qty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
                    $harga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
                    $diskon = (float) ($item['diskon'] ?? 0);
                    $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);
                    $fallbackIn = $inItemsList->get($idx);

                    $billing->items()->create([
                        'item_id'             => $item['item_id'] ?? ($fallbackIn?->item_hasil_id ?: $fallbackIn?->item_asal_id),
                        'subcount_in_item_id' => $item['subcount_in_item_id'] ?? $fallbackIn?->id,
                        'spk_id'              => $item['spk_id'] ?? $fallbackIn?->spk_id,
                        'finish_good_item_id' => $item['finish_good_item_id'] ?? $fallbackIn?->finish_good_item_id,
                        'item_name'           => $item['item_name'] ?? 'Jasa Subcount',
                        'qty'                 => $qty,
                        'harga'               => $harga,
                        'diskon'              => $diskon,
                        'subtotal'            => $subtotal,
                    ]);
                }

                app(TreasuryService::class)->syncPoBilling($billing);

                return $billing->load('items');
            }

            // =================================================================
            // SOURCE: PO_LPB (Alur Pembelian Material Reguler via LPB)
            // =================================================================
            $lpbId = $data['penerimaan_barang_id'] ?? null;
            if (! $lpbId) {
                throw ValidationException::withMessages([
                    'penerimaan_barang_id' => 'Penerimaan Barang (LPB) harus dipilih.',
                ]);
            }

            if (PoBilling::where('penerimaan_barang_id', $lpbId)->exists()) {
                throw ValidationException::withMessages([
                    'penerimaan_barang_id' => 'Penerimaan Barang ini sudah memiliki tagihan PO Billing.',
                ]);
            }

            $lpb = PenerimaanBarang::with(['purchaseOrder', 'items.purchaseOrderItem.item'])->findOrFail($lpbId);

            if (empty($data['kode_tagihan']) || $data['kode_tagihan'] === 'AUTO') {
                $data['kode_tagihan'] = $this->generateKodeTagihan();
            }

            $data['purchase_order_id'] = $data['purchase_order_id'] ?? $lpb->purchase_order_id;
            $data['supplier_id'] = $data['supplier_id'] ?? $lpb->purchaseOrder?->supplier_id;
            $data['subcount_in_id'] = null;
            $data['subcount_out_id'] = null;
            $data['periode'] = $data['periode'] ?? now()->year;

            $lpbTaxType = $lpb->resolved_tax_type;
            $baseTotals = $this->calculateTotals(items: $itemsData);
            if ($lpbTaxType === TaxType::NON_PPN) {
                $ppnRate = 0.0;
                $ppn = 0.0;
            } else {
                $ppnRate = isset($data['ppn_rate']) && $data['ppn_rate'] !== ''
                    ? (float) $data['ppn_rate']
                    : ($lpb->purchaseOrder?->ppn !== null ? (float) $lpb->purchaseOrder->ppn : 11.0);
                $ppn = isset($data['ppn']) && $data['ppn'] !== '' && $data['ppn'] !== null
                    ? (float) (MoneyHelper::clean($data['ppn']) ?? 0)
                    : round($baseTotals['total_barang'] * ($ppnRate / 100), 2);
            }

            $ongkir = (float) (MoneyHelper::clean($data['ongkir'] ?? 0) ?? 0);
            $dp = (float) (MoneyHelper::clean($data['dp'] ?? 0) ?? 0);
            $pph23Rate = (float) ($data['pph23_rate'] ?? 0);
            $pph23 = (float) (MoneyHelper::clean($data['pph23'] ?? 0) ?? 0);

            $totals = $this->calculateTotals(
                items: $itemsData,
                ppn: $ppn,
                ongkir: $ongkir,
                dp: $dp,
                pph23: $pph23
            );

            $data['total_barang'] = $totals['total_barang'];
            $data['ppn_rate'] = $ppnRate;
            $data['ppn'] = $totals['ppn'];
            $data['pph23_rate'] = $pph23Rate;
            $data['pph23'] = $totals['pph23'];
            $data['ongkir'] = $totals['ongkir'];
            $data['dp'] = $totals['dp'];
            $data['grand_total'] = $totals['grand_total'];
            $this->validateAndNormalizeDp($totals, $data);

            /** @var PoBilling $billing */
            $billing = PoBilling::create($data);

            $lpbItemsByName = $lpb->items->keyBy(fn ($it) => $it->purchaseOrderItem?->item?->nama_master_item ?? '');
            $lpbItemsList = $lpb->items->values();

            foreach (array_values($itemsData) as $idx => $item) {
                $qty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
                $harga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
                $diskon = (float) ($item['diskon'] ?? 0);
                $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);

                if (empty($item['item_id'])) {
                    $matched = $lpbItemsByName->get($item['item_name'] ?? '') ?? $lpbItemsList->get($idx);
                    $item['item_id'] = $matched?->purchaseOrderItem?->item_id;
                }

                $billing->items()->create([
                    'item_id'   => $item['item_id'] ?? null,
                    'item_name' => $item['item_name'] ?? 'Item',
                    'qty'       => $qty,
                    'harga'     => $harga,
                    'diskon'    => $diskon,
                    'subtotal'  => $subtotal,
                ]);
            }

            app(TreasuryService::class)->syncPoBilling($billing);

            return $billing->load('items');
        });
    }

    /**
     * Update data tagihan supplier / subcount
     */
    public function updateBilling(PoBilling $billing, array $data): PoBilling
    {
        return DB::transaction(function () use ($billing, $data) {
            $itemsData = $data['items'] ?? null;
            unset($data['items']);

            $oldTagihanProof = $billing->bukti_tagihan;
            $oldDpProof = $billing->bukti_dp;

            if ($itemsData !== null) {
                $baseTotals = $this->calculateTotals(items: $itemsData);
                $dpp = $baseTotals['total_barang'];

                $ppnRate = array_key_exists('ppn_rate', $data) && $data['ppn_rate'] !== '' && $data['ppn_rate'] !== null
                    ? (float) $data['ppn_rate']
                    : null;
                $ppn = ($billing->isSubcount() || $billing->isVendorJasa()) && $ppnRate !== null
                    ? round($dpp * ($ppnRate / 100), 2)
                    : (float) (MoneyHelper::clean($data['ppn'] ?? $billing->ppn) ?? 0);

                $pph23Rate = array_key_exists('pph23_rate', $data) && $data['pph23_rate'] !== '' && $data['pph23_rate'] !== null
                    ? (float) $data['pph23_rate']
                    : (float) ($billing->pph23_rate ?? 0);
                $pph23 = $pph23Rate > 0
                    ? round($dpp * ($pph23Rate / 100), 2)
                    : (float) (MoneyHelper::clean($data['pph23'] ?? 0) ?? 0);

                $ongkir = (float) (MoneyHelper::clean($data['ongkir'] ?? $billing->ongkir) ?? 0);
                $dp = (float) (MoneyHelper::clean($data['dp'] ?? $billing->dp) ?? 0);

                $totals = $this->calculateTotals(
                    items: $itemsData,
                    ppn: $ppn,
                    ongkir: $ongkir,
                    dp: $dp,
                    pph23: $pph23
                );

                $data['total_barang'] = $totals['total_barang'];
                $data['ppn'] = $totals['ppn'];
                $data['pph23_rate'] = $pph23Rate;
                $data['pph23'] = $totals['pph23'];
                $data['ongkir'] = $totals['ongkir'];
                $data['dp'] = $totals['dp'];
                $data['grand_total'] = $totals['grand_total'];
                $this->validateAndNormalizeDp($totals, $data);

                $billing->update($data);

                $billing->items()->delete();
                foreach ($itemsData as $item) {
                    $qty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
                    $harga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
                    $diskon = (float) ($item['diskon'] ?? 0);
                    $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);

                    $billing->items()->create([
                        'item_id'             => $item['item_id'] ?? null,
                        'subcount_in_item_id' => $item['subcount_in_item_id'] ?? null,
                        'spk_id'              => $item['spk_id'] ?? null,
                        'finish_good_item_id' => $item['finish_good_item_id'] ?? null,
                        'item_name'           => $item['item_name'] ?? 'Item',
                        'qty'                 => $qty,
                        'harga'               => $harga,
                        'diskon'              => $diskon,
                        'subtotal'            => $subtotal,
                    ]);
                }
            } else {
                $billing->update($data);
            }

            if (filled($oldTagihanProof) && array_key_exists('bukti_tagihan', $data) && $oldTagihanProof !== $billing->bukti_tagihan) {
                $this->deleteProofFileAfterCommit($oldTagihanProof);
            }
            if (filled($oldDpProof) && array_key_exists('bukti_dp', $data) && $oldDpProof !== $billing->bukti_dp) {
                $this->deleteProofFileAfterCommit($oldDpProof);
            }

            app(TreasuryService::class)->syncPoBilling($billing);

            return $billing->load('items');
        });
    }

    /**
     * Hapus tagihan dengan proteksi riwayat pembayaran
     */
    public function deleteBilling(PoBilling $billing): bool
    {
        return DB::transaction(function () use ($billing) {
            if ($billing->payments()->exists()) {
                throw new \Exception('Tidak dapat menghapus Tagihan Supplier karena sudah memiliki riwayat pembayaran.');
            }

            $oldTagihanProof = $billing->bukti_tagihan;
            $oldDpProof = $billing->bukti_dp;

            app(TreasuryService::class)->deletePoBilling($billing);
            $billing->items()->delete();

            $deleted = (bool) $billing->delete();

            if ($deleted) {
                if (filled($oldTagihanProof)) {
                    $this->deleteProofFileAfterCommit($oldTagihanProof);
                }
                if (filled($oldDpProof)) {
                    $this->deleteProofFileAfterCommit($oldDpProof);
                }
            }

            return $deleted;
        });
    }

    protected function deleteProofFileAfterCommit(string $path): void
    {
        $relative = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return;
        }

        DB::afterCommit(function () use ($relative): void {
            foreach (['public', 'local'] as $diskName) {
                $disk = Storage::disk($diskName);
                if ($disk->exists($relative)) {
                    $disk->delete($relative);
                }
            }
        });
    }

    /**
     * Cek apakah billing dapat dihapus
     */
    public function canDelete(PoBilling $billing): bool
    {
        return ! $billing->payments()->exists();
    }
}
