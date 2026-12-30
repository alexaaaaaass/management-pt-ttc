<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\ImrFinish;
use App\Models\MasterDepartemen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IMRFinishController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ImrFinish::class);

        $query = ImrFinish::with(['spk', 'departemen', 'items']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_imr', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (ImrFinish $imr) {
            return array_merge($imr->toArray(), [
                'no_spk'         => $imr->spk?->no_spk,
                'departemen'     => $imr->departemen?->nama_departemen,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ImrFinish::class);

        $validated = $request->validate([
            'no_imr'                  => ['nullable', 'string', 'max:100', 'unique:imr_finishes,no_imr'],
            'spk_id'                  => ['required', 'exists:master_spk,id'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'departemen_id'           => ['required', 'exists:master_departemens,id'],
            'tanggal_request'         => ['nullable', 'date'],
            'status'                  => ['nullable', 'in:Pending,Approved,Partial,Issued,Partial Issued,Rejected,Closed'],
            'catatan'                 => ['nullable', 'string'],
        ]);

        $validated['tanggal_request'] = $validated['tanggal_request'] ?? now()->toDateString();

        $imrFinish = DB::transaction(function () use ($validated) {
            return ImrFinish::create($validated);
        });

        $imrFinish->load(['spk', 'departemen']);

        return $this->created(
            $imrFinish,
            "IMR Finish {$imrFinish->no_imr} berhasil dibuat."
        );
    }

    public function show(ImrFinish $imrFinish): JsonResponse
    {
        $this->authorize('view', $imrFinish);

        $imrFinish->load(['spk', 'departemen', 'items']);

        return $this->ok([
            'data' => $imrFinish,
        ]);
    }

    public function update(Request $request, ImrFinish $imrFinish): JsonResponse
    {
        $this->authorize('update', $imrFinish);

        $validated = $request->validate([
            'spk_id'                  => ['nullable', 'exists:master_spk,id'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'departemen_id'           => ['nullable', 'exists:master_departemens,id'],
            'tanggal_request'         => ['nullable', 'date'],
            'status'                  => ['nullable', 'in:Pending,Approved,Partial,Issued,Partial Issued,Rejected,Closed'],
            'catatan'                 => ['nullable', 'string'],
        ]);

        $imrFinish->update($validated);

        return $this->ok([
            'message' => "IMR Finish {$imrFinish->no_imr} berhasil diperbarui.",
            'data'    => $imrFinish->load(['spk', 'departemen']),
        ]);
    }

    public function destroy(ImrFinish $imrFinish): JsonResponse
    {
        $this->authorize('delete', $imrFinish);

        $imrFinish->delete();

        return $this->ok(null, "IMR Finish {$imrFinish->no_imr} berhasil dihapus.");
    }
}
