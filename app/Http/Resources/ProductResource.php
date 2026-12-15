<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Relasi `category` wajib sudah di-eager load oleh controller.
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
            'image_url' => $this->image_path ? Storage::disk('public')->url($this->image_path) : null,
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
