<?php

namespace Tests\Feature\SiigoMigration\Capture;

use App\Services\SiigoMigration\Capture\SiigoCapture;
use Tests\TestCase;

/**
 * Inventario de archivos de entrada de la migracion desde Siigo.
 *
 * No toca la base: solo el sistema de archivos.
 */
class SiigoCaptureTest extends TestCase
{
    /** SHA-256 conocido de "abc". */
    private const SHA256_ABC = 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siigo-capture-' . bin2hex(random_bytes(8));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_devuelve_vacio_cuando_el_directorio_no_existe(): void
    {
        $inexistente = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siigo-capture-inexistente-' . bin2hex(random_bytes(8));

        $files = (new SiigoCapture($inexistente))->scan();

        $this->assertSame([], $files);
    }

    public function test_ignora_directorios_y_archivos_ocultos(): void
    {
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'libro.xlsx', 'contenido');
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . '.DS_Store', 'basura');
        mkdir($this->dir . DIRECTORY_SEPARATOR . 'subcarpeta');
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'subcarpeta' . DIRECTORY_SEPARATOR . 'dentro.txt', 'x');

        $files = (new SiigoCapture($this->dir))->scan();

        $this->assertCount(1, $files);
        $this->assertSame('libro.xlsx', $files[0]->name);
    }

    public function test_ordena_los_archivos_por_nombre(): void
    {
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'c_saldos.xlsx', 'c');
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'a_libro.xlsx', 'a');
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'b_puc.xlsx', 'b');

        $files = (new SiigoCapture($this->dir))->scan();

        $this->assertSame(
            ['a_libro.xlsx', 'b_puc.xlsx', 'c_saldos.xlsx'],
            array_map(fn ($file) => $file->name, $files)
        );
    }

    public function test_calcula_el_sha256_del_contenido(): void
    {
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'libro.txt', 'abc');

        $files = (new SiigoCapture($this->dir))->scan();

        $this->assertCount(1, $files);
        $this->assertSame(self::SHA256_ABC, $files[0]->sha256);
    }

    public function test_registra_el_tamano_en_bytes(): void
    {
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'libro.txt', 'abc');

        $files = (new SiigoCapture($this->dir))->scan();

        $this->assertSame(3, $files[0]->bytes);
    }

    public function test_el_path_apunta_al_archivo_capturado(): void
    {
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'libro.txt', 'abc');

        $files = (new SiigoCapture($this->dir))->scan();

        $this->assertSame($this->dir . DIRECTORY_SEPARATOR . 'libro.txt', $files[0]->path);
    }

    public function test_sha256_expone_el_digest_de_un_archivo(): void
    {
        $path = $this->dir . DIRECTORY_SEPARATOR . 'libro.txt';
        file_put_contents($path, 'abc');

        $this->assertSame(self::SHA256_ABC, (new SiigoCapture($this->dir))->sha256($path));
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
