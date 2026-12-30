<?php

namespace App\Http\Controllers\Api\V1\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\MasterSupplier;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Services\PurchaseOrder\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $query = PurchaseOrder::with(['purchaseRequest.departemen', 'supplier', 'items.item'])
            ->withExists(['penerimaanBarangs', 'fakturs', 'poBillings']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_po', 'like', "%{$search}%")
                  ->orWhereHas('purchaseRequest', fn ($pq) => $pq->where('nomor_pr', 'like', "%{$search}%"))
                  ->orWhereHas('supplier', fn ($sq) => $sq->where('nama_supplier', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $data = $query->latest('id')->paginate($this->perPage($request));

        $rows = collect($data->items())->map(function (PurchaseOrder $po) {
            return array_merge($po->toArray(), [
                'subtotal_items' => (float) $po->items->sum('total'),
                'can_modify'     => ! $po->penerimaan_barangs_exists && ! $po->fakturs_exists && ! $po->po_billings_exists,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function show(PurchaseOrder $purchaseOrder, PurchaseOrderService $poService): JsonResponse
    {
        $this->authorize('view', $purchaseOrder);

        $purchaseOrder->load(['purchaseRequest.departemen', 'supplier', 'items.item']);

        return $this->ok(array_merge($purchaseOrder->toArray(), [
            'subtotal_items' => (float) $purchaseOrder->items->sum('total'),
            'can_modify'     => $poService->canModify($purchaseOrder),
        ]));
    }

    public function options(): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $prs = PurchaseRequest::with(['departemen', 'items.item.satuan'])
            ->where('status', 'otorisasi')
            ->latest('id')
            ->get();

        $suppliers = MasterSupplier::select('id', 'kode_supplier', 'nama_supplier', 'jenis_supplier')
            ->orderBy('nama_supplier')
            ->get();

        return $this->ok([
            'purchase_requests' => $prs,
            'suppliers'         => $suppliers,
        ]);
    }

    public function store(Request $request, PurchaseOrderService $poService): JsonResponse
    {
        $this->authorize('create', PurchaseOrder::class);

        $validated = $request->validate([
            'purchase_request_id'  => ['required', 'exists:purchase_requests,id'],
            'supplier_id'          => ['required', 'exists:master_suppliers,id'],
            'po_date'              => ['required', 'date'],
            'eta'                  => ['nullable', 'date'],
            'po_type'              => ['required', 'in:reguler,subcount'],
            'tax_type'             => ['nullable', 'string'],
            'currency'             => ['nullable', 'string', 'max:10'],
            'ppn'                  => ['nullable', 'numeric', 'min:0'],
            'ongkir'               => ['nullable', 'numeric', 'min:0'],
            'dp'                   => ['nullable', 'numeric', 'min:0'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.item_id'      => ['required', 'exists:master_items,id'],
            'items.*.qty_pr'       => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_po'       => ['required', 'numeric', 'min:0.01'],
            'items.*.qty_konversi' => ['nullable', 'numeric', 'min:0'],
            'items.*.price'        => ['required', 'numeric', 'min:0'],
            'items.*.discount'     => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.satuan'       => ['nullable', 'string', 'max:50'],
            'items.*.eta'          => ['nullable', 'date'],
            'items.*.catatan'      => ['nullable', 'string'],
        ]);

        $poHeader = [
            'purchase_request_id' => $validated['purchase_request_id'],
            'supplier_id'         => $validated['supplier_id'],
            'po_date'             => $validated['po_date'],
            'eta'                 => $validated['eta'] ?? null,
            'po_type'             => $validated['po_type'],
            'tax_type'            => $validated['tax_type'] ?? null,
            'currency'            => $validated['currency'] ?? 'IDR',
            'ppn'                 => (float) ($validated['ppn'] ?? 11),
            'ongkir'              => (float) ($validated['ongkir'] ?? 0),
            'dp'                  => (float) ($validated['dp'] ?? 0),
            'status'              => 'Open',
        ];

        $itemsPayload = collect($validated['items'])->map(function ($it) {
            $qty = (float) $it['qty_po'];
            $qtyKonversi = (! empty($it['qty_konversi']) && (float) $it['qty_konversi'] > 0)
                ? (float) $it['qty_konversi']
                : $qty;

            return [
                'item_id'      => $it['item_id'],
                'qty_pr'       => $it['qty_pr'] ?? $qty,
                'qty_po'       => $qty,
                'qty_konversi' => $qtyKonversi,
                'price'        => (float) $it['price'],
                'discount'     => (float) ($it['discount'] ?? 0),
                'satuan'       => $it['satuan'] ?? null,
                'eta'          => $it['eta'] ?? null,
                'catatan'      => $it['catatan'] ?? null,
            ];
        })->toArray();

        $po = $poService->createPurchaseOrder($poHeader, $itemsPayload);

        return $this->created(
            $po->fresh(['purchaseRequest', 'supplier', 'items.item']),
            "Purchase Order {$po->no_po} berhasil diterbitkan."
        );
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderService $poService): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);

        $validated = $request->validate([
            'supplier_id'          => ['required', 'exists:master_suppliers,id'],
            'po_date'              => ['required', 'date'],
            'eta'                  => ['nullable', 'date'],
            'po_type'              => ['required', 'in:reguler,subcount'],
            'tax_type'             => ['nullable', 'string'],
            'currency'             => ['nullable', 'string', 'max:10'],
            'ppn'                  => ['nullable', 'numeric', 'min:0'],
            'ongkir'               => ['nullable', 'numeric', 'min:0'],
            'dp'                   => ['nullable', 'numeric', 'min:0'],
            'items'                => ['required', 'array', 'min:1'],
            'items.*.id'           => ['nullable', 'integer'],
            'items.*.item_id'      => ['required', 'exists:master_items,id'],
            'items.*.qty_pr'       => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_po'       => ['required', 'numeric', 'min:0.01'],
            'items.*.qty_konversi' => ['nullable', 'numeric', 'min:0'],
            'items.*.price'        => ['required', 'numeric', 'min:0'],
            'items.*.discount'     => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.satuan'       => ['nullable', 'string', 'max:50'],
            'items.*.eta'          => ['nullable', 'date'],
            'items.*.catatan'      => ['nullable', 'string'],
        ]);

        $poHeader = [
            'purchase_request_id' => $purchaseOrder->purchase_request_id,
            'supplier_id'         => $validated['supplier_id'],
            'po_date'             => $validated['po_date'],
            'eta'                 => $validated['eta'] ?? null,
            'po_type'             => $validated['po_type'],
            'tax_type'            => $validated['tax_type'] ?? $purchaseOrder->tax_type,
            'currency'            => $validated['currency'] ?? $purchaseOrder->currency ?? 'IDR',
            'ppn'                 => (float) ($validated['ppn'] ?? $purchaseOrder->ppn ?? 11),
            'ongkir'              => (float) ($validated['ongkir'] ?? 0),
            'dp'                  => (float) ($validated['dp'] ?? 0),
        ];

        $itemsPayload = collect($validated['items'])->map(function ($it) {
            $qty = (float) $it['qty_po'];
            $qtyKonversi = (! empty($it['qty_konversi']) && (float) $it['qty_konversi'] > 0)
                ? (float) $it['qty_konversi']
                : $qty;

            return [
                'id'           => $it['id'] ?? null,
                'item_id'      => $it['item_id'],
                'qty_pr'       => $it['qty_pr'] ?? $qty,
                'qty_po'       => $qty,
                'qty_konversi' => $qtyKonversi,
                'price'        => (float) $it['price'],
                'discount'     => (float) ($it['discount'] ?? 0),
                'satuan'       => $it['satuan'] ?? null,
                'eta'          => $it['eta'] ?? null,
                'catatan'      => $it['catatan'] ?? null,
            ];
        })->toArray();

        $updated = $poService->updatePurchaseOrder($purchaseOrder, $poHeader, $itemsPayload);

        return $this->ok(
            $updated->fresh(['purchaseRequest', 'supplier', 'items.item']),
            "Purchase Order {$updated->no_po} berhasil diperbarui."
        );
    }

    public function destroy(PurchaseOrder $purchaseOrder, PurchaseOrderService $poService): JsonResponse
    {
        $this->authorize('delete', $purchaseOrder);

        if (! $poService->canModify($purchaseOrder)) {
            return response()->json([
                'message' => 'Tidak dapat dihapus karena PO sudah memiliki Penerimaan Barang atau Faktur terkait.',
            ], 422);
        }

        $poService->deletePurchaseOrder($purchaseOrder);

        return response()->json([
            'message' => 'Purchase Order berhasil dihapus.',
        ]);
    }
}
