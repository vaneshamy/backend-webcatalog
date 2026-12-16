<?php

namespace App\Http\Resources;

use App\Models\CategoryHighlight;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Relasi `category` dan `images` wajib sudah di-eager load oleh controller.
 * `images` terurut dengan cover di indeks 0; `image_url` adalah URL cover.
 * `specs` hanya disertakan bila relasinya dimuat (daftar & detail produk admin/katalog);
 * `category.highlights` bila `category.highlights` dimuat (detail produk katalog).
 * `variants` (model dulu, lalu warna) bila dimuat; `image_id` menunjuk salah satu `images`.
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
            'unit' => $this->unit,
            'stock' => $this->stock,
            'description' => $this->description,
            'status' => $this->status,
            'image_url' => $this->images->first()?->url(),
            'images' => $this->images->map(fn (ProductImage $image) => [
                'id' => $image->id,
                'url' => $image->url(),
            ])->values(),
            'specs' => $this->whenLoaded('specs', fn () => $this->specs->map(fn (ProductSpec $spec) => [
                'label' => $spec->label,
                'value' => $spec->value,
                'is_key' => $spec->is_key,
            ])->values()),
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn (ProductVariant $variant) => [
                'type' => $variant->type,
                'name' => $variant->name,
                'color_hex' => $variant->color_hex,
                'image_id' => $variant->product_image_id,
            ])->values()),
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
                ...($this->category->relationLoaded('highlights') ? [
                    'highlights' => $this->category->highlights
                        ->map(fn (CategoryHighlight $highlight) => $highlight->toPublicArray())
                        ->values(),
                ] : []),
            ],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
