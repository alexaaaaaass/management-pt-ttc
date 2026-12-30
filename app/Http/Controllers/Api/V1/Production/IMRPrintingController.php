<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\ImrPrinting;
use App\Models\PracetakProcess;
use App\Models\PracetakPlateArchive;
use App\Models\MasterDepartemen;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IMRPrintingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ImrPrinting::class);

        $query = ImrPrinting::with(['spk', 'pracetakProcess', 'plateArchive', 'departemen', 'items.item']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('no_imr', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhere('stasiun', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        if ($stasiun = $request->input('stasiun')) {
            if ($stasiun !== 'all') {
                $query->where('stasiun', $stasiun);
            }
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (ImrPrinting $imr) {
            return array_merge($imr->toArray(), [
                'no_spk'          => $imr->spk?->no_spk,
                'stasiun_label'   => $imr->stasiun_label,
                'total_approved'  => (float) $imr->items->sum('qty_approved'),
                'total_issued'    => (float) $imr->items->sum('qty_issued'),
                'has_pending_plate' => $imr->hasPendingPlateIssue(),
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ImrPrinting::class);

        $validated = $request->validate([
            'no_imr'                  => ['nullable', 'string', 'max:100', 'unique:imr_printing,no_imr'],
            'stasiun'                 => ['nullable', 'in:printing,diemaking'],
            'spk_id'                  => ['nullable', 'exists:master_spk,id'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'pracetak_process_id'     => ['nullable', 'exists:pracetak_processes,id'],
            'plate_archive_id'        => ['nullable', 'exists:pracetak_plate_archives,id'],
            'departemen_id'           => ['nullable', 'exists:master_departemens,id'],
            'tanggal_request'         => ['nullable', 'date'],
            'status'                  => ['nullable', 'string', 'max:50'],
            'request_plate'           => ['nullable', 'boolean'],
            'plate_qty_requested'     => ['nullable', 'integer', 'min:1'],
            'plate_approved'          => ['nullable', 'boolean'],
            'plate_notes'             => ['nullable', 'string'],
        ]);

        $validated['tanggal_request'] = $validated['tanggal_request'] ?? now()->toDateString();

        $imr = DB::transaction(function () use ($validated) {
            return ImrPrinting::create($validated);
        });

        $imr->load(['spk', 'pracetakProcess', 'plateArchive', 'departemen']);

        return $this->created(
            $imr,
            "IMR {$imr->no_imr} berhasil dibuat."
        );
    }

    public function show(ImrPrinting $imr): JsonResponse
    {
        $this->authorize('view', $imr);

        $imr->load(['spk', 'pracetakProcess', 'plateArchive', 'departemen', 'items.item.stock', 'internalReturns']);

        return $this->ok([
            'data' => $imr,
        ]);
    }

    public function update(Request $request, ImrPrinting $imr): JsonResponse
    {
        $this->authorize('update', $imr);

        $validated = $request->validate([
            'stasiun'                 => ['nullable', 'in:printing,diemaking'],
            'spk_id'                  => ['nullable', 'exists:master_spk,id'],
            'tax_type'                => ['nullable', 'string', 'in:PPN,NON_PPN'],
            'pracetak_process_id'     => ['nullable', 'exists:pracetak_processes,id'],
            'plate_archive_id'        => ['nullable', 'exists:pracetak_plate_archives,id'],
            'departemen_id'           => ['nullable', 'exists:master_departemens,id'],
            'tanggal_request'         => ['nullable', 'date'],
            'status'                  => ['nullable', 'string', 'max:50'],
            'request_plate'           => ['nullable', 'boolean'],
            'plate_qty_requested'     => ['nullable', 'integer', 'min:1'],
            'plate_approved'          => ['nullable', 'boolean'],
            'plate_issued_at'         => ['nullable', 'date'],
            'plate_received_by'       => ['nullable', 'string', 'max:255'],
            'plate_notes'             => ['nullable', 'string'],
        ]);

        $imr->update($validated);

        return $this->ok([
            'message' => "IMR {$imr->no_imr} berhasil diperbarui.",
            'data'    => $imr->load(['spk', 'pracetakProcess', 'plateArchive', 'departemen']),
        ]);
    }

    public function destroy(ImrPrinting $imr): JsonResponse
    {
        $this->authorize('delete', $imr);

        $imr->delete();

        return $this->ok(null, "IMR {$imr->no_imr} berhasil dihapus.");
    }
}
