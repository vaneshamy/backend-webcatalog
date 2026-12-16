<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\CategoryHighlight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * products_count diisi lewat withCount()/loadCount() di controller:
     * admin menghitung semua produk, katalog hanya produk published.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'products_count' => (int) ($this->products_count ?? 0),
            'highlights' => $this->whenLoaded(
                'highlights',
                fn () => $this->highlights->map(fn (CategoryHighlight $highlight) => $highlight->toPublicArray())->values(),
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
