<?php

namespace App\Services\SiigoMigration\Support;

/**
 * Lector de csv para los exports de Siigo.
 *
 * El punto clave es el delimitador: Excel en espanol exporta csv con `;`, no
 * con `,`. `fgetcsv` usa `,` por defecto, asi que un csv de Siigo leido sin
 * esto llega como una sola columna y no se puede mapear nada.
 */
final class Csv
{
    /** Delimitadores candidatos, en orden de preferencia. */
    private const CANDIDATOS = [',', ';', "\t", '|'];

    /**
     * Detecta el delimitador leyendo las primeras lineas con datos.
     *
     * Gana el delimitador que mas apariciones tiene en la linea con mas
     * separadores. No sirve mirar solo la primera linea: los exports de Siigo
     * arrancan con un titulo decorativo sin ningun separador.
     */
    public static function delimiter(string $path): string
    {
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            return ',';
        }

        $mejor = ',';
        $mejorCantidad = 0;
        $lineas = 0;

        while (($linea = fgets($handle)) !== false && $lineas < 10) {
            $lineas++;

            if (trim($linea) === '') {
                continue;
            }

            foreach (self::CANDIDATOS as $candidato) {
                $cantidad = substr_count($linea, $candidato);

                if ($cantidad > $mejorCantidad) {
                    $mejor = $candidato;
                    $mejorCantidad = $cantidad;
                }
            }
        }

        fclose($handle);

        return $mejor;
    }

    /**
     * Filas del csv, en streaming.
     *
     * @param  int  $limite  maximo de filas a leer; 0 = todas
     * @return array<int, array<int, mixed>>
     */
    public static function rows(string $path, int $limite = 0): array
    {
        $handle = @fopen($path, 'r');

        if ($handle === false) {
            return [];
        }

        $delimitador = self::delimiter($path);
        $filas = [];

        while (($fila = fgetcsv($handle, 0, $delimitador)) !== false) {
            $filas[] = $fila;

            if ($limite > 0 && count($filas) >= $limite) {
                break;
            }
        }

        fclose($handle);

        return $filas;
    }
}
