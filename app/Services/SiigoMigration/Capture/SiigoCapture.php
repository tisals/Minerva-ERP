<?php

namespace App\Services\SiigoMigration\Capture;

use RuntimeException;

/**
 * Inventario de los archivos de entrada de la migracion desde Siigo.
 *
 * Es la primera etapa del pipeline (S1): no interpreta nada, solo deja constancia
 * de QUE archivos hay, como se llaman y que huella tienen. La migracion nunca
 * escribe del archivo crudo a las tablas de dominio.
 */
final class SiigoCapture
{
    public function __construct(private string $dir) {}

    /**
     * Lista los archivos regulares del directorio de entrada.
     *
     * Ignora los directorios y los archivos ocultos (los que arrancan con `.`,
     * tipo `.DS_Store`): no son exports de Siigo y ensuciarian el inventario.
     * El resultado viene ordenado por nombre para que dos corridas sobre el
     * mismo directorio produzcan el mismo reporte.
     *
     * @return array<int, CapturedFile>
     */
    public function scan(): array
    {
        if (! is_dir($this->dir)) {
            return [];
        }

        $entries = scandir($this->dir);

        if ($entries === false) {
            return [];
        }

        $files = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }

            $path = $this->path($entry);

            if (! is_file($path)) {
                continue;
            }

            $files[] = new CapturedFile(
                $path,
                $entry,
                $this->sha256($path),
                (int) filesize($path),
            );
        }

        usort($files, fn (CapturedFile $a, CapturedFile $b) => strcmp($a->name, $b->name));

        return $files;
    }

    /** Huella SHA-256 del contenido de un archivo. */
    public function sha256(string $path): string
    {
        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new RuntimeException("No se pudo calcular el SHA-256 de '{$path}'.");
        }

        return $hash;
    }

    /** Ruta completa de una entrada del directorio de entrada. */
    private function path(string $entry): string
    {
        return rtrim($this->dir, '/\\') . DIRECTORY_SEPARATOR . $entry;
    }
}
