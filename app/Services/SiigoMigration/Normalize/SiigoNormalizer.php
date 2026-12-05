<?php

namespace App\Services\SiigoMigration\Normalize;

use App\Services\SiigoMigration\Profile\ColumnProfile;

/**
 * Contrato de los normalizadores: un tipo de archivo (xlsx, csv, json) a
 * registro canonico.
 *
 * Cada archivo de Siigo trae su propia forma, pero todos dejan el mismo
 * registro canonico para que staging, conciliacion y carga no tengan que
 * saber de donde salio la fila.
 */
interface SiigoNormalizer
{
    /**
     * @param  array<int, mixed>  $raw  fila cruda, indexada por posicion de hoja
     * @return CanonicalRecord
     */
    public function normalize(array $raw, ColumnProfile $profile): CanonicalRecord;
}
