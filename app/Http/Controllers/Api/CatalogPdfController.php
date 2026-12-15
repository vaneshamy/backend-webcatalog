<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\KatalogPdf;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh katalog produk (PDF berbentuk buku) berisi semua produk Published.
 */
class CatalogPdfController extends Controller
{
    public function __invoke(KatalogPdf $katalog): BinaryFileResponse|JsonResponse
    {
        try {
            $path = $katalog->path();
        } catch (RuntimeException|LockTimeoutException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Katalog PDF belum bisa dibuat. Silakan coba lagi nanti.',
            ], 503);
        }

        return response()->download($path, 'katalog-kencana-'.now()->format('Y-m-d').'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
