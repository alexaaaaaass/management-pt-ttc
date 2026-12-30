<?php

namespace App\Http\Controllers\Api\V1\Marketing;

use App\Http\Controllers\Controller;
use App\Models\OrderConfirmation;
use App\Models\OrderConfirmationItem;
use App\Models\SalesOrder;
use App\Services\Marketing\MarketingWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderConfirmationController extends Controller
{
    public function index(Request $request, MarketingWorkflowService $workflow): JsonResponse
    {
        $this->authorize('viewAny', OrderConfirmation::class);

        $query = OrderConfirmation::with(['customer', 'items.finishGoodItem', 'approvalForm', 'salesOrders']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('doc_no', 'like', "%{$search}%")
                  ->orWhere('order_id', 'like', "%{$search}%")
                  ->orWhereHas('customer', fn ($cq) => $cq->where('nama_customer', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $data = $query->latest('id')->paginate($perPage);

        // Hitung progres semua OC sekaligus menggunakan relasi yang sudah di-eager-load
        // (salesOrders & items.finishGoodItem dimuat oleh $query->with di atas),
        // sehingga tidak terjadi N+1 query per baris.
        $ocIds = $data->items()->pluck('id')->toArray();
        $progressByOc = [];
        if (! empty($ocIds)) {
            foreach ($data->items() as $oc) {
                $progressByOc[$oc->id] = $this->computeOrderConfirmationProgress($oc);
            }
        }

        $rows = collect($data->items())->map(function (OrderConfirmation $oc) use ($progressByOc) {
            return array_merge($oc->toArray(), [
                'so_conversion_status' => $oc->so_conversion_status,
                'progress'             => $progressByOc[$oc->id] ?? [],
            ]);
        });

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $data->currentPage(),
                'last_page'    => $data->lastPage(),
                'per_page'     => $data->perPage(),
                'total'        => $data->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', OrderConfirmation::class);

        $validated = $request->validate([
            'approval_form_id' => ['nullable', 'exists:approval_forms,id'],
            'order_id'         => ['required', 'string', 'max:100', 'unique:order_confirmations,order_id'],
            'doc_no'           => ['required', 'string', 'max:100', 'unique:order_confirmations,doc_no'],
            'customer_id'      => ['required', 'exists:customers,id'],
            'tax_type'         => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'tanggal'          => ['required', 'date'],
            'lead_time'        => ['nullable', 'string', 'max:100'],
            'diskon'           => ['nullable', 'numeric', 'min:0'],
            'terms_conditions' => ['nullable', 'string'],
            'catatan'          => ['nullable', 'string'],
            'status'           => ['required', 'in:draft,sent,sent_to_customer,deal,partial_so,converted_to_so,rejected,cancelled'],
            'disetujui_customer' => ['nullable', 'string', 'max:255'],
            'diketahui_ttc'      => ['nullable', 'string', 'max:255'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.item_name'             => ['required', 'string', 'max:255'],
            'items.*.finish_good_item_id'   => ['nullable', 'exists:finish_good_items,id'],
            'items.*.approval_form_item_id' => ['nullable', 'exists:approval_form_items,id'],
            'items.*.jenis'                 => ['nullable', 'string', 'max:100'],
            'items.*.komponen'              => ['nullable', 'string', 'max:100'],
            'items.*.isi'                   => ['nullable', 'string', 'max:50'],
            'items.*.kertas'                => ['nullable', 'string', 'max:255'],
            'items.*.warna'                 => ['nullable', 'string', 'max:100'],
            'items.*.finishing'             => ['nullable', 'string'],
            'items.*.qty'                   => ['required', 'numeric', 'min:1'],
            'items.*.harga'                 => ['required', 'numeric', 'min:0'],
            'items.*.satuan'                => ['nullable', 'string', 'max:50'],
            'items.*.hpp_per_pcs'           => ['nullable', 'numeric', 'min:0'],
            'items.*.harga_jual_indikatif'  => ['nullable', 'numeric', 'min:0'],
            'items.*.total_biaya_order'     => ['nullable', 'numeric', 'min:0'],
            'items.*.biaya_bahan'           => ['nullable', 'numeric', 'min:0'],
            'items.*.biaya_proses'          => ['nullable', 'numeric', 'min:0'],
            'items.*.plate_charge_mode'     => ['nullable', 'string', 'max:50'],
            'items.*.biaya_plate_terpisah'  => ['nullable', 'numeric', 'min:0'],
            'items.*.plate_archive_id'      => ['nullable', 'integer'],
            'items.*.kebutuhan_kertas_kg'   => ['nullable', 'numeric', 'min:0'],
            'items.*.kebutuhan_kertas_meter'=> ['nullable', 'numeric', 'min:0'],
            'items.*.kalkulasi_hpp_data'    => ['nullable', 'array'],
        ]);

        $oc = DB::transaction(function () use ($validated) {
            $oc = OrderConfirmation::create([
                'approval_form_id'  => $validated['approval_form_id'] ?? null,
                'order_id'          => $validated['order_id'],
                'doc_no'            => $validated['doc_no'],
                'customer_id'       => $validated['customer_id'],
                'tax_type'          => $validated['tax_type'] ?? null,
                'tanggal'           => $validated['tanggal'],
                'lead_time'         => $validated['lead_time'] ?? null,
                'diskon'            => (float) ($validated['diskon'] ?? 0),
                'terms_conditions'  => $validated['terms_conditions'] ?? null,
                'catatan'           => $validated['catatan'] ?? null,
                'status'            => $validated['status'],
                'disetujui_customer' => $validated['disetujui_customer'] ?? null,
                'diketahui_ttc'      => $validated['diketahui_ttc'] ?? null,
                'created_by'        => auth()->id(),
            ]);

            foreach ($validated['items'] as $row) {
                $qty = (float) $row['qty'];
                $harga = (float) $row['harga'];

                OrderConfirmationItem::create([
                    'order_confirmation_id'  => $oc->id,
                    'approval_form_item_id'  => $row['approval_form_item_id'] ?? null,
                    'finish_good_item_id'    => $row['finish_good_item_id'] ?? null,
                    'item_name'              => $row['item_name'],
                    'jenis'                  => $row['jenis'] ?? null,
                    'komponen'               => $row['komponen'] ?? null,
                    'isi'                    => $row['isi'] ?? null,
                    'kertas'                 => $row['kertas'] ?? null,
                    'warna'                  => $row['warna'] ?? null,
                    'finishing'              => $row['finishing'] ?? null,
                    'qty'                    => $qty,
                    'harga'                  => $harga,
                    'total'                  => $qty * $harga,
                    'satuan'                 => $row['satuan'] ?? 'Pcs',
                    'hpp_per_pcs'            => $row['hpp_per_pcs'] ?? null,
                    'harga_jual_indikatif'   => $row['harga_jual_indikatif'] ?? null,
                    'total_biaya_order'      => $row['total_biaya_order'] ?? null,
                    'biaya_bahan'            => $row['biaya_bahan'] ?? null,
                    'biaya_proses'           => $row['biaya_proses'] ?? null,
                    'plate_charge_mode'      => $row['plate_charge_mode'] ?? 'include_in_hpp',
                    'biaya_plate_terpisah'   => $row['biaya_plate_terpisah'] ?? 0,
                    'plate_archive_id'       => $row['plate_archive_id'] ?? null,
                    'kebutuhan_kertas_kg'    => $row['kebutuhan_kertas_kg'] ?? null,
                    'kebutuhan_kertas_meter' => $row['kebutuhan_kertas_meter'] ?? null,
                    'kalkulasi_hpp_data'     => $row['kalkulasi_hpp_data'] ?? null,
                ]);
            }

            $oc->recalculateTotals();

            return $oc->fresh(['customer', 'items.finishGoodItem', 'approvalForm', 'salesOrders']);
        });

        return response()->json([
            'message' => "Order Confirmation {$oc->doc_no} berhasil dibuat.",
            'data'    => $oc,
        ], 201);
    }

    public function show(OrderConfirmation $orderConfirmation, MarketingWorkflowService $workflow): JsonResponse
    {
        $this->authorize('view', $orderConfirmation);

        $orderConfirmation->load(['customer', 'items.finishGoodItem', 'approvalForm', 'salesOrders']);

        return response()->json([
            'data' => array_merge($orderConfirmation->toArray(), [
                'so_conversion_status' => $orderConfirmation->so_conversion_status,
                'progress'             => $workflow->getOrderConfirmationProgress($orderConfirmation),
            ]),
        ]);
    }

    public function update(Request $request, OrderConfirmation $orderConfirmation): JsonResponse
    {
        $this->authorize('update', $orderConfirmation);

        // Blokir perubahan pada OC yang sudah dikonversi menjadi Sales Order
        if ($orderConfirmation->salesOrders()->exists()) {
            return response()->json([
                'message' => 'Order Confirmation tidak dapat diubah karena sudah diterbitkan menjadi Sales Order.',
            ], 422);
        }

        $validated = $request->validate([
            'tanggal'                       => ['required', 'date'],
            'lead_time'                     => ['nullable', 'string', 'max:100'],
            'diskon'                        => ['nullable', 'numeric', 'min:0'],
            'terms_conditions'              => ['nullable', 'string'],
            'catatan'                       => ['nullable', 'string'],
            'status'                        => ['required', 'in:draft,sent,sent_to_customer,deal,partial_so,converted_to_so,rejected,cancelled'],
            'disetujui_customer'            => ['nullable', 'string', 'max:255'],
            'diketahui_ttc'                 => ['nullable', 'string', 'max:255'],
            'items'                         => ['required', 'array', 'min:1'],
            'items.*.id'                    => ['nullable', 'integer'],
            'items.*.approval_form_item_id' => ['nullable', 'exists:approval_form_items,id'],
            'items.*.finish_good_item_id'   => ['nullable', 'exists:finish_good_items,id'],
            'items.*.item_name'             => ['required', 'string', 'max:255'],
            'items.*.jenis'                 => ['nullable', 'string', 'max:100'],
            'items.*.komponen'              => ['nullable', 'string', 'max:100'],
            'items.*.isi'                   => ['nullable', 'string', 'max:50'],
            'items.*.kertas'                => ['nullable', 'string', 'max:255'],
            'items.*.warna'                 => ['nullable', 'string', 'max:100'],
            'items.*.finishing'             => ['nullable', 'string'],
            'items.*.qty'                   => ['required', 'numeric', 'min:1'],
            'items.*.harga'                 => ['required', 'numeric', 'min:0'],
            'items.*.satuan'                => ['nullable', 'string', 'max:50'],
            'items.*.hpp_per_pcs'           => ['nullable', 'numeric', 'min:0'],
            'items.*.harga_jual_indikatif'  => ['nullable', 'numeric', 'min:0'],
            'items.*.total_biaya_order'     => ['nullable', 'numeric', 'min:0'],
            'items.*.biaya_bahan'           => ['nullable', 'numeric', 'min:0'],
            'items.*.biaya_proses'          => ['nullable', 'numeric', 'min:0'],
            'items.*.plate_charge_mode'     => ['nullable', 'string', 'max:50'],
            'items.*.biaya_plate_terpisah'  => ['nullable', 'numeric', 'min:0'],
            'items.*.plate_archive_id'      => ['nullable', 'integer'],
            'items.*.kebutuhan_kertas_kg'   => ['nullable', 'numeric', 'min:0'],
            'items.*.kebutuhan_kertas_meter'=> ['nullable', 'numeric', 'min:0'],
            'items.*.kalkulasi_hpp_data'    => ['nullable', 'array'],
        ]);

        $updated = DB::transaction(function () use ($orderConfirmation, $validated) {
            $orderConfirmation->update([
                'tanggal'            => $validated['tanggal'],
                'lead_time'          => $validated['lead_time'] ?? $orderConfirmation->lead_time,
                'diskon'             => (float) ($validated['diskon'] ?? 0),
                'terms_conditions'   => $validated['terms_conditions'] ?? $orderConfirmation->terms_conditions,
                'catatan'            => $validated['catatan'] ?? null,
                'status'             => $validated['status'],
                'disetujui_customer' => $validated['disetujui_customer'] ?? null,
                'diketahui_ttc'      => $validated['diketahui_ttc'] ?? null,
            ]);

            $existingItems = $orderConfirmation->items()->get()->keyBy('id');
            $keptIds = [];

            foreach ($validated['items'] as $row) {
                $qty = (float) $row['qty'];
                $harga = (float) $row['harga'];

                if (! empty($row['id'])) {
                    $itemId = (int) $row['id'];
                    $item = $existingItems->get($itemId);
                    if (! $item) {
                        throw ValidationException::withMessages([
                            'items' => "Item Order Confirmation #{$itemId} tidak ditemukan pada dokumen ini.",
                        ]);
                    }

                    $item->update([
                        'approval_form_item_id'  => array_key_exists('approval_form_item_id', $row) ? $row['approval_form_item_id'] : $item->approval_form_item_id,
                        'finish_good_item_id'    => array_key_exists('finish_good_item_id', $row) ? $row['finish_good_item_id'] : $item->finish_good_item_id,
                        'item_name'              => $row['item_name'],
                        'jenis'                  => array_key_exists('jenis', $row) ? $row['jenis'] : $item->jenis,
                        'komponen'               => array_key_exists('komponen', $row) ? $row['komponen'] : $item->komponen,
                        'isi'                    => array_key_exists('isi', $row) ? $row['isi'] : $item->isi,
                        'kertas'                 => array_key_exists('kertas', $row) ? $row['kertas'] : $item->kertas,
                        'warna'                  => array_key_exists('warna', $row) ? $row['warna'] : $item->warna,
                        'finishing'              => array_key_exists('finishing', $row) ? $row['finishing'] : $item->finishing,
                        'qty'                    => $qty,
                        'harga'                  => $harga,
                        'total'                  => $qty * $harga,
                        'satuan'                 => $row['satuan'] ?? $item->satuan,
                        'hpp_per_pcs'            => $row['hpp_per_pcs'] ?? $item->hpp_per_pcs,
                        'harga_jual_indikatif'   => $row['harga_jual_indikatif'] ?? $item->harga_jual_indikatif,
                        'total_biaya_order'      => $row['total_biaya_order'] ?? $item->total_biaya_order,
                        'biaya_bahan'            => $row['biaya_bahan'] ?? $item->biaya_bahan,
                        'biaya_proses'           => $row['biaya_proses'] ?? $item->biaya_proses,
                        'plate_charge_mode'      => $row['plate_charge_mode'] ?? $item->plate_charge_mode,
                        'biaya_plate_terpisah'   => $row['biaya_plate_terpisah'] ?? $item->biaya_plate_terpisah,
                        'plate_archive_id'       => $row['plate_archive_id'] ?? $item->plate_archive_id,
                        'kebutuhan_kertas_kg'    => $row['kebutuhan_kertas_kg'] ?? $item->kebutuhan_kertas_kg,
                        'kebutuhan_kertas_meter' => $row['kebutuhan_kertas_meter'] ?? $item->kebutuhan_kertas_meter,
                        'kalkulasi_hpp_data'     => $row['kalkulasi_hpp_data'] ?? $item->kalkulasi_hpp_data,
                    ]);
                    $keptIds[] = $item->id;
                } else {
                    $newItem = OrderConfirmationItem::create([
                        'order_confirmation_id'  => $orderConfirmation->id,
                        'approval_form_item_id'  => $row['approval_form_item_id'] ?? null,
                        'finish_good_item_id'    => $row['finish_good_item_id'] ?? null,
                        'item_name'              => $row['item_name'],
                        'jenis'                  => $row['jenis'] ?? null,
                        'komponen'               => $row['komponen'] ?? null,
                        'isi'                    => $row['isi'] ?? null,
                        'kertas'                 => $row['kertas'] ?? null,
                        'warna'                  => $row['warna'] ?? null,
                        'finishing'              => $row['finishing'] ?? null,
                        'qty'                    => $qty,
                        'harga'                  => $harga,
                        'total'                  => $qty * $harga,
                        'satuan'                 => $row['satuan'] ?? 'Pcs',
                        'hpp_per_pcs'            => $row['hpp_per_pcs'] ?? null,
                        'harga_jual_indikatif'   => $row['harga_jual_indikatif'] ?? null,
                        'total_biaya_order'      => $row['total_biaya_order'] ?? null,
                        'biaya_bahan'            => $row['biaya_bahan'] ?? null,
                        'biaya_proses'           => $row['biaya_proses'] ?? null,
                        'plate_charge_mode'      => $row['plate_charge_mode'] ?? 'include_in_hpp',
                        'biaya_plate_terpisah'   => $row['biaya_plate_terpisah'] ?? 0,
                        'plate_archive_id'       => $row['plate_archive_id'] ?? null,
                        'kebutuhan_kertas_kg'    => $row['kebutuhan_kertas_kg'] ?? null,
                        'kebutuhan_kertas_meter' => $row['kebutuhan_kertas_meter'] ?? null,
                        'kalkulasi_hpp_data'     => $row['kalkulasi_hpp_data'] ?? null,
                    ]);
                    $keptIds[] = $newItem->id;
                }
            }

            $orderConfirmation->items()->whereNotIn('id', $keptIds)->delete();
            $orderConfirmation->recalculateTotals();

            return $orderConfirmation->fresh(['customer', 'items.finishGoodItem', 'approvalForm', 'salesOrders']);
        });

        return response()->json([
            'message' => "Order Confirmation {$updated->doc_no} berhasil disimpan.",
            'data'    => $updated,
        ]);
    }

    public function convertToSo(Request $request, OrderConfirmation $orderConfirmation, MarketingWorkflowService $workflow): JsonResponse
    {
        $this->authorize('update', $orderConfirmation);
        $this->authorize('create', SalesOrder::class);

        $itemId = $request->input('item_id') ? (int) $request->input('item_id') : null;
        $salesOrder = $workflow->convertOrderConfirmationToSalesOrder($orderConfirmation, $itemId);

        return response()->json([
            'message' => "Sales Order {$salesOrder->no_sales_order} berhasil diterbitkan.",
            'data'    => $salesOrder->load(['customer', 'itemable']),
        ], 201);
    }

    public function destroy(OrderConfirmation $orderConfirmation): JsonResponse
    {
        $this->authorize('delete', $orderConfirmation);

        if ($orderConfirmation->salesOrders()->exists()) {
            return response()->json([
                'message' => 'Order Confirmation tidak dapat dihapus karena sudah diterbitkan menjadi Sales Order.',
            ], 422);
        }

        $orderConfirmation->delete();

        return response()->json([
            'message' => 'Order Confirmation berhasil dihapus.',
        ]);
    }

    /**
     * Hitung progres konversi OC ke SO tanpa trigger query tambahan per baris.
     * Relasi `salesOrders` dan `items.finishGoodItem` harus sudah di-eager-load sebelum dipanggil.
     */
    private function computeOrderConfirmationProgress(OrderConfirmation $oc): array
    {
        $totalItems = $oc->items->count();
        $existingSoFgIds = $oc->salesOrders->pluck('itemable_id')->filter()->toArray();

        $convertedCount = count(array_intersect(
            $oc->items->pluck('finish_good_item_id')->filter()->toArray(),
            $existingSoFgIds
        ));

        // Fallback jika FG ID belum terhubung langsung
        if ($convertedCount === 0 && $oc->salesOrders->count() > 0) {
            $convertedCount = min($oc->salesOrders->count(), $totalItems);
        }

        $unconvertedCount = max(0, $totalItems - $convertedCount);

        $status = 'belum_so';
        if ($convertedCount > 0 && $unconvertedCount > 0) {
            $status = 'partial_so';
        } elseif ($totalItems > 0 && $convertedCount >= $totalItems) {
            $status = 'converted_to_so';
        }

        return [
            'total_items'        => $totalItems,
            'converted_count'    => $convertedCount,
            'unconverted_count'  => $unconvertedCount,
            'status'             => $status,
            'existing_so_fg_ids' => $existingSoFgIds,
        ];
    }
}

