<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\DieMaking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DieMakingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DieMaking::class);

        $query = DieMaking::with(['spk', 'mesin', 'operator', 'errorProduction', 'wastes']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('proses_diemaking', 'like', "%{$search}%")
                  ->orWhere('tahap_diemaking', 'like', "%{$search}%")
                  ->orWhere('status_laporan', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (DieMaking $dm) {
            return array_merge($dm->toArray(), [
                'no_spk'            => $dm->spk?->no_spk,
                'proses_summary'    => $dm->proses_summary,
                'satuan_unit'       => $dm->satuan_unit,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', DieMaking::class);

        $validated = $request->validate([
            'spk_id'                   => ['required', 'exists:master_spk,id'],
            'mesin_id'                 => ['required', 'exists:mesin_die_makings,id'],
            'operator_id'              => ['required', 'exists:operator_diemaking,id'],
            'tanggal_entri'            => ['nullable', 'date'],
            'proses_diemaking'         => ['nullable', 'string', 'max:255'],
            'proses_list'              => ['nullable', 'array'],
            'proses_list.*'            => ['nullable', 'string', 'max:100'],
            'tahap_diemaking'          => ['nullable', 'string', 'max:100'],
            'status_laporan'           => ['nullable', 'string', 'max:50'],
            'satuan_hasil'             => ['nullable', 'string', 'max:50'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'semi_waste'               => ['nullable', 'numeric', 'min:0'],
            'error_production_id'      => ['nullable', 'integer'],
            'note_waste'               => ['nullable', 'string'],
            'keterangan_spk'           => ['nullable', 'string', 'max:100'],
            'catatan'                  => ['nullable', 'string'],
        ]);

        $validated['tanggal_entri'] = $validated['tanggal_entri'] ?? now()->toDateString();

        $dieMaking = DB::transaction(function () use ($validated) {
            return DieMaking::create($validated);
        });

        $dieMaking->load(['spk', 'mesin', 'operator']);

        return $this->created(
            $dieMaking,
            "Die Making berhasil dibuat."
        );
    }

    public function show(DieMaking $dieMaking): JsonResponse
    {
        $this->authorize('view', $dieMaking);

        $dieMaking->load(['spk', 'mesin', 'operator', 'errorProduction', 'wastes.errorProduction']);

        return $this->ok([
            'data' => $dieMaking,
        ]);
    }

    public function update(Request $request, DieMaking $dieMaking): JsonResponse
    {
        $this->authorize('update', $dieMaking);

        $validated = $request->validate([
            'spk_id'                   => ['nullable', 'exists:master_spk,id'],
            'mesin_id'                 => ['sometimes', 'nullable', 'exists:mesin_die_makings,id'],
            'operator_id'              => ['nullable', 'integer'],
            'tanggal_entri'            => ['nullable', 'date'],
            'proses_diemaking'         => ['nullable', 'string', 'max:255'],
            'proses_list'              => ['nullable', 'array'],
            'proses_list.*'            => ['nullable', 'string', 'max:100'],
            'tahap_diemaking'          => ['nullable', 'string', 'max:100'],
            'status_laporan'           => ['nullable', 'string', 'max:50'],
            'satuan_hasil'             => ['nullable', 'string', 'max:50'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'semi_waste'               => ['nullable', 'numeric', 'min:0'],
            'error_production_id'      => ['nullable', 'integer'],
            'note_waste'               => ['nullable', 'string'],
            'keterangan_spk'           => ['nullable', 'string', 'max:100'],
            'catatan'                  => ['nullable', 'string'],
        ]);

        $dieMaking->update($validated);

        return $this->ok([
            'message' => 'Die Making berhasil diperbarui.',
            'data'    => $dieMaking->load(['spk', 'mesin', 'operator']),
        ]);
    }

    public function destroy(DieMaking $dieMaking): JsonResponse
    {
        $this->authorize('delete', $dieMaking);

        $dieMaking->delete();

        return $this->ok(null, 'Die Making berhasil dihapus.');
    }
}
