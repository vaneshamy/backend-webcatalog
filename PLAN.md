# Rencana Implementasi — Admin Dashboard & Katalog Produk Kencana

> Mini Task Web Developer Intern — PT Kencana Maju Bersama
> Periode: 14–16 Desember 2026 · **Deadline: 16 Des 2026, 23.59 WIB**

---

## 1. Ringkasan

Satu sistem dengan dua sisi:

- **Admin Dashboard** (perlu login): kelola kategori & produk, atur status publikasi, lihat ringkasan.
- **Katalog Publik** (tanpa login): tampilkan **hanya produk berstatus `published`**, dengan pencarian & filter kategori.

Keduanya mengambil data dari **satu REST API Laravel** dan **satu database MySQL**, sehingga setiap perubahan di admin langsung terlihat di katalog (tidak ada data statis di frontend).

## 2. Tech Stack (wajib)

| Komponen | Pilihan |
|---|---|
| Frontend | Vue 3 + Vite + TypeScript |
| UI | PrimeVue 4 + Tailwind CSS 4 (`tailwindcss-primeui`) |
| State & routing | Pinia + Vue Router |
| HTTP client | Axios (satu instance dengan interceptor) |
| Backend | Laravel 13 (sudah ada di `backend-webcatalog`) |
| Auth API | Laravel Sanctum — **token Bearer** (`php artisan install:api`) |
| Database | MySQL |
| Version control | GitHub (repo publik) |

**Alasan token Bearer (bukan cookie/session SPA):** frontend dan backend berjalan di port berbeda; token jauh lebih sederhana disiapkan dan dijelaskan (tidak perlu konfigurasi CSRF cookie, `SANCTUM_STATEFUL_DOMAINS`, dsb.). Token disimpan di `localStorage`.

## 3. Arsitektur

```
┌────────────────────────── frontend (Vue SPA, :5173) ──────────────────────────┐
│  /                → Katalog publik        /login → Login admin                │
│  /admin/*         → Admin (route guard: wajib token)                          │
└───────────────────────────────┬───────────────────────────────────────────────┘
                                │ REST API (JSON) + Authorization: Bearer <token>
┌───────────────────────────────▼───────────── backend (Laravel, :8000) ────────┐
│  routes/api.php → FormRequest (validasi) → Controller → Eloquent → Resource   │
│  middleware auth:sanctum untuk /api/admin/*                                    │
└───────────────────────────────┬───────────────────────────────────────────────┘
                                ▼
                             MySQL
```

### Struktur repository (disarankan: 1 repo, 2 folder)

```
kencana-webcatalog/
├── backend/        ← isi folder backend-webcatalog saat ini
├── frontend/       ← proyek Vue baru (npm create vue@latest)
└── README.md       ← panduan instalasi + akun admin
```

Satu link GitHub untuk penilai. **Catatan:** saat ini Git terdeteksi di `C:\Users\Yatinde` (seluruh folder home). Jalankan `git init` di folder proyek sendiri agar file pribadi tidak ikut ter-commit.

## 4. Desain Database

### `users` (bawaan Laravel)
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | bigint PK | |
| name | varchar | |
| email | varchar unique | |
| password | varchar (hashed) | |
| timestamps | | |

### `categories`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | bigint PK | |
| name | varchar(100) **unique** | |
| slug | varchar unique | dibuat otomatis dari name |
| description | text nullable | |
| timestamps | | |

### `products`
| Kolom | Tipe | Keterangan |
|---|---|---|
| id | bigint PK | |
| category_id | FK → categories.id, **`restrictOnDelete()`** | kategori berisi produk tidak bisa dihapus (juga dijaga di level DB) |
| name | varchar(150) | index (untuk pencarian) |
| slug | varchar unique | |
| price | decimal(15,2) | ≥ 0 |
| stock | unsigned int | ≥ 0 |
| description | text nullable | |
| status | enum(`draft`,`published`,`archived`) default `draft` | index |
| image_path | varchar nullable | opsional (nilai tambah) |
| timestamps | | |

Relasi: `Category hasMany Product`, `Product belongsTo Category`.
Status disimpan sebagai **PHP backed enum** `App\Enums\ProductStatus` dan di-cast di model.

## 5. Desain REST API

Semua respons JSON. Format error konsisten:
```json
{ "message": "Data tidak valid.", "errors": { "name": ["Nama wajib diisi."] } }
```

### Publik (tanpa login)
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/catalog/products?search=&category=&page=` | **hanya `published`**, paginasi |
| GET | `/api/catalog/products/{slug}` | detail; 404 jika bukan `published` |
| GET | `/api/catalog/categories` | kategori untuk filter (beserta jumlah produk published) |

### Auth
| Method | Endpoint | Keterangan |
|---|---|---|
| POST | `/api/auth/login` | email + password → token |
| POST | `/api/auth/logout` | hapus token aktif (auth) |
| GET | `/api/auth/me` | data admin yang login (auth) |

### Admin (`auth:sanctum`)
| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/admin/dashboard` | total produk, jumlah per status, total kategori, 5 produk terbaru |
| GET/POST | `/api/admin/categories` | list (+`products_count`) / tambah |
| GET/PUT/DELETE | `/api/admin/categories/{id}` | detail / ubah / hapus (**409** jika masih punya produk) |
| GET | `/api/admin/products?search=&category_id=&status=&page=` | list + cari + filter |
| POST | `/api/admin/products` | tambah (multipart jika ada gambar) |
| GET/PUT/DELETE | `/api/admin/products/{id}` | detail / ubah / hapus (hapus file gambar juga) |
| PATCH | `/api/admin/products/{id}/status` | ubah status cepat dari tabel |

> Catatan upload: form dengan file dikirim sebagai `POST` + `_method=PUT` (keterbatasan PHP membaca multipart pada PUT).

### Struktur kode backend
```
app/
├── Enums/ProductStatus.php
├── Models/{Category,Product}.php
├── Http/Controllers/Api/
│   ├── AuthController.php
│   ├── CatalogController.php
│   └── Admin/{DashboardController,CategoryController,ProductController}.php
├── Http/Requests/{LoginRequest,CategoryRequest,ProductRequest,UpdateProductStatusRequest}.php
└── Http/Resources/{CategoryResource,ProductResource}.php
database/
├── factories/{CategoryFactory,ProductFactory}.php
└── seeders/{AdminSeeder,CategorySeeder,ProductSeeder}.php
```
Pencarian/filter ditulis sebagai **local scope** di model `Product` (`scopeSearch`, `scopeFilter`, `scopePublished`) agar dipakai bersama oleh admin dan katalog.

## 6. Validasi & Error Handling

### Backend
- **FormRequest** untuk semua input, pesan bahasa Indonesia:
  - Kategori: `name` required, max 100, unique (abaikan diri sendiri saat update).
  - Produk: `name` required max 150; `category_id` required exists; `price` required numeric min 0; `stock` required integer min 0; `status` required in enum; `image` nullable image mimes jpg/png/webp max 2 MB.
  - Login: email & password required; gagal → 422 "Email atau password salah." + **rate limit** (`throttle:5,1`).
- Hapus kategori berisi produk → **409 Conflict** dengan pesan jelas ("Kategori masih memiliki N produk").
- Konfigurasi `bootstrap/app.php` → `withExceptions`: semua request `api/*` selalu dibalas JSON (404 model tidak ditemukan, 401 belum login, 500 tanpa membocorkan stack trace saat `APP_DEBUG=false`).
- CORS: izinkan origin frontend (`config/cors.php` / `FRONTEND_URL` di `.env`).

### Frontend
- Validasi sisi klien sederhana (field wajib, angka ≥ 0) + tampilkan error dari server per-field (`errors` 422) di bawah input.
- **Axios interceptor**:
  - 401 → hapus token, redirect ke `/login`.
  - 422 → diteruskan ke form.
  - 409 / 500 / network error → **PrimeVue Toast** dengan pesan ramah.
- State `loading` pada tombol & tabel, `ConfirmDialog` sebelum hapus, empty state saat data kosong.

## 7. Desain Frontend

### Routing
| Path | Halaman | Guard |
|---|---|---|
| `/` | Katalog (grid kartu produk, search, dropdown kategori, paginasi) | publik |
| `/products/:slug` | Detail produk | publik |
| `/login` | Login admin | hanya tamu (jika sudah login → `/admin`) |
| `/admin` | Dashboard ringkasan | `requiresAuth` |
| `/admin/categories` | CRUD kategori (DataTable + Dialog form) | `requiresAuth` |
| `/admin/products` | List produk + search + filter kategori & status | `requiresAuth` |
| `/admin/products/create`, `/admin/products/:id/edit` | Form produk + upload gambar | `requiresAuth` |

Guard di `router.beforeEach`: cek token di store Pinia; jika tidak ada → `/login?redirect=...`.

### Struktur kode frontend
```
src/
├── api/            http.ts (axios + interceptor), auth.ts, categories.ts, products.ts, catalog.ts
├── types/          index.ts (Category, Product, ProductStatus, Paginated<T>, ApiError)
├── stores/         auth.ts (Pinia: token, user, login, logout)
├── router/         index.ts (+ guard)
├── layouts/        AdminLayout.vue (sidebar + topbar), PublicLayout.vue
├── views/
│   ├── catalog/    CatalogView.vue, ProductDetailView.vue
│   ├── auth/       LoginView.vue
│   └── admin/      DashboardView.vue, CategoriesView.vue, ProductsView.vue, ProductFormView.vue
└── components/     StatusTag.vue, ProductCard.vue, StatCard.vue
```

### Komponen PrimeVue yang dipakai
`DataTable`, `Column`, `Paginator`, `Dialog`, `InputText`, `InputNumber`, `Textarea`, `Select`, `SelectButton`, `FileUpload`, `Button`, `Tag`, `Card`, `Toast`, `ConfirmDialog`, `Message`.

### Pencarian
Input search di-**debounce ~400 ms**; nilai search/filter/page disinkronkan ke **query string URL** sehingga bisa di-refresh/di-share.

## 8. Kasus Khusus yang Ditangani (poin "problem solving")

1. Produk `draft`/`archived` diakses langsung lewat URL katalog → 404, bukan bocor.
2. Hapus kategori yang masih punya produk → ditolak (409 + pesan), dijaga juga oleh FK `restrict`.
3. Nama kategori duplikat → 422.
4. Harga/stok negatif atau bukan angka → 422.
5. Token kedaluwarsa/dihapus → otomatis logout & redirect ke login.
6. Upload bukan gambar / > 2 MB → 422. Ganti gambar → file lama dihapus dari storage. Hapus produk → file ikut dihapus.
7. Produk tanpa gambar → tampilkan placeholder.
8. Brute-force login → rate limiting.
9. Server mati / jaringan putus → toast error, aplikasi tidak crash.
10. Slug bentrok (nama sama) → slug diberi akhiran unik.

## 9. Seeder & Akun Demo

- `AdminSeeder`: **admin@kencana.test / password123** (tulis di README).
- `CategorySeeder`: mis. Rangka Atap, Reng, Genteng Metal, Aksesoris, Spandek.
- `ProductSeeder`: ±20 produk tersebar di semua status agar perbedaan admin vs katalog langsung terlihat.
- `php artisan storage:link` untuk akses gambar publik.

## 10. Pengujian (secukupnya)

Feature test Laravel (PHPUnit) untuk perilaku inti:
- Endpoint admin tanpa token → 401.
- Katalog hanya mengembalikan produk `published`; detail produk draft → 404.
- Hapus kategori berisi produk → 409.
- Validasi produk (field kosong / harga negatif) → 422.
- Login benar/salah.

Uji manual end-to-end: ubah status produk di admin → refresh katalog → produk muncul/hilang.

## 11. Jadwal Kerja (3 hari)

### Hari 1 — Senin, 14 Des (sisa hari ini): Fondasi backend
- [ ] `git init` di folder proyek, buat repo GitHub publik
- [ ] Ubah `.env` ke MySQL, buat database `kencana_webcatalog`
- [ ] `php artisan install:api` (Sanctum + `routes/api.php`)
- [ ] Migration, model, enum, factory, seeder kategori & produk

### Hari 2 — Selasa, 15 Des: API lengkap + mulai frontend
- [ ] AuthController (login/logout/me) + rate limit
- [ ] CRUD kategori & produk, PATCH status, dashboard, endpoint katalog
- [ ] FormRequest, Resource, exception handler JSON, CORS, upload gambar
- [ ] Feature test inti
- [ ] Scaffold frontend: `npm create vue@latest` (TS, Router, Pinia) + PrimeVue + Tailwind
- [ ] Axios instance, auth store, router guard, halaman login

### Hari 3 — Rabu, 16 Des: Frontend + pengumpulan
- [ ] Admin: dashboard, kategori, produk (list/filter/form/upload/status)
- [ ] Katalog publik: grid, search, filter kategori, detail
- [ ] Toast/confirm/loading/empty state, cek responsif
- [ ] README (prasyarat, langkah instalasi backend & frontend, `.env`, seeder, akun admin, daftar endpoint)
- [ ] Rekam video demo (±3–5 menit)
- [ ] **Kirim email sebelum 23.59 WIB** ke `socialmediakencana@gmail.com`, subjek: `Tugas Magang WD - <Nama Lengkap>`, isi: link repo, link video, info pendukung

## 12. Skenario Video Demo

1. Buka katalog tanpa login → tampil produk published, coba search & filter kategori.
2. Akses `/admin` tanpa login → diarahkan ke `/login`; coba login salah → pesan error.
3. Login → dashboard ringkasan.
4. Kategori: tambah, edit, coba hapus kategori berisi produk → ditolak.
5. Produk: tambah produk baru dengan gambar, status **Draft** → cek katalog: **tidak muncul**.
6. Ubah status jadi **Published** → refresh katalog: **muncul**.
7. Ubah ke **Archived** / hapus → hilang dari katalog.
8. Tunjukkan validasi form (field kosong, harga negatif).
9. Logout.

## 13. Fitur Tambahan Opsional (jika waktu tersisa)

- Toggle status langsung dari tabel produk (sudah disiapkan lewat `PATCH /status`).
- Sort katalog (harga termurah/termahal, terbaru).
- Badge "Stok habis" di katalog bila `stock = 0`.
- Dark mode PrimeVue.

Prioritas: **semua requirement wajib selesai dulu**, baru fitur tambahan.
