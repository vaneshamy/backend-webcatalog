{{--
    Katalog produk berbentuk buku A4, dicetak ke PDF oleh Chromium (App\Support\KatalogPdf).
    Setiap .page berukuran tetap; isi yang tidak muat akan terpotong, jadi jumlah produk per
    halaman diatur oleh config('katalog.per_page') dan teks panjang dibatasi (line-clamp).
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Katalog Produk {{ $company['brand'] }} {{ $year }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700&family=Barlow:wght@400;500;600;700&display=block" rel="stylesheet">
    <style>
        @page { size: A4; margin: 0; }
        :root {
            --red: #dc2626;
            --red-dark: #b91c1c;
            --ink: #09090b;
            --text: #27272a;
            --muted: #71717a;
            --line: #e4e4e7;
            --paper: #ffffff;
            --soft: #f4f4f5;
            --display: 'Barlow Condensed', 'Arial Narrow', sans-serif;
            --body: 'Barlow', Arial, sans-serif;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: var(--body); color: var(--text); font-size: 10pt; line-height: 1.45; }

        .page {
            position: relative;
            width: 210mm;
            height: 297mm;
            overflow: hidden;
            background: var(--paper);
            page-break-after: always;
            break-after: page;
        }
        .page:last-child { page-break-after: auto; break-after: auto; }

        .display { font-family: var(--display); font-weight: 700; text-transform: uppercase; letter-spacing: .01em; line-height: .92; }
        .eyebrow { font-size: 8pt; font-weight: 600; letter-spacing: .32em; text-transform: uppercase; color: var(--red); }

        /* ---- Kaki halaman isi ---- */
        .folio {
            position: absolute; left: 16mm; right: 16mm; bottom: 9mm;
            display: flex; justify-content: space-between; align-items: center;
            border-top: 1px solid var(--line); padding-top: 3mm;
            font-size: 7.5pt; letter-spacing: .18em; text-transform: uppercase; color: var(--muted);
        }
        .folio b { font-family: var(--display); font-size: 12pt; letter-spacing: 0; color: var(--ink); }

        /* ---- Sampul ---- */
        .cover { background: var(--ink); color: #fff; padding: 18mm 16mm; }
        .cover .truss { position: absolute; right: -14mm; top: 40mm; width: 150mm; opacity: .9; }
        .cover .brand { display: flex; justify-content: space-between; align-items: flex-start; position: relative; }
        .cover .brand .name { font-family: var(--display); font-weight: 700; font-size: 26pt; color: var(--red); letter-spacing: .04em; line-height: 1; }
        .cover .brand .tag { margin-top: 1.5mm; font-size: 7.5pt; letter-spacing: .4em; text-transform: uppercase; color: #a1a1aa; }
        .cover .since { font-size: 7.5pt; letter-spacing: .3em; text-transform: uppercase; color: #a1a1aa; }
        .cover .title { position: absolute; left: 16mm; bottom: 78mm; }
        .cover .title h1 { font-size: 74pt; }
        .cover .title .year { margin-top: 4mm; font-family: var(--display); font-weight: 700; font-size: 30pt; color: var(--red); }
        .cover .title p { margin-top: 6mm; max-width: 110mm; color: #d4d4d8; font-size: 11pt; }
        .cover .stats { position: absolute; left: 16mm; right: 16mm; bottom: 30mm; display: flex; gap: 14mm; border-top: 1px solid #3f3f46; padding-top: 6mm; }
        .cover .stats b { display: block; font-family: var(--display); font-size: 26pt; line-height: 1; }
        .cover .stats span { font-size: 7.5pt; letter-spacing: .2em; text-transform: uppercase; color: #a1a1aa; }
        .cover .foot { position: absolute; left: 16mm; right: 16mm; bottom: 14mm; display: flex; justify-content: space-between; font-size: 8pt; color: #a1a1aa; }
        .cover .bar { position: absolute; left: 0; top: 0; bottom: 0; width: 5mm; background: var(--red); }

        /* ---- Tentang ---- */
        .about { padding: 20mm 16mm 0; }
        .about h2 { margin-top: 4mm; font-size: 40pt; color: var(--ink); }
        .about h2 span { display: block; color: var(--red); }
        .about .lead { margin-top: 7mm; max-width: 150mm; font-size: 11.5pt; color: #52525b; }
        .advantages { margin-top: 12mm; border-top: 1px solid var(--line); }
        .advantage { display: grid; grid-template-columns: 16mm 1fr; padding: 6mm 0; border-bottom: 1px solid var(--line); }
        .advantage .no { font-family: var(--display); font-weight: 700; font-size: 14pt; color: var(--red); }
        .advantage h3 { font-size: 20pt; color: var(--ink); }
        .advantage p { margin-top: 1.5mm; color: #52525b; }
        .hashtag { display: inline-block; margin-top: 10mm; background: var(--ink); color: #fff; padding: 2.5mm 5mm; font-family: var(--display); font-weight: 700; font-size: 16pt; letter-spacing: .04em; }

        /* ---- Daftar isi ---- */
        .toc { padding: 20mm 16mm 0; }
        .toc h2 { margin-top: 4mm; font-size: 46pt; color: var(--ink); }
        .toc .summary { margin-top: 3mm; color: var(--muted); }
        .toc ol { list-style: none; margin-top: 12mm; border-top: 2px solid var(--ink); }
        .toc li { display: flex; align-items: baseline; gap: 4mm; padding: 3.2mm 0; border-bottom: 1px solid var(--line); }
        .toc .no { width: 10mm; font-family: var(--display); font-weight: 700; font-size: 13pt; color: var(--red); }
        .toc .name { font-family: var(--display); font-weight: 700; font-size: 15pt; text-transform: uppercase; color: var(--ink); }
        .toc .count { font-size: 8.5pt; color: var(--muted); }
        .toc .leader { flex: 1; border-bottom: 1px dotted #a1a1aa; transform: translateY(-1.2mm); }
        .toc .pg { font-family: var(--display); font-weight: 700; font-size: 14pt; color: var(--ink); min-width: 9mm; text-align: right; }

        /* ---- Halaman produk ---- */
        .products { padding: 14mm 16mm 0; }
        .section-head { display: grid; grid-template-columns: auto 1fr; gap: 6mm; align-items: end; background: var(--ink); color: #fff; margin: -14mm -16mm 8mm; padding: 14mm 16mm 7mm; }
        .section-head .no { font-family: var(--display); font-weight: 700; font-size: 58pt; line-height: .8; color: var(--red); }
        .section-head h2 { font-size: 30pt; }
        .section-head p { margin-top: 2mm; font-size: 9pt; color: #d4d4d8; max-width: 120mm; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .section-head .meta { margin-top: 2mm; font-size: 7.5pt; letter-spacing: .25em; text-transform: uppercase; color: #a1a1aa; }
        .section-cont { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid var(--ink); padding-bottom: 2.5mm; margin-bottom: 7mm; }
        .section-cont h2 { font-size: 18pt; color: var(--ink); }
        .section-cont span { font-size: 7.5pt; letter-spacing: .25em; text-transform: uppercase; color: var(--muted); }

        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 5mm 6mm; }
        .card { height: 66mm; border: 1px solid var(--line); display: flex; flex-direction: column; overflow: hidden; }
        .card .photo { height: 36mm; background: var(--soft); position: relative; overflow: hidden; }
        .card .photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .card .photo .none { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 7.5pt; letter-spacing: .25em; text-transform: uppercase; color: #a1a1aa; }
        .card .body { flex: 1; display: flex; flex-direction: column; padding: 3mm 3.5mm 3mm; border-left: 1.2mm solid var(--red); }
        .card h3 { font-family: var(--display); font-weight: 700; font-size: 13pt; line-height: 1.05; text-transform: uppercase; color: var(--ink); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .card p { margin-top: 1.2mm; font-size: 8pt; line-height: 1.35; color: var(--muted); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .card .price { margin-top: auto; display: flex; justify-content: space-between; align-items: baseline; }
        .card .price b { font-family: var(--display); font-size: 15pt; color: var(--red); }
        .card .price span { font-size: 7pt; letter-spacing: .15em; text-transform: uppercase; color: #a1a1aa; }

        .empty { padding: 60mm 16mm; text-align: center; color: var(--muted); }

        /* ---- Sampul belakang ---- */
        .back { padding: 20mm 16mm 0; }
        .back h2 { margin-top: 4mm; font-size: 40pt; color: var(--ink); }
        .steps { margin-top: 10mm; display: grid; grid-template-columns: 1fr 1fr; gap: 5mm; }
        .step { border-top: 2px solid var(--ink); padding-top: 3mm; }
        .step b { font-family: var(--display); font-size: 12pt; color: var(--red); }
        .step h3 { font-family: var(--display); font-weight: 700; font-size: 15pt; text-transform: uppercase; color: var(--ink); }
        .step p { margin-top: 1mm; color: #52525b; font-size: 9pt; }
        .contact { position: absolute; left: 0; right: 0; bottom: 0; height: 118mm; background: var(--ink); color: #fff; padding: 16mm; }
        .contact h2 { margin-top: 3mm; color: #fff; font-size: 34pt; }
        .contact dl { margin-top: 8mm; display: grid; grid-template-columns: 34mm 1fr; row-gap: 3.5mm; }
        .contact dt { font-size: 7.5pt; letter-spacing: .25em; text-transform: uppercase; color: #a1a1aa; padding-top: .8mm; }
        .contact dd { font-size: 11.5pt; font-weight: 600; }
        .contact .note { position: absolute; left: 16mm; right: 16mm; bottom: 12mm; display: flex; justify-content: space-between; border-top: 1px solid #3f3f46; padding-top: 3mm; font-size: 7.5pt; color: #a1a1aa; }
    </style>
</head>
<body>

{{-- 1. Sampul --}}
<section class="page cover">
    <div class="bar"></div>
    <svg class="truss" viewBox="0 0 400 200" fill="none" stroke-linecap="round" aria-hidden="true">
        <g stroke="#3f3f46" stroke-width="1.4">
            <path d="M20 180 L200 30 L380 180 Z" />
            <path d="M200 30 V180 M110 105 V180 M290 105 V180 M110 105 L200 180 M290 105 L200 180 M65 142 V180 M335 142 V180 M65 142 L110 180 M335 142 L290 180" />
        </g>
        <path d="M20 180 L200 30 L380 180" stroke="#dc2626" stroke-width="3" />
        <path d="M5 180 H395" stroke="#52525b" stroke-width="2" />
    </svg>

    <div class="brand">
        <div>
            <div class="name">{{ $company['brand'] }}</div>
            <div class="tag">{{ $company['tagline'] }}</div>
        </div>
        <div class="since">Sejak {{ $company['since'] }}</div>
    </div>

    <div class="title">
        <p class="eyebrow">{{ $company['name'] }}</p>
        <h1 class="display" style="margin-top: 5mm">Katalog<br>Produk</h1>
        <div class="year">{{ $year }}</div>
        <p>Rangka atap, reng, penutup atap, plafon, dan aksesoris baja ringan untuk rumah hingga bangunan komersial.</p>
    </div>

    <div class="stats">
        <div><b>{{ $company['since'] }}</b><span>Berdiri sejak</span></div>
        <div><b>{{ $totalProducts }}</b><span>Produk</span></div>
        <div><b>{{ $totalCategories }}</b><span>Kategori</span></div>
        <div><b>20 th</b><span>Garansi hingga</span></div>
    </div>

    <div class="foot">
        <span>{{ $company['website'] }}</span>
        <span>WhatsApp {{ $company['whatsapp'] }}</span>
        <span>{{ $company['address'] }}</span>
    </div>
</section>

{{-- 2. Tentang --}}
<section class="page about">
    <p class="eyebrow">Tentang kami</p>
    <h2 class="display">{{ $company['brand'] }},<span>{{ $company['tagline'] }}</span></h2>
    <p class="lead">
        Sejak {{ $company['since'] }}, {{ $company['name'] }} memproduksi dan mendistribusikan baja ringan
        serta perlengkapan atap untuk rumah hingga bangunan komersial, dengan kantor pusat di Surabaya.
    </p>

    <div class="advantages">
        @foreach ([
            ['SNI', 'SNI Profil Rangka Baja Ringan No. 8399:2017 dan SNI Baja Lembaran dan Gulungan Lapis Paduan Aluminium - Seng BjLAS No. 4096:2007/2019.'],
            ['TKDN', 'Sebagai bentuk komitmen perusahaan dalam ekonomi Indonesia serta membangun kepercayaan dengan pemangku kepentingan dan konsumen.'],
            ['MaxiCAD', 'Program khusus yang dirancang untuk kuda kuda Baja Ringan KENCANA, guna menjamin keamanan dan efisiensi struktur.'],
            ['Garansi', 'KENCANA menghadirkan produk berkualitas yang dijamin dengan garansi hingga *20 tahun.'],
        ] as [$title, $text])
            <div class="advantage">
                <span class="no">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                <div>
                    <h3 class="display">{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </div>
            </div>
        @endforeach
    </div>

    <span class="hashtag">#TidakTipuTipu</span>

    <div class="folio"><span>Katalog {{ $company['brand'] }} {{ $year }}</span><b>02</b></div>
</section>

{{-- 3. Daftar isi --}}
<section class="page toc">
    <p class="eyebrow">Isi katalog</p>
    <h2 class="display">Daftar Isi</h2>
    <p class="summary">{{ $totalCategories }} kategori &middot; {{ $totalProducts }} produk</p>

    <ol>
        @foreach ($sections as $section)
            <li>
                <span class="no">{{ str_pad((string) $section['number'], 2, '0', STR_PAD_LEFT) }}</span>
                <span class="name">{{ $section['category']->name }}</span>
                <span class="count">{{ $section['category']->products->count() }} produk</span>
                <span class="leader"></span>
                <span class="pg">{{ str_pad((string) $section['startPage'], 2, '0', STR_PAD_LEFT) }}</span>
            </li>
        @endforeach
        <li>
            <span class="no">&rarr;</span>
            <span class="name">Cara pesan &amp; kontak</span>
            <span class="leader"></span>
            <span class="pg">{{ str_pad((string) $backPage, 2, '0', STR_PAD_LEFT) }}</span>
        </li>
    </ol>

    <div class="folio"><span>Katalog {{ $company['brand'] }} {{ $year }}</span><b>03</b></div>
</section>

{{-- 4. Produk per kategori --}}
@forelse ($sections as $section)
    @foreach ($section['pages'] as $products)
        <section class="page products">
            @if ($loop->first)
                <header class="section-head">
                    <span class="no">{{ str_pad((string) $section['number'], 2, '0', STR_PAD_LEFT) }}</span>
                    <div>
                        <p class="meta">Kategori &middot; {{ $section['category']->products->count() }} produk</p>
                        <h2 class="display">{{ $section['category']->name }}</h2>
                        @if ($section['category']->description)
                            <p>{{ $section['category']->description }}</p>
                        @endif
                    </div>
                </header>
            @else
                <header class="section-cont">
                    <h2 class="display">{{ $section['category']->name }}</h2>
                    <span>Lanjutan</span>
                </header>
            @endif

            <div class="grid">
                @foreach ($products as $product)
                    <article class="card">
                        <div class="photo">
                            @if ($src = $imageSrc($product))
                                <img src="{{ $src }}" alt="{{ $product->name }}">
                            @else
                                <span class="none">Foto menyusul</span>
                            @endif
                        </div>
                        <div class="body">
                            <h3>{{ $product->name }}</h3>
                            @if ($product->description)
                                <p>{{ $product->description }}</p>
                            @endif
                            <div class="price">
                                <b>{{ $rupiah($product->price) }}</b>
                                <span>per satuan</span>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="folio">
                <span>{{ $section['category']->name }}</span>
                <b>{{ str_pad((string) ($section['startPage'] + $loop->index), 2, '0', STR_PAD_LEFT) }}</b>
            </div>
        </section>
    @endforeach
@empty
    <section class="page">
        <p class="empty">Belum ada produk yang dipublikasikan.</p>
    </section>
@endforelse

{{-- 5. Sampul belakang: cara pesan & kontak --}}
<section class="page back">
    <p class="eyebrow">Cara pesan</p>
    <h2 class="display">Pesan dalam<br>4 langkah</h2>

    <div class="steps">
        @foreach ([
            ['Pilih produk', 'Catat nama produk dari katalog ini atau cari di katalog online.'],
            ['Tentukan jumlah', 'Hitung kebutuhan Anda; tim kami siap membantu menghitung.'],
            ['Hubungi Halo KENCANA', 'Kirim daftar pesanan lewat WhatsApp ke nomor di bawah.'],
            ['Konfirmasi', 'Kami konfirmasi ketersediaan, ongkos kirim, dan harga akhir.'],
        ] as [$title, $text])
            <div class="step">
                <b>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</b>
                <h3>{{ $title }}</h3>
                <p>{{ $text }}</p>
            </div>
        @endforeach
    </div>

    <div class="contact">
        <p class="eyebrow">Hubungi kami</p>
        <h2 class="display">Halo {{ $company['brand'] }}</h2>
        <dl>
            <dt>WhatsApp</dt><dd>{{ $company['whatsapp'] }}</dd>
            <dt>Kantor pusat</dt><dd>{{ $company['name'] }}<br>{{ $company['address'] }}</dd>
            <dt>Website</dt><dd>{{ $company['website'] }}</dd>
            <dt>Instagram</dt><dd>{{ $company['instagram'] }}</dd>
        </dl>
        <div class="note">
            <span>Harga per satuan, belum termasuk ongkos kirim, dan dapat berubah sewaktu-waktu.</span>
            <span>Dicetak {{ $printedAt }}</span>
        </div>
    </div>
</section>

</body>
</html>
