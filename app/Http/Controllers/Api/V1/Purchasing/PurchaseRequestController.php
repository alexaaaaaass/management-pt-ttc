<?php

namespace App\Http\Controllers\Api\V1\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\MasterDepartemen;
use App\Models\MasterItem;
use App\Models\PurchaseRequest;
use App\Services\PurchaseRequest\PurchaseRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseRequest::class);

        $query = PurchaseRequest::with(['departemen', 'items.item.satuan']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_pr', 'like', "%{$search}%")
                  ->orWhereHas('departemen', fn ($dq) => $dq->where('nama_departemen', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $data = $query->latest('id')->paginate($this->perPage($request));

        return $this->paginated($data);
    }

    public function show(PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('view', $purchaseRequest);

        return $this->ok($purchaseRequest->load(['departemen', 'items.item.satuan', 'purchaseOrders']));
    }

    public function options(): JsonResponse
    {
        $this->authorize('viewAny', PurchaseRequest::class);

        return $this->ok([
            'departemens' => MasterDepartemen::select('id', 'nama_departemen')->orderBy('nama_departemen')->get(),
            'items'       => MasterItem::with('satuan:id,nama_satuan')
                ->select('id', 'kode_master_item', 'nama_master_item', 'satuan_id')
                ->orderBy('nama_master_item')
                ->get(),
        ]);
    }

    public function store(Request $request, PurchaseRequestService $prService): JsonResponse
    {
        $this->authorize('create', PurchaseRequest::class);

        $validated = $request->validate([
            'departemen_id'    => ['required', 'exists:master_departemens,id'],
            'tanggal_pr'       => ['required', 'date'],
            'nomor_pr'         => ['nullable', 'string', 'max:100', 'unique:purchase_requests,nomor_pr'],
            'status'           => ['nullable', 'in:otorisasi,deotorisasi'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.item_id'  => ['required', 'exists:master_items,id'],
            'items.*.qty'      => ['required', 'numeric', 'min:0.01'],
            'items.*.satuan'   => ['nullable', 'string', 'max:50'],
            'items.*.eta'      => ['nullable', 'date'],
            'items.*.catatan'  => ['nullable', 'string'],
        ]);

        $pr = DB::transaction(function () use ($validated, $prService) {
            $rawNomorPr = trim((string) ($validated['nomor_pr'] ?? ''));
            if ($rawNomorPr !== '') {
                $nomorPr = $rawNomorPr;
            } else {
                $genData = ['tanggal_pr' => $validated['tanggal_pr']];
                $prService->generateNumber($genData);
                $nomorPr = $genData['nomor_pr'];
            }

            $pr = PurchaseRequest::create([
                'nomor_pr'      => $nomorPr,
                'departemen_id' => $validated['departemen_id'],
                'tanggal_pr'    => $validated['tanggal_pr'],
                'status'        => $validated['status'] ?? 'deotorisasi',
            ]);

            foreach ($validated['items'] as $row) {
                $masterItem = MasterItem::with('satuan')->find($row['item_id']);
                $pr->items()->create([
                    'item_id' => $row['item_id'],
                    'qty'     => (float) $row['qty'],
                    'satuan'  => $row['satuan'] ?? $masterItem?->satuan?->nama_satuan ?? 'PCS',
                    'eta'     => $row['eta'] ?? null,
                    'catatan' => $row['catatan'] ?? null,
                ]);
            }

            return $pr->load(['departemen', 'items.item']);
        });

        return $this->created($pr, "Purchase Request {$pr->nomor_pr} berhasil dibuat.");
    }

    public function update(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('update', $purchaseRequest);

        if ($purchaseRequest->purchaseOrders()->exists()) {
            return response()->json([
                'message' => 'Purchase Request tidak dapat diubah karena sudah memiliki Purchase Order terkait.',
            ], 422);
        }

        $validated = $request->validate([
            'departemen_id'    => ['required', 'exists:master_departemens,id'],
            'tanggal_pr'       => ['required', 'date'],
            'status'           => ['nullable', 'in:otorisasi,deotorisasi'],
            'items'            => ['required', 'array', 'min:1'],
            'items.*.id'       => ['nullable', 'integer'],
            'items.*.item_id'  => ['required', 'exists:master_items,id'],
            'items.*.qty'      => ['required', 'numeric', 'min:0.01'],
            'items.*.satuan'   => ['nullable', 'string', 'max:50'],
            'items.*.eta'      => ['nullable', 'date'],
            'items.*.catatan'  => ['nullable', 'string'],
        ]);

        $updated = DB::transaction(function () use ($purchaseRequest, $validated) {
            $purchaseRequest->update([
                'departemen_id' => $validated['departemen_id'],
                'tanggal_pr'    => $validated['tanggal_pr'],
                'status'        => $validated['status'] ?? $purchaseRequest->status,
            ]);

            $existingItems = $purchaseRequest->items()->get()->keyBy('id');
            $keptIds = [];

            foreach ($validated['items'] as $row) {
                $masterItem = MasterItem::with('satuan')->find($row['item_id']);
                $payload = [
                    'item_id' => $row['item_id'],
                    'qty'     => (float) $row['qty'],
                    'satuan'  => $row['satuan'] ?? $masterItem?->satuan?->nama_satuan ?? 'PCS',
                    'eta'     => $row['eta'] ?? null,
                    'catatan' => $row['catatan'] ?? null,
                ];

                if (! empty($row['id'])) {
                    $itemId = (int) $row['id'];
                    $item = $existingItems->get($itemId);
                    if (! $item) {
                        throw ValidationException::withMessages([
                            'items' => "Item Purchase Request #{$itemId} tidak ditemukan pada dokumen ini.",
                        ]);
                    }
                    $item->update($payload);
                    $keptIds[] = $item->id;
                } else {
                    $newItem = $purchaseRequest->items()->create($payload);
                    $keptIds[] = $newItem->id;
                }
            }

            $purchaseRequest->items()->whereNotIn('id', $keptIds)->delete();

            return $purchaseRequest->fresh(['departemen', 'items.item']);
        });

        return $this->ok($updated, "Purchase Request {$updated->nomor_pr} berhasil diperbarui.");
    }

    public function authorizeToggle(PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('update', $purchaseRequest);

        $newStatus = $purchaseRequest->status === 'otorisasi' ? 'deotorisasi' : 'otorisasi';
        $purchaseRequest->update(['status' => $newStatus]);

        return response()->json([
            'message' => "Status Purchase Request diubah menjadi {$newStatus}.",
            'data'    => $purchaseRequest->fresh(['departemen', 'items.item']),
        ]);
    }

    public function destroy(PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('delete', $purchaseRequest);

        if ($purchaseRequest->purchaseOrders()->exists()) {
            return response()->json([
                'message' => 'Purchase Request tidak dapat dihapus karena sudah memiliki Purchase Order terkait.',
            ], 422);
        }

        $purchaseRequest->delete();

        return response()->json([
            'message' => 'Purchase Request berhasil dihapus.',
        ]);
    }
}
