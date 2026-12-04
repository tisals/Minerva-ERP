<?php

namespace Tests\Feature\SiigoMigration;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Base de los tests de la migracion desde Siigo.
 *
 * `RefreshDatabase` paga un `migrate:fresh` completo (~16 min en Docker Desktop)
 * y eso hace la iteracion inutil. Como las tablas de migracion son nuevas y
 * no dependen de las migraciones con SQL solo-MySQL (DATE_FORMAT), se.ensurean
 * aqui de forma puntual y se trabaja con `DatabaseTransactions`: cada test
 * escribe, verifica y la transaccion se revierte.
 *
 * El tripwire de la base descartable de `Tests\TestCase` sigue aplicando.
 */
abstract class MigrationTestCase extends TestCase
{
    use DatabaseTransactions;

    /** Migraciones que el Sprint 0 necesita en la base de pruebas. */
    private const MIGRATIONS = [
        'database/migrations/2026_12_04_100001_create_siigo_migration_staging_tables.php',
        'database/migrations/2026_12_04_100002_add_migration_traceability_to_ledger_lines.php',
    ];

    /** Tablas que esta familia de tests necesita. */
    protected const REQUIRED_TABLES = [
        'siigo_import_profiles',
        'siigo_staging_records',
        'siigo_import_runs',
        'ledger_lines',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $missing = array_values(array_filter(self::REQUIRED_TABLES, fn (string $t) => ! Schema::hasTable($t)));

        if ($missing) {
            foreach (self::MIGRATIONS as $path) {
                Artisan::call('migrate', ['--path' => base_path($path), '--force' => true]);
            }
        }

        foreach (self::REQUIRED_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Falta la tabla {$table} en la base de pruebas.");
        }
    }
}
