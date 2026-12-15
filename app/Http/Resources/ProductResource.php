<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Relasi `category` dan `images` wajib sudah di-eager load oleh controller.
 * `images` terurut dengan cover di indeks 0; `image_url` adalah URL cover.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            // Kolom decimal dibaca sebagai string; frontend memerlukan angka.
            'price' => (float) $this->price,
            'stock' => $this->stock,
            'description' => $this->description,
            'status' => $this->status,
            'image_url' => $this->images->first()?->url(),
            'images' => $this->images->map(fn (ProductImage $image) => [
                'id' => $image->id,
                'url' => $image->url(),
            ])->values(),
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
