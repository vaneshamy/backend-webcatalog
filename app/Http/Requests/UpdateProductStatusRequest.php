<?php

namespace App\Http\Requests;

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductStatusRequest extends FormRequest
{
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
            'status' => ['required', Rule::enum(ProductStatus::class)],
        ];
    }

    /**
     * Produk tanpa foto tidak boleh dipublikasikan.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $product = $this->route('product');

            if ($this->input('status') === ProductStatus::Published->value
                && $product instanceof Product
                && $product->images()->doesntExist()) {
                $validator->errors()->add('status', Product::PUBLISH_REQUIRES_IMAGE_MESSAGE);
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status wajib dipilih.',
            'status.enum' => 'Status tidak valid.',
        ];
    }
}
