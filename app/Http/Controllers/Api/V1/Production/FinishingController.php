<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterFinishing;
use App\Models\MasterSpk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinishingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', MasterFinishing::class);

        $query = MasterFinishing::with(['spk']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('proses_finishing', 'like', "%{$search}%")
                  ->orWhere('tahap_finishing', 'like', "%{$search}%")
                  ->orWhere('status_laporan', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (MasterFinishing $f) {
            return array_merge($f->toArray(), [
                'no_spk'   => $f->spk?->no_spk,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', MasterFinishing::class);

        $validated = $request->validate([
            'spk_id'                => ['required', 'exists:master_spk,id'],
            'mesin_finishing_id'    => ['required', 'exists:mesin_finishing,id'],
            'operator_finishing_id' => ['required', 'exists:operator_finishings,id'],
            'tanggal_entri'         => ['nullable', 'date'],
            'proses_finishing'      => ['nullable', 'string', 'max:255'],
            'proses_list'           => ['nullable', 'array'],
            'proses_list.*'         => ['nullable', 'string', 'max:100'],
            'tahap_finishing'       => ['nullable', 'string', 'max:100'],
            'status_laporan'        => ['nullable', 'string', 'max:50'],
            'satuan_hasil'          => ['nullable', 'string', 'max:50'],
            'hasil_baik'            => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'           => ['nullable', 'numeric', 'min:0'],
            'semi_waste'            => ['nullable', 'numeric', 'min:0'],
            'keterangan_spk'        => ['nullable', 'string', 'max:100'],
            'keterangan'            => ['nullable', 'string'],
        ]);

        $validated['tanggal_entri']  = $validated['tanggal_entri'] ?? now()->toDateString();
        $validated['keterangan_spk'] = $validated['keterangan_spk'] ?? 'reguler';

        $finishing = DB::transaction(function () use ($validated) {
            return MasterFinishing::create($validated);
        });

        $finishing->load(['spk']);

        return $this->created(
            $finishing,
            "Finishing berhasil dibuat."
        );
    }

    public function show(MasterFinishing $finishing): JsonResponse
    {
        $this->authorize('view', $finishing);

        $finishing->load(['spk']);

        return $this->ok([
            'data' => $finishing,
        ]);
    }

    public function update(Request $request, MasterFinishing $finishing): JsonResponse
    {
        $this->authorize('update', $finishing);

        $validated = $request->validate([
            'spk_id'                => ['nullable', 'exists:master_spk,id'],
            'mesin_finishing_id'    => ['sometimes', 'nullable', 'exists:mesin_finishing,id'],
            'operator_finishing_id' => ['sometimes', 'nullable', 'exists:operator_finishings,id'],
            'tanggal_entri'         => ['nullable', 'date'],
            'proses_finishing'      => ['nullable', 'string', 'max:255'],
            'proses_list'           => ['nullable', 'array'],
            'proses_list.*'         => ['nullable', 'string', 'max:100'],
            'tahap_finishing'       => ['nullable', 'string', 'max:100'],
            'status_laporan'        => ['nullable', 'string', 'max:50'],
            'satuan_hasil'          => ['nullable', 'string', 'max:50'],
            'hasil_baik'            => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'           => ['nullable', 'numeric', 'min:0'],
            'semi_waste'            => ['nullable', 'numeric', 'min:0'],
            'keterangan_spk'        => ['nullable', 'string', 'max:100'],
            'keterangan'            => ['nullable', 'string'],
        ]);

        $finishing->update($validated);

        return $this->ok([
            'message' => 'Finishing berhasil diperbarui.',
            'data'    => $finishing->load(['spk']),
        ]);
    }

    public function destroy(MasterFinishing $finishing): JsonResponse
    {
        $this->authorize('delete', $finishing);

        $finishing->delete();

        return $this->ok(null, 'Finishing berhasil dihapus.');
    }
}
