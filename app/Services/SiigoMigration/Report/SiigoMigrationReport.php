<?php

namespace App\Services\SiigoMigration\Report;

use App\Services\SiigoMigration\Reconcile\ReconciliationReport;
use App\Services\SiigoMigration\Staging\SiigoStaging;

/**
 * Render del preflight: que se leyo, que entro, que se salteo y si se puede cargar.
 *
 * Es la unica salida que ve el usuario antes de decidir, asi que el veredicto
 * va arriba y el detalle debajo (ADD-SIIGO-001, S8).
 */
final class SiigoMigrationReport
{
    /**
     * @param  array<int, array{file: string, sha256: string, rows: int, accepted: int, rejected: int, reasons: array<string, int>, issues: array<int, string>}>  $files
     */
    public function __construct(
        private readonly string $entity,
        private readonly array $files,
        private readonly ReconciliationReport $reconciliation,
        private readonly int $totalRejected,
        private readonly array $rejectionReasons,
        private readonly bool $allowTarget,
        private readonly ?string $database,
    ) {}

    public function verdict(): string
    {
        return $this->reconciliation->verdict();
    }

    public function isOk(): bool
    {
        return $this->reconciliation->isOk();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'entidad' => $this->entity,
            'veredicto' => $this->verdict(),
            'base' => $this->database,
            'allow_target' => $this->allowTarget,
            'archivos' => $this->files,
            'totales' => [
                'filas' => $this->reconciliation->rows,
                'debito' => $this->reconciliation->debit,
                'credito' => $this->reconciliation->credit,
                'diferencia' => $this->reconciliation->difference(),
                'descartadas' => $this->totalRejected,
            ],
            'saldos_por_cuenta' => $this->reconciliation->balances,
            'cobertura_terceros' => [
                'lineas_con_identificacion' => $this->reconciliation->rowsWithIdentification,
                'lineas_con_tercero' => $this->reconciliation->rowsWithContact,
                'porcentaje' => $this->reconciliation->contactCoverage(),
            ],
            'documentos' => count($this->reconciliation->documents),
            'motivos_de_rechazo' => $this->rejectionReasons,
            'bloqueos' => $this->reconciliation->blocking,
            'avisos' => $this->reconciliation->warnings,
        ];
    }

    public function toConsole(): string
    {
        $lines = [];
        $lines[] = '';
        $lines[] = '=== Preflight de migracion ('.$this->entity.') ===';
        $lines[] = '';

        foreach ($this->files as $file) {
            $lines[] = sprintf('- %s', $file['file']);
            $lines[] = sprintf('    leidas %d, aceptadas %d, descartadas %d', $file['rows'], $file['accepted'], $file['rejected']);
            foreach ($file['issues'] as $issue) {
                $lines[] = '    ! '.$issue;
            }
            if ($file['reasons'] !== []) {
                $parts = [];
                foreach ($file['reasons'] as $reason => $count) {
                    $parts[] = $reason.'='.$count;
                }
                $lines[] = '    motivos: '.implode(', ', $parts);
            }
        }

        $lines[] = '';
        $lines[] = sprintf('Total: %d fila(s) aceptada(s), %d descartada(s)', $this->reconciliation->rows, $this->totalRejected);
        $lines[] = sprintf('Debito %s | Credito %s | Diferencia %s',
            number_format($this->reconciliation->debit, 2),
            number_format($this->reconciliation->credit, 2),
            number_format($this->reconciliation->difference(), 2),
        );
        $lines[] = sprintf('Documentos distintos: %d', count($this->reconciliation->documents));
        $lines[] = sprintf('Cobertura de terceros: %d de %d lineas (%s%%)',
            $this->reconciliation->rowsWithContact,
            $this->reconciliation->rows,
            number_format($this->reconciliation->contactCoverage(), 1),
        );

        if ($this->reconciliation->balances !== []) {
            $lines[] = '';
            $lines[] = 'Saldos por cuenta:';
            foreach ($this->reconciliation->balances as $code => $balance) {
                $lines[] = sprintf('    %-12s debito %14s  credito %14s  saldo %14s',
                    $code,
                    number_format($balance['debit'], 2),
                    number_format($balance['credit'], 2),
                    number_format($balance['balance'], 2),
                );
            }
        }

        if ($this->rejectionReasons !== []) {
            $lines[] = '';
            $lines[] = 'Motivos de rechazo:';
            foreach ($this->rejectionReasons as $reason => $count) {
                $lines[] = sprintf('    %-24s %d', $reason, $count);
            }
        }

        $lines[] = '';
        foreach ($this->reconciliation->blocking as $blocking) {
            $lines[] = 'BLOQUEO: '.$blocking;
        }
        foreach ($this->reconciliation->warnings as $warning) {
            $lines[] = 'AVISO: '.$warning;
        }

        $lines[] = '';
        $lines[] = $this->isOk()
            ? 'VEREDICTO: OK PARA CARGAR (todavia no hay carga al dominio en este sprint)'
            : 'VEREDICTO: BLOQUEADO - no se puede cargar hasta resolver lo de arriba';

        $lines[] = '';

        return implode(PHP_EOL, $lines);
    }

    /** Resumen de una linea para la tabla por archivo. */
    public static function fileRow(string $file, string $sha256, int $rows, int $accepted, int $rejected, array $reasons, array $issues = []): array
    {
        return [
            'file' => $file,
            'sha256' => $sha256,
            'rows' => $rows,
            'accepted' => $accepted,
            'rejected' => $rejected,
            'reasons' => $reasons,
            'issues' => $issues,
        ];
    }
}
