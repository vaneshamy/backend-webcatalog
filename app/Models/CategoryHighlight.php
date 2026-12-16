<?php

namespace App\Models;

use Database\Factories\CategoryHighlightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu keunggulan kategori, mis. ikon "shield" + "Tahan karat", terurut menurut `position`.
 */
#[Fillable(['icon', 'title', 'description', 'position'])]
class CategoryHighlight extends Model
{
    /** @use HasFactory<CategoryHighlightFactory> */
    use HasFactory;

    /**
     * Nama ikon PrimeIcons (tanpa awalan `pi-`) yang boleh dipilih admin.
     * Daftar yang sama ada di frontend (HIGHLIGHT_ICONS).
     */
    public const ICONS = [
        'shield', 'verified', 'wrench', 'hammer', 'clock', 'sun', 'cloud', 'ban',
        'palette', 'bolt', 'check-circle', 'star', 'home', 'thumbs-up', 'box', 'truck',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return array{icon: string, title: string, description: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'icon' => $this->icon,
            'title' => $this->title,
            'description' => $this->description,
        ];
    }
}
