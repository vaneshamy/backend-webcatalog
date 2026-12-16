# Kencana Web Catalog — Backend (Laravel REST API)

Backend untuk **Admin Dashboard & Katalog Produk PT Kencana Maju Bersama** (Mini Task Web Developer Intern).

Admin mengelola kategori dan produk lewat dashboard; katalog publik hanya menampilkan produk berstatus **Published**. Kedua sisi membaca satu REST API dan satu database MySQL, sehingga perubahan di admin langsung terlihat di katalog.

| Repository | Isi |
|---|---|
| **backend-webcatalog** (repo ini) | Laravel 13 REST API + MySQL |
| [frontend-webcatalog](https://github.com/vaneshamy/frontend-webcatalog) | Vue 3 + Vite + TypeScript + PrimeVue + Tailwind CSS |

## Akun Admin (hasil seeder)

| Email | Password |
|---|---|
| `admin@kencana.test` | `password123` |

## Prasyarat

- PHP **8.3+** dengan ekstensi `pdo_mysql`, `fileinfo`, `gd` (dan `pdo_sqlite` untuk menjalankan test)
- Composer 2
- MySQL 8

## Instalasi

```bash
git clone https://github.com/vaneshamy/backend-webcatalog.git
cd backend-webcatalog
composer install
cp .env.example .env
php artisan key:generate
```

Buat database kosong, lalu sesuaikan kredensial MySQL di `.env` (`DB_USERNAME`, `DB_PASSWORD`):

```sql
CREATE DATABASE kencana_webcatalog;
```

Buat tabel dan data awal, tautkan folder upload gambar, lalu jalankan server:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

API berjalan di **http://localhost:8000/api**. Lanjutkan dengan menjalankan [frontend](https://github.com/vaneshamy/frontend-webcatalog), lalu buka http://localhost:5173.

Seeder mengisi 1 akun admin, 6 kategori, dan 20 produk dengan status campuran (Published, Draft, Archived) agar perbedaan admin dan katalog langsung terlihat.

### Konfigurasi `.env` yang penting

| Variabel | Default | Keterangan |
|---|---|---|
| `APP_URL` | `http://localhost:8000` | Dipakai untuk URL gambar produk. Samakan dengan alamat `php artisan serve`. |
| `FRONTEND_URL` | `http://localhost:5173,http://127.0.0.1:5173` | Origin frontend yang diizinkan CORS (pisahkan dengan koma). Origin pertama dipakai untuk link di email reset kata sandi. Tambahkan bila Vite berjalan di port lain. |
| `DB_*` | `kencana_webcatalog` | Koneksi MySQL. |
| `MAIL_MAILER` | `log` | Email tidak dikirim sungguhan; isinya ditulis ke `storage/logs/laravel.log` (lihat bagian Lupa Kata Sandi). |

## Menjalankan Test

Feature test memakai SQLite in-memory, sehingga tidak menyentuh database MySQL:

```bash
php artisan test
```

Mencakup: login & rate limit, akses admin tanpa token, katalog hanya menampilkan produk published, filter & pencarian, validasi, hapus kategori berisi produk, upload beberapa gambar, cover & urutan galeri, hapus gambar, batas jumlah gambar, perubahan status, dashboard & KPI, notifikasi stok, filter stok/foto, "ingat perangkat", dan reset kata sandi.

## Fitur

- **Login admin** dengan token Bearer (Laravel Sanctum), dibatasi 5 percobaan per menit.
  - **Ingat perangkat ini**: token berlaku 30 hari; tanpa itu 12 jam.
  - **Lupa kata sandi**: link reset (berlaku 60 menit) dikirim ke email; setelah kata sandi diganti, semua sesi lama dicabut.
- **Dashboard**: total produk, jumlah per status, total kategori, 5 produk terbaru, serta KPI "perlu tindakan": produk Published dengan stok habis / menipis (≤ 10), draft lebih dari 7 hari; serta 5 produk terlaris 30 hari terakhir (jumlah mutasi stok "Terjual via WhatsApp") lengkap dengan kategorinya.
- **Notifikasi stok**: daftar produk Published yang stoknya habis atau menipis untuk ikon lonceng di header admin.
- **Ubah stok dengan riwayat**: stok diisi saat produk dibuat (tercatat sebagai *Stok awal*), setelah itu hanya berubah lewat mutasi barang masuk/keluar dengan alasan (restock, retur, terjual via WhatsApp, rusak/hilang, koreksi stok opname). Server menghitung stok baru di dalam transaksi dengan kunci baris, menolak stok minus, dan mencatat siapa yang mengubah. Form ubah produk menolak field `stock`.
- **Kategori (CRUD)**: nama unik, slug otomatis. Kategori yang masih memiliki produk **tidak dapat dihapus** (409), dijaga juga oleh foreign key `restrict` di database.
- **Keunggulan per kategori**: `highlights[]` berisi `icon` (dari daftar tetap `CategoryHighlight::ICONS`), `title` (maks. 60), dan `description` opsional (maks. 160), maksimal 6. Ini adalah daftar lengkap berurutan yang menggantikan keunggulan lama: array kosong menghapus semuanya, dan tanpa field ini keunggulan tidak diubah. Ditampilkan di `/catalog/categories` dan di `category.highlights` pada detail produk katalog.
- **Produk (CRUD)**: nama, kategori, harga, stok, deskripsi, status, dan galeri gambar opsional (maks. 8 gambar, JPG/PNG/WEBP maks. 2 MB per gambar). Gambar pertama adalah **cover**. Gambar yang dibuang atau produk yang dihapus ikut menghapus file-nya.
- **Pencarian & filter**: admin berdasarkan nama, kategori, dan status; katalog berdasarkan nama dan kategori.
- **Status publikasi**: `draft`, `published`, `archived`. Hanya `published` yang tampil di katalog; detail produk non-published dibalas 404.
- **Validasi & error**: semua input lewat Form Request dengan pesan bahasa Indonesia; semua error API dibalas JSON yang konsisten.

## Endpoint API

Semua endpoint berawalan `/api` dan membalas JSON. Endpoint admin wajib header `Authorization: Bearer <token>`.

### Publik

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/catalog/products?search=&category=&page=` | Produk published (12 per halaman); `category` = slug kategori |
| GET | `/catalog/products/best-sellers?limit=` | Produk terlaris untuk beranda (bawaan 4, maks. 12): urut jumlah terjual bersih dari pesanan (dikurangi yang dibatalkan); sisanya diisi produk terbaru |
| GET | `/catalog/products/{slug}` | Detail produk; 404 bila tidak ada atau belum published |
| GET | `/catalog/categories` | Kategori + jumlah produk published |
| GET | `/catalog/pdf` | Unduh katalog PDF berbentuk buku A4 (produk published per kategori). Dicetak Chrome/Chromium headless dan disimpan sampai data berubah; 503 bila browser tidak tersedia. Atur `KATALOG_CHROMIUM_BINARY` bila Chrome tidak terdeteksi otomatis |

### Auth

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/auth/login` | `email`, `password`, `remember` (opsional) → `token` + `user` |
| POST | `/auth/logout` | Mencabut token aktif (wajib token) |
| GET | `/auth/me` | Data admin yang login (wajib token) |
| POST | `/auth/forgot-password` | `email` → kirim link reset |
| POST | `/auth/reset-password` | `token`, `email`, `password`, `password_confirmation` |

### Admin (wajib token)

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/admin/dashboard` | Ringkasan data + KPI (`attention`, `top_selling`) |
| GET | `/admin/products/{id}/stock-movements` | Riwayat stok produk, terbaru dulu (10 per halaman) |
| POST | `/admin/products/{id}/stock-movements` | Catat barang masuk/keluar: `{ direction: in/out, quantity, reason, note }`. `reason` = `restock`/`return` (masuk), `damaged` (keluar), `opname` (keduanya). Penjualan dicatat lewat pesanan (`sold`), bukan di sini. 422 bila stok jadi minus. Respons: mutasi + `product` terbaru |
| GET | `/admin/stock-alerts` | Produk Published dengan stok habis/menipis (maks. 20, stok tersedikit dulu) + `meta.total`, `meta.out_of_stock`, `meta.threshold` |
| GET, POST | `/admin/categories` | Daftar (+ `products_count`, `highlights`) / tambah |
| GET, PUT, DELETE | `/admin/categories/{id}` | Detail / ubah / hapus (409 bila masih punya produk) |
| GET | `/admin/products?search=&category_id=&status=&stock=&image=&sort=&direction=&page=&per_page=` | Daftar semua status + pencarian & filter. `stock` = `out` (habis) / `low` (≤ 10), `image=none` = tanpa gambar. `sort` = `created_at`/`name`/`price`/`stock`, `direction` = `asc`/`desc` (bawaan: terbaru) |
| POST | `/admin/products` | Tambah (`multipart/form-data`): `images[]` file baru, `image_order[]` susunan galeri (lihat di bawah) |
| GET, PUT, DELETE | `/admin/products/{id}` | Detail / ubah / hapus. Ubah dengan file dikirim sebagai `POST` + `_method=PUT` |
| PATCH | `/admin/products/{id}/status` | Ubah status saja |
| PATCH | `/admin/products/bulk-status` | Ubah status banyak produk: `{ ids: [..], status }` (maks. 100) |
| POST | `/admin/products/bulk-delete` | Hapus banyak produk beserta gambarnya: `{ ids: [..] }` (maks. 100) |
| GET, POST | `/admin/orders?search=&status=&page=` | Daftar pesanan WhatsApp (10 per halaman, terbaru dulu; `search` = kode/nama/nomor) / catat pesanan baru: `{ customer_name, customer_phone, note, items: [{ product_id, quantity }], fulfillment: delivery/pickup, shipping_cost, shipping_address }`. Nama & harga produk disalin saat disimpan; `pickup` selalu tanpa ongkir. `total` = barang + ongkir |
| GET, PUT | `/admin/orders/{id}` | Detail / ubah (hanya status `pending`, selain itu 409) |
| GET | `/admin/orders/{id}/invoice` | Unduh nota pesanan (PDF A4) untuk dikirim ke pembeli; 503 bila Chrome/Chromium tidak tersedia. Tanggal memakai `KATALOG_TIMEZONE` (bawaan `Asia/Jakarta`) |
| PATCH | `/admin/orders/{id}/status` | `{ status }`: `pending` → `confirmed`/`cancelled`, `confirmed` → `completed`/`cancelled`. `confirmed` memotong stok semua barang (422 bila ada yang kurang, tidak ada yang terpotong); batal setelah dikonfirmasi mengembalikan stok |

**Galeri gambar produk.** Respons produk berisi `images: [{ id, url }]` (indeks 0 = cover) dan `image_url` (URL cover). Saat tambah/ubah:

- `images[]`: file baru.
- `image_order[]`: susunan akhir galeri, berisi `id:{id gambar lama}` atau `new:{indeks di images[]}`. Elemen pertama menjadi cover; gambar lama yang tidak disebut dihapus. `image_order` kosong menghapus semua gambar.
- Tanpa `image_order`, gambar lama tetap dan file baru ditambahkan di belakang.
- `specs[i][label]`, `specs[i][value]`, `specs[i][is_key]` (`1`/`0`): daftar lengkap spesifikasi berurutan yang menggantikan spesifikasi lama. Maksimal 20 baris, label tidak boleh kembar, dan maksimal 4 spesifikasi kunci. `specs` kosong menghapus semuanya; tanpa `specs`, spesifikasi lama dipertahankan. Respons produk menyertakan `specs: [{label, value, is_key}]`.
- `unit` (salah satu dari `batang`, `lembar`, `pcs`, `m`, `m²`, `roll`, `dus`, `pak`, `set` — `Product::UNITS`): satuan jual; harga berlaku per satuan ini. Produk baru tanpa `unit` memakai `pcs`, dan tanpa field ini saat mengubah produk, satuan lama dipertahankan. Respons produk menyertakan `unit`; item pesanan menyalin satuan saat pesanan dibuat (`items[].unit`) dan nota PDF menampilkannya (mis. "10 batang").
- `variants[i][type]` (`model`/`color`), `variants[i][name]` (maks. 40), `variants[i][color_hex]` (`#RRGGBB`, wajib untuk warna), `variants[i][image_index]` (opsional, hanya model): daftar lengkap pilihan pembeli yang menggantikan varian lama. `image_index` menunjuk posisi foto pada susunan akhir galeri (`image_order`). Maksimal 12 varian per jenis dan nama tidak boleh kembar dalam satu jenis. `variants` kosong menghapus semuanya; tanpa `variants`, varian lama dipertahankan. Varian hanya pilihan: stok dan harga tetap milik produk. Respons detail menyertakan `variants: [{type, name, color_hex, image_id}]` (model lebih dulu, lalu warna); bila fotonya dihapus, model tetap ada tanpa foto (`image_id: null`).

Format error:

```json
{ "message": "Nama kategori wajib diisi.", "errors": { "name": ["Nama kategori wajib diisi."] } }
```

| Kode | Arti |
|---|---|
| 401 | Belum login / token tidak valid atau kedaluwarsa |
| 404 | Data tidak ditemukan (termasuk produk non-published di katalog) |
| 409 | Kategori masih memiliki produk |
| 422 | Validasi gagal (pesan per field di `errors`) |
| 429 | Terlalu banyak percobaan login / reset |

## Lupa Kata Sandi (lingkungan lokal)

Karena `MAIL_MAILER=log`, email reset tidak dikirim sungguhan. Untuk mencobanya:

1. Di halaman login, klik **Lupa kata sandi?** lalu masukkan `admin@kencana.test`.
2. Buka `storage/logs/laravel.log`, cari teks `reset-password?token=`, salin link tersebut ke browser.
3. Atur kata sandi baru, lalu login.

Untuk mengembalikan kata sandi admin ke `password123`, jalankan `php artisan db:seed --class=AdminSeeder`.

Untuk database yang sudah ada sebelum fitur spesifikasi dan keunggulan, jalankan `php artisan migrate`, lalu `php artisan db:seed --class=ProductSpecSeeder`, `php artisan db:seed --class=CategoryHighlightSeeder`, `php artisan db:seed --class=ProductVariantSeeder`, dan `php artisan db:seed --class=ProductImageSeeder`. Seeder tersebut hanya mengisi data contoh untuk produk atau kategori yang belum punya data tersebut. `ProductSeeder` juga aman dijalankan ulang: produk yang sudah ada (berdasarkan nama) dilewati sehingga stok tidak tertimpa.

Foto produk contoh ada di `database/seeders/images/products`: ilustrasi render 1200 x 900 (rasio 4:3, sama dengan hasil crop di admin) yang dibuat khusus untuk proyek ini, bukan foto dari situs lain. `ProductImageSeeder` menyalinnya ke disk `public` sebagai cover produk yang belum punya gambar, jadi pastikan `php artisan storage:link` sudah dijalankan. Foto asli bisa diunggah kapan saja lewat form produk di admin.
Untuk email sungguhan, isi konfigurasi SMTP (`MAIL_MAILER=smtp`, `MAIL_HOST`, dst.) di `.env`.

## Struktur Kode

```
app/
├── Enums/ProductStatus.php                 # draft | published | archived
├── Models/
│   ├── Category.php, Product.php           # relasi + scope published/search/newestFirst
│   └── HasUniqueSlug.php                   # slug otomatis dari nama (akhiran -2, -3 bila bentrok)
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php              # login, logout, me, lupa & reset kata sandi
│   │   ├── CatalogController.php           # katalog publik
│   │   └── Admin/{Dashboard,Category,Product,StockAlert,StockMovement}Controller.php
│   ├── Requests/                           # validasi + pesan bahasa Indonesia
│   └── Resources/                          # bentuk JSON (Category, Product, User)
bootstrap/app.php                           # error API selalu JSON
routes/api.php
database/
├── migrations/                             # categories, products (FK restrict), personal_access_tokens
├── factories/
└── seeders/{Admin,Category,Product}Seeder.php
tests/Feature/                              # Auth, Catalog, Category, Product
```

### Desain database

- **categories**: `id`, `name` (unik), `slug` (unik), `description`, timestamps.
- **category_highlights**: `id`, `category_id` (FK → categories, `cascade on delete`), `icon` (30), `title` (60), `description` (160, nullable), `position`, timestamps. Index (`category_id`, `position`).
- **products**: `id`, `category_id` (FK → categories, `restrict on delete`), `name` (index), `slug` (unik), `price` decimal(15,2), `unit` (20, default `pcs`), `stock` unsigned int, `description`, `status` enum (index, default `draft`), timestamps.
- **product_images**: `id`, `product_id` (FK → products, `cascade on delete`), `path`, `position` (0 = cover), timestamps. Index (`product_id`, `position`).
- **product_specs**: `id`, `product_id` (FK → products, `cascade on delete`), `label` (60), `value` (100), `is_key` (spesifikasi kunci), `position`, timestamps. Index (`product_id`, `position`). Berbentuk label + nilai agar tiap kategori bebas menentukan spesifikasinya tanpa migrasi baru.
- **product_variants**: `id`, `product_id` (FK → products, `cascade on delete`), `type` (`model`/`color`), `name` (40), `color_hex` (char 7, nullable), `product_image_id` (FK → product_images, nullable, `null on delete`), `position`, timestamps. Index (`product_id`, `type`, `position`).
- **stock_movements**: `id`, `product_id` (FK → products, `cascade on delete`), `user_id` (FK → users, `null on delete`), `quantity` (bertanda: + masuk, − keluar), `stock_after`, `reason`, `note`, timestamps. Hanya ditambah, tidak pernah diubah/dihapus; `products.stock` adalah saldo terkini yang diperbarui dalam transaksi yang sama.
- **users** + **personal_access_tokens** (Sanctum) + **password_reset_tokens** bawaan Laravel.

### Alasan desain singkat

- **Token Bearer, bukan cookie/session SPA**: frontend dan backend berjalan di origin berbeda; token tidak memerlukan konfigurasi CSRF cookie atau stateful domain.
- **Scope `published` di model Product**: satu sumber aturan "apa yang boleh tampil di katalog", dipakai oleh daftar dan detail katalog.
- **Upload gambar lewat `POST` + `_method=PUT`**: PHP tidak membaca body `multipart/form-data` pada request `PUT`.
- **Stok lewat mutasi, bukan ditimpa**: perubahan relatif (stok ± jumlah) di dalam transaksi dengan `lockForUpdate` mencegah dua admin saling menimpa, dan setiap angka stok bisa dilacak asal-usulnya.

### Pengembangan berikutnya

- **Sistem pesanan**: stok dicadangkan saat pesanan dikonfirmasi admin dan dikembalikan lewat mutasi balik bila batal, memakai tabel `stock_movements` yang sama.
- **Notifikasi Telegram/email** untuk admin saat stok habis.
- **Ambang stok per produk** sebagai pengganti ambang global 10.
