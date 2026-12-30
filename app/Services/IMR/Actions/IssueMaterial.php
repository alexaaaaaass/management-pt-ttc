<?php

namespace App\Services\IMR\Actions;

use App\Models\ImrPrinting;
use App\Models\MaterialStock;
use App\Services\IMR\Actions\UpdateIssueStatus;
use App\Services\MaterialMovement\RecordMaterialMovement;
use App\Services\Pracetak\PracetakCostingService;
use Illuminate\Support\Facades\DB;

class IssueMaterial
{
    public function __construct(
        protected UpdateIssueStatus $statusUpdater,
        protected RecordMaterialMovement $movement,
    ) {}

    public function handle(
        ImrPrinting $imr,
        array $data
    ): void {
        DB::transaction(function () use ($imr, $data) {
            if (! in_array($imr->status, ['Approved', 'Partial', 'Partial Issued'], true)) {
                throw new \DomainException("IMR {$imr->no_imr} berstatus '{$imr->status}' dan tidak dapat diproses untuk pengeluaran material.");
            }

            $imr->loadMissing([
                'spk.salesOrder',
                'items.item.stocks',
                'pracetakProcess',
                'plateArchive',
            ]);

            $taxType = $imr->resolved_tax_type;
            $taxLabel = \App\Support\TaxType::label($taxType);
            $anyProcessed = false;
            $qtyByImrItemId = $this->resolveIssueQuantities($imr, $data['items'] ?? []);

            foreach ($imr->items as $item) {
                $qtyIssue = (float) ($qtyByImrItemId[$item->id] ?? 0);

                if ($qtyIssue <= 0) {
                    continue;
                }

                $remaining = (float) $item->qty_approved - (float) $item->qty_issued;

                if ($qtyIssue > $remaining) {
                    throw new \DomainException("Qty Issue {$item->item->nama_master_item} melebihi sisa Qty Approved ({$remaining}).");
                }

                $stock = MaterialStock::where('item_id', $item->item_id)
                    ->where('tax_type', $taxType)
                    ->lockForUpdate()
                    ->first();

                if (! $stock) {
                    throw new \DomainException("Stok {$taxLabel} untuk material {$item->item->nama_master_item} tidak ditemukan.");
                }

                // Cek fisik on_hand pada bucket jalur pajak SPK ini
                if ($qtyIssue > (float) $stock->on_hand) {
                    throw new \DomainException("Stok fisik {$taxLabel} {$item->item->nama_master_item} di gudang hanya {$stock->on_hand} {$item->satuan}.");
                }

                // Fix bug: increment qty_issued tepat 1 kali saja
                $item->increment('qty_issued', $qtyIssue);

                $stockBefore = (float) $stock->on_hand;
                $newOnHand = max(0, round($stockBefore - $qtyIssue, 4));
                $newAllocation = max(0, round((float) $stock->allocation - $qtyIssue, 4));

                $stock->update([
                    'on_hand'    => $newOnHand,
                    'allocation' => $newAllocation,
                ]);

                $this->movement->handle([
                    'item_id'        => $item->item_id,
                    'tax_type'       => $taxType,
                    'reference_type' => 'IMR',
                    'reference_id'   => $imr->id,
                    'movement_type'  => 'ISSUE',
                    'qty'            => -$qtyIssue,
                    'stock_before'   => $stockBefore,
                    'stock_after'    => $newOnHand,
                    'remarks'        => "Issue Material {$imr->no_imr} [{$taxLabel}]",
                ]);

                $anyProcessed = true;
            }

            // Serah terima Plate Cetak Jadi dari Rak Pra Cetak (1 pintu via Warehouse Pengeluaran Material)
            if ($imr->hasPendingPlateIssue() && ! empty($data['issue_plate'])) {
                $receiver = trim((string) ($data['plate_received_by'] ?? ''));
                if ($receiver === '') {
                    throw new \DomainException('Nama Penerima (Operator Printing) wajib diisi untuk serah terima plate.');
                }

                $handoverNotes = trim((string) ($data['plate_handover_notes'] ?? ''));
                $imrNote = "Via {$imr->no_imr}" . ($handoverNotes !== '' ? " — {$handoverNotes}" : '');

                $qtyPlateOut = max(1, (int) ($imr->plate_qty_requested ?: 1));

                if ($imr->pracetakProcess) {
                    app(PracetakCostingService::class)->handOverToPrinting(
                        $imr->pracetakProcess,
                        $receiver,
                        $imrNote,
                        $qtyPlateOut
                    );
                } elseif ($imr->plateArchive) {
                    $archive = $imr->plateArchive;
                    $totalPlate = $archive->effective_qty_total;
                    $availableInRack = $archive->qty_di_rak;
                    if ($availableInRack > 0 && $qtyPlateOut > $availableInRack) {
                        throw new \DomainException("Jumlah plate diminta ({$qtyPlateOut} lembar) melebihi sisa di rak ({$availableInRack} lembar).");
                    }
                    $newOut = min($totalPlate, (int) $archive->qty_dipakai + $qtyPlateOut);
                    $archive->increment('jumlah_dipakai');
                    $archive->update([
                        'qty_total'      => $totalPlate,
                        'qty_dipakai'    => $newOut,
                        'status_kondisi' => 'dipakai_printing',
                        'last_used_at'   => now(),
                        'catatan'        => trim(($archive->catatan ? $archive->catatan . "\n" : '') . '[' . now()->format('d/m/Y H:i') . "] Diserahkan {$qtyPlateOut} lembar ke {$receiver} (Sisa di rak: " . max(0, $totalPlate - $newOut) . " lbr) ({$imrNote})"),
                    ]);
                }

                $imr->update([
                    'plate_issued_at'   => now(),
                    'plate_received_by' => $receiver,
                    'plate_notes'       => $handoverNotes !== '' ? $handoverNotes : $imr->plate_notes,
                ]);

                $anyProcessed = true;
            }

            if (! $anyProcessed) {
                throw new \DomainException('Tidak ada material atau plate yang diproses. Isi jumlah keluar atau centang serah terima plate.');
            }

            $this->statusUpdater->handle($imr);
        });
    }

    /**
     * Petakan qty_issue ke ID item IMR (mendukung lookup berbasis id/imr_printing_item_id/item_id,
     * serta fallback berbasis index posisi untuk kompatibilitas form Filament).
     *
     * @return array<int, float>
     */
    protected function resolveIssueQuantities(ImrPrinting $imr, array $rawItems): array
    {
        if (empty($rawItems)) {
            return [];
        }

        $usesIdentifier = collect($rawItems)->contains(function ($row) {
            return is_array($row) && (
                array_key_exists('imr_printing_item_id', $row)
                || array_key_exists('id', $row)
                || array_key_exists('item_id', $row)
            );
        });

        $quantities = [];

        if ($usesIdentifier) {
            $itemsById = $imr->items->keyBy('id');

            foreach ($rawItems as $row) {
                $qtyIssue = (float) ($row['qty_issue'] ?? 0);
                $imrItemId = $row['imr_printing_item_id'] ?? $row['id'] ?? null;

                if ($imrItemId !== null) {
                    $matched = $itemsById->get((int) $imrItemId);
                    if (! $matched) {
                        throw new \DomainException("Item IMR #{$imrItemId} tidak ditemukan pada {$imr->no_imr}.");
                    }
                } elseif (isset($row['item_id'])) {
                    $matches = $imr->items->where('item_id', (int) $row['item_id']);
                    if ($matches->count() > 1) {
                        throw new \DomainException("Material ID #{$row['item_id']} muncul lebih dari sekali di {$imr->no_imr}; kirimkan id item IMR secara spesifik.");
                    }
                    $matched = $matches->first();
                    if (! $matched) {
                        throw new \DomainException("Material ID #{$row['item_id']} tidak terdaftar pada {$imr->no_imr}.");
                    }
                } else {
                    throw new \DomainException('Setiap baris item pengeluaran material harus menyertakan id item IMR.');
                }

                $quantities[$matched->id] = ($quantities[$matched->id] ?? 0.0) + $qtyIssue;
            }

            return $quantities;
        }

        foreach ($imr->items as $index => $item) {
            $quantities[$item->id] = (float) ($rawItems[$index]['qty_issue'] ?? 0);
        }

        return $quantities;
    }
}