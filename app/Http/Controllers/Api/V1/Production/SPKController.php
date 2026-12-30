<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\SalesOrder;
use App\Services\Production\ProductionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SPKController extends Controller
{
    public function __construct(
        protected ProductionService $productionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MasterSpk::class);

        $query = MasterSpk::with(['salesOrder.customer', 'salesOrder.itemable', 'packagings', 'finishings', 'printings', 'pracetaks', 'diemakings', 'suratJalans']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_spk', 'like', "%{$search}%")
                  ->orWhere('kode_ik', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('salesOrder', fn ($sq) => $sq->where('no_sales_order', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($request->boolean('subcount_only')) {
            $query->scopeSubcount($query);
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (MasterSpk $spk) {
            return array_merge($spk->toArray(), [
                'no_sales_order'      => $spk->salesOrder?->no_sales_order,
                'customer'            => $spk->salesOrder?->customer?->nama_customer,
                'product_name'        => $spk->salesOrder?->product_name,
                'order_qty'           => $spk->order_qty,
                'total_good_packed'   => $spk->total_good_packed,
                'total_blocked_packed'=> $spk->total_blocked_packed,
                'total_finishing_good'=> $spk->total_finishing_good,
                'total_shipped'       => $spk->total_shipped,
                'on_hand_stock'       => $spk->on_hand_stock,
                'completion_rate'     => $spk->completion_rate,
                'execution_mode'      => $spk->execution_mode,
                'is_subcount'         => $spk->is_subcount,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', MasterSpk::class);

        $validated = $request->validate([
            'sales_order_id'          => ['required', 'exists:sales_orders,id'],
            'no_spk'                  => ['nullable', 'string', 'max:100', 'unique:master_spk,no_spk'],
            'kode_ik'                 => ['nullable', 'string', 'max:10'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'production_plan'         => ['nullable', 'string', 'max:255'],
            'status'                  => ['nullable', 'string', 'in:ON PROCESS,FINISH'],
            'tanggal_estimasi_selesai'=> ['nullable', 'date'],
            'tanggal_po'              => ['nullable', 'date'],
            'up_satu'                 => ['nullable', 'integer', 'min:1'],
            'up_dua'                  => ['nullable', 'integer', 'min:1'],
            'up_tiga'                 => ['nullable', 'integer', 'min:1'],
            'ukuran_potong'           => ['nullable', 'string', 'max:100'],
            'ukuran_cetak'            => ['nullable', 'string', 'max:100'],
            'spesifikasi_kertas'      => ['nullable', 'string', 'max:255'],
        ]);

        $spk = DB::transaction(function () use ($validated) {
            return $this->productionService->createSpk($validated);
        });

        $spk->load(['salesOrder.customer', 'salesOrder.itemable']);

        return $this->created(
            $spk,
            "SPK {$spk->no_spk} berhasil dibuat."
        );
    }

    public function show(MasterSpk $spk): JsonResponse
    {
        $this->authorize('view', $spk);

        $spk->load(['salesOrder.customer', 'salesOrder.itemable', 'packagings', 'finishings', 'printings', 'pracetaks', 'diemakings', 'suratJalans', 'subcountOutItems', 'subcountInItems']);

        return $this->ok([
            'id'                   => $spk->id,
            'no_spk'               => $spk->no_spk,
            'kode_ik'              => $spk->kode_ik,
            'sales_order_id'       => $spk->sales_order_id,
            'no_sales_order'       => $spk->salesOrder?->no_sales_order,
            'customer'             => $spk->salesOrder?->customer?->nama_customer,
            'product_name'         => $spk->salesOrder?->product_name,
            'tax_type'             => $spk->resolved_tax_type,
            'production_plan'      => $spk->production_plan,
            'status'               => $spk->status,
            'tanggal_po'           => $spk->tanggal_po,
            'tanggal_estimasi_selesai' => $spk->tanggal_estimasi_selesai,
            'up_satu'              => $spk->up_satu,
            'up_dua'               => $spk->up_dua,
            'up_tiga'              => $spk->up_tiga,
            'ukuran_potong'        => $spk->ukuran_potong,
            'ukuran_cetak'         => $spk->ukuran_cetak,
            'spesifikasi_kertas'   => $spk->spesifikasi_kertas,
            'order_qty'            => $spk->order_qty,
            'total_good_packed'    => $spk->total_good_packed,
            'total_blocked_packed' => $spk->total_blocked_packed,
            'total_finishing_good' => $spk->total_finishing_good,
            'total_shipped'        => $spk->total_shipped,
            'on_hand_stock'        => $spk->on_hand_stock,
            'completion_rate'      => $spk->completion_rate,
            'execution_mode'       => $spk->execution_mode,
            'is_subcount'          => $spk->is_subcount,
            'production_progress'  => $spk->production_progress,
            'packagings'           => $spk->packagings,
            'finishings'           => $spk->finishings,
            'printings'            => $spk->printings,
            'pracetaks'            => $spk->pracetaks,
            'diemakings'           => $spk->diemakings,
            'surat_jalans'         => $spk->suratJalans,
            'subcount_out_items'   => $spk->subcountOutItems,
            'subcount_in_items'    => $spk->subcountInItems,
        ]);
    }

    public function update(Request $request, MasterSpk $spk): JsonResponse
    {
        $this->authorize('update', $spk);

        $validated = $request->validate([
            'no_spk'                  => ['nullable', 'string', 'max:100', 'unique:master_spk,no_spk,' . $spk->id],
            'kode_ik'                 => ['nullable', 'string', 'max:10'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'production_plan'         => ['nullable', 'string', 'max:255'],
            'status'                  => ['nullable', 'string', 'in:ON PROCESS,FINISH,SELESAI'],
            'tanggal_estimasi_selesai'=> ['nullable', 'date'],
            'tanggal_po'              => ['nullable', 'date'],
            'up_satu'                 => ['nullable', 'integer', 'min:1'],
            'up_dua'                  => ['nullable', 'integer', 'min:1'],
            'up_tiga'                 => ['nullable', 'integer', 'min:1'],
            'ukuran_potong'           => ['nullable', 'string', 'max:100'],
            'ukuran_cetak'            => ['nullable', 'string', 'max:100'],
            'spesifikasi_kertas'      => ['nullable', 'string', 'max:255'],
        ]);

        if (($validated['status'] ?? null) === 'SELESAI') {
            $validated['status'] = 'FINISH';
        }

        $updated = DB::transaction(function () use ($spk, $validated) {
            return $this->productionService->updateSpk($spk, $validated);
        });

        return $this->ok([
            'message' => "SPK {$updated->no_spk} berhasil diperbarui.",
            'data'    => $updated->load(['salesOrder.customer', 'salesOrder.itemable']),
        ]);
    }

    public function destroy(MasterSpk $spk): JsonResponse
    {
        $this->authorize('delete', $spk);

        DB::transaction(function () use ($spk) {
            $this->productionService->deleteSpk($spk);
            $spk->delete();
        });

        return $this->ok(null, "SPK {$spk->no_spk} berhasil dihapus.");
    }
}
