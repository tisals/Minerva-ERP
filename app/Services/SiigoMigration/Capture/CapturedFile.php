<?php

namespace App\Services\SiigoMigration\Capture;

/**
 * Un archivo de entrada de Siigo, ya capturada (inventario + huella).
 *
 * El SHA-256 del contenido es lo que permite despues detectar que el archivo
 * cambio entre una corrida y otra: el perfil versionado (S4) se guarda con
 * esta huella.
 */
final class CapturedFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $name,
        public readonly string $sha256,
        public readonly int $bytes,
    ) {}
}
