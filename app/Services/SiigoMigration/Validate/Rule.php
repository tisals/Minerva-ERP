<?php

namespace App\Services\SiigoMigration\Validate;

/**
 * Regla inmutable de validacion de una celda de Siigo.
 *
 * `check()` devuelve null cuando el valor pasa la regla, o el motivo del
 * rechazo: espanol sin acentos y snake_case (`campo_requerido`,
 * `fecha_invalida`, `valor_no_numerico`, `longitud_excedida`,
 * `valor_no_permitido`).
 *
 * Un valor vacio NO falla las reglas de formato: un vacio es "no informado" y
 * lo decide la regla `required`. Asi una columna opcional que no vino en el
 * archivo no genera ruido en el reporte de rechazos, y una columna
 * requerida que falta genera un unico motivo (`campo_requerido`) y no tres.
 */
final class Rule
{
    /** Motivos de rechazo. */
    public const MOTIVO_CAMPO_REQUERIDO = 'campo_requerido';

    public const MOTIVO_FECHA_INVALIDA = 'fecha_invalida';

    public const MOTIVO_VALOR_NO_NUMERICO = 'valor_no_numerico';

    public const MOTIVO_LONGITUD_EXCEDIDA = 'longitud_excedida';

    public const MOTIVO_VALOR_NO_PERMITIDO = 'valor_no_permitido';

    /**
     * @param  string  $rule  nombre de la regla
     * @param  array<string, mixed>  $options  parametros de la regla
     */
    private function __construct(
        private readonly string $rule,
        private readonly array $options = [],
    ) {}

    /** El valor tiene que estar informado (no null, no vacio, no solo espacios). */
    public static function required(): self
    {
        return new self('required');
    }

    /** El valor tiene que ser una fecha del formato dado (`d-m-Y` en el export de Siigo). */
    public static function date(string $format = 'd-m-Y'): self
    {
        return new self('date', ['format' => $format]);
    }

    /** El valor tiene que ser un numero. */
    public static function decimal(): self
    {
        return new self('decimal');
    }

    /** El valor no puede pasar de `$n` caracteres. */
    public static function maxLength(int $n): self
    {
        return new self('max_length', ['max' => $n]);
    }

    /** El valor tiene que estar en la lista. */
    public static function oneOf(array $values): self
    {
        return new self('one_of', ['values' => array_values($values)]);
    }

    /** Nombre de la regla, para el reporte de rechazos. */
    public function name(): string
    {
        return $this->rule;
    }

    /** null = el valor pasa la regla; string = motivo del rechazo. */
    public function check(mixed $value): ?string
    {
        return match ($this->rule) {
            'required' => self::isEmpty($value) ? self::MOTIVO_CAMPO_REQUERIDO : null,
            'date' => $this->checkDate($value),
            'decimal' => $this->checkDecimal($value),
            'max_length' => $this->checkMaxLength($value),
            'one_of' => $this->checkOneOf($value),
            default => null,
        };
    }

    /**
     * Convierte un numero escrito en formato colombiano a decimal.
     *
     * El export de Siigo usa "1.234,56" (punto de miles, coma decimal). Regla:
     * si hay coma y punto, el ULTIMO separador es el decimal y el otro es de
     * miles; si hay coma sola, la coma es el decimal; si hay punto solo, el
     * punto es decimal solo si tiene 1 o 2 decimales despues, y con mas de un
     * punto todos son separadores de miles.
     *
     * Vive aca (y no en el normalizador) porque las dos capas tienen que
     * entender el mismo numero: el normalizador lo convierte y la regla
     * `decimal` decide si lo que llego es un numero.
     *
     * @return float|null null si el valor no es un numero
     */
    public static function parseDecimal(mixed $value): ?float
    {
        if ($value === null || is_bool($value) || is_array($value) || is_object($value)) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);
        if ($text === '') {
            return null;
        }

        // Quita simbolos de moneda y espacios (Excel a veces mete el espacio fino).
        $text = strtr($text, [
            '$' => '',
            '€' => '',
            '£' => '',
            '₡' => '',
            'COP' => '',
            'cop' => '',
            ' ' => '',
            "\u{00A0}" => '',
            "\t" => '',
            "\r" => '',
            "\n" => '',
        ]);

        $sign = '';
        if (str_starts_with($text, '-') || str_starts_with($text, '+')) {
            $sign = $text[0] === '-' ? '-' : '';
            $text = substr($text, 1);
        }

        if ($text === '') {
            return null;
        }

        $coma = strrpos($text, ',');
        $punto = strrpos($text, '.');

        $integer = $text;
        $fraction = '';

        if ($coma !== false && $punto !== false) {
            if ($coma > $punto) {
                $integer = str_replace('.', '', substr($text, 0, $coma));
                $fraction = substr($text, $coma + 1);
            } else {
                $integer = str_replace(',', '', substr($text, 0, $punto));
                $fraction = substr($text, $punto + 1);
            }
        } elseif ($coma !== false) {
            $integer = substr($text, 0, $coma);
            $fraction = substr($text, $coma + 1);
        } elseif ($punto !== false) {
            if (substr_count($text, '.') > 1) {
                // Todos los puntos son separadores de miles.
                $integer = str_replace('.', '', $text);
            } else {
                $decimales = substr($text, $punto + 1);

                if (strlen($decimales) === 1 || strlen($decimales) === 2) {
                    $integer = substr($text, 0, $punto);
                    $fraction = $decimales;
                } else {
                    $integer = str_replace('.', '', $text);
                }
            }
        }

        if ($integer === '') {
            $integer = '0';
        }

        if (! preg_match('/^\d+$/', $integer)) {
            return null;
        }

        if ($fraction !== '' && ! preg_match('/^\d+$/', $fraction)) {
            return null;
        }

        return (float) ($sign . $integer . ($fraction === '' ? '' : '.' . $fraction));
    }

    /** Un valor vacio es "no informado": null, cadena vacia o solo espacios. */
    private static function isEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        return false;
    }

    private function checkDate(mixed $value): ?string
    {
        if (self::isEmpty($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return null;
        }

        if (! is_scalar($value)) {
            return self::MOTIVO_FECHA_INVALIDA;
        }

        $fecha = \DateTimeImmutable::createFromFormat('!' . $this->options['format'], trim((string) $value));

        if ($fecha === false) {
            return self::MOTIVO_FECHA_INVALIDA;
        }

        $errores = \DateTimeImmutable::getLastErrors();

        if (is_array($errores) && (($errores['warning_count'] ?? 0) > 0 || ($errores['error_count'] ?? 0) > 0)) {
            return self::MOTIVO_FECHA_INVALIDA;
        }

        return null;
    }

    private function checkDecimal(mixed $value): ?string
    {
        if (self::isEmpty($value)) {
            return null;
        }

        return self::parseDecimal($value) === null ? self::MOTIVO_VALOR_NO_NUMERICO : null;
    }

    private function checkMaxLength(mixed $value): ?string
    {
        if (self::isEmpty($value) || ! is_scalar($value)) {
            return null;
        }

        $limite = (int) ($this->options['max'] ?? 255);

        return mb_strlen((string) $value) > $limite ? self::MOTIVO_LONGITUD_EXCEDIDA : null;
    }

    private function checkOneOf(mixed $value): ?string
    {
        if (self::isEmpty($value)) {
            return null;
        }

        if (! is_scalar($value)) {
            return self::MOTIVO_VALOR_NO_PERMITIDO;
        }

        $buscado = trim((string) $value);

        foreach ($this->options['values'] as $permitido) {
            if (is_scalar($permitido) && trim((string) $permitido) === $buscado) {
                return null;
            }
        }

        return self::MOTIVO_VALOR_NO_PERMITIDO;
    }
}
