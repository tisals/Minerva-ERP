<?php

namespace App\Services\SiigoMigration\Profile;

/**
 * Columnas canonicas de una entidad de Siigo y los alias aceptados para cada una.
 *
 * El mapeo se resuelve por NOMBRE de columna (normalizado: sin acentos, minusculas,
 * espacios colapsados), nunca por posicion: el archivo de Siigo puede reordenar o
 * renombrar columnas y eso no debe ser un cambio de codigo.
 */
final class EntitySpec
{
    /**
     * @param  array<string, array{type?: string, required?: bool, aliases?: array<int, string>}>  $columns
     * @param  array<int, string>  $naturalKeyColumns  columnas que componen la clave natural del upsert
     */
    public function __construct(
        public readonly string $entity,
        public readonly array $columns,
        public readonly array $naturalKeyColumns = [],
    ) {}

    /** Spec del libro auxiliar de terceros por cuenta contable. */
    public static function ledger(): self
    {
        return new self('ledger', [
            'date' => ['type' => 'date', 'required' => true, 'aliases' => ['Fecha', 'Fecha de movimiento', 'Fecha operacion', 'Fecha de operacion']],
            'account_code' => ['type' => 'string', 'required' => true, 'aliases' => ['Codigo cuenta', 'Codigo de cuenta', 'Codigo cuenta contable', 'Codigo', 'Cuenta', 'Codigo del plan de cuentas']],
            'account_name' => ['type' => 'string', 'required' => false, 'aliases' => ['Nombre cuenta', 'Nombre de la cuenta', 'Nombre cuenta contable', 'Descripcion de la cuenta']],
            'document' => ['type' => 'string', 'required' => true, 'aliases' => ['Documento', 'Numero de documento', 'Numero documento', 'No. documento', 'Consecutivo', 'Documento interno']],
            'identification' => ['type' => 'string', 'required' => false, 'aliases' => ['Identificacion', 'Nit', 'NIT', 'Identificacion del tercero', 'Identificacion tercero', 'Numero de identificacion']],
            'branch' => ['type' => 'string', 'required' => false, 'aliases' => ['Sucursal', 'Oficina', 'Bodega', 'Sucursal del tercero']],
            'contact_name' => ['type' => 'string', 'required' => false, 'aliases' => ['Tercero', 'Nombre del tercero', 'Nombre tercero', 'Razon social', 'Nombre', 'Tercero nombre']],
            'debit' => ['type' => 'money', 'required' => true, 'aliases' => ['Debito', 'Valor debito', 'Debito (Cr)', 'Debito en pesos', 'Valor debito pesos']],
            'credit' => ['type' => 'money', 'required' => true, 'aliases' => ['Credito', 'Valor credito', 'Credito (Cr)', 'Credito en pesos', 'Valor credito pesos']],
        ], ['date', 'account_code', 'document', 'identification', 'branch']);
    }

    /** @return array<int, string> */
    public function canonicalColumns(): array
    {
        return array_keys($this->columns);
    }

    /** @return array<int, string> */
    public function aliasesFor(string $canonical): array
    {
        return $this->columns[$canonical]['aliases'] ?? [];
    }

    public function isRequired(string $canonical): bool
    {
        return (bool) ($this->columns[$canonical]['required'] ?? false);
    }

    public function typeOf(string $canonical): string
    {
        return $this->columns[$canonical]['type'] ?? 'string';
    }

    /**
     * Indice de la columna canonica a partir de un encabezado de hoja.
     * Comparacion normalizada (sin acentos, minusculas, espacios colapsados).
     */
    public function matchesHeader(string $header): ?string
    {
        $needle = ColumnAliases::normalize($header);
        if ($needle === '') {
            return null;
        }

        foreach ($this->columns as $canonical => $meta) {
            if (ColumnAliases::normalize($canonical) === $needle) {
                return $canonical;
            }
            foreach ($meta['aliases'] ?? [] as $alias) {
                if (ColumnAliases::normalize($alias) === $needle) {
                    return $canonical;
                }
            }
        }

        return null;
    }
}
