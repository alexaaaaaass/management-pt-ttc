<?php

namespace App\Services\Sales;

use App\Models\FinishGoodItem;
use App\Models\MasterItem;
use App\Models\OrderConfirmation;
use App\Models\OrderConfirmationItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\Inventory\StockService;
use App\Services\Marketing\MarketingWorkflowService;
use App\Support\TaxType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesOrderService
{
    public function __construct(
        protected StockService $stockService,
        protected MarketingWorkflowService $marketingWorkflowService,
    ) {}

    /**
     * Siapkan data pre-fill formulir Sales Order dari Order Confirmation (Kasus Multi-Item Juan: 1 SO = 1 SPK)
     */
    public function prepareFormDataFromOrderConfirmation(OrderConfirmation $oc, ?int $orderConfirmationItemId = null): array
    {
        $targetItem = $this->marketingWorkflowService->resolveTargetItemForSalesOrder($oc, $orderConfirmationItemId);

        $fgId = $targetItem?->finish_good_item_id;
        if (! $fgId && $targetItem?->item_name) {
            $fg = FinishGoodItem::where('nama_barang', $targetItem->item_name)->first();
            $fgId = $fg?->id;
        }
        $fg = $fgId ? FinishGoodItem::with('typeItem')->find($fgId) : null;

        $qty = (float) ($targetItem?->qty ?? 0);
        $hargaPcs = (float) ($targetItem?->harga ?? 0);
        $taxType = TaxType::normalize($oc->tax_type ?? $oc->customer?->default_tax_type);

        $freeBuffer = $fg
            ? app(\App\Services\Inventory\FinishGoodStockService::class)->getFreeBufferStock((int) $fg->id, $taxType)
            : 0.0;

        $fulfillmentType = 'PRODUCTION';
        $qtyFromStock = 0.0;
        $qtyToProduce = $qty;

        if ($freeBuffer > 0 && $qty > 0) {
            if ($freeBuffer >= $qty) {
                $fulfillmentType = 'FROM_STOCK';
                $qtyFromStock = $qty;
                $qtyToProduce = 0.0;
            } else {
                $fulfillmentType = 'PARTIAL_STOCK';
                $qtyFromStock = $freeBuffer;
                $qtyToProduce = $qty - $freeBuffer;
            }
        }

        $bom = ($fg && $qtyToProduce > 0)
            ? $this->getBomPreview((int) $fg->id, $qtyToProduce)
            : [];

        return [
            'order_confirmation_id'      => $oc->id,
            'order_confirmation_item_id' => $targetItem?->id,
            'tax_type'                   => $taxType,
            'order_type'                 => 'SPK',
            'fulfillment_type'           => $fulfillmentType,
            'qty_from_stock'             => $qtyFromStock,
            'qty_to_produce'             => $qtyToProduce,
            'customer_id'                => $oc->customer_id,
            'item_source'                => $fg?->id,
            'itemable_id'                => $fg?->id,
            'itemable_type'              => $fg ? FinishGoodItem::class : null,
            'finish_good_item_id'        => $fg?->id,
            'kode_material'              => $fg?->kode_material_produk,
            'product_name'               => $targetItem?->item_name ?: $fg?->nama_barang,
            'no_sales_order'             => $this->resolveUniqueSalesOrderNumber($oc, $targetItem),
            'tanggal_po'                 => $oc->tanggal ? $oc->tanggal->format('Y-m-d') : now()->format('Y-m-d'),
            'lead_time'                  => $oc->lead_time ?: '21 Hari Kerja',
            'qty'                        => $qty,
            'harga_pcs'                  => $hargaPcs,
            'harga_kirim'                => 0,
            'diskon'                     => (float) ($oc->diskon ?? 0),
            'mata_uang'                  => 'rupiah',
            'syarat_pembayaran'          => '30 Hari setelah invoice',
            'toleransi_pengiriman'       => 0,
            'klaim_kertas'               => 'not_claim',
            'catatan'                    => $oc->catatan,
            'jenis'                      => $targetItem?->jenis ?: $fg?->jenis,
            'komponen'                   => $targetItem?->komponen ?: ($fg?->komponen ?? $fg?->typeItem?->nama_type_item),
            'isi'                        => $targetItem?->isi ?: $fg?->isi,
            'kertas'                     => $targetItem?->kertas ?: $fg?->spesifikasi_kertas,
            'warna'                      => $targetItem?->warna ?: $fg?->warna,
            'finishing'                  => $targetItem?->finishing ?: $fg?->finishing,
            'bom_items'                  => $bom,
        ];
    }

    /**
     * Tentukan nomor Sales Order yang unik saat dibuat dari Order Confirmation.
     * Untuk multi-item (1 SO = 1 SPK), otomatis menambahkan suffix berurutan (-01, -02, dst.)
     */
    public function resolveUniqueSalesOrderNumber(OrderConfirmation $oc, ?OrderConfirmationItem $targetItem = null): string
    {
        $base = trim($oc->order_id ?: '');
        if ($base === '') {
            return $this->generateNoSalesOrder();
        }

        $items = $oc->relationLoaded('items') ? $oc->items : $oc->items()->orderBy('id')->get();
        $totalItems = $items->count();

        if ($totalItems > 1 && $targetItem) {
            $pos = $items->search(fn ($it) => $it->id === $targetItem->id);
            $itemIndex = ($pos !== false) ? ($pos + 1) : 1;

            if ($itemIndex === 1 && ! SalesOrder::withTrashed()->where('no_sales_order', $base)->exists()) {
                return $base;
            }

            $candidate = sprintf('%s-%02d', $base, $itemIndex);
            return $this->ensureUniqueNoSalesOrder($candidate);
        }

        return $this->ensureUniqueNoSalesOrder($base);
    }

    /**
     * Memastikan nomor Sales Order tidak duplikat di database.
     * Jika nomor sudah terdaftar, tambahkan atau naikkan sequential suffix (-01, -02, dst.)
     */
    public function ensureUniqueNoSalesOrder(string $noSalesOrder, ?int $excludeId = null): string
    {
        $noSalesOrder = trim($noSalesOrder);
        if ($noSalesOrder === '') {
            return $this->generateNoSalesOrder();
        }

        $query = SalesOrder::withTrashed();
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        if (! (clone $query)->where('no_sales_order', $noSalesOrder)->exists()) {
            return $noSalesOrder;
        }

        if (preg_match('/^(.*)-(\d{2})$/', $noSalesOrder, $matches)) {
            $prefix = $matches[1];
            $counter = (int) $matches[2] + 1;
        } else {
            $prefix = $noSalesOrder;
            $counter = 1;
        }

        do {
            $candidate = sprintf('%s-%02d', $prefix, $counter);
            $counter++;
        } while ((clone $query)->where('no_sales_order', $candidate)->exists());

        return $candidate;
    }

    /**
     * Generate format nomor Sales Order otomatis: 0001/IK-10/mY
     */
    public function generateNoSalesOrder(): string
    {
        $bulanTahun = Carbon::now()->format('mY');
        $nextId = (SalesOrder::withTrashed()->max('id') ?? 0) + 1;

        do {
            $no = str_pad($nextId, 4, '0', STR_PAD_LEFT) . '/IK-10/' . $bulanTahun;
            $nextId++;
        } while (SalesOrder::withTrashed()->where('no_sales_order', $no)->exists());

        return $no;
    }

    /**
     * Cek apakah Sales Order aman untuk diubah / dihapus (tidak memiliki Surat Jalan atau SPK).
     */
    public function canModify(SalesOrder $salesOrder): bool
    {
        return ! $salesOrder->suratJalans()->exists() && ! $salesOrder->spk()->exists();
    }

    /**
     * Pengecekan ketersediaan bahan baku BOM untuk item Finish Good tertentu sesuai tax_type (PPN / Non-PPN).
     */
    public function checkBomShortages(int $finishGoodItemId, float $orderQty, ?string $taxType = null): array
    {
        return $this->stockService->checkBomShortages($finishGoodItemId, $orderQty, TaxType::normalize($taxType));
    }

    /**
     * Ambil data preview Bill of Material untuk Finish Good & Qty tertentu.
     */
    public function getBomPreview(int $finishGoodItemId, float $orderQty): array
    {
        $item = FinishGoodItem::with([
            'materials.material.satuan',
            'materials.satuan',
            'materials.departemen',
        ])->find($finishGoodItemId);

        if (! $item) {
            return [];
        }

        $bom = [];
        foreach ($item->materials as $mat) {
            $qtyMaster = round((float) ($mat->qty ?? 0), 6);
            $qtyNetto = $mat->calculateNetRequirement($orderQty);
            $qtyBruto = $mat->calculateGrossRequirement($orderQty);
            $hargaRef = (float) ($mat->material?->resolved_hpp_price ?? 0);

            $bom[] = [
                'master_item_id'  => $mat->master_item_id,
                'nama_material'   => $mat->material?->nama_master_item ?? '-',
                'departemen'      => $mat->departemen?->nama_departemen ?? '-',
                'qty_master'      => $qtyMaster,
                'qty_netto'       => round($qtyNetto, 4),
                'qty_produksi'    => round($qtyBruto, 4),
                'satuan'          => strtoupper($mat->resolved_satuan_name),
                'waste'           => round((float) ($mat->waste ?? 0), 2),
                'is_kertas_utama' => (bool) $mat->is_kertas_utama,
                'is_qty_missing'  => $qtyMaster <= 0,
                'harga_referensi' => round($hargaRef, 2),
                'estimasi_biaya'  => round($mat->calculateEstimatedCost($orderQty, $hargaRef), 2),
            ];
        }

        return $bom;
    }

    /**
     * Buat Sales Order baru dengan validasi BOM dan pembuatan item material otomatis.
     */
    public function createSalesOrder(array $data, array $materialItems = []): SalesOrder
    {
        return DB::transaction(function () use ($data, $materialItems) {
            $orderType = $data['order_type'] ?? 'SPK';
            $data['tax_type'] = $this->resolveTaxTypeFromData($data);

            if ($orderType === 'SPK') {
                $data = $this->prepareAndReserveSpkData($data);
            } else {
                // MATERIAL mode
                $data['itemable_type'] = null;
                $data['itemable_id'] = null;
                $data['qty'] = null;
                $data['harga_pcs'] = null;
                $data['kode_material'] = null;

                if (empty($materialItems)) {
                    throw ValidationException::withMessages([
                        'items' => 'Minimal 1 material harus ditambahkan.',
                    ]);
                }
            }

            if (empty($data['no_sales_order'])) {
                $data['no_sales_order'] = $this->generateNoSalesOrder();
            } else {
                $data['no_sales_order'] = $this->ensureUniqueNoSalesOrder($data['no_sales_order']);
            }

            $salesOrder = SalesOrder::create($data);

            if ($orderType === 'MATERIAL') {
                foreach ($materialItems as $item) {
                    if (empty($item['master_item_id'])) {
                        continue;
                    }

                    SalesOrderItem::create([
                        'sales_order_id' => $salesOrder->id,
                        'master_item_id' => $item['master_item_id'],
                        'qty'            => (float) ($item['qty'] ?? 0),
                        'harga'          => (float) str_replace('.', '', (string) ($item['harga'] ?? 0)),
                    ]);
                }
            }

            return $salesOrder;
        });
    }

    /**
     * Update Sales Order yang ada.
     */
    public function updateSalesOrder(SalesOrder $salesOrder, array $data, array $materialItems = []): SalesOrder
    {
        return DB::transaction(function () use ($salesOrder, $data, $materialItems) {
            $orderType = $data['order_type'] ?? $salesOrder->order_type ?? 'SPK';
            $data['tax_type'] = $this->resolveTaxTypeFromData($data, $salesOrder);

            if ($orderType === 'SPK') {
                $data['itemable_id'] = (int) ($data['itemable_id'] ?? $salesOrder->itemable_id);
                $data['qty'] = (float) ($data['qty'] ?? $salesOrder->qty);
                $data['fulfillment_type'] = $data['fulfillment_type'] ?? $salesOrder->fulfillment_type ?? 'PRODUCTION';
                $data['qty_from_stock'] = $data['qty_from_stock'] ?? $salesOrder->qty_from_stock ?? 0;

                $data = $this->prepareAndReserveSpkData($data, $salesOrder);
            } else {
                // Lepas sisa buffer stock jika berpindah dari SPK ke MATERIAL
                if ($salesOrder->order_type === 'SPK' && $salesOrder->itemable_id && (float) ($salesOrder->qty_from_stock ?? 0) > 0) {
                    $alreadyShipped = (float) $salesOrder->suratJalans()->sum('qty_pengiriman');
                    $oldReserved = max(0.0, (float) $salesOrder->qty_from_stock - $alreadyShipped);
                    if ($oldReserved > 0) {
                        app(\App\Services\Inventory\FinishGoodStockService::class)->releaseReservedStock(
                            (int) $salesOrder->itemable_id,
                            $oldReserved,
                            $salesOrder->resolved_tax_type
                        );
                    }
                }

                $data['itemable_type'] = null;
                $data['itemable_id'] = null;
                $data['qty'] = null;
                $data['harga_pcs'] = null;
                $data['kode_material'] = null;
                $data['fulfillment_type'] = 'PRODUCTION';
                $data['qty_from_stock'] = 0;
                $data['qty_to_produce'] = 0;
            }

            $salesOrder->update($data);

            if ($orderType === 'MATERIAL') {
                $salesOrder->items()->delete();
                foreach ($materialItems as $item) {
                    if (empty($item['master_item_id'])) {
                        continue;
                    }

                    SalesOrderItem::create([
                        'sales_order_id' => $salesOrder->id,
                        'master_item_id' => $item['master_item_id'],
                        'qty'            => (float) ($item['qty'] ?? 0),
                        'harga'          => (float) str_replace('.', '', (string) ($item['harga'] ?? 0)),
                    ]);
                }
            }

            return $salesOrder;
        });
    }

    /**
     * Validasi alokasi buffer stock, BOM bahan baku, dan simpan reservasi stok Finish Good.
     */
    private function prepareAndReserveSpkData(array $data, ?SalesOrder $existing = null): array
    {
        $finishGoodId = (int) ($data['itemable_id'] ?? 0);
        $qty = (float) ($data['qty'] ?? 0);
        $fulfillmentType = $data['fulfillment_type'] ?? 'PRODUCTION';
        $taxType = $this->resolveTaxTypeFromData($data, $existing);
        $data['tax_type'] = $taxType;
        $taxLabel = TaxType::label($taxType);

        if (! $finishGoodId) {
            throw ValidationException::withMessages([
                'item_source' => 'Item Finish Good wajib dipilih untuk pesanan SPK.',
            ]);
        }

        if ($qty <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Jumlah pesanan harus lebih besar dari 0.',
            ]);
        }

        $fgStockService = app(\App\Services\Inventory\FinishGoodStockService::class);
        $alreadyShipped = 0.0;

        // Jika update: lepas dulu sisa reserved lama agar perhitungan stok bebas akurat
        if ($existing && $existing->order_type === 'SPK' && $existing->itemable_id) {
            $alreadyShipped = (float) $existing->suratJalans()->sum('qty_pengiriman');
            $oldUnshippedReserved = max(0.0, (float) ($existing->qty_from_stock ?? 0) - $alreadyShipped);
            if ($oldUnshippedReserved > 0) {
                $fgStockService->releaseReservedStock(
                    (int) $existing->itemable_id,
                    $oldUnshippedReserved,
                    $existing->resolved_tax_type
                );
            }
        }

        $freeBuffer = $fgStockService->getFreeBufferStock($finishGoodId, $taxType);

        if ($fulfillmentType === 'FROM_STOCK') {
            $needExtraReserve = max(0.0, $qty - $alreadyShipped);
            if ($freeBuffer < $needExtraReserve) {
                throw ValidationException::withMessages([
                    'fulfillment_type' => "Buffer stock bebas [{$taxLabel}] di gudang hanya tersedia " . number_format($freeBuffer, 0, ',', '.') . " pcs, tidak mencukupi untuk memenuhi {$qty} pcs secara penuh.",
                ]);
            }
            $qtyFromStock = $qty;
            $qtyToProduce = 0.0;
        } elseif ($fulfillmentType === 'PARTIAL_STOCK') {
            $qtyFromStock = min($qty, max(0.0, (float) ($data['qty_from_stock'] ?? $freeBuffer)));
            $needExtraReserve = max(0.0, $qtyFromStock - $alreadyShipped);
            if ($needExtraReserve > $freeBuffer) {
                throw ValidationException::withMessages([
                    'qty_from_stock' => "Alokasi dari gudang ({$qtyFromStock}) melebihi Buffer Stock bebas [{$taxLabel}] tersedia ({$freeBuffer}).",
                ]);
            }
            $qtyToProduce = max(0.0, $qty - $qtyFromStock);
        } else {
            $fulfillmentType = 'PRODUCTION';
            $qtyFromStock = 0.0;
            $qtyToProduce = $qty;
        }

        $data['fulfillment_type'] = $fulfillmentType;
        $data['qty_from_stock'] = $qtyFromStock;
        $data['qty_to_produce'] = $qtyToProduce;

        // Validasi kekurangan bahan BOM hanya untuk porsi yang memang perlu diproduksi (sesuai keranjang PPN / Non-PPN)
        if ($qtyToProduce > 0) {
            $shortages = $this->checkBomShortages($finishGoodId, $qtyToProduce, $taxType);
            if (! empty($shortages)) {
                $first = $shortages[0];
                throw ValidationException::withMessages([
                    'qty' => "Stock [{$taxLabel}] tidak cukup untuk material: {$first['nama_material']} | Butuh: {$first['kebutuhan']} | Sisa: {$first['tersedia']}",
                ]);
            }
        }

        // Kunci buffer stock yang belum terkirim di gudang jika mengambil dari stok jadi
        $toReserve = max(0.0, $qtyFromStock - $alreadyShipped);
        if ($toReserve > 0) {
            $fgStockService->reserveStock($finishGoodId, $toReserve, $taxType);
        }

        $data['itemable_type'] = FinishGoodItem::class;
        $data['itemable_id'] = $finishGoodId;

        return $data;
    }

    /**
     * Resolusi tax_type Sales Order: utamakan dari Order Confirmation terkait (Opsi 4A),
     * lalu input eksplisit, lalu default_tax_type Customer.
     */
    protected function resolveTaxTypeFromData(array $data, ?SalesOrder $existing = null): string
    {
        $ocId = $data['order_confirmation_id'] ?? $existing?->order_confirmation_id;
        if ($ocId) {
            $ocTax = OrderConfirmation::whereKey($ocId)->value('tax_type');
            if ($ocTax) {
                return TaxType::normalize($ocTax);
            }
        }

        if (! empty($data['tax_type'])) {
            return TaxType::normalize($data['tax_type']);
        }

        if ($existing?->tax_type) {
            return TaxType::normalize($existing->tax_type);
        }

        $custId = $data['customer_id'] ?? $existing?->customer_id;
        if ($custId) {
            $custTax = \App\Models\Customer::whereKey($custId)->value('default_tax_type');
            if ($custTax) {
                return TaxType::normalize($custTax);
            }
        }

        return TaxType::PPN;
    }

    /**
     * Hapus Sales Order secara aman.
     */
    public function deleteSalesOrder(SalesOrder $salesOrder): bool
    {
        return DB::transaction(function () use ($salesOrder) {
            if (! $this->canModify($salesOrder)) {
                throw new \Exception('Sales Order tidak dapat dihapus karena sudah memiliki Surat Jalan atau SPK terkait.');
            }

            $salesOrder->items()->delete();

            return (bool) $salesOrder->delete();
        });
    }

    /**
     * Hitung total finansial Sales Order.
     */
    public function calculateTotals(SalesOrder $salesOrder): array
    {
        $salesOrder->loadMissing('items');

        if ($salesOrder->mode === 'SPK') {
            $subtotal = (float) ($salesOrder->qty ?? 0) * (float) ($salesOrder->harga_pcs ?? 0);
        } else {
            $subtotal = (float) $salesOrder->items->sum(function ($item) {
                return (float) ($item->qty ?? 0) * (float) ($item->harga ?? 0);
            });
        }

        $diskon = (float) ($salesOrder->diskon ?? 0);
        $ongkir = (float) ($salesOrder->harga_kirim ?? 0);
        $grandTotal = max(0, $subtotal - $diskon) + $ongkir;

        return [
            'subtotal'    => $subtotal,
            'diskon'      => $diskon,
            'ongkir'      => $ongkir,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Ambil status pemenuhan pengiriman (Fulfillment Status).
     */
    public function getFulfillmentStatus(SalesOrder $salesOrder): array
    {
        $orderQty = (float) $salesOrder->order_qty;
        $deliveredQty = (float) $salesOrder->delivered_qty;
        $outstandingQty = (float) $salesOrder->outstanding_qty;

        if ($deliveredQty <= 0) {
            $status = 'BELUM DIKIRIM';
            $color = 'gray';
        } elseif ($outstandingQty <= 0) {
            $status = 'SELESAI';
            $color = 'success';
        } else {
            $status = 'DIKIRIM SEBAGIAN';
            $color = 'warning';
        }

        $percentage = $orderQty > 0 ? min(100, round(($deliveredQty / $orderQty) * 100, 1)) : 0;

        return [
            'status'          => $status,
            'color'           => $color,
            'order_qty'       => $orderQty,
            'delivered_qty'   => $deliveredQty,
            'outstanding_qty' => $outstandingQty,
            'percentage'      => $percentage,
        ];
    }
}
