<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Aksi massal pada beberapa produk sekaligus (mis. hapus terpilih).
 */
class BulkProductRequest extends FormRequest
{
    public const MAX_ITEMS = 100;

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
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal satu produk.',
            'ids.array' => 'Daftar produk tidak valid.',
            'ids.min' => 'Pilih minimal satu produk.',
            'ids.max' => 'Maksimal '.self::MAX_ITEMS.' produk sekali proses.',
            'ids.*.integer' => 'Daftar produk tidak valid.',
            'ids.*.distinct' => 'Ada produk yang terpilih lebih dari sekali.',
            'ids.*.exists' => 'Sebagian produk sudah tidak ada. Muat ulang halaman lalu coba lagi.',
        ];
    }

    /**
     * @return list<int>
     */
    public function productIds(): array
    {
        return array_map(intval(...), $this->validated('ids'));
    }
}
