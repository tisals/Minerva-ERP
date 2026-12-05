<?php

namespace App\Services\SiigoMigration\Validate;

use App\Services\SiigoMigration\Profile\EntitySpec;

/**
 * Validacion de una fila ya normalizada.
 *
 * La fila entra por nombre canonico (no por posicion de hoja): el normalizador
 * ya resolvio los nombres y los tipos. Aca se decide si la fila entra a
 * staging o se registra como rechazo, y con que motivo (S5).
 */
final class SiigoRowValidator
{
    /** Longitud maxima por defecto de una columna de texto. */
    private const MAX_LENGTH_POR_DEFECTO = 255;

    /** Formatos de fecha que entiende la regla `date`. */
    private const FORMATOS_FECHA = ['d-m-Y', 'Y-m-d'];

    public function __construct(private EntitySpec $spec) {}

    /**
     * @param  array<string, mixed>  $normalized  registro canonico (canonico => valor)
     * @return array<int, array{field: string, rule: string, message: string}> vacio = la fila es valida
     */
    public function validate(array $normalized): array
    {
        $errors = [];

        foreach ($this->spec->canonicalColumns() as $canonical) {
            $value = $normalized[$canonical] ?? null;
            $type = $this->spec->typeOf($canonical);

            if ($type === 'date') {
                $motivo = $this->checkDate($value);

                if ($motivo !== null) {
                    $errors[] = $this->error($canonical, 'date', $motivo);
                }
            } else {
                foreach ($this->rulesFor($type) as $rule) {
                    $motivo = $rule->check($value);

                    if ($motivo !== null) {
                        $errors[] = $this->error($canonical, $rule->name(), $motivo);
                    }
                }
            }

            // Requerido se aplica al final: un vacio ya fallo (o no) las reglas
            // de formato y no tiene que producir dos motivos por la misma celda.
            if ($this->spec->isRequired($canonical)) {
                $motivo = Rule::required()->check($value);

                if ($motivo !== null) {
                    $errors[] = $this->error($canonical, Rule::required()->name(), $motivo);
                }
            }
        }

        return $errors;
    }

    /**
     * Reglas que aplican segun el tipo de la columna en la spec.
     *
     * @return array<int, Rule>
     */
    private function rulesFor(string $type): array
    {
        return match ($type) {
            'money', 'number' => [Rule::decimal()],
            default => [Rule::maxLength(self::MAX_LENGTH_POR_DEFECTO)],
        };
    }

    /**
     * Regla de fecha.
     *
     * El export de Siigo viene en `d-m-Y` y el registro canonico ya normalizado
     * queda en `Y-m-d`: la regla tiene que entender las dos, porque es la
     * ultima puerta antes de staging y no puede rechazar una fecha que el
     * propio pipeline produjo. Lo que no parsea en ninguno de los dos formatos
     * (`31-02-2025`, `15/03/2025`, `no es fecha`) si es un rechazo.
     */
    private function checkDate(mixed $value): ?string
    {
        foreach (self::FORMATOS_FECHA as $format) {
            if (Rule::date($format)->check($value) === null) {
                return null;
            }
        }

        return Rule::MOTIVO_FECHA_INVALIDA;
    }

    /**
     * @return array{field: string, rule: string, message: string}
     */
    private function error(string $field, string $rule, string $message): array
    {
        return [
            'field' => $field,
            'rule' => $rule,
            'message' => $message,
        ];
    }
}
