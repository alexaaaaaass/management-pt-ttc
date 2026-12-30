<?php

namespace App\Http\Controllers\Api\V1\Master;

use App\Http\Controllers\Controller;
use App\Models\TypeItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TypeItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', TypeItem::class);

        $query = TypeItem::with('category');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('kode_type_item', 'like', "%{$search}%")
                  ->orWhere('nama_type_item', 'like', "%{$search}%")
                  ->orWhereHas('category', fn ($cq) => $cq->where('nama_category', 'like', "%{$search}%"));
            });
        }

        if ($categoryId = $request->input('category_item_id')) {
            $query->where('category_item_id', $categoryId);
        }

        $data = $query->latest('id')->paginate($this->perPage($request));

        return $this->paginated($data);
    }

    public function show(TypeItem $type): JsonResponse
    {
        $this->authorize('view', $type);

        return $this->ok($type->load('category'));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', TypeItem::class);

        $validated = $request->validate([
            'kode_type_item'   => ['required', 'string', 'max:50', 'unique:type_items,kode_type_item'],
            'nama_type_item'   => ['required', 'string', 'max:255'],
            'category_item_id' => ['required', 'exists:category_items,id'],
        ]);

        $type = TypeItem::create($validated);
        $type->load('category');

        return response()->json([
            'message' => 'Type Item berhasil ditambahkan.',
            'data'    => $type,
        ], 201);
    }

    public function update(Request $request, TypeItem $type): JsonResponse
    {
        $this->authorize('update', $type);

        $validated = $request->validate([
            'kode_type_item'   => ['required', 'string', 'max:50', 'unique:type_items,kode_type_item,' . $type->id],
            'nama_type_item'   => ['required', 'string', 'max:255'],
            'category_item_id' => ['required', 'exists:category_items,id'],
        ]);

        $type->update($validated);
        $type->load('category');

        return response()->json([
            'message' => 'Type Item berhasil diperbarui.',
            'data'    => $type,
        ]);
    }

    public function destroy(TypeItem $type): JsonResponse
    {
        $this->authorize('delete', $type);

        if ($type->items()->exists()) {
            return response()->json([
                'message' => 'Type Item tidak dapat dihapus karena masih digunakan di Master Item.',
            ], 422);
        }

        $type->delete();

        return response()->json([
            'message' => 'Type Item berhasil dihapus.',
        ]);
    }
}

