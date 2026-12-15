<?php

namespace App\Http\Requests;

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Ubah status publikasi beberapa produk sekaligus.
 */
class BulkUpdateProductStatusRequest extends BulkProductRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['required', Rule::enum(ProductStatus::class)],
        ];
    }

    /**
     * Semua produk terpilih harus punya foto bila akan dipublikasikan.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('status') !== ProductStatus::Published->value) {
                return;
            }

            $withoutImages = Product::query()
                ->whereKey($this->input('ids'))
                ->withoutImages()
                ->orderBy('name')
                ->pluck('name');

            if ($withoutImages->isNotEmpty()) {
                $validator->errors()->add(
                    'ids',
                    "{$withoutImages->count()} produk belum punya foto sehingga tidak bisa dipublikasikan: {$withoutImages->take(3)->join(', ')}"
                        .($withoutImages->count() > 3 ? ', dll.' : '.'),
                );
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.required' => 'Status wajib dipilih.',
            'status.enum' => 'Status tidak valid.',
        ];
    }
}
