{{--
    Nota pesanan A4, dicetak ke PDF oleh Chromium (OrderInvoiceController).
    Halaman mengalir biasa: pesanan dengan banyak barang otomatis berlanjut ke halaman berikutnya.
--}}
@php
    /** @var \App\Models\Order $order */
    $isPickup = $order->fulfillment === \App\Enums\OrderFulfillment::Pickup;
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota {{ $order->code }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700&family=Barlow:wght@400;500;600;700&display=block" rel="stylesheet">
    <style>
        @page { size: A4; margin: 16mm 16mm 18mm; }
        :root {
            --red: #dc2626;
            --ink: #09090b;
            --text: #27272a;
            --muted: #71717a;
            --line: #e4e4e7;
            --soft: #f4f4f5;
            --display: 'Barlow Condensed', 'Arial Narrow', sans-serif;
            --body: 'Barlow', Arial, sans-serif;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: var(--body); color: var(--text); font-size: 10pt; line-height: 1.45; }

        .head { display: flex; justify-content: space-between; align-items: flex-start; padding-bottom: 6mm; border-bottom: 3px solid var(--ink); }
        .brand { font-family: var(--display); font-size: 26pt; font-weight: 700; color: var(--red); line-height: 1; letter-spacing: 0.02em; }
        .tagline { font-size: 7.5pt; letter-spacing: 0.35em; text-transform: uppercase; color: var(--muted); margin-top: 1.5mm; }
        .company { margin-top: 3mm; font-size: 8.5pt; color: var(--muted); line-height: 1.5; }
        .doc { text-align: right; }
        .doc-title { font-family: var(--display); font-size: 22pt; font-weight: 700; text-transform: uppercase; color: var(--ink); line-height: 1; }
        .doc-code { font-family: var(--display); font-size: 14pt; font-weight: 600; color: var(--red); margin-top: 1.5mm; }
        .doc-meta { font-size: 8.5pt; color: var(--muted); margin-top: 1.5mm; }
        .status { display: inline-block; margin-top: 2mm; padding: 0.6mm 2.5mm; border-radius: 99px; font-size: 7.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; background: var(--soft); color: var(--text); }
        .status.cancelled { background: #fee2e2; color: #b91c1c; }

        .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; margin: 7mm 0; }
        .box h3 { font-size: 7.5pt; letter-spacing: 0.25em; text-transform: uppercase; color: var(--red); margin-bottom: 1.5mm; }
        .box p { font-size: 10pt; }
        .box .strong { font-weight: 700; color: var(--ink); }
        .box .muted { color: var(--muted); font-size: 9pt; white-space: pre-line; }

        table { width: 100%; border-collapse: collapse; }
        thead th { font-size: 7.5pt; letter-spacing: 0.15em; text-transform: uppercase; color: var(--muted); text-align: left; padding: 2.5mm 2mm; border-bottom: 1.5px solid var(--ink); }
        tbody td { padding: 2.8mm 2mm; border-bottom: 1px solid var(--line); vertical-align: top; }
        tbody tr { break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .no { width: 8mm; color: var(--muted); }
        .name { font-weight: 600; color: var(--ink); }

        .summary { display: flex; justify-content: flex-end; margin-top: 5mm; break-inside: avoid; }
        .summary dl { width: 80mm; }
        .summary .row { display: flex; justify-content: space-between; padding: 1.5mm 2mm; }
        .summary dt { color: var(--muted); }
        .summary .total { margin-top: 1.5mm; padding: 3mm 2mm; border-top: 1.5px solid var(--ink); }
        .summary .total dt { color: var(--ink); font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; font-size: 9pt; align-self: center; }
        .summary .total dd { font-family: var(--display); font-size: 20pt; font-weight: 700; color: var(--ink); }

        .note { margin-top: 7mm; padding: 4mm; background: var(--soft); border-left: 3px solid var(--red); break-inside: avoid; }
        .note h3 { font-size: 7.5pt; letter-spacing: 0.2em; text-transform: uppercase; color: var(--muted); margin-bottom: 1mm; }
        .note p { white-space: pre-line; }

        .foot { margin-top: 10mm; padding-top: 4mm; border-top: 1px solid var(--line); font-size: 8.5pt; color: var(--muted); break-inside: avoid; }
        .foot strong { color: var(--ink); }
    </style>
</head>
<body>
    <header class="head">
        <div>
            <div class="brand">{{ $company['brand'] }}</div>
            <div class="tagline">{{ $company['tagline'] }}</div>
            <div class="company">
                {{ $company['name'] }}<br>
                {{ $company['address'] }}<br>
                WhatsApp {{ $company['whatsapp'] }} &middot; {{ $company['website'] }}
            </div>
        </div>
        <div class="doc">
            <div class="doc-title">Nota Pesanan</div>
            <div class="doc-code">{{ $order->code }}</div>
            <div class="doc-meta">Tanggal {{ $order->created_at->timezone(config('katalog.timezone'))->locale('id')->translatedFormat('j F Y') }}</div>
            <span class="status {{ $order->status->value }}">{{ $order->status->label() }}</span>
        </div>
    </header>

    <section class="parties">
        <div class="box">
            <h3>Pembeli</h3>
            <p class="strong">{{ $order->customer_name }}</p>
            <p>{{ $order->customer_phone }}</p>
        </div>
        <div class="box">
            <h3>Pengiriman</h3>
            <p class="strong">{{ $order->fulfillment->label() }}</p>
            @if ($isPickup)
                <p class="muted">Diambil di {{ $company['address'] }}</p>
            @elseif ($order->shipping_address)
                <p class="muted">{{ $order->shipping_address }}</p>
            @endif
        </div>
    </section>

    <table>
        <thead>
            <tr>
                <th class="no">No</th>
                <th>Barang</th>
                <th class="num">Jumlah</th>
                <th class="num">Harga satuan</th>
                <th class="num">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td class="no">{{ $loop->iteration }}</td>
                    <td class="name">{{ $item->product_name }}</td>
                    <td class="num">{{ number_format($item->quantity, 0, ',', '.') }} {{ $item->unit }}</td>
                    <td class="num">{{ $rupiah($item->unit_price) }}</td>
                    <td class="num">{{ $rupiah($item->subtotal()) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <section class="summary">
        <dl>
            <div class="row"><dt>Subtotal barang</dt><dd class="num">{{ $rupiah($order->itemsTotal()) }}</dd></div>
            <div class="row">
                <dt>Ongkos kirim</dt>
                <dd class="num">{{ $isPickup ? 'Ambil sendiri' : ((float) $order->shipping_cost > 0 ? $rupiah($order->shipping_cost) : 'Gratis') }}</dd>
            </div>
            <div class="row total"><dt>Total</dt><dd class="num">{{ $rupiah($order->total()) }}</dd></div>
        </dl>
    </section>

    @if ($order->note)
        <section class="note">
            <h3>Catatan</h3>
            <p>{{ $order->note }}</p>
        </section>
    @endif

    <footer class="foot">
        Terima kasih telah berbelanja di <strong>{{ $company['brand'] }}</strong>.
        Pembayaran dan jadwal {{ $isPickup ? 'pengambilan' : 'pengiriman' }} dikonfirmasi melalui WhatsApp
        <strong>{{ $company['whatsapp'] }}</strong>. Simpan nota ini sebagai bukti pesanan.
    </footer>
</body>
</html>
