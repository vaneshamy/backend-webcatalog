<?php

namespace App\Http\Requests;

use App\Enums\OrderFulfillment;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Buat/ubah pesanan. Nama & harga produk tidak dikirim dari form; server menyalinnya
 * dari data produk saat ini.
 */
class OrderRequest extends FormRequest
{
    public const MAX_ITEMS = 50;

    public const MAX_QUANTITY = 1_000_000;

    public const MAX_SHIPPING_COST = 100_000_000;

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
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9][0-9\s\-().]{5,}$/'],
            'note' => ['nullable', 'string', 'max:500'],
            'fulfillment' => ['required', Rule::enum(OrderFulfillment::class)],
            'shipping_cost' => ['exclude_unless:fulfillment,delivery', 'required', 'numeric', 'min:0', 'max:'.self::MAX_SHIPPING_COST],
            'shipping_address' => ['exclude_unless:fulfillment,delivery', 'required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
        ];
    }

    /**
     * Data pesanan tanpa baris barang. Ambil sendiri selalu tanpa ongkir dan alamat.
     *
     * @return array{customer_name: string, customer_phone: string, note: string|null, fulfillment: OrderFulfillment, shipping_cost: float|int|string, shipping_address: string|null}
     */
    public function orderAttributes(): array
    {
        $fulfillment = $this->enum('fulfillment', OrderFulfillment::class);
        $isDelivery = $fulfillment === OrderFulfillment::Delivery;

        return [
            'customer_name' => $this->validated('customer_name'),
            'customer_phone' => $this->validated('customer_phone'),
            'note' => $this->validated('note'),
            'fulfillment' => $fulfillment,
            'shipping_cost' => $isDelivery ? $this->validated('shipping_cost') : 0,
            'shipping_address' => $isDelivery ? $this->validated('shipping_address') : null,
        ];
    }

    /**
     * Baris pesanan dengan nama, harga, & satuan produk saat ini, sesuai urutan di form.
     *
     * @return list<array{product_id: int, product_name: string, unit_price: string, unit: string, quantity: int}>
     */
    public function orderItems(): array
    {
        $items = $this->validated('items');
        $products = Product::query()->findMany(array_column($items, 'product_id'))->keyBy('id');

        return array_map(fn (array $item) => [
            'product_id' => (int) $item['product_id'],
            'product_name' => $products[$item['product_id']]->name,
            'unit_price' => $products[$item['product_id']]->price,
            'unit' => $products[$item['product_id']]->unit,
            'quantity' => (int) $item['quantity'],
        ], array_values($items));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_name.required' => 'Nama pembeli wajib diisi.',
            'customer_name.max' => 'Nama pembeli maksimal 100 karakter.',
            'customer_phone.required' => 'Nomor WhatsApp pembeli wajib diisi.',
            'customer_phone.max' => 'Nomor WhatsApp maksimal 30 karakter.',
            'customer_phone.regex' => 'Nomor WhatsApp tidak valid.',
            'note.max' => 'Catatan maksimal 500 karakter.',
            'fulfillment.required' => 'Pilih cara pengiriman.',
            'fulfillment.enum' => 'Cara pengiriman tidak valid.',
            'shipping_cost.required' => 'Ongkos kirim wajib diisi (isi 0 bila gratis).',
            'shipping_cost.numeric' => 'Ongkos kirim harus berupa angka.',
            'shipping_cost.min' => 'Ongkos kirim tidak boleh minus.',
            'shipping_cost.max' => 'Ongkos kirim terlalu besar.',
            'shipping_address.required' => 'Alamat kirim wajib diisi.',
            'shipping_address.max' => 'Alamat maksimal 500 karakter.',
            'items.required' => 'Tambahkan minimal 1 produk.',
            'items.min' => 'Tambahkan minimal 1 produk.',
            'items.max' => 'Maksimal '.self::MAX_ITEMS.' produk per pesanan.',
            'items.*.product_id.required' => 'Pilih produk.',
            'items.*.product_id.distinct' => 'Produk yang sama dipilih lebih dari sekali.',
            'items.*.product_id.exists' => 'Produk tidak ditemukan.',
            'items.*.quantity.required' => 'Jumlah wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah minimal 1.',
            'items.*.quantity.max' => 'Jumlah terlalu besar.',
        ];
    }
}
