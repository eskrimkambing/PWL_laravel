<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Penjaga: file PHP aplikasi tidak boleh mengeluarkan output sendiri.
 *
 * Satu baris kosong atau BOM sebelum "<?php" ikut terkirim ke browser. Pada
 * unduhan file biner (Excel/PDF) byte liar itu membuat file rusak dan header
 * download gagal terkirim ("headers already sent").
 */
class TidakAdaOutputLiarTest extends TestCase
{
    private function berkasPhp(): array
    {
        $akar = dirname(__DIR__, 2);
        $hasil = [];

        foreach (['app', 'bootstrap', 'config', 'routes', 'database', 'public'] as $folder) {
            $dir = $akar . DIRECTORY_SEPARATOR . $folder;

            if (!is_dir($dir)) {
                continue;
            }

            $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iter as $berkas) {
                if ($berkas->isFile() && $berkas->getExtension() === 'php'
                    && !str_ends_with($berkas->getFilename(), '.blade.php')
                    && !str_contains($berkas->getPathname(), DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR)) {
                    $hasil[] = $berkas->getPathname();
                }
            }
        }

        return $hasil;
    }

    public function test_semua_file_php_diawali_tag_php_tanpa_spasi_atau_bom(): void
    {
        $bermasalah = [];

        foreach ($this->berkasPhp() as $path) {
            if (!str_starts_with((string) file_get_contents($path, false, null, 0, 5), '<?php')) {
                $bermasalah[] = str_replace(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR, '', $path);
            }
        }

        $this->assertSame([], $bermasalah, "File ini diawali spasi/baris kosong/BOM sebelum <?php:\n" . implode("\n", $bermasalah));
    }

    public function test_tidak_ada_file_php_yang_ditutup_dengan_tag_penutup_diikuti_spasi(): void
    {
        $bermasalah = [];

        foreach ($this->berkasPhp() as $path) {
            if (preg_match('/\?>\s+$/', (string) file_get_contents($path))) {
                $bermasalah[] = str_replace(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR, '', $path);
            }
        }

        $this->assertSame([], $bermasalah, "File ini punya ?> diikuti spasi/baris kosong:\n" . implode("\n", $bermasalah));
    }
}
