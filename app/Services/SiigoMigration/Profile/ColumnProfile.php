<?php

namespace App\Services\SiigoMigration\Profile;

/**
 * Perfil de columnas de una entidad: que columna de la hoja es que dato.
 *
 * El perfil se resuelve por NOMBRE de columna (con alias), nunca por posicion:
 * el export de Siigo puede reordenar o renombrar columnas y eso no debe ser un
 * cambio de codigo (S4).
 */
final class ColumnProfile
{
    /**
     * @param  int  $headerRow  fila (base 1) donde se encontro el encabezado; 0 = no se encontro
     * @param  array<int, string>  $map  indice de columna de la hoja (base 0) => nombre canonico
     * @param  array<int, string>  $unmapped  encabezados de la hoja que no se reconocieron
     * @param  array<int, string>  $missing  canonicos requeridos que no aparecieron
     */
    public function __construct(
        public readonly int $headerRow = 0,
        public readonly array $map = [],
        public readonly array $unmapped = [],
        public readonly array $missing = [],
    ) {}

    /** El perfil sirve para leer el archivo: no falta ningun canonico requerido. */
    public function isUsable(): bool
    {
        return $this->missing === [];
    }
}
