<?php

namespace App\Services\SiigoMigration\Reconcile;

use App\Services\SiigoMigration\Staging\SiigoStaging;
use Illuminate\Support\Facades\DB;

/**
 * Conciliacion de la corrida de preflight (ADD-SIIGO-001, S3).
 *
 * Calcula, sobre lo que quedo en staging:
 *  - total debito y total credito, y su diferencia;
 *  - saldo por cuenta contable;
 *  - cobertura de terceros (lineas con identificacion y lineas que resolvieron tercero);
 *  - documentos distintos movimiento.
 *
 * El veredicto bloquea la carga si el libro no cuadra (debito != credito) o si
 * faltaron columnas requeridas. Las filas rechazadas NO bloquean: quedan
 * reportadas y el usuario decide.
 */
final class SiigoReconciler
{
    public function __construct(private SiigoStaging $staging) {}

    /**
     * @param  array<int, string>  $blockingExtra  condiciones del archivo (por ejemplo, columnas faltantes)
     */
    public function reconcile(int $companyId, string $entity = 'ledger', array $blockingExtra = []): ReconciliationReport
    {
        $rows = $this->staging->accepted($companyId, $entity);

        $debit = 0.0;
        $credit = 0.0;
        $balances = [];
        $withIdentification = 0;
        $withContact = 0;
        $documents = [];

        foreach ($rows as $row) {
            $data = (array) $row->normalized;

            $d = (float) ($data['debit'] ?? 0);
            $c = (float) ($data['credit'] ?? 0);
            $debit += $d;
            $credit += $c;

            $code = (string) ($data['account_code'] ?? '');
            if ($code !== '') {
                $balances[$code] ??= ['debit' => 0.0, 'credit' => 0.0, 'balance' => 0.0];
                $balances[$code]['debit'] += $d;
                $balances[$code]['credit'] += $c;
                $balances[$code]['balance'] = round($balances[$code]['debit'] - $balances[$code]['credit'], 2);
            }

            if (! empty($data['identification'])) {
                $withIdentification++;
            }

            $document = (string) ($data['document'] ?? '');
            if ($document !== '') {
                $documents[$document] = true;
            }
        }

        // La cobertura de tercero se mide contra los contactos que ya existen en la empresa:
        // el libro se importa sin terceros, asi que aca solo se puede medir el identificacion.
        $withContact = $this->resolveContacts($companyId, $rows);

        foreach ($balances as $code => $b) {
            $balances[$code]['debit'] = round($b['debit'], 2);
            $balances[$code]['credit'] = round($b['credit'], 2);
        }
        ksort($balances);

        $blocking = $blockingExtra;
        $warnings = [];

        $difference = round($debit - $credit, 2);
        if (abs($difference) >= 0.01) {
            $blocking[] = "El libro no cuadra: debito ".number_format($debit, 2).' vs credito '.number_format($credit, 2).' (diferencia '.number_format($difference, 2).').';
        }

        $rejected = $this->staging->countRejected($companyId, $entity);
        if ($rejected > 0) {
            $warnings[] = "{$rejected} fila(s) descartada(s): revisa el detalle antes de cargar.";
        }

        if ($rows->isEmpty()) {
            $warnings[] = 'No hay filas aceptadas en staging: nada que cargar.';
        }

        return new ReconciliationReport(
            rows: $rows->count(),
            debit: round($debit, 2),
            credit: round($credit, 2),
            balances: $balances,
            rowsWithIdentification: $withIdentification,
            rowsWithContact: $withContact,
            documents: array_keys($documents),
            blocking: $blocking,
            warnings: $warnings,
        );
    }

    /** Cuantas lineas cuyo identificacion ya existe como tercero en la empresa. */
    private function resolveContacts(int $companyId, $rows): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        $identifications = $rows->map(fn ($r) => (string) (((array) $r->normalized)['identification'] ?? ''))
            ->filter(fn ($v) => $v !== '')
            ->unique()
            ->values();

        if ($identifications->isEmpty()) {
            return 0;
        }

        $existentes = DB::table('contacts')
            ->where('company_id', $companyId)
            ->whereIn('identification', $identifications)
            ->pluck('identification')
            ->all();

        if ($existentes === []) {
            return 0;
        }

        return $rows->filter(fn ($r) => in_array((string) (((array) $r->normalized)['identification'] ?? ''), $existentes, true))->count();
    }
}
