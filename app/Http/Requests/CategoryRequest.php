<?php

namespace App\Http\Requests;

use App\Models\CategoryHighlight;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai untuk tambah maupun ubah kategori.
 *
 * `highlights[]` (`icon`, `title`, `description`) adalah daftar lengkap keunggulan berurutan yang
 * menggantikan keunggulan lama; array kosong menghapus semuanya, tanpa field ini tidak diubah.
 */
class CategoryRequest extends FormRequest
{
    public const MAX_HIGHLIGHTS = 6;

    /**
     * Akses sudah dijaga middleware auth:sanctum di route admin.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                // Saat ubah, nama milik kategori itu sendiri tidak dianggap duplikat.
                Rule::unique('categories', 'name')->ignore($this->route('category')),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'highlights' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_HIGHLIGHTS],
            'highlights.*' => ['array:icon,title,description'],
            'highlights.*.icon' => ['required', Rule::in(CategoryHighlight::ICONS)],
            'highlights.*.title' => ['required', 'string', 'max:60'],
            'highlights.*.description' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * Kolom kategori saja (tanpa keunggulan).
     *
     * @return array{name: string, description?: string|null}
     */
    public function categoryAttributes(): array
    {
        return $this->safe()->only(['name', 'description']);
    }

    /**
     * Keunggulan berurutan; null bila field tidak dikirim.
     *
     * @return list<array{icon: string, title: string, description: string|null}>|null
     */
    public function highlights(): ?array
    {
        if (! $this->exists('highlights')) {
            return null;
        }

        return array_values(array_map(fn (array $highlight) => [
            'icon' => $highlight['icon'],
            'title' => $highlight['title'],
            'description' => $highlight['description'] ?? null,
        ], $this->validated('highlights') ?? []));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.max' => 'Nama kategori maksimal 100 karakter.',
            'name.unique' => 'Nama kategori sudah digunakan.',
            'description.max' => 'Deskripsi maksimal 2000 karakter.',
            'highlights.array' => 'Keunggulan tidak valid.',
            'highlights.max' => 'Maksimal '.self::MAX_HIGHLIGHTS.' keunggulan per kategori.',
            'highlights.*.array' => 'Keunggulan tidak valid.',
            'highlights.*.icon.required' => 'Ikon wajib dipilih.',
            'highlights.*.icon.in' => 'Ikon tidak tersedia.',
            'highlights.*.title.required' => 'Judul keunggulan wajib diisi.',
            'highlights.*.title.string' => 'Judul keunggulan tidak valid.',
            'highlights.*.title.max' => 'Judul keunggulan maksimal 60 karakter.',
            'highlights.*.description.string' => 'Keterangan tidak valid.',
            'highlights.*.description.max' => 'Keterangan maksimal 160 karakter.',
        ];
    }
}
