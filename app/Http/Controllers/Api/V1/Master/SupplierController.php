<?php

namespace App\Http\Controllers\Api\V1\Master;

use App\Http\Controllers\Controller;
use App\Models\MasterSupplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MasterSupplier::class);

        $query = MasterSupplier::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('kode_supplier', 'like', "%{$search}%")
                    ->orWhere('nama_supplier', 'like', "%{$search}%")
                    ->orWhere('jenis_supplier', 'like', "%{$search}%")
                    ->orWhere('pic_nama', 'like', "%{$search}%");
            });
        }

        if ($kategori = $request->input('kategori_vendor')) {
            $query->where('kategori_vendor', strtoupper((string) $kategori));
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $data = $query->latest('id')->paginate($this->perPage($request));

        return $this->paginated($data);
    }

    public function show(MasterSupplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);

        return $this->ok($supplier);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', MasterSupplier::class);

        $validated = $request->validate([
            'kode_supplier'        => ['required', 'string', 'max:50', 'unique:master_suppliers,kode_supplier'],
            'nama_supplier'        => ['required', 'string', 'max:255'],
            'kategori_vendor'      => ['nullable', 'string', Rule::in(array_keys(MasterSupplier::KATEGORI_OPTIONS))],
            'jenis_supplier'       => ['nullable', 'string', 'max:255'],
            'alamat'               => ['nullable', 'string'],
            'pic_nama'             => ['nullable', 'string', 'max:100'],
            'no_telp'              => ['nullable', 'string', 'max:40'],
            'email'                => ['nullable', 'email', 'max:120'],
            'nama_bank'            => ['nullable', 'string', 'max:80'],
            'atas_nama_rekening'   => ['nullable', 'string', 'max:120'],
            'no_rekening'          => ['nullable', 'string', 'max:60'],
            'npwp'                 => ['nullable', 'string', 'max:40'],
            'is_pkp'               => ['nullable', 'boolean'],
            'default_pph23_rate'   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'termin_hari'          => ['nullable', 'integer', 'min:0', 'max:365'],
            'default_coa_beban_id' => ['nullable', 'exists:master_coas,id'],
            'is_active'            => ['nullable', 'boolean'],
            'keterangan'           => ['nullable', 'string'],
        ]);

        $validated['kategori_vendor'] = $validated['kategori_vendor'] ?? MasterSupplier::KATEGORI_MATERIAL;
        $supplier = MasterSupplier::create($validated);

        return response()->json([
            'message' => 'Supplier / Vendor berhasil ditambahkan.',
            'data'    => $supplier,
        ], 201);
    }

    public function update(Request $request, MasterSupplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $validated = $request->validate([
            'kode_supplier'        => ['required', 'string', 'max:50', 'unique:master_suppliers,kode_supplier,' . $supplier->id],
            'nama_supplier'        => ['required', 'string', 'max:255'],
            'kategori_vendor'      => ['nullable', 'string', Rule::in(array_keys(MasterSupplier::KATEGORI_OPTIONS))],
            'jenis_supplier'       => ['nullable', 'string', 'max:255'],
            'alamat'               => ['nullable', 'string'],
            'pic_nama'             => ['nullable', 'string', 'max:100'],
            'no_telp'              => ['nullable', 'string', 'max:40'],
            'email'                => ['nullable', 'email', 'max:120'],
            'nama_bank'            => ['nullable', 'string', 'max:80'],
            'atas_nama_rekening'   => ['nullable', 'string', 'max:120'],
            'no_rekening'          => ['nullable', 'string', 'max:60'],
            'npwp'                 => ['nullable', 'string', 'max:40'],
            'is_pkp'               => ['nullable', 'boolean'],
            'default_pph23_rate'   => ['nullable', 'numeric', 'min:0', 'max:100'],
            'termin_hari'          => ['nullable', 'integer', 'min:0', 'max:365'],
            'default_coa_beban_id' => ['nullable', 'exists:master_coas,id'],
            'is_active'            => ['nullable', 'boolean'],
            'keterangan'           => ['nullable', 'string'],
        ]);

        $supplier->update($validated);

        return response()->json([
            'message' => 'Supplier / Vendor berhasil diperbarui.',
            'data'    => $supplier,
        ]);
    }

    public function destroy(MasterSupplier $supplier): JsonResponse
    {
        $this->authorize('delete', $supplier);

        if ($blocker = $supplier->deletionBlocker()) {
            return response()->json([
                'message' => "Supplier / Vendor tidak dapat dihapus: {$blocker}. Nonaktifkan statusnya saja.",
            ], 422);
        }

        $supplier->delete();

        return response()->json([
            'message' => 'Supplier / Vendor berhasil dihapus.',
        ]);
    }
}
