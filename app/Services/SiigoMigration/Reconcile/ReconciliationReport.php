<?php

namespace App\Services\SiigoMigration\Reconcile;

/**
 * Resultado de la conciliacion de una corrida de preflight.
 *
 * El veredicto decide si la carga puede proceder: con diferencias bloqueantes
 * el comando `--apply` no escribe en el dominio (ADD-SIIGO-001, S2 y S3).
 */
final class ReconciliationReport
{
    public const VERDICT_OK = 'ok';

    public const VERDICT_BLOCKED = 'bloqueado';

    /**
     * @param  array<string, array{debit: float, credit: float, balance: float}>  $balances  por codigo de cuenta
     * @param  array<int, string>  $blocking  motivos que impiden cargar
     * @param  array<int, string>  $warnings  avisos que no impiden cargar
     */
    public function __construct(
        public readonly int $rows,
        public readonly float $debit,
        public readonly float $credit,
        public readonly array $balances,
        public readonly int $rowsWithIdentification,
        public readonly int $rowsWithContact,
        public readonly array $documents,
        public readonly array $blocking = [],
        public readonly array $warnings = [],
    ) {}

    public function difference(): float
    {
        return round($this->debit - $this->credit, 2);
    }

    public function verdict(): string
    {
        return $this->blocking === [] ? self::VERDICT_OK : self::VERDICT_BLOCKED;
    }

    public function isOk(): bool
    {
        return $this->blocking === [];
    }

    /** Cobertura de terceros: cuantas lineas tienen identificacion y cuantas resolvieron tercero. */
    public function contactCoverage(): float
    {
        return $this->rows === 0 ? 0.0 : round(($this->rowsWithContact / $this->rows) * 100, 1);
    }
}
