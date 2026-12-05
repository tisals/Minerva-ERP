<?php

namespace App\Services\SiigoMigration\Profile;

/**
 * Normalizacion de encabezados de columna.
 *
 * Siigo y el usuario escriben los encabezados de forma distinta ("Código" vs
 * "codigo", "N° Documento" vs "Nº documento"), y el exportador cambia de version
 * entre clientes. Comparar normalizado evita que eso sea un cambio de codigo.
 */
final class ColumnAliases
{
    /** Normaliza un encabezado para poder compararlo: sin acentos, minusculas, espacios colapsados. */
    public static function normalize(string $header): string
    {
        $text = trim($header);
        if ($text === '') {
            return '';
        }

        // Quita acentos.
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }

        $text = mb_strtolower($text, 'UTF-8');
        // Simbolos que aparecen como "N°" / "Nº" / "No." y no distinguen una columna de otra.
        $text = str_replace(['°', 'º', 'ª', '#'], ' numero ', $text);
        $text = preg_replace('/[^a-z0-9]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    /** Todos los nombres (canonico + alias) de una entidad, normalizados. */
    public static function forEntity(EntitySpec $spec): array
    {
        $names = [];
        foreach ($spec->canonicalColumns() as $canonical) {
            $names[] = self::normalize($canonical);
            foreach ($spec->aliasesFor($canonical) as $alias) {
                $names[] = self::normalize($alias);
            }
        }

        return array_values(array_unique(array_filter($names)));
    }
}
