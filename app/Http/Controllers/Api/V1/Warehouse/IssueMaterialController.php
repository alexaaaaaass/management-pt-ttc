<?php

namespace App\Http\Controllers\Api\V1\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\ImrPrinting;
use App\Models\ImrPrintingItem;
use App\Services\Inventory\IssueMaterialService;
use App\Services\Inventory\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class IssueMaterialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ImrPrinting::class);

        $query = ImrPrinting::with(['spk', 'departemen', 'items.item.stock'])
            ->whereIn('status', ['Approved', 'Partial Issued']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_imr', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (ImrPrinting $imr) {
            return array_merge($imr->toArray(), [
                'total_approved' => (float) $imr->items->sum('qty_approved'),
                'total_issued'   => (float) $imr->items->sum('qty_issued'),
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

    public function issue(Request $request, ImrPrinting $imrPrinting, IssueMaterialService $issueService): JsonResponse
    {
        $this->authorize('update', $imrPrinting);
        abort_unless(
            $request->user()->can('update_issue::material') || $request->user()->can('create_issue::material'),
            403,
            'Anda tidak memiliki izin untuk memproses pengeluaran material.'
        );

        $validator = Validator::make($request->all(), [
            'items'                        => ['nullable', 'array'],
            'items.*.id'                   => ['nullable', 'integer'],
            'items.*.imr_printing_item_id' => ['nullable', 'integer'],
            'items.*.item_id'              => ['nullable', 'integer'],
            'items.*.qty_issue'            => ['required', 'numeric', 'min:0'],
            'issue_plate'                  => ['nullable', 'boolean'],
            'plate_received_by'            => ['nullable', 'string', 'max:255'],
            'plate_handover_notes'         => ['nullable', 'string', 'max:1000'],
        ]);

        $validator->after(function ($v) use ($request) {
            $items = $request->input('items', []);
            $issuePlate = filter_var($request->input('issue_plate', false), FILTER_VALIDATE_BOOLEAN);

            if (empty($items) && ! $issuePlate) {
                $v->errors()->add('items', 'Minimal satu item material atau serah terima plate harus dipilih.');
                return;
            }

            if (is_array($items)) {
                foreach ($items as $idx => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $hasId = isset($row['id']) || isset($row['imr_printing_item_id']) || isset($row['item_id']);
                    if (! $hasId) {
                        $v->errors()->add("items.{$idx}", 'Setiap baris item wajib menyertakan id, imr_printing_item_id, atau item_id.');
                    }
                }
            }
        });

        $validated = $validator->validate();

        try {
            $issueService->issue($imrPrinting, $validated);

            return response()->json([
                'message' => "Pengeluaran material untuk {$imrPrinting->no_imr} berhasil diproses.",
                'data'    => $imrPrinting->fresh(['spk', 'departemen', 'items.item.stock']),
            ]);
        } catch (\DomainException | \InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Batalkan / void pengeluaran material. Mengembalikan qty_issued ke 0
     * dan mengembalikan stok material yang telah dikurangkan.
     */
    public function cancel(Request $request, ImrPrinting $imrPrinting, StockService $stockService): JsonResponse
    {
        $this->authorize('update', $imrPrinting);

        if (! in_array($imrPrinting->status, ['Approved', 'Partial Issued'], true)) {
            return response()->json([
                'message' => 'Hanya pengeluaran dengan status Approved atau Partial Issued yang dapat dibatalkan.',
            ], 422);
        }

        DB::transaction(function () use ($imrPrinting, $stockService) {
            foreach ($imrPrinting->items as $item) {
                $issued = (float) $item->qty_issued;
                if ($issued > 0) {
                    // Kembalikan stok material yang telah dikurangkan saat issue
                    $stockService->increaseStock(
                        itemId: (int) $item->item_id,
                        qty: $issued,
                        remarks: "Pembatalan pengeluaran material {$imrPrinting->no_imr}",
                        taxType: $imrPrinting->tax_type,
                    );

                    $item->update(['qty_issued' => 0]);
                }
            }

            $imrPrinting->update([
                'status'         => 'Approved',
                'qty_issued'     => 0,
                'plate_issued_at'=> null,
                'plate_received_by' => null,
            ]);
        });

        $imrPrinting->refresh(['items.item.stock']);

        return response()->json([
            'message' => "Pengeluaran material {$imrPrinting->no_imr} telah dibatalkan dan stok dikembalikan.",
            'data'    => $imrPrinting,
        ]);
    }
}
