<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $categories = Category::query()->with('highlights')->withCount('products')->orderBy('name')->get();

        return CategoryResource::collection($categories);
    }

    public function store(CategoryRequest $request): CategoryResource
    {
        $category = new Category($request->categoryAttributes());
        $this->saveCategory($request, $category);

        return $this->resource($category);
    }

    /**
     * Detail kategori beserta jumlah produknya per status (meta.status_counts).
     */
    public function show(Category $category): CategoryResource
    {
        return $this->resource($category)->additional([
            'meta' => ['status_counts' => Product::countByStatus($category->products()->getQuery())],
        ]);
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $category->fill($request->categoryAttributes());
        $this->saveCategory($request, $category);

        return $this->resource($category);
    }

    /**
     * Kategori yang masih memiliki produk ditolak (409); foreign key restrict menjaga hal yang sama di database.
     */
    public function destroy(Category $category): JsonResponse
    {
        $productCount = $category->products()->count();

        if ($productCount > 0) {
            return response()->json([
                'message' => "Kategori \"{$category->name}\" masih memiliki {$productCount} produk dan tidak dapat dihapus.",
            ], 409);
        }

        $category->delete();

        return response()->json(['message' => 'Kategori dihapus.']);
    }

    /**
     * Simpan kategori dan (bila dikirim) ganti seluruh keunggulannya dalam satu transaksi.
     */
    private function saveCategory(CategoryRequest $request, Category $category): void
    {
        DB::transaction(function () use ($request, $category): void {
            $category->save();

            $highlights = $request->highlights();
            if ($highlights === null) {
                return;
            }

            $category->highlights()->delete();
            $category->highlights()->createMany(array_map(
                fn (array $highlight, int $position) => [...$highlight, 'position' => $position],
                $highlights,
                array_keys($highlights),
            ));
        });
    }

    private function resource(Category $category): CategoryResource
    {
        return new CategoryResource($category->load('highlights')->loadCount('products'));
    }
}
