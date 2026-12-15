<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Support\Chromium;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Nota pesanan (PDF A4) untuk dikirim admin ke pembeli lewat WhatsApp.
 * Dicetak ulang setiap diminta agar selalu sesuai data pesanan terbaru.
 */
class OrderInvoiceController extends Controller
{
    public function __invoke(Order $order, Chromium $chromium): Response|JsonResponse
    {
        $html = view('orders.invoice', [
            'order' => $order->load('items'),
            'company' => config('katalog.company'),
            'rupiah' => fn (float|string $value): string => 'Rp '.number_format((float) $value, 0, ',', '.'),
        ])->render();

        try {
            $pdf = $chromium->pdfFromHtml($html);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Nota PDF belum bisa dibuat. Silakan coba lagi nanti.',
            ], 503);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nota-'.$order->code.'.pdf"',
        ]);
    }
}
