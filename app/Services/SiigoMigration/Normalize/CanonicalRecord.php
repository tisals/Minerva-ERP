<?php

namespace App\Services\SiigoMigration\Normalize;

/**
 * Registro canonico de una fila de Siigo, lista para staging.
 *
 * `$data` esta indexado por NOMBRE canonico (no por posicion de hoja): el
 * archivo de Siigo reordena columnas y el staging no puede depender de eso.
 */
final class CanonicalRecord
{
    /**
     * @param  array<string, mixed>  $data  canonico => valor (null si no vino)
     * @param  string|null  $naturalKey  clave natural del upsert, null si no se pudo armar
     * @param  array<int, array{field: string, rule: string, message: string}>  $errors
     */
    public function __construct(
        public readonly array $data,
        public readonly ?string $naturalKey,
        public readonly array $errors = [],
    ) {}

    /** Sin errores: la fila pasa y puede ir a staging. */
    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
