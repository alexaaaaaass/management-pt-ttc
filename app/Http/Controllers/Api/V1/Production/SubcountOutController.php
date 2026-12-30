<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSupplier;
use App\Models\SubcountOut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubcountOutController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SubcountOut::class);

        $query = SubcountOut::with(['supplier', 'items', 'subcountIns.items']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('surat_jalan_subcount', 'like', "%{$search}%")
                  ->orWhere('jenis_proses', 'like', "%{$search}%")
                  ->orWhere('status_penerimaan', 'like', "%{$search}%")
                  ->orWhereHas('supplier', fn ($sq) => $sq->where('nama_supplier', 'like', "%{$search}%"));
            });
        }

        if ($jenisProses = $request->input('jenis_proses')) {
            if ($jenisProses !== 'all') {
                $query->where('jenis_proses', $jenisProses);
            }
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (SubcountOut $so) {
            return array_merge($so->toArray(), [
                'supplier'             => $so->supplier?->nama_supplier,
                'jenis_proses_label'   => $so->jenis_proses_label,
                'total_sent_qty'       => $so->total_sent_qty,
                'total_received_qty'   => $so->total_received_qty,
                'outstanding_qty'      => $so->outstanding_qty,
                'status_penerimaan'    => $so->status_penerimaan,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', SubcountOut::class);

        $validated = $request->validate([
            'tanggal_subcount'         => ['required', 'date'],
            'tanggal_target_selesai'   => ['nullable', 'date'],
            'supplier_id'              => ['required', 'exists:master_suppliers,id'],
            'tax_type'                 => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'jenis_proses'             => ['required', 'string', 'max:50'],
            'admin_produksi'           => ['nullable', 'string', 'max:255'],
            'surat_jalan_subcount'     => ['nullable', 'string', 'max:100', 'unique:subcount_outs,surat_jalan_subcount'],
            'supervisor'               => ['nullable', 'string', 'max:255'],
            'admin_mainstore'          => ['nullable', 'string', 'max:255'],
            'keterangan'               => ['nullable', 'string'],
        ]);

        $subcountOut = DB::transaction(function () use ($validated) {
            return SubcountOut::create($validated);
        });

        $subcountOut->load(['supplier']);

        return $this->created(
            $subcountOut,
            "Subcount Out {$subcountOut->surat_jalan_subcount} berhasil dibuat."
        );
    }

    public function show(SubcountOut $subcountOut): JsonResponse
    {
        $this->authorize('view', $subcountOut);

        $subcountOut->load(['supplier', 'items', 'subcountIns.items']);

        return $this->ok([
            'data' => $subcountOut,
        ]);
    }

    public function update(Request $request, SubcountOut $subcountOut): JsonResponse
    {
        $this->authorize('update', $subcountOut);

        $validated = $request->validate([
            'tanggal_subcount'         => ['nullable', 'date'],
            'tanggal_target_selesai'   => ['nullable', 'date'],
            'supplier_id'              => ['nullable', 'exists:master_suppliers,id'],
            'tax_type'                 => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'jenis_proses'             => ['nullable', 'string', 'max:50'],
            'admin_produksi'           => ['nullable', 'string', 'max:255'],
            'surat_jalan_subcount'     => ['nullable', 'string', 'max:100', 'unique:subcount_outs,surat_jalan_subcount,' . $subcountOut->id],
            'supervisor'               => ['nullable', 'string', 'max:255'],
            'admin_mainstore'          => ['nullable', 'string', 'max:255'],
            'keterangan'               => ['nullable', 'string'],
        ]);

        $subcountOut->update($validated);

        return $this->ok([
            'message' => "Subcount Out {$subcountOut->surat_jalan_subcount} berhasil diperbarui.",
            'data'    => $subcountOut->load(['supplier']),
        ]);
    }

    public function destroy(SubcountOut $subcountOut): JsonResponse
    {
        $this->authorize('delete', $subcountOut);

        $subcountOut->delete();

        return $this->ok(null, "Subcount Out {$subcountOut->surat_jalan_subcount} berhasil dihapus.");
    }
}
