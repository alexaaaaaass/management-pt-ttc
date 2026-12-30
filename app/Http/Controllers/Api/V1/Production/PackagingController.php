<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\Packaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackagingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Packaging::class);

        $query = Packaging::with(['spk.salesOrder.customer']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('kode_packaging', 'like', "%{$search}%")
                  ->orWhere('jenis_transfer', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        if ($jenisTransfer = $request->input('jenis_transfer')) {
            if ($jenisTransfer !== 'all') {
                $query->where('jenis_transfer', $jenisTransfer);
            }
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (Packaging $p) {
            return array_merge($p->toArray(), [
                'no_spk'          => $p->spk?->no_spk,
                'no_sales_order'  => $p->spk?->salesOrder?->no_sales_order,
                'customer'        => $p->spk?->salesOrder?->customer?->nama_customer,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Packaging::class);

        $validated = $request->validate([
            'spk_id'                   => ['required', 'exists:master_spk,id'],
            'satuan_transfer'          => ['required', 'in:Box,Pallete,Pack'],
            'jenis_transfer'           => ['required', 'in:barang_hasil_baik,label_kuning,blokir'],
            'tgl_transfer'             => ['required', 'date'],
            'jumlah_satuan_penuh'      => ['nullable', 'integer', 'min:0'],
            'qty_per_satuan_penuh'     => ['nullable', 'integer', 'min:1'],
            'jumlah_satuan_sisa'       => ['nullable', 'integer', 'min:0'],
            'qty_per_satuan_sisa'      => ['nullable', 'integer', 'min:1'],
        ]);

        $packaging = DB::transaction(function () use ($validated) {
            return Packaging::create($validated);
        });

        $packaging->load(['spk']);

        return $this->created(
            $packaging,
            "Packaging {$packaging->kode_packaging} berhasil dibuat."
        );
    }

    public function show(Packaging $packaging): JsonResponse
    {
        $this->authorize('view', $packaging);

        $packaging->load(['spk.salesOrder.customer']);

        return $this->ok([
            'data' => $packaging,
        ]);
    }

    public function update(Request $request, Packaging $packaging): JsonResponse
    {
        $this->authorize('update', $packaging);

        $validated = $request->validate([
            'spk_id'                   => ['nullable', 'exists:master_spk,id'],
            'satuan_transfer'          => ['nullable', 'string', 'max:50'],
            'jenis_transfer'           => ['nullable', 'string', 'max:50'],
            'tgl_transfer'             => ['nullable', 'date'],
            'jumlah_satuan_penuh'      => ['nullable', 'integer', 'min:0'],
            'qty_per_satuan_penuh'     => ['nullable', 'integer', 'min:1'],
            'jumlah_satuan_sisa'       => ['nullable', 'integer', 'min:0'],
            'qty_per_satuan_sisa'      => ['nullable', 'integer', 'min:1'],
        ]);

        $packaging->update($validated);

        return $this->ok([
            'message' => "Packaging {$packaging->kode_packaging} berhasil diperbarui.",
            'data'    => $packaging->load(['spk']),
        ]);
    }

    public function destroy(Packaging $packaging): JsonResponse
    {
        $this->authorize('delete', $packaging);

        $packaging->delete();

        return $this->ok(null, "Packaging {$packaging->kode_packaging} berhasil dihapus.");
    }
}
