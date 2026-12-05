<?php

namespace Tests\Feature\SiigoMigration\Profile;

use App\Services\SiigoMigration\Profile\EntitySpec;
use App\Services\SiigoMigration\Profile\SiigoColumnProfile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Deteccion de la fila de encabezado y mapeo de columnas por alias.
 *
 * No toca la base: los fixtures se generan en el sistema de archivos temporal.
 */
class SiigoColumnProfileTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'siigo-profile-' . bin2hex(random_bytes(8));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->dir);

        parent::tearDown();
    }

    public function test_detecta_la_fila_de_encabezado_tras_las_filas_de_titulo(): void
    {
        $path = $this->workbook([
            ['Libro auxiliar de terceros', null, null, null, null],
            ['Generado por Siigo Nube', null, null, null, null],
            [null, null, null, null, null],
            ['Fecha', 'Codigo cuenta', 'Documento', 'Debito', 'Credito'],
            ['01-01-2025', '1105', 'FE-1', 1000, 0],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(4, $profile->headerRow);
        $this->assertSame(
            [0 => 'date', 1 => 'account_code', 2 => 'document', 3 => 'debit', 4 => 'credit'],
            $profile->map
        );
        $this->assertSame([], $profile->unmapped);
        $this->assertSame([], $profile->missing);
        $this->assertTrue($profile->isUsable());
    }

    public function test_el_orden_de_las_columnas_no_cambia_el_dato_canonico(): void
    {
        $spec = EntitySpec::ledger();

        $ordenado = [
            ['Fecha', 'Codigo cuenta', 'Documento', 'Debito', 'Credito'],
            ['01-01-2025', '1105', 'FE-1', 1000, 0],
        ];
        $reordenado = [
            ['Credito', 'Documento', 'Debito', 'Codigo cuenta', 'Fecha'],
            [0, 'FE-1', 1000, '1105', '01-01-2025'],
        ];

        $perfil = (new SiigoColumnProfile)->detect($this->workbook($ordenado), $spec);
        $perfilReordenado = (new SiigoColumnProfile)->detect($this->workbook($reordenado), $spec);

        $this->assertSame(
            [
                'account_code' => '1105',
                'credit' => '0',
                'date' => '01-01-2025',
                'debit' => '1000',
                'document' => 'FE-1',
            ],
            $this->canonico($ordenado[1], $perfil->map)
        );
        $this->assertSame(
            $this->canonico($ordenado[1], $perfil->map),
            $this->canonico($reordenado[1], $perfilReordenado->map)
        );
    }

    public function test_una_columna_desconocida_queda_en_unmapped(): void
    {
        $path = $this->workbook([
            ['Fecha', 'Codigo cuenta', 'Documento', 'Debito', 'Credito', 'Observacion'],
            ['01-01-2025', '1105', 'FE-1', 1000, 0, 'algo'],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(['Observacion'], $profile->unmapped);
        $this->assertSame([], $profile->missing);
        $this->assertTrue($profile->isUsable());
    }

    public function test_los_canonicos_requeridos_ausentes_quedan_en_missing(): void
    {
        $path = $this->workbook([
            ['Fecha', 'Documento', 'Observacion'],
            ['01-01-2025', 'FE-1', 'algo'],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame([0 => 'date', 1 => 'document'], $profile->map);
        $this->assertSame(['Observacion'], $profile->unmapped);
        $this->assertSame(['account_code', 'debit', 'credit'], $profile->missing);
        $this->assertFalse($profile->isUsable());
    }

    public function test_sin_fila_de_encabezado_utilizable_el_perfil_no_es_usable(): void
    {
        $path = $this->workbook([
            ['Informe generado por Siigo Nube', null, null],
            ['Columna A', 'Columna B', null],
            ['dato1', 'dato2', null],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(0, $profile->headerRow);
        $this->assertSame([], $profile->map);
        $this->assertContains('Columna A', $profile->unmapped);
        $this->assertContains('Columna B', $profile->unmapped);
        $this->assertSame(
            ['date', 'account_code', 'document', 'debit', 'credit'],
            $profile->missing
        );
        $this->assertFalse($profile->isUsable());
    }

    public function test_dos_columnas_al_mismo_canonico_gana_la_primera(): void
    {
        $path = $this->workbook([
            ['Fecha', 'Codigo cuenta', 'Documento', 'Debito', 'Valor debito', 'Credito'],
            ['01-01-2025', '1105', 'FE-1', 1000, 0, 0],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(
            [0 => 'date', 1 => 'account_code', 2 => 'document', 3 => 'debit', 5 => 'credit'],
            $profile->map
        );
        $this->assertSame(['Valor debito'], $profile->unmapped);
        $this->assertSame([], $profile->missing);
        $this->assertTrue($profile->isUsable());
    }

    public function test_mapea_por_alias_y_no_por_posicion(): void
    {
        $path = $this->workbook([
            ['Credito', 'Fecha de movimiento', 'Valor debito', 'Codigo de cuenta', 'Numero de documento'],
            [0, '01-01-2025', 1000, '1105', 'FE-1'],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(1, $profile->headerRow);
        $this->assertSame(
            [0 => 'credit', 1 => 'date', 2 => 'debit', 3 => 'account_code', 4 => 'document'],
            $profile->map
        );
        $this->assertSame([], $profile->unmapped);
        $this->assertSame([], $profile->missing);
        $this->assertTrue($profile->isUsable());
    }

    public function test_reconoce_los_encabezados_acentuados_del_export_de_siigo(): void
    {
        // Asi viene el archivo del portal: con tildes y con un titulo arriba.
        $path = $this->workbook([
            ['Movimiento auxiliar de tercero por cuenta contable', null, null, null, null, null, null, null],
            ['Fecha', 'Identificación', 'Tercero', 'Código cuenta', 'Nombre cuenta', 'Documento', 'Debito', 'Credito'],
            ['01-03-2025', '900123456', 'Proveedor Uno', '413510', 'Ventas', 'FV-001', '100.000,00', '0'],
        ]);

        $profile = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(2, $profile->headerRow);
        $this->assertSame(
            [
                0 => 'date',
                1 => 'identification',
                2 => 'contact_name',
                3 => 'account_code',
                4 => 'account_name',
                5 => 'document',
                6 => 'debit',
                7 => 'credit',
            ],
            $profile->map
        );
        $this->assertSame([], $profile->unmapped);
        $this->assertSame([], $profile->missing);
        $this->assertTrue($profile->isUsable());
    }

    /**
     * Extrae el registro canonico de una fila usando el mapa del perfil.
     *
     * @param  array<int, mixed>  $row
     * @param  array<int, string>  $map
     * @return array<string, string>
     */
    private function canonico(array $row, array $map): array
    {
        $out = [];

        foreach ($map as $column => $canonical) {
            $value = $row[$column] ?? null;
            $out[$canonical] = $value === null ? '' : (string) $value;
        }

        ksort($out);

        return $out;
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function workbook(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);

        $path = $this->dir . DIRECTORY_SEPARATOR . 'archivo-' . bin2hex(random_bytes(4)) . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    /**
     * El export de Siigo tambien puede venir en csv (el importador viejo lo
     * aceptaba): el perfil tiene que detectarlo igual que un xlsx.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function csv(array $rows): string
    {
        $path = $this->dir . DIRECTORY_SEPARATOR . 'archivo-' . bin2hex(random_bytes(4)) . '.csv';

        $contenido = '';
        foreach ($rows as $fila) {
            $contenido .= implode(';', array_map(fn ($v) => (string) $v, $fila))."\n";
        }

        file_put_contents($path, $contenido);

        return $path;
    }

    public function test_detecta_el_encabezado_tambien_en_un_csv(): void
    {
        $path = $this->csv([
            ['Movimiento auxiliar de tercero por cuenta contable'],
            ['Fecha', 'Identificación', 'Tercero', 'Código cuenta', 'Nombre cuenta', 'Documento', 'Debito', 'Credito'],
            ['01-03-2025', '900123456', 'Proveedor Uno', '413510', 'Ventas', 'FV-001', '100.000,00', '0'],
        ]);

        $perfil = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertSame(2, $perfil->headerRow, 'El encabezado del csv esta en la fila 2.');
        $this->assertTrue($perfil->isUsable());
        $this->assertSame('date', $perfil->map[0] ?? null);
        $this->assertSame('account_code', $perfil->map[3] ?? null);
        $this->assertSame('credit', $perfil->map[7] ?? null);
    }

    public function test_un_csv_sin_encabezado_utilizable_no_es_usable(): void
    {
        $path = $this->csv([
            ['Movimiento auxiliar de tercero por cuenta contable'],
            ['algo', 'sin', 'cabecera', 'reconocible'],
        ]);

        $perfil = (new SiigoColumnProfile)->detect($path, EntitySpec::ledger());

        $this->assertFalse($perfil->isUsable());
        $this->assertSame(0, $perfil->headerRow);
        $this->assertNotEmpty($perfil->missing);
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
