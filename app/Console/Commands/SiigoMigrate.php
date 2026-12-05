<?php

namespace App\Console\Commands;

use App\Models\SiigoImportRun;
use App\Services\SiigoMigration\Capture\SiigoCapture;
use App\Services\SiigoMigration\Normalize\TabularNormalizer;
use App\Services\SiigoMigration\Profile\EntitySpec;
use App\Services\SiigoMigration\Profile\SiigoColumnProfile;
use App\Services\SiigoMigration\Reconcile\SiigoReconciler;
use App\Services\SiigoMigration\Report\SiigoMigrationReport;
use App\Services\SiigoMigration\Staging\SiigoStaging;
use App\Services\SiigoMigration\Support\Csv;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Migracion desde Siigo Nube sin API (ADD-SIIGO-001).
 *
 * Sprint 0: solo preflight. El comando lee los exports, detecta el perfil de
 * columnas, normaliza y valida cada fila contra staging y produce la
 * conciliacion. NO escribe en las tablas de dominio.
 */
class SiigoMigrate extends Command
{
    protected $signature = 'siigo:migrate
        {--company= : id de la empresa (obligatorio)}
        {--dir= : carpeta con los exports (por defecto storage/app/siigo-exports)}
        {--entity=ledger : entidad a procesar (ledger)}
        {--dry-run : solo analiza y reporta (unico modo disponible en el Sprint 0)}
        {--apply : carga al dominio (llega en el Sprint 1)}
        {--allow-target : trabajar sobre una base que no sea la descartable}';

    protected $description = 'Preflight de la migracion desde Siigo: lee los exports, los valida y concilia. No carga al dominio todavia';

    /** Entidad -> patrones de nombre de archivo que le corresponden. */
    private const FILES = [
        'ledger' => ['auxiliar'],
    ];

    public function handle(): int
    {
        $companyId = $this->option('company');
        if (! $companyId) {
            $this->error('Falta --company: la migracion necesita saber a que empresa cargar.');
            $this->line('  Uso: php artisan siigo:migrate --company=1 [--dir=...] [--allow-target]');

            return self::FAILURE;
        }

        $database = $this->databaseName();
        if (! $this->targetAllowed($database)) {
            $this->error("La base '{$database}' no es descartable. Si es intencional, repeti con --allow-target.");
            $this->line('  Esto evita que una migracion escriba sobre la base de trabajo por error.');

            return self::FAILURE;
        }

        if ($this->option('apply')) {
            $this->error('La carga al dominio todavia no esta implementada: llega en el Sprint 1.');
            $this->line('  Por ahora solo hay preflight: siigo:migrate --company='.$companyId.' --dry-run');

            return self::FAILURE;
        }

        $entity = (string) $this->option('entity');
        $spec = $this->specFor($entity);
        if (! $spec) {
            $this->error("Entidad desconocida: {$entity}. Disponibles: ".implode(', ', array_keys(self::FILES)));

            return self::FAILURE;
        }

        CurrentCompany::set((int) $companyId);

        $dir = rtrim((string) ($this->option('dir') ?: storage_path('app/siigo-exports')), '/\\');
        $capture = new SiigoCapture($dir);
        $files = $capture->scan();

        $this->line("Archivos en {$dir}: ".count($files));
        if ($files === []) {
            $this->warn('No hay archivos. Descarga los exports de Siigo a esa carpeta o usa --dir.');

            return self::SUCCESS;
        }

        $run = SiigoImportRun::withoutGlobalScopes()->create([
            'company_id' => (int) $companyId,
            'entity' => $entity,
            'status' => 'running',
            'mode' => 'dry_run',
            'params' => ['dir' => $dir, 'allow_target' => (bool) $this->option('allow-target'), 'base' => $database],
            'started_at' => now(),
        ]);

        $staging = new SiigoStaging();
        $staging->purge((int) $companyId, $entity);

        $profile = new SiigoColumnProfile();
        $normalizer = new TabularNormalizer($spec, new \App\Services\SiigoMigration\Validate\SiigoRowValidator($spec));

        $reportFiles = [];
        $manifest = [];
        $blocking = [];

        foreach ($files as $file) {
            if (! $this->belongsToEntity($file->name, $entity)) {
                continue;
            }

            $manifest[] = ['file' => $file->name, 'sha256' => $file->sha256, 'entity' => $entity, 'rows' => 0];

            $columnProfile = $profile->detect($file->path, $spec);
            $issues = [];

            if (! $columnProfile->isUsable()) {
                foreach ($columnProfile->missing as $missing) {
                    $issues[] = "falta la columna requerida '{$missing}'";
                }
                if ($columnProfile->unmapped !== []) {
                    $issues[] = 'columnas no reconocidas: '.implode(', ', array_slice($columnProfile->unmapped, 0, 8));
                }
                $blocking[] = "{$file->name}: ".implode('; ', $issues);
                $reportFiles[] = SiigoMigrationReport::fileRow($file->name, $file->sha256, 0, 0, 0, [], $issues);
                $this->warn("{$file->name}: perfil no utilizable.");

                continue;
            }

            foreach ($columnProfile->unmapped as $unmapped) {
                $issues[] = "columna no reconocida: {$unmapped}";
            }

            [$rows, $accepted, $rejected, $reasons] = $this->ingest($file->path, $file->name, $entity, $columnProfile, $normalizer, $staging, (int) $companyId, (int) $run->id);

            $reportFiles[] = SiigoMigrationReport::fileRow($file->name, $file->sha256, $rows, $accepted, $rejected, $reasons, $issues);
            $manifest[count($manifest) - 1]['rows'] = $rows;

            $this->line(sprintf('  %s: %d leidas, %d aceptadas, %d descartadas', $file->name, $rows, $accepted, $rejected));
        }

        if ($reportFiles === []) {
            $this->warn("No se encontro ningun archivo para la entidad '{$entity}'.");
            $this->line('  Patrones esperados: '.implode(', ', self::FILES[$entity]).' (xlsx o csv)');

            $run->update(['status' => 'done', 'finished_at' => now(), 'message' => 'sin archivos para la entidad']);

            return self::SUCCESS;
        }

        $reconciliation = (new SiigoReconciler($staging))->reconcile((int) $companyId, $entity, $blocking);

        $report = new SiigoMigrationReport(
            entity: $entity,
            files: $reportFiles,
            reconciliation: $reconciliation,
            totalRejected: $staging->countRejected((int) $companyId, $entity),
            rejectionReasons: $staging->rejectionReasons((int) $companyId, $entity),
            allowTarget: (bool) $this->option('allow-target'),
            database: $database,
        );

        $this->line($report->toConsole());

        $run->update([
            'status' => 'done',
            'finished_at' => now(),
            'manifest' => $manifest,
            'reconciliation' => $report->toArray(),
            'fetched' => $reconciliation->rows,
            'failed' => $report->toArray()['totales']['descartadas'],
        ]);

        return self::SUCCESS;
    }

    /**
     * Lee el archivo, normaliza fila por fila y deja el resultado en staging.
     *
     * Las filas anteriores al encabezado (titulos decorativos) y la propia fila
     * de encabezado NO son datos: se descartan. El numero de fila que queda
     * registrado es el del archivo original, no el del recorte.
     *
     * @return array{0:int,1:int,2:int,3:array<string,int>} filas, aceptadas, descartadas, motivos
     */
    private function ingest(string $path, string $name, string $entity, $profile, $normalizer, SiigoStaging $staging, int $companyId, int $runId): array
    {
        $all = $this->readRows($path);
        $encabezado = max(1, (int) $profile->headerRow);
        $rows = array_slice($all, $encabezado);

        $accepted = 0;
        $rejected = 0;
        $reasons = [];

        foreach ($rows as $index => $raw) {
            if ($this->isEmptyRow($raw)) {
                continue;
            }

            $numeroFila = $encabezado + $index + 1;
            $record = $normalizer->normalize($raw, $profile);

            if ($record->isValid()) {
                $staging->pushAccepted($companyId, $runId, $entity, $name, $numeroFila, $record, $this->safeRaw($raw));
                $accepted++;

                continue;
            }

            $staging->pushRejected($companyId, $runId, $entity, $name, $numeroFila, $this->safeRaw($raw), $record->errors);
            $rejected++;
            foreach ($record->errors as $error) {
                $rule = $error['rule'] ?? 'desconocido';
                $reasons[$rule] = ($reasons[$rule] ?? 0) + 1;
            }
        }

        ksort($reasons);

        return [count($rows), $accepted, $rejected, $reasons];
    }

    /** Filas de la primera hoja de un xlsx o de un csv. */
    private function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return Csv::rows($path);
        }

        return \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);
    }

    private function isEmptyRow(array $raw): bool
    {
        foreach ($raw as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /** El dato crudo se guarda, pero solo si es serializable a JSON. */
    private function safeRaw(array $raw): array
    {
        $safe = [];
        foreach ($raw as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    private function belongsToEntity(string $name, string $entity): bool
    {
        $needle = strtolower($name);
        foreach (self::FILES[$entity] as $pattern) {
            if (str_contains($needle, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function specFor(string $entity): ?EntitySpec
    {
        return match ($entity) {
            'ledger' => EntitySpec::ledger(),
            default => null,
        };
    }

    private function databaseName(): string
    {
        $connection = (string) config('database.default');

        return (string) config("database.connections.{$connection}.database");
    }

    /** La migracion solo corre sobre una base descartable, salvo que se confirme explicitamente. */
    private function targetAllowed(string $database): bool
    {
        if ($this->option('allow-target')) {
            return true;
        }

        $connection = (string) config('database.default');

        return ($connection === 'sqlite' && $database === ':memory:')
            || preg_match('/_test$/', $database) === 1;
    }
}
