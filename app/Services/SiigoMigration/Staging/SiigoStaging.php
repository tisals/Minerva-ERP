<?php

namespace App\Services\SiigoMigration\Staging;

use App\Models\SiigoStagingRecord;
use App\Services\SiigoMigration\Normalize\CanonicalRecord;

/**
 * Area de staging: todo lo que se leyo de los archivos de Siigo pasa por aca
 * antes de tocar las tablas de dominio (ADD-SIIGO-001, S1).
 *
 * Dos estados:
 *  - `ok`: la fila se normalizo y paso la validacion; queda lista para cargar.
 *  - `rejected`: la fila no paso la validacion; queda con su motivo y el dato crudo (S5).
 */
final class SiigoStaging
{
    /** Registros aceptados de una entidad. */
    public function pushAccepted(
        int $companyId,
        ?int $runId,
        string $entity,
        string $sourceFile,
        int $sourceRow,
        CanonicalRecord $record,
        array $raw = [],
    ): void {
        SiigoStagingRecord::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'entity' => $entity,
            'run_id' => $runId,
            'source_file' => $sourceFile,
            'source_row' => $sourceRow,
            'natural_key' => $record->naturalKey,
            'status' => 'ok',
            'raw' => $raw,
            'normalized' => $record->data,
            'errors' => null,
        ]);
    }

    /** Fila descartada: queda con el motivo y el dato crudo para poder corregirla. */
    public function pushRejected(
        int $companyId,
        ?int $runId,
        string $entity,
        string $sourceFile,
        int $sourceRow,
        array $raw,
        array $errors,
    ): void {
        SiigoStagingRecord::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'entity' => $entity,
            'run_id' => $runId,
            'source_file' => $sourceFile,
            'source_row' => $sourceRow,
            'natural_key' => null,
            'status' => 'rejected',
            'raw' => $raw,
            'normalized' => null,
            'errors' => $errors,
        ]);
    }

    public function countAccepted(int $companyId, string $entity): int
    {
        return SiigoStagingRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->where('status', 'ok')
            ->count();
    }

    public function countRejected(int $companyId, string $entity): int
    {
        return SiigoStagingRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->where('status', 'rejected')
            ->count();
    }

    /** Motivos de rechazo agrupados, para el reporte de preflight. */
    public function rejectionReasons(int $companyId, string $entity): array
    {
        $rows = SiigoStagingRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->where('status', 'rejected')
            ->get(['errors']);

        $reasons = [];
        foreach ($rows as $row) {
            foreach ((array) $row->errors as $error) {
                $key = $error['rule'] ?? 'desconocido';
                $reasons[$key] = ($reasons[$key] ?? 0) + 1;
            }
        }

        ksort($reasons);

        return $reasons;
    }

    /** Registros aceptados de una entidad, para el calculo de la conciliacion. */
    public function accepted(int $companyId, string $entity): \Illuminate\Support\Collection
    {
        return SiigoStagingRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->where('status', 'ok')
            ->get(['normalized', 'natural_key', 'source_file', 'source_row']);
    }

    /** Borra el staging de una entidad (se usa antes de una corrida limpia). */
    public function purge(int $companyId, string $entity): int
    {
        return SiigoStagingRecord::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->delete();
    }
}
