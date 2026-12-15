<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Mencetak dokumen HTML menjadi PDF dengan Chrome/Chromium headless.
 *
 * HTML ditulis ke file sementara lalu dibuka lewat file://, bukan lewat URL aplikasi:
 * `php artisan serve` hanya melayani satu request, sehingga browser yang meminta halaman
 * ke server yang sedang menunggunya akan macet.
 */
class Chromium
{
    /**
     * Path browser, atau null bila tidak terpasang.
     */
    public function binary(): ?string
    {
        $finder = new ExecutableFinder;
        $configured = config('katalog.binary');

        if (filled($configured)) {
            return is_file($configured) ? $configured : $finder->find($configured);
        }

        foreach ((array) config('katalog.candidates') as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }

            if ($found = $finder->find($candidate)) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Cetak $html (dokumen lengkap) menjadi PDF dan kembalikan isinya.
     *
     * @throws RuntimeException bila browser tidak ada, kehabisan waktu, atau gagal mencetak.
     */
    public function pdfFromHtml(string $html): string
    {
        $binary = $this->binary() ?? throw new RuntimeException('Chrome/Chromium tidak ditemukan di server.');

        $workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'katalog_'.bin2hex(random_bytes(6));
        if (! mkdir($workDir) && ! is_dir($workDir)) {
            throw new RuntimeException('Gagal membuat folder sementara untuk katalog.');
        }

        $htmlPath = $workDir.DIRECTORY_SEPARATOR.'katalog.html';
        $pdfPath = $workDir.DIRECTORY_SEPARATOR.'katalog.pdf';
        file_put_contents($htmlPath, $html);

        $process = new Process([
            $binary,
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--no-first-run',
            '--no-default-browser-check',
            '--hide-scrollbars',
            '--no-pdf-header-footer',
            // Beri waktu untuk font web & gambar selesai dimuat sebelum dicetak.
            '--virtual-time-budget=15000',
            // Profil sendiri: proses web server sering tidak punya folder home yang bisa ditulis.
            '--user-data-dir='.$workDir.DIRECTORY_SEPARATOR.'profile',
            '--print-to-pdf='.$pdfPath,
            self::fileUrl($htmlPath),
        ]);
        $process->setTimeout((int) config('katalog.timeout', 90));

        try {
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw new RuntimeException('Chrome kehabisan waktu saat mencetak katalog.');
            }

            if (! is_file($pdfPath) || filesize($pdfPath) === 0) {
                throw new RuntimeException('Chrome gagal mencetak katalog: '.trim($process->getErrorOutput()));
            }

            return (string) file_get_contents($pdfPath);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    /**
     * URL file:// untuk path lokal (Windows maupun Linux).
     */
    public static function fileUrl(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        $encoded = implode('/', array_map(rawurlencode(...), explode('/', $path)));

        // Huruf drive Windows (C:) tidak boleh ikut di-encode.
        return 'file://'.(str_starts_with($path, '/') ? '' : '/').preg_replace('/^([A-Za-z])%3A/', '$1:', $encoded);
    }
}
