<?php

namespace Tests\Feature\SiigoMigration;

use App\Models\SiigoImportRun;
use App\Models\SiigoStagingRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Contrato end-to-end del preflight de migracion (S1, S2, S3, S5, S7, S8).
 *
 * El archivo es sintetico: se genera en el propio test con PhpSpreadsheet, con
 * el formato de columnas que el export de Siigo tendria (incluido un titulo
 * decorativo antes del encabezado y una fila invalida).
 */
class SiigoMigrateDryRunTest extends MigrationTestCase
{
    private string $dir;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/siigo-migracion-'.uniqid();
        mkdir($this->dir, 0777, true);

        // `CurrentCompany::$override` es estatico y filtra entre tests: si un
        // test anterior dejo una empresa fijada, el audit log de esta fixture
        // apuntaria a una empresa que ya no existe (FK).
        \App\Support\CurrentCompany::set(null);

        // La base de pruebas no viene sembrada: la migracion necesita una
        // empresa (FK de siigo_import_runs). Se crea sin audit log por lo mismo.
        \App\Models\AuditLog::$enabled = false;
        $this->companyId = (int) \App\Models\Company::query()->create([
            'person_type' => 'juridica',
            'identification_type' => '31',
            'nit' => '900'.uniqid(),
            'business_name' => 'Empresa de prueba',
            'tax_regime' => '48',
        ])->id;
        \App\Models\AuditLog::$enabled = true;

        \App\Support\CurrentCompany::set($this->companyId);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    public function test_el_preflight_normaliza_calcula_la_conciliacion_y_no_toca_el_dominio(): void
    {
        $this->writeLedger();

        $before = [
            'ledger_lines' => DB::table('ledger_lines')->count(),
            'accounts' => DB::table('accounts')->count(),
            'contacts' => DB::table('contacts')->count(),
            'sales_documents' => DB::table('sales_documents')->count(),
        ];

        $this->artisan('siigo:migrate', [
            '--company' => $this->companyId,
            '--dir' => $this->dir,
            '--dry-run' => true,
        ])->assertExitCode(0);

        // Nada del dominio cambio.
        $this->assertSame($before['ledger_lines'], DB::table('ledger_lines')->count(), 'El preflight no puede escribir en ledger_lines.');
        $this->assertSame($before['accounts'], DB::table('accounts')->count(), 'El preflight no puede escribir en accounts.');
        $this->assertSame($before['contacts'], DB::table('contacts')->count(), 'El preflight no puede escribir en contacts.');
        $this->assertSame($before['sales_documents'], DB::table('sales_documents')->count(), 'El preflight no puede escribir en documentos.');

        // Pero si escribio en staging.
        $accepted = SiigoStagingRecord::withoutGlobalScopes()->where('entity', 'ledger')->where('status', 'ok')->count();
        $rejected = SiigoStagingRecord::withoutGlobalScopes()->where('entity', 'ledger')->where('status', 'rejected')->count();

        $this->assertSame(4, $accepted, 'Las 4 filas validas deben quedar en staging.');
        $this->assertSame(1, $rejected, 'La fila con fecha invalida debe quedar rechazada.');

        // Y la fila rechazada tiene motivo y dato crudo (S5).
        $error = SiigoStagingRecord::withoutGlobalScopes()->where('status', 'rejected')->first();
        $this->assertNotNull($error);
        $this->assertNotEmpty($error->errors);
        $this->assertSame('fecha_invalida', $error->errors[0]['message'] ?? null);
        $this->assertSame('date', $error->errors[0]['rule'] ?? null);

        // La conciliacion quedo guardada con el veredicto (S3).
        $run = SiigoImportRun::withoutGlobalScopes()->where('entity', 'ledger')->orderByDesc('id')->first();
        $this->assertNotNull($run);
        $this->assertSame('dry_run', $run->mode);
        $reconciliation = (array) $run->reconciliation;
        $this->assertSame('ok', $reconciliation['veredicto'] ?? null);
        $this->assertSame(600000.0, (float) ($reconciliation['totales']['debito'] ?? 0));
        $this->assertSame(600000.0, (float) ($reconciliation['totales']['credito'] ?? 0));
        $this->assertSame(0.0, (float) ($reconciliation['totales']['diferencia'] ?? -1));
    }

    public function test_un_libro_descuadrado_bloquea_la_carga(): void
    {
        $this->writeLedger(descuadrado: true);

        $this->artisan('siigo:migrate', [
            '--company' => $this->companyId,
            '--dir' => $this->dir,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $run = SiigoImportRun::withoutGlobalScopes()->where('entity', 'ledger')->orderByDesc('id')->first();
        $reconciliation = (array) $run->reconciliation;

        $this->assertSame('bloqueado', $reconciliation['veredicto'] ?? null);
        $this->assertNotEmpty($reconciliation['bloqueos'] ?? []);
    }

    public function test_apply_todavia_no_escribe_nada(): void
    {
        $this->writeLedger();

        $before = DB::table('ledger_lines')->count();

        $this->artisan('siigo:migrate', [
            '--company' => $this->companyId,
            '--dir' => $this->dir,
            '--apply' => true,
        ])->assertExitCode(1);

        $this->assertSame($before, DB::table('ledger_lines')->count());
    }

    public function test_sin_company_no_hace_nada(): void
    {
        $this->artisan('siigo:migrate', ['--dir' => $this->dir, '--dry-run' => true])->assertExitCode(1);

        $this->assertSame(0, SiigoStagingRecord::withoutGlobalScopes()->count());
    }

    public function test_el_estado_muestra_lo_cargado_y_lo_que_falta(): void
    {
        $this->writeLedger();

        $this->artisan('siigo:migrate', [
            '--company' => $this->companyId,
            '--dir' => $this->dir,
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->artisan('siigo:migration-status', ['--company' => $this->companyId, '--dir' => $this->dir])
            ->assertExitCode(0)
            ->expectsOutputToContain('Estado de la migracion');
    }

    /**
     * Libro auxiliar sintetico: titulo decorativo, encabezado, 3 filas validas
     * y 1 fila con fecha invalida. Con $descuadrado el credito no cuadra.
     */
    private function writeLedger(bool $descuadrado = false): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', 'Movimiento auxiliar de tercero por cuenta contable');
        $sheet->fromArray(
            ['Fecha', 'Identificación', 'Tercero', 'Código cuenta', 'Nombre cuenta', 'Documento', 'Debito', 'Credito'],
            null,
            'A2',
        );

        $rows = [
            ['01-03-2025', '900123456', 'Proveedor Uno', '413510', 'Ventas', 'FV-001', '100.000,00', '0'],
            ['05-03-2025', '900123456', 'Proveedor Uno', '111005', 'Caja', 'FV-001', '0', '100.000,00'],
            ['10-03-2025', '800987654', 'Cliente Dos', '413510', 'Ventas', 'FV-002', '500.000,00', '0'],
            ['10-03-2025', '800987654', 'Cliente Dos', '111005', 'Caja', 'FV-002', '0', '500.000,00'],
        ];

        if ($descuadrado) {
            $rows[3][7] = '400.000,00';
        }

        $sheet->fromArray($rows, null, 'A3');

        // Fila con fecha invalida: debe quedar rechazada.
        $sheet->fromArray(
            ['sin-fecha', '900123456', 'Proveedor Uno', '413510', 'Ventas', 'FV-003', '10.000,00', '0'],
            null,
            'A7',
        );

        $writer = new Xlsx($spreadsheet);
        $writer->save($this->dir.'/libro_auxiliar.xlsx');
        $spreadsheet->disconnectWorksheets();
    }
}
