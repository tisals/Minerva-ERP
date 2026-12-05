<?php

namespace App\Services\SiigoMigration\Normalize;

use App\Services\SiigoMigration\Profile\ColumnProfile;
use App\Services\SiigoMigration\Profile\EntitySpec;
use App\Services\SiigoMigration\Validate\Rule;
use App\Services\SiigoMigration\Validate\SiigoRowValidator;

/**
 * Normalizador de archivos tabulares (xlsx/csv) del export de Siigo.
 *
 * La fila cruda viene indexada por posicion de hoja (como la devuelve
 * `toArray()` de PhpSpreadsheet) y el perfil dice que columna canonica hay en
 * cada posicion. Aca se resuelve el nombre, se convierte el valor al tipo de
 * la columna y se arma la clave natural.
 *
 * El mapa del perfil manda: el mismo archivo con las columnas reordenadas
 * produce el mismo registro canonico (S4).
 */
final class TabularNormalizer implements SiigoNormalizer
{
    /** Formato de fecha del export de Siigo. */
    private const FORMATO_SIIGO = 'd-m-Y';

    /** Formato de fecha canonico (el que se escribe en staging). */
    private const FORMATO_CANONICO = 'Y-m-d';

    public function __construct(
        private EntitySpec $spec,
        private SiigoRowValidator $validator,
    ) {}

    /**
     * @param  array<int, mixed>  $raw  fila cruda, indexada por posicion de hoja
     */
    public function normalize(array $raw, ColumnProfile $profile): CanonicalRecord
    {
        if ($this->isEmptyRow($raw)) {
            return new CanonicalRecord([], null, [
                [
                    'field' => '',
                    'rule' => 'fila_vacia',
                    'message' => 'fila_vacia',
                ],
            ]);
        }

        $posiciones = $this->positionsByCanonical($profile);

        $data = [];

        foreach ($this->spec->canonicalColumns() as $canonical) {
            $posicion = $posiciones[$canonical] ?? null;
            $valor = $posicion === null ? null : ($raw[$posicion] ?? null);

            $data[$canonical] = $this->normalizeValue($this->spec->typeOf($canonical), $valor);
        }

        return new CanonicalRecord(
            $data,
            $this->naturalKey($data),
            $this->validator->validate($data),
        );
    }

    /**
     * Invierte el mapa del perfil (indice_hoja => canonico) para poder buscar
     * por canonico.
     *
     * @return array<string, int>
     */
    private function positionsByCanonical(ColumnProfile $profile): array
    {
        $posiciones = [];

        foreach ($profile->map as $posicion => $canonical) {
            if (! isset($posiciones[$canonical])) {
                $posiciones[$canonical] = (int) $posicion;
            }
        }

        return $posiciones;
    }

    /** Convierte el valor crudo al tipo que declara la spec. */
    private function normalizeValue(string $type, mixed $value): mixed
    {
        return match ($type) {
            'date' => $this->normalizeDate($value),
            'money', 'number' => $this->normalizeDecimal($value),
            default => $this->normalizeString($value),
        };
    }

    /** '15-03-2025' -> '2025-03-15'. Si no parsea, se conserva el valor crudo. */
    private function normalizeDate(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(self::FORMATO_CANONICO);
        }

        if (! is_scalar($value)) {
            return $value;
        }

        $texto = trim((string) $value);

        if ($texto === '') {
            return null;
        }

        $fecha = \DateTimeImmutable::createFromFormat('!' . self::FORMATO_SIIGO, $texto);

        if ($fecha === false) {
            // Crudo: la regla `date` lo va a rechazar con `fecha_invalida`.
            return $texto;
        }

        $errores = \DateTimeImmutable::getLastErrors();

        if (is_array($errores) && (($errores['warning_count'] ?? 0) > 0 || ($errores['error_count'] ?? 0) > 0)) {
            return $texto;
        }

        return $fecha->format(self::FORMATO_CANONICO);
    }

    /** '1.234,56' -> 1234.56. Si no parsea, se conserva el valor crudo. */
    private function normalizeDecimal(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_scalar($value)) {
            return $value;
        }

        $texto = trim((string) $value);

        if ($texto === '') {
            return null;
        }

        $numero = Rule::parseDecimal($texto);

        // Crudo: la regla `decimal` lo va a rechazar con `valor_no_numerico`.
        return $numero ?? $texto;
    }

    /** Texto sin espacios sobrantes. Un vacio es "no informado": null. */
    private function normalizeString(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (! is_scalar($value)) {
            return $value;
        }

        $texto = trim((string) $value);

        return $texto === '' ? null : $texto;
    }

    /**
     * Clave natural del upsert: los canonicos de `naturalKeyColumns` unidos
     * por `|`, en ese orden. Si falta uno, no hay clave (la fila no se puede
     * deduplicar).
     *
     * @param  array<string, mixed>  $data
     */
    private function naturalKey(array $data): ?string
    {
        if ($this->spec->naturalKeyColumns === []) {
            return null;
        }

        $partes = [];

        foreach ($this->spec->naturalKeyColumns as $canonical) {
            $valor = $data[$canonical] ?? null;

            if ($valor === null || (is_string($valor) && trim($valor) === '')) {
                return null;
            }

            $partes[] = (string) $valor;
        }

        return implode('|', $partes);
    }

    /** Fila sin ninguna celda con dato. */
    private function isEmptyRow(array $raw): bool
    {
        foreach ($raw as $celda) {
            if ($celda === null) {
                continue;
            }

            if (is_string($celda) && trim($celda) === '') {
                continue;
            }

            if (is_array($celda) && $celda === []) {
                continue;
            }

            return false;
        }

        return true;
    }
}
