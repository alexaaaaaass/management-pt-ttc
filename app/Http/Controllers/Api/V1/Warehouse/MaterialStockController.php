<?php

namespace App\Http\Controllers\Api\V1\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\MaterialMovement;
use App\Models\MaterialStock;
use App\Services\Inventory\StockService;
use App\Support\TaxType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaterialStockController extends Controller
{
    /**
     * Daftar Stok Material (On Hand, Allocation, Outstanding) dengan Search & Pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaterialStock::class);

        $query = MaterialStock::query()
            ->with(['item.satuan', 'item.kategori', 'item.typeItem']);

        if ($search = trim((string) $request->input('search'))) {
            $query->whereHas('item', function ($q) use ($search) {
                $q->where('nama_master_item', 'like', "%{$search}%")
                  ->orWhere('kode_master_item', 'like', "%{$search}%");
            });
        }

        if ($taxType = $request->input('tax_type')) {
            if (in_array(strtoupper((string) $taxType), [TaxType::PPN, TaxType::NON_PPN], true)) {
                $query->where('tax_type', strtoupper((string) $taxType));
            }
        }

        if ($request->boolean('low_stock_only')) {
            $query->whereHas('item', function ($q) {
                $q->whereColumn('material_stocks.on_hand', '<', 'master_items.min_stock');
            });
        }

        return $this->paginated($query->paginate($this->perPage($request)));
    }

    /**
     * Riwayat pergerakan (Track) untuk satu Material Stock.
     */
    public function track(MaterialStock $materialStock): JsonResponse
    {
        $this->authorize('view', $materialStock);

        $materialStock->loadMissing(['item.satuan']);

        $movements = MaterialMovement::with('user')
            ->where('item_id', $materialStock->item_id)
            ->where('tax_type', TaxType::normalize($materialStock->tax_type))
            ->latest('id')
            ->limit(25)
            ->get();

        return $this->ok([
            'stock'     => $materialStock,
            'movements' => $movements,
        ]);
    }

    /**
     * Penyesuaian Stok Material (Stock Opname Material) via StockService.
     * Menerima new_on_hand target; selisih akan di-increase atau di-decrease otomatis.
     */
    public function adjust(Request $request, MaterialStock $materialStock, StockService $stockService): JsonResponse
    {
        $this->authorize('update', $materialStock);

        $validated = $request->validate([
            'new_on_hand' => ['required', 'numeric', 'min:0'],
            'remarks'     => ['required', 'string', 'max:500'],
        ]);

        $current = (float) $materialStock->on_hand;
        $target  = (float) $validated['new_on_hand'];
        $diff    = round($target - $current, 2);

        if ($diff > 0) {
            $stockService->increaseStock(
                itemId: (int) $materialStock->item_id,
                qty: $diff,
                remarks: $validated['remarks'],
                taxType: TaxType::normalize($materialStock->tax_type),
            );
        } elseif ($diff < 0) {
            $stockService->decreaseStock(
                itemId: (int) $materialStock->item_id,
                qty: abs($diff),
                remarks: $validated['remarks'],
                taxType: TaxType::normalize($materialStock->tax_type),
            );
        }

        $materialStock->refresh();

        return $this->ok([
            'message' => 'Stok Material berhasil disesuaikan.',
            'data'    => $materialStock->load(['item.satuan', 'item.kategori', 'item.typeItem']),
        ]);
    }

    /**
     * Daftar Riwayat Mutasi Material Global (Material History).
     */
    public function movements(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MaterialMovement::class);

        $query = MaterialMovement::with(['item.satuan', 'user']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('remarks', 'like', "%{$search}%")
                  ->orWhereHas('item', fn ($iq) => $iq->where('nama_master_item', 'like', "%{$search}%")->orWhere('kode_master_item', 'like', "%{$search}%"));
            });
        }

        if ($taxType = $request->input('tax_type')) {
            if (in_array(strtoupper((string) $taxType), [TaxType::PPN, TaxType::NON_PPN], true)) {
                $query->where('tax_type', strtoupper((string) $taxType));
            }
        }

        if ($type = $request->input('movement_type')) {
            if ($type !== 'all') {
                $query->where('movement_type', $type);
            }
        }

        return $this->paginated($query->latest('id')->paginate($this->perPage($request)));
    }
}
