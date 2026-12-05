<?php

namespace App\Services\SiigoMigration\Profile;

use App\Services\SiigoMigration\Support\Csv;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Deteccion de la fila de encabezado y mapeo de columnas por alias.
 *
 * El export de Siigo no siempre arranca con el encabezado: suele traer titulos
 * decorativos y filas en blanco arriba. Por eso la fila de encabezado se
 * DETECTA (la primera fila con dos o mas columnas reconocidas) en vez de
 * assuming la primera fila del archivo.
 *
 * El mapeo es por NOMBRE (con alias), nunca por posicion (S4): el mismo archivo
 * con las columnas reordenadas tiene que producir el mismo resultado.
 */
final class SiigoColumnProfile
{
    /**
     * Cuantas filas del principio del archivo se usan como muestra cuando no se
     * encuentra ninguna fila de encabezado utilizable.
     *
     * Es solo diagnostico: sirve para que el reporte diga que trae el archivo
     * que no se pudo mapear. Acotarlo evita cargar en memoria los valores de
     * un archivo de 200.000 filas para descubrir que no tiene encabezado.
     */
    private const MUESTRA_UNMAPPED = 10;

    /**
     * Cuantas filas se leen como maximo para buscar el encabezado.
     *
     * Los exports de Siigo traentitulos decorativos arriba (poco mas de una
     * decena de filas) y despues el encabezado. Leer 40 filas alcanza de sobra
     * y mantiene acotada la memoria con archivos de cientos de miles de filas.
     */
    private const MAX_FILAS_ENCABEZADO = 40;

    /** Detecta la fila de encabezado y mapea columnas por alias. */
    public function detect(string $path, EntitySpec $spec): ColumnProfile
    {
        $rows = $this->primerasFilas($path);

        $requeridos = array_values(array_filter(
            $spec->canonicalColumns(),
            fn (string $canonico) => $spec->isRequired($canonico),
        ));

        $numeroFila = 0;

        foreach ($rows as $fila) {
            $numeroFila++;

            $encabezados = $this->encabezados($fila);
            $reconocidos = [];

            foreach ($encabezados as $columna => $encabezado) {
                $canonico = $spec->matchesHeader($encabezado);

                if ($canonico !== null) {
                    $reconocidos[$columna] = $canonico;
                }
            }

            // Con una sola columna reconocida no hay evidencia de que la fila sea
            // el encabezado: los titulos decorativos de arriba tambien traen texto.
            if (count($reconocidos) < 2) {
                continue;
            }

            return $this->perfil($numeroFila, $encabezados, $reconocidos, $requeridos);
        }

        // Ninguna fila sirve de encabezado: el perfil no es utilizable.
        return new ColumnProfile(0, [], $this->muestra($rows), $requeridos);
    }

    /**
     * Arma el perfil a partir de la fila de encabezado.
     *
     * @param  array<int, string>  $encabezados  columna => texto del encabezado
     * @param  array<int, string>  $reconocidos  columna => canonico reconocido
     * @param  array<int, string>  $requeridos  canonicos requeridos de la entidad
     */
    private function perfil(int $filaEncabezado, array $encabezados, array $reconocidos, array $requeridos): ColumnProfile
    {
        $map = [];
        $unmapped = [];
        $usados = [];

        foreach ($encabezados as $columna => $encabezado) {
            $canonico = $reconocidos[$columna] ?? null;

            if ($canonico === null) {
                if ($encabezado !== '') {
                    $unmapped[] = $encabezado;
                }

                continue;
            }

            if (isset($usados[$canonico])) {
                // Dos columnas apuntan al mismo canonico: gana la primera y la
                // segunda se reporta como no reconocida.
                $unmapped[] = $encabezado;

                continue;
            }

            $usados[$canonico] = true;
            $map[$columna] = $canonico;
        }

        $mapeados = array_values($map);
        $missing = array_values(array_filter(
            $requeridos,
            fn (string $canonico) => ! in_array($canonico, $mapeados, true),
        ));

        return new ColumnProfile($filaEncabezado, $map, array_values(array_unique($unmapped)), $missing);
    }

    /**
     * Primeras filas del archivo, para buscar el encabezado.
     *
     * No se carga el archivo entero: el libro auxiliar de un año puede tener
     * cientos de miles de filas y para detectar el encabezado solo hacen falta
     * las primeras (AC05). Un csv se lee en streaming; un xlsx se lee con un
     * filtro que corta las filas de mas abajo.
     *
     * @return array<int, array<int, mixed>>
     */
    private function primerasFilas(string $path): array
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv') {
            return $this->primerasFilasCsv($path);
        }

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadFilter(new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
        {
            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= SiigoColumnProfile::maxFilasEncabezado();
            }
        });

        return $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
    }

    /** Cuantas filas se leen como maximo para buscar el encabezado. */
    public static function maxFilasEncabezado(): int
    {
        return self::MAX_FILAS_ENCABEZADO;
    }

    /** @return array<int, array<int, mixed>> */
    private function primerasFilasCsv(string $path): array
    {
        return Csv::rows($path, self::MAX_FILAS_ENCABEZADO);
    }

    /**
     * Muestra de lo que trae el archivo cuando no se encontro encabezado.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<int, string>
     */
    private function muestra(array $rows): array    {
        $muestra = [];
        $numeroFila = 0;

        foreach ($rows as $fila) {
            $numeroFila++;

            if ($numeroFila > self::MUESTRA_UNMAPPED) {
                break;
            }

            foreach ($this->encabezados($fila) as $valor) {
                if ($valor === '' || in_array($valor, $muestra, true)) {
                    continue;
                }

                $muestra[] = $valor;
            }
        }

        return $muestra;
    }

    /**
     * Texto de cada celda de una fila.
     *
     * @param  array<int, mixed>  $fila
     * @return array<int, string>
     */
    private function encabezados(array $fila): array
    {
        $encabezados = [];

        foreach ($fila as $columna => $valor) {
            $encabezados[$columna] = $this->texto($valor);
        }

        return $encabezados;
    }

    /** Normaliza el valor de una celda a texto comparable. */
    private function texto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        if (is_string($valor)) {
            return trim($valor);
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        if (is_int($valor) || is_float($valor)) {
            return (string) $valor;
        }

        if (is_object($valor) && method_exists($valor, '__toString')) {
            return trim((string) $valor);
        }

        return '';
    }
}
