<?php

namespace App\Console\Commands;

use App\Models\SiigoImportProfile;
use App\Models\SiigoImportRun;
use App\Models\SiigoStagingRecord;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Estado de la migracion desde Siigo: que hay en el directorio, que quedo en
 * staging, que hay cargado en el dominio y que falta (ADD-SIIGO-001, S9).
 *
 * No escribe nada.
 */
class SiigoMigrationStatus extends Command
{
    protected $signature = 'siigo:migration-status
        {--company= : id de la empresa (por defecto la primera)}
        {--dir= : carpeta con los exports (por defecto storage/app/siigo-exports)}';

    protected $description = 'Muestra el estado de la migracion desde Siigo: archivos, staging, dominio y faltantes';

    /** Entidad -> archivos esperados (los que produce el export de Siigo). */
    private const EXPECTED = [
        'ledger' => ['libro auxiliar (movimiento auxiliar de tercero por cuenta contable)'],
        'contacts' => ['config_cargos.json y el export de terceros'],
        'products' => ['productos exportados de Siigo'],
        'banks' => ['bancos_saldos.xlsx'],
        'employees' => ['nomina_empleados.xlsx'],
        'payroll' => ['nomina_nominas.json, nomina_documentos.json'],
        'supportDocuments' => ['compras_documento_soporte.json'],
        'supplierDebitNotes' => ['compras_nota_debito_nota_de_ajuste.json'],
        'radian' => ['radian_eventos.json'],
        'resolutions' => ['dian_resoluciones.json'],
        'costings' => ['costeo_mensual.json'],
        'fixedAssets' => ['activos_fijos.json'],
        'openingBalances' => ['saldos finales 2024 por cuenta'],
    ];

    public function handle(): int
    {
        $companyId = $this->option('company') ? (int) $this->option('company') : (\App\Models\Company::query()->value('id') ?? 0);
        if (! $companyId) {
            $this->error('No hay empresas en la base.');

            return self::FAILURE;
        }

        CurrentCompany::set($companyId);

        $dir = rtrim((string) ($this->option('dir') ?: storage_path('app/siigo-exports')), '/\\');
        $files = is_dir($dir) ? array_values(array_filter(scandir($dir) ?: [], fn ($f) => ! in_array($f, ['.', '..'], true) && is_file($dir.DIRECTORY_SEPARATOR.$f))) : [];

        $this->line('');
        $this->line('=== Estado de la migracion desde Siigo ===');
        $this->line("Empresa: {$companyId}");
        $this->line("Directorio de exports: {$dir} (".count($files).' archivo(s))');
        $this->line('');

        $this->line('Por entidad:');
        $this->line(sprintf('    %-20s %10s %10s %12s  %s', 'entidad', 'staging ok', 'rechazadas', 'en dominio', 'perfiles'));

        foreach (array_keys(self::EXPECTED) as $entity) {
            $accepted = SiigoStagingRecord::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('entity', $entity)->where('status', 'ok')->count();
            $rejected = SiigoStagingRecord::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('entity', $entity)->where('status', 'rejected')->count();
            $domain = $this->domainRows($entity);
            $profiles = SiigoImportProfile::withoutGlobalScopes()
                ->where('company_id', $companyId)->where('entity', $entity)->count();

            $this->line(sprintf('    %-20s %10d %10d %12d  %d', $entity, $accepted, $rejected, $domain, $profiles));
        }

        $this->line('');
        $this->line('Archivos esperados (guia de extraccion en docs/migracion-siigo.md):');
        foreach (self::EXPECTED as $entity => $expected) {
            foreach ((array) $expected as $file) {
                $this->line(sprintf('    %-20s %s', $entity, $file));
            }
        }

        $this->line('');
        $this->line('Archivos presentes en el directorio:');
        if ($files === []) {
            $this->warn('    (ninguno)');
        } else {
            foreach ($files as $file) {
                $this->line('    '.$file);
            }
        }

        $lastRun = SiigoImportRun::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->first();

        if ($lastRun) {
            $this->line('');
            $this->line(sprintf('Ultima corrida: #%d, entidad %s, modo %s, %s, terminada %s',
                $lastRun->id,
                $lastRun->entity,
                $lastRun->mode ?? 'apply',
                $lastRun->status,
                $lastRun->finished_at?->format('Y-m-d H:i') ?? 'sin terminar',
            ));

            $reconciliation = (array) $lastRun->reconciliation;
            if ($reconciliation !== []) {
                $this->line(sprintf('    veredicto: %s', $reconciliation['veredicto'] ?? 'desconocido'));
                $totals = (array) ($reconciliation['totales'] ?? []);
                if ($totals !== []) {
                    $this->line(sprintf('    filas %s, debito %s, credito %s, diferencia %s',
                        $totals['filas'] ?? 0,
                        $totals['debito'] ?? 0,
                        $totals['credito'] ?? 0,
                        $totals['diferencia'] ?? 0,
                    ));
                }
                foreach ((array) ($reconciliation['bloqueos'] ?? []) as $blocking) {
                    $this->line('    BLOQUEO: '.$blocking);
                }
            }
        } else {
            $this->line('');
            $this->warn('Todavia no se corrio ninguna migracion para esta empresa.');
        }

        $this->line('');

        return self::SUCCESS;
    }

    /** Cuantas filas hay en la tabla de dominio para la entidad. */
    private function domainRows(string $entity): int
    {
        return match ($entity) {
            'ledger' => DB::table('ledger_lines')->where('company_id', CurrentCompany::id())->count(),
            'contacts' => DB::table('contacts')->where('company_id', CurrentCompany::id())->count(),
            'products' => DB::table('products')->where('company_id', CurrentCompany::id())->count(),
            'employees' => DB::table('employees')->where('company_id', CurrentCompany::id())->count(),
            'banks' => DB::table('bank_accounts')->where('company_id', CurrentCompany::id())->count(),
            'supportDocuments' => DB::table('purchase_documents')->where('company_id', CurrentCompany::id())->where('type', 'DS')->count(),
            'supplierDebitNotes' => DB::table('purchase_documents')->where('company_id', CurrentCompany::id())->whereIn('type', ['ND', 'NA'])->count(),
            'radian' => DB::table('radian_events')->where('company_id', CurrentCompany::id())->count(),
            'payroll' => DB::table('payroll_runs')->where('company_id', CurrentCompany::id())->count(),
            'fixedAssets' => DB::table('fixed_assets')->where('company_id', CurrentCompany::id())->count(),
            default => 0,
        };
    }
}
