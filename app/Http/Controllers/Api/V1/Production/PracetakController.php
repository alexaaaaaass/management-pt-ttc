<?php

namespace App\Http\Controllers\Api\V1\Production;

use App\Http\Controllers\Controller;
use App\Models\MasterSpk;
use App\Models\OrderConfirmation;
use App\Models\ApprovalForm;
use App\Models\FinishGoodItem;
use App\Models\PracetakProcess;
use App\Models\PracetakPlateArchive;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PracetakController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PracetakProcess::class);

        $query = PracetakProcess::with(['spk', 'approvalForm', 'orderConfirmation', 'finishGoodItem', 'plateArchive', 'operator', 'mesin']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_plat', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->orWhereHas('spk', fn ($sq) => $sq->where('no_spk', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        $perPage = $this->perPage($request);
        $data = $query->latest('id')->paginate($perPage);

        $rows = collect($data->items())->map(function (PracetakProcess $p) {
            return array_merge($p->toArray(), [
                'no_spk'            => $p->spk?->no_spk,
                'status_label'      => $p->status_label,
                'total_sheet_terpakai' => $p->total_sheet_terpakai,
            ]);
        });

        return $this->paginated($data, $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PracetakProcess::class);

        $validated = $request->validate([
            'spk_id'                   => ['required', 'exists:master_spk,id'],
            'approval_form_id'         => ['nullable', 'exists:approval_forms,id'],
            'order_confirmation_id'    => ['nullable', 'exists:order_confirmations,id'],
            'finish_good_item_id'      => ['nullable', 'exists:finish_good_items,id'],
            'qty'                      => ['required', 'numeric', 'min:0'],
            'status'                   => ['nullable', 'string', 'max:50'],
            'ket_spk'                  => ['nullable', 'string', 'max:255'],
            'is_repeat_order'          => ['nullable', 'boolean'],
            'plate_archive_id'         => ['nullable', 'exists:pracetak_plate_archives,id'],
            'nama_plat'                => ['nullable', 'string', 'max:255'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'tgl_entry'                => ['nullable', 'date'],
            'operator_id'              => ['nullable', 'integer'],
            'mesin_id'                 => ['nullable', 'integer'],
            'is_prove_print'           => ['nullable', 'boolean'],
            'bahan_prove_print'        => ['nullable', 'string', 'max:255'],
            'status_prove_print'       => ['nullable', 'string', 'max:50'],
            'arsip_proses_prove'       => ['nullable', 'string', 'max:255'],
            'jumlah_warna_plate'       => ['nullable', 'integer', 'min:1'],
            'detail_warna_plate'       => ['nullable', 'string'],
            'kerusakan_plate'          => ['nullable', 'string', 'max:255'],
            'catatan_kerusakan_plate'  => ['nullable', 'string'],
            'lokasi_simpan_plate'      => ['nullable', 'string', 'max:255'],
            'material_pendukung'       => ['nullable', 'string', 'max:255'],
            'toleransi_rusak_hilang'   => ['nullable', 'numeric', 'min:0'],
            'estimasi_biaya_plate'     => ['nullable', 'numeric', 'min:0'],
            'actual_design_cost'       => ['nullable', 'numeric', 'min:0'],
            'actual_prove_cost'        => ['nullable', 'numeric', 'min:0'],
            'actual_material_cost'     => ['nullable', 'numeric', 'min:0'],
            'actual_process_cost'      => ['nullable', 'numeric', 'min:0'],
            'actual_total_cost'        => ['nullable', 'numeric', 'min:0'],
            'cost_variance'            => ['nullable', 'numeric'],
        ]);

        $pracetak = DB::transaction(function () use ($validated) {
            return PracetakProcess::create($validated);
        });

        $pracetak->load(['spk', 'approvalForm', 'orderConfirmation', 'finishGoodItem', 'plateArchive']);

        return $this->created(
            $pracetak,
            "Pracetak Process berhasil dibuat."
        );
    }

    public function show(PracetakProcess $pracetak): JsonResponse
    {
        $this->authorize('view', $pracetak);

        $pracetak->load(['spk', 'approvalForm', 'orderConfirmation', 'finishGoodItem', 'plateArchive', 'operator', 'mesin', 'materialUsages', 'generatedArchive']);

        return $this->ok([
            'data' => $pracetak,
        ]);
    }

    public function update(Request $request, PracetakProcess $pracetak): JsonResponse
    {
        $this->authorize('update', $pracetak);

        $validated = $request->validate([
            'spk_id'                   => ['nullable', 'exists:master_spk,id'],
            'approval_form_id'         => ['nullable', 'exists:approval_forms,id'],
            'order_confirmation_id'    => ['nullable', 'exists:order_confirmations,id'],
            'finish_good_item_id'      => ['nullable', 'exists:finish_good_items,id'],
            'qty'                      => ['nullable', 'numeric', 'min:0'],
            'status'                   => ['nullable', 'string', 'max:50'],
            'ket_spk'                  => ['nullable', 'string', 'max:255'],
            'is_repeat_order'          => ['nullable', 'boolean'],
            'plate_archive_id'         => ['nullable', 'exists:pracetak_plate_archives,id'],
            'nama_plat'                => ['nullable', 'string', 'max:255'],
            'hasil_baik'               => ['nullable', 'numeric', 'min:0'],
            'hasil_rusak'              => ['nullable', 'numeric', 'min:0'],
            'tgl_entry'                => ['nullable', 'date'],
            'operator_id'              => ['nullable', 'integer'],
            'mesin_id'                 => ['nullable', 'integer'],
            'is_prove_print'           => ['nullable', 'boolean'],
            'bahan_prove_print'        => ['nullable', 'string', 'max:255'],
            'status_prove_print'       => ['nullable', 'string', 'max:50'],
            'arsip_proses_prove'       => ['nullable', 'string', 'max:255'],
            'jumlah_warna_plate'       => ['nullable', 'integer', 'min:1'],
            'detail_warna_plate'       => ['nullable', 'string'],
            'kerusakan_plate'          => ['nullable', 'string', 'max:255'],
            'catatan_kerusakan_plate'  => ['nullable', 'string'],
            'lokasi_simpan_plate'      => ['nullable', 'string', 'max:255'],
            'material_pendukung'       => ['nullable', 'string', 'max:255'],
            'toleransi_rusak_hilang'   => ['nullable', 'numeric', 'min:0'],
            'estimasi_biaya_plate'     => ['nullable', 'numeric', 'min:0'],
            'actual_design_cost'       => ['nullable', 'numeric', 'min:0'],
            'actual_prove_cost'        => ['nullable', 'numeric', 'min:0'],
            'actual_material_cost'     => ['nullable', 'numeric', 'min:0'],
            'actual_process_cost'      => ['nullable', 'numeric', 'min:0'],
            'actual_total_cost'        => ['nullable', 'numeric', 'min:0'],
            'cost_variance'            => ['nullable', 'numeric'],
        ]);

        $pracetak->update($validated);

        return $this->ok([
            'message' => 'Pracetak Process berhasil diperbarui.',
            'data'    => $pracetak->load(['spk', 'approvalForm', 'orderConfirmation', 'finishGoodItem', 'plateArchive']),
        ]);
    }

    public function destroy(PracetakProcess $pracetak): JsonResponse
    {
        $this->authorize('delete', $pracetak);

        $pracetak->delete();

        return $this->ok(null, 'Pracetak Process berhasil dihapus.');
    }
}
