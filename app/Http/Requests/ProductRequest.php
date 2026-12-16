<?php

namespace App\Http\Requests;

use App\Enums\ProductStatus;
use App\Enums\ProductVariantType;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Dipakai untuk tambah maupun ubah produk (dikirim sebagai multipart/form-data).
 *
 * Gambar: `images[]` berisi file baru, `image_order[]` adalah susunan akhir galeri dengan
 * token `id:{id gambar lama}` atau `new:{indeks di images[]}`. Token pertama menjadi cover.
 * Gambar lama yang tidak disebut di `image_order` dihapus; `image_order` kosong menghapus
 * semua gambar. Tanpa `image_order`, gambar lama dipertahankan dan file baru ditambahkan
 * di belakangnya.
 *
 * Spesifikasi: `specs[i][label|value|is_key]` adalah daftar lengkap berurutan yang menggantikan
 * spesifikasi lama. `specs` kosong menghapus semuanya; tanpa `specs`, spesifikasi lama dipertahankan.
 *
 * Varian: `variants[i][type|name|color_hex|image_index]` dengan aturan penggantian yang sama.
 * `color_hex` wajib untuk warna; `image_index` (model saja) menunjuk posisi di susunan akhir galeri.
 */
class ProductRequest extends FormRequest
{
    public const MAX_IMAGES = 8;

    public const MAX_SPECS = 20;

    /**
     * Spesifikasi kunci tampil sebagai chip di kartu katalog dan angka besar di detail produk.
     */
    public const MAX_KEY_SPECS = 4;

    public const MAX_VARIANTS_PER_TYPE = 12;

    private const ORDER_TOKEN = '/^(id|new):(\d+)$/';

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
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            // Batas atas mengikuti kolom decimal(15,2) dan unsigned int.
            'price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            // Tanpa field ini, satuan lama dipertahankan (produk baru: "pcs").
            'unit' => ['sometimes', 'required', 'string', Rule::in(Product::UNITS)],
            // Stok hanya diisi saat produk dibuat; setelah itu diubah lewat mutasi stok (Ubah Stok).
            'stock' => $this->product()
                ? ['prohibited']
                : ['required', 'integer', 'min:0', 'max:4294967295'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'image_order' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_IMAGES],
            'image_order.*' => ['string', 'distinct', 'regex:'.self::ORDER_TOKEN],
            'specs' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_SPECS],
            'specs.*' => ['array:label,value,is_key'],
            'specs.*.label' => ['required', 'string', 'max:60'],
            'specs.*.value' => ['required', 'string', 'max:100'],
            'specs.*.is_key' => ['sometimes', 'boolean'],
            'variants' => ['sometimes', 'nullable', 'array', 'max:'.(self::MAX_VARIANTS_PER_TYPE * 2)],
            'variants.*' => ['array:type,name,color_hex,image_index'],
            'variants.*.type' => ['required', Rule::enum(ProductVariantType::class)],
            'variants.*.name' => ['required', 'string', 'max:40'],
            'variants.*.color_hex' => ['nullable', 'required_if:variants.*.type,color', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.image_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Token `id:` harus milik produk ini, token `new:` harus menunjuk file yang diunggah,
     * dan total gambar akhir tidak melebihi batas. Label spesifikasi tidak boleh kembar dan
     * spesifikasi kunci paling banyak MAX_KEY_SPECS.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [$this->validateImages(...), $this->validateSpecs(...), $this->validateVariants(...)];
    }

    /**
     * Nama varian tidak kembar per jenis, jumlah per jenis dibatasi, dan foto model harus ada
     * di susunan akhir galeri.
     */
    private function validateVariants(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['variants', 'variants.*', 'images', 'images.*', 'image_order', 'image_order.*'])) {
            return;
        }

        $variants = $this->variants() ?? [];
        $imageCount = count($this->finalImageOrder($this->product()?->images()->pluck('id')->all() ?? []));
        $seen = [];

        foreach ($variants as $index => $variant) {
            $key = $variant['type']->value.':'.mb_strtolower($variant['name']);
            if (isset($seen[$key])) {
                $validator->errors()->add("variants.{$index}.name", 'Nama varian tidak boleh sama.');
            }
            $seen[$key] = true;

            if ($variant['image_index'] !== null && $variant['image_index'] >= $imageCount) {
                $validator->errors()->add("variants.{$index}.image_index", 'Foto varian tidak ada di galeri.');
            }
        }

        foreach (ProductVariantType::cases() as $type) {
            $count = count(array_filter($variants, fn (array $variant) => $variant['type'] === $type));
            if ($count > self::MAX_VARIANTS_PER_TYPE) {
                $validator->errors()->add('variants', 'Maksimal '.self::MAX_VARIANTS_PER_TYPE." varian {$type->label()}.");
            }
        }
    }

    private function validateSpecs(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['specs', 'specs.*'])) {
            return;
        }

        $seenLabels = [];
        foreach ($this->specs() ?? [] as $index => $spec) {
            $normalized = mb_strtolower($spec['label']);
            if (in_array($normalized, $seenLabels, true)) {
                $validator->errors()->add("specs.{$index}.label", 'Label spesifikasi tidak boleh sama.');
            }
            $seenLabels[] = $normalized;
        }

        $keyCount = count(array_filter($this->specs() ?? [], fn (array $spec) => $spec['is_key']));
        if ($keyCount > self::MAX_KEY_SPECS) {
            $validator->errors()->add('specs', 'Maksimal '.self::MAX_KEY_SPECS.' spesifikasi kunci.');
        }
    }

    private function validateImages(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['images', 'images.*', 'image_order', 'image_order.*'])) {
            return;
        }

        $uploadCount = count($this->uploadedImages());
        $ownedIds = $this->product()?->images()->pluck('id')->all() ?? [];
        foreach ($this->imageOrder() ?? [] as $token) {
            [$kind, $reference] = $this->parseToken($token);
            $isValid = $kind === 'id' ? in_array($reference, $ownedIds, true) : $reference < $uploadCount;

            if (! $isValid) {
                $validator->errors()->add('image_order', 'Susunan gambar tidak valid. Muat ulang halaman lalu coba lagi.');

                return;
            }
        }

        $imageCount = count($this->finalImageOrder($ownedIds));

        if ($imageCount > self::MAX_IMAGES) {
            $validator->errors()->add('images', 'Maksimal '.self::MAX_IMAGES.' gambar per produk.');
        }
    }

    /**
     * Data kolom produk saja (tanpa field gambar & spesifikasi).
     *
     * @return array<string, mixed>
     */
    public function productAttributes(): array
    {
        return $this->safe()->except(['images', 'image_order', 'specs', 'variants']);
    }

    /**
     * Varian berurutan (null bila field tidak dikirim). Warna tanpa foto, model tanpa kode warna.
     *
     * @return list<array{type: ProductVariantType, name: string, color_hex: string|null, image_index: int|null}>|null
     */
    public function variants(): ?array
    {
        if (! $this->exists('variants')) {
            return null;
        }

        return array_values(array_map(function (array $variant): array {
            $type = ProductVariantType::from($variant['type']);
            $isColor = $type === ProductVariantType::Color;

            return [
                'type' => $type,
                'name' => trim((string) $variant['name']),
                'color_hex' => $isColor ? strtoupper((string) $variant['color_hex']) : null,
                'image_index' => ! $isColor && isset($variant['image_index']) && $variant['image_index'] !== ''
                    ? (int) $variant['image_index']
                    : null,
            ];
        }, array_filter((array) $this->input('variants', []), 'is_array')));
    }

    /**
     * Spesifikasi berurutan dengan label & nilai yang sudah dirapikan.
     *
     * @return list<array{label: string, value: string, is_key: bool}>|null null bila field tidak dikirim
     */
    public function specs(): ?array
    {
        if (! $this->exists('specs')) {
            return null;
        }

        return array_values(array_map(fn (mixed $spec) => [
            'label' => trim((string) ($spec['label'] ?? '')),
            'value' => trim((string) ($spec['value'] ?? '')),
            'is_key' => filter_var($spec['is_key'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ], array_filter((array) $this->input('specs', []), 'is_array')));
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploadedImages(): array
    {
        return array_values($this->file('images', []));
    }

    /**
     * Susunan akhir galeri: token terurut, file baru yang tidak disebut ditambahkan di belakang.
     *
     * @param  list<int>  $existingIds  id gambar lama sesuai urutan saat ini
     * @return list<array{0: 'id'|'new', 1: int}>
     */
    public function finalImageOrder(array $existingIds): array
    {
        $tokens = $this->imageOrder() ?? array_map(fn (int $id) => "id:{$id}", $existingIds);

        foreach (array_keys($this->uploadedImages()) as $index) {
            if (! in_array("new:{$index}", $tokens, true)) {
                $tokens[] = "new:{$index}";
            }
        }

        return array_map($this->parseToken(...), $tokens);
    }

    /**
     * @return list<string>|null null bila field tidak dikirim
     */
    private function imageOrder(): ?array
    {
        if (! $this->exists('image_order')) {
            return null;
        }

        return array_values((array) $this->input('image_order', []));
    }

    /**
     * @return array{0: 'id'|'new', 1: int}
     */
    private function parseToken(string $token): array
    {
        preg_match(self::ORDER_TOKEN, $token, $matches);

        return [$matches[1], (int) $matches[2]];
    }

    private function product(): ?Product
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama produk wajib diisi.',
            'name.max' => 'Nama produk maksimal 150 karakter.',
            'category_id.required' => 'Kategori wajib dipilih.',
            'category_id.integer' => 'Kategori tidak valid.',
            'category_id.exists' => 'Kategori tidak valid.',
            'price.required' => 'Harga wajib diisi.',
            'price.numeric' => 'Harga harus berupa angka.',
            'price.min' => 'Harga tidak boleh negatif.',
            'price.max' => 'Harga terlalu besar.',
            'unit.required' => 'Satuan wajib diisi.',
            'unit.in' => 'Pilih satuan dari daftar.',
            'stock.required' => 'Stok wajib diisi.',
            'stock.integer' => 'Stok harus berupa bilangan bulat.',
            'stock.min' => 'Stok tidak boleh negatif.',
            'stock.max' => 'Stok terlalu besar.',
            'stock.prohibited' => 'Stok tidak diubah lewat form. Gunakan tombol Ubah Stok agar perubahannya tercatat.',
            'description.max' => 'Deskripsi maksimal 5000 karakter.',
            'status.required' => 'Status wajib dipilih.',
            'status.enum' => 'Status tidak valid.',
            'images.array' => 'Gambar tidak valid.',
            'images.max' => 'Maksimal '.self::MAX_IMAGES.' gambar per produk.',
            'images.*.image' => 'File harus berupa gambar.',
            'images.*.mimes' => 'Gambar harus berformat JPG, PNG, atau WEBP.',
            'images.*.max' => 'Ukuran tiap gambar maksimal 2 MB.',
            'images.*.uploaded' => 'Gambar gagal diunggah. Ukuran maksimal 2 MB.',
            'image_order.array' => 'Susunan gambar tidak valid.',
            'image_order.max' => 'Maksimal '.self::MAX_IMAGES.' gambar per produk.',
            'image_order.*.distinct' => 'Susunan gambar tidak valid.',
            'image_order.*.regex' => 'Susunan gambar tidak valid.',
            'image_order.*.string' => 'Susunan gambar tidak valid.',
            'specs.array' => 'Spesifikasi tidak valid.',
            'specs.max' => 'Maksimal '.self::MAX_SPECS.' baris spesifikasi.',
            'specs.*.array' => 'Spesifikasi tidak valid.',
            'specs.*.label.required' => 'Label spesifikasi wajib diisi.',
            'specs.*.label.string' => 'Label spesifikasi tidak valid.',
            'specs.*.label.max' => 'Label spesifikasi maksimal 60 karakter.',
            'specs.*.value.required' => 'Nilai spesifikasi wajib diisi.',
            'specs.*.value.string' => 'Nilai spesifikasi tidak valid.',
            'specs.*.value.max' => 'Nilai spesifikasi maksimal 100 karakter.',
            'specs.*.is_key.boolean' => 'Tanda spesifikasi kunci tidak valid.',
            'variants.array' => 'Varian tidak valid.',
            'variants.max' => 'Terlalu banyak varian.',
            'variants.*.array' => 'Varian tidak valid.',
            'variants.*.type.required' => 'Jenis varian wajib diisi.',
            'variants.*.type.enum' => 'Jenis varian tidak valid.',
            'variants.*.name.required' => 'Nama varian wajib diisi.',
            'variants.*.name.string' => 'Nama varian tidak valid.',
            'variants.*.name.max' => 'Nama varian maksimal 40 karakter.',
            'variants.*.color_hex.required_if' => 'Kode warna wajib diisi.',
            'variants.*.color_hex.regex' => 'Kode warna harus berformat #RRGGBB.',
            'variants.*.image_index.integer' => 'Foto varian tidak valid.',
            'variants.*.image_index.min' => 'Foto varian tidak valid.',
        ];
    }
}
