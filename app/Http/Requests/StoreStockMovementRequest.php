<?php

namespace App\Http\Requests;

use App\Enums\StockMovementReason;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Barang masuk/keluar lewat dialog Ubah Stok. Stok baru dihitung di server
 * (stok saat ini ± jumlah), bukan dikirim dari form.
 */
class StoreStockMovementRequest extends FormRequest
{
    public const MAX_QUANTITY = 1_000_000;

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
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            'reason' => ['required', Rule::in(array_map(fn (StockMovementReason $reason) => $reason->value, StockMovementReason::selectable()))],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Alasan harus sesuai arah: mis. "Terjual" tidak boleh menambah stok.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['direction', 'reason'])) {
                return;
            }

            $reason = $this->reason();
            $isValid = $this->isIncrease() ? $reason->allowsIncrease() : $reason->allowsDecrease();

            if (! $isValid) {
                $validator->errors()->add('reason', "Alasan \"{$reason->label()}\" tidak sesuai untuk barang ".($this->isIncrease() ? 'masuk.' : 'keluar.'));
            }
        }];
    }

    /**
     * Perubahan bertanda: positif = masuk, negatif = keluar.
     */
    public function signedQuantity(): int
    {
        $quantity = $this->integer('quantity');

        return $this->isIncrease() ? $quantity : -$quantity;
    }

    public function reason(): StockMovementReason
    {
        return $this->enum('reason', StockMovementReason::class);
    }

    private function isIncrease(): bool
    {
        return $this->input('direction') === 'in';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'direction.required' => 'Pilih barang masuk atau keluar.',
            'direction.in' => 'Pilih barang masuk atau keluar.',
            'quantity.required' => 'Jumlah wajib diisi.',
            'quantity.integer' => 'Jumlah harus berupa bilangan bulat.',
            'quantity.min' => 'Jumlah minimal 1.',
            'quantity.max' => 'Jumlah terlalu besar.',
            'reason.required' => 'Alasan wajib dipilih.',
            'reason.in' => 'Alasan tidak valid.',
            'note.max' => 'Catatan maksimal 255 karakter.',
        ];
    }
}
