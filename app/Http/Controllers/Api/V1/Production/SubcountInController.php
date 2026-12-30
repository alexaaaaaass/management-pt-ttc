<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSupplier;
use App\Models\SubcountOut;
use App\Models\SubcountIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubcountInController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SubcountIn::class);

        $query = SubcountIn::with(['subcountOut.supplier', 'supplier', 'items']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_subcount', 'like', "%{$search}%")
                  ->orWhere('surat_jalan_pengiriman', 'like', "%{$search}%")
                  ->orWhereHas('supplier', fn ($sq) => $sq->where('nama_supplier', 'like', "%{$search}%"));
            });
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (SubcountIn $si) {
            return array_merge($si->toArray(), [
                'subcount_out' => $si->subcountOut?->surat_jalan_subcount,
                'supplier'     => $si->supplier?->nama_supplier,
                'resolved_supplier' => $si->resolved_supplier?->nama_supplier,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', SubcountIn::class);

        $validated = $request->validate([
            'no_subcount'               => ['nullable', 'string', 'max:100', 'unique:subcount_ins,no_subcount'],
            'subcount_out_id'           => ['nullable', 'exists:subcount_outs,id'],
            'supplier_id'               => ['nullable', 'exists:master_suppliers,id'],
            'tax_type'                  => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'tanggal_subcount'          => ['required', 'date'],
            'surat_jalan_pengiriman'    => ['nullable', 'string', 'max:100'],
            'admin_produksi'            => ['nullable', 'string', 'max:255'],
            'supervisor'                => ['nullable', 'string', 'max:255'],
            'admin_mainstore'           => ['nullable', 'string', 'max:255'],
            'keterangan'                => ['nullable', 'string'],
        ]);

        $subcountIn = DB::transaction(function () use ($validated) {
            return SubcountIn::create($validated);
        });

        $subcountIn->load(['subcountOut.supplier', 'supplier']);

        return $this->created(
            $subcountIn,
            "Subcount In {$subcountIn->no_subcount} berhasil dibuat."
        );
    }

    public function show(SubcountIn $subcountIn): JsonResponse
    {
        $this->authorize('view', $subcountIn);

        $subcountIn->load(['subcountOut.supplier', 'supplier', 'items', 'poBilling']);

        return $this->ok([
            'data' => $subcountIn,
        ]);
    }

    public function update(Request $request, SubcountIn $subcountIn): JsonResponse
    {
        $this->authorize('update', $subcountIn);

        $validated = $request->validate([
            'no_subcount'               => ['nullable', 'string', 'max:100', 'unique:subcount_ins,no_subcount,' . $subcountIn->id],
            'subcount_out_id'           => ['nullable', 'exists:subcount_outs,id'],
            'supplier_id'               => ['nullable', 'exists:master_suppliers,id'],
            'tax_type'                  => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'tanggal_subcount'          => ['nullable', 'date'],
            'surat_jalan_pengiriman'    => ['nullable', 'string', 'max:100'],
            'admin_produksi'            => ['nullable', 'string', 'max:255'],
            'supervisor'                => ['nullable', 'string', 'max:255'],
            'admin_mainstore'           => ['nullable', 'string', 'max:255'],
            'keterangan'                => ['nullable', 'string'],
        ]);

        $subcountIn->update($validated);

        return $this->ok([
            'message' => "Subcount In {$subcountIn->no_subcount} berhasil diperbarui.",
            'data'    => $subcountIn->load(['subcountOut.supplier', 'supplier']),
        ]);
    }

    public function destroy(SubcountIn $subcountIn): JsonResponse
    {
        $this->authorize('delete', $subcountIn);

        $subcountIn->delete();

        return $this->ok(null, "Subcount In {$subcountIn->no_subcount} berhasil dihapus.");
    }
}
