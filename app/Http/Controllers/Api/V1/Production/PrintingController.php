<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\Printing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrintingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Printing::class);

        $query = Printing::with(['spk', 'mesin', 'operator', 'errorProduction', 'wastes']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('proses_printing', 'like', "%{$search}%")
                  ->orWhere('tahap_printing', 'like', "%{$search}%")
                  ->orWhere('status_laporan', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (Printing $p) {
            return array_merge($p->toArray(), [
                'no_spk'          => $p->spk?->no_spk,
                'proses_summary'  => $p->proses_summary,
                'satuan_unit'     => $p->satuan_unit,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Printing::class);

        $validated = $request->validate([
            'spk_id'                   => ['required', 'exists:master_spk,id'],
            'mesin_id'                 => ['required', 'exists:master_printings,id'],
            'operator_id'              => ['required', 'exists:master_operators,id'],
            'tanggal_entri'            => ['nullable', 'date'],
            'proses_printing'          => ['nullable', 'string', 'max:255'],
            'proses_list'              => ['nullable', 'array'],
            'proses_list.*'            => ['nullable', 'string', 'max:100'],
            'tahap_printing'           => ['nullable', 'string', 'max:100'],
            'status_laporan'           => ['nullable', 'string', 'max:50'],
            'satuan_hasil'             => ['nullable', 'string', 'max:50'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'semi_waste'               => ['nullable', 'numeric', 'min:0'],
            'error_production_id'      => ['nullable', 'integer'],
            'keterangan_spk'           => ['nullable', 'string', 'max:100'],
        ]);

        $validated['tanggal_entri']  = $validated['tanggal_entri'] ?? now()->toDateString();
        $validated['keterangan_spk'] = $validated['keterangan_spk'] ?? 'REGULER';

        $printing = DB::transaction(function () use ($validated) {
            return Printing::create($validated);
        });

        $printing->load(['spk', 'mesin', 'operator']);

        return $this->created(
            $printing,
            "Printing berhasil dibuat."
        );
    }

    public function show(Printing $printing): JsonResponse
    {
        $this->authorize('view', $printing);

        $printing->load(['spk', 'mesin', 'operator', 'errorProduction', 'wastes']);

        return $this->ok([
            'data' => $printing,
        ]);
    }

    public function update(Request $request, Printing $printing): JsonResponse
    {
        $this->authorize('update', $printing);

        $validated = $request->validate([
            'spk_id'                   => ['nullable', 'exists:master_spk,id'],
            'mesin_id'                 => ['nullable', 'integer'],
            'operator_id'              => ['nullable', 'integer'],
            'tanggal_entri'            => ['nullable', 'date'],
            'proses_printing'          => ['nullable', 'string', 'max:255'],
            'proses_list'              => ['nullable', 'array'],
            'proses_list.*'            => ['nullable', 'string', 'max:100'],
            'tahap_printing'           => ['nullable', 'string', 'max:100'],
            'status_laporan'           => ['nullable', 'string', 'max:50'],
            'satuan_hasil'             => ['nullable', 'string', 'max:50'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'semi_waste'               => ['nullable', 'numeric', 'min:0'],
            'error_production_id'      => ['nullable', 'integer'],
            'keterangan_spk'           => ['nullable', 'string', 'max:100'],
        ]);

        $printing->update($validated);

        return $this->ok([
            'message' => 'Printing berhasil diperbarui.',
            'data'    => $printing->load(['spk', 'mesin', 'operator']),
        ]);
    }

    public function destroy(Printing $printing): JsonResponse
    {
        $this->authorize('delete', $printing);

        $printing->delete();

        return $this->ok(null, 'Printing berhasil dihapus.');
    }
}
