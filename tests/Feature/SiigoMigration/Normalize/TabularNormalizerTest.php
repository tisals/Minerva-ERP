<?php

namespace Tests\Feature\SiigoMigration\Normalize;

use App\Services\SiigoMigration\Normalize\CanonicalRecord;
use App\Services\SiigoMigration\Normalize\TabularNormalizer;
use App\Services\SiigoMigration\Profile\ColumnProfile;
use App\Services\SiigoMigration\Profile\EntitySpec;
use App\Services\SiigoMigration\Validate\SiigoRowValidator;
use Tests\TestCase;

/**
 * Normalizacion de una fila tabular (xlsx/csv) a registro canonico.
 *
 * La fila cruda viene indexada por posicion de hoja (como la devuelve
 * `toArray()` de PhpSpreadsheet) y el perfil dice que columna canonica hay en
 * cada posicion. El normalizador resuelve los nombres, convierte los valores
 * al tipo de la columna y arma la clave natural.
 */
class TabularNormalizerTest extends TestCase
{
    private function normalizer(?EntitySpec $spec = null): TabularNormalizer
    {
        $spec ??= EntitySpec::ledger();

        return new TabularNormalizer($spec, new SiigoRowValidator($spec));
    }

    /**
     * Arma un perfil de columnas.
     *
     * @param  array<int, string>  $map  indice_hoja (base 0) => canonico
     */
    private function profile(array $map, int $headerRow = 1, array $unmapped = [], array $missing = []): ColumnProfile
    {
        return new ColumnProfile(
            headerRow: $headerRow,
            map: $map,
            unmapped: $unmapped,
            missing: $missing,
        );
    }

    /** Mapa del libro auxiliar con las columnas en el orden de la hoja. */
    private function mapaEnOrden(): array
    {
        return [
            0 => 'date',
            1 => 'account_code',
            2 => 'account_name',
            3 => 'document',
            4 => 'identification',
            5 => 'branch',
            6 => 'contact_name',
            7 => 'debit',
            8 => 'credit',
        ];
    }

    public function test_normaliza_una_fila_con_columnas_reordenadas(): void
    {
        // La hoja viene en otro orden que el canonico: el perfil manda.
        $mapa = [
            0 => 'credit',
            1 => 'debit',
            2 => 'date',
            3 => 'account_code',
            4 => 'document',
            5 => 'identification',
            6 => 'branch',
            7 => 'contact_name',
            8 => 'account_name',
        ];

        $fila = ['2.000,00', '1.000,00', '15-03-2025', '1105', 'FV-001', '900123456', '01', 'ACME SAS', 'Caja'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertTrue($record->isValid());
        $this->assertSame([], $record->errors);

        // El registro esta indexado por nombre canonico, no por posicion.
        $this->assertArrayHasKey('account_code', $record->data);
        $this->assertArrayNotHasKey(3, $record->data);

        $this->assertSame('2025-03-15', $record->data['date']);
        $this->assertSame('1105', $record->data['account_code']);
        $this->assertSame('Caja', $record->data['account_name']);
        $this->assertSame('FV-001', $record->data['document']);
        $this->assertSame('900123456', $record->data['identification']);
        $this->assertSame('01', $record->data['branch']);
        $this->assertSame('ACME SAS', $record->data['contact_name']);
        $this->assertEquals(1000.0, $record->data['debit']);
        $this->assertEquals(2000.0, $record->data['credit']);
    }

    public function test_el_orden_de_las_columnas_no_cambia_el_resultado(): void
    {
        $fila = ['15-03-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '1.000,00', '0'];

        $enOrden = $this->normalizer()->normalize($fila, $this->profile($this->mapaEnOrden()));

        // La misma informacion con las columnas al reves: el perfil declara que
        // columna canonica hay en cada posicion, asi que el resultado no cambia.
        $mapaAlReves = array_combine(
            range(0, count($this->mapaEnOrden()) - 1),
            array_reverse(array_values($this->mapaEnOrden()))
        );

        $reordenado = $this->normalizer()->normalize(
            array_reverse($fila),
            $this->profile($mapaAlReves)
        );

        $this->assertSame($enOrden->data, $reordenado->data);
        $this->assertSame($enOrden->naturalKey, $reordenado->naturalKey);
    }

    public function test_normaliza_los_numeros_en_formato_colombiano(): void
    {
        $mapa = $this->mapaEnOrden();

        $fila = ['15-03-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '1.234,56', '1,5'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertEquals(1234.56, $record->data['debit']);
        $this->assertEquals(1.5, $record->data['credit']);
    }

    public function test_normaliza_numeros_con_miles_de_miles(): void
    {
        $mapa = $this->mapaEnOrden();

        $fila = ['15-03-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '1.234.567,89', '0'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertEquals(1234567.89, $record->data['debit']);
        $this->assertEquals(0.0, $record->data['credit']);
    }

    public function test_normaliza_la_fecha_de_d_m_y_a_y_m_d(): void
    {
        $record = $this->normalizer()->normalize(
            ['31-12-2024', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '0', '0'],
            $this->profile($this->mapaEnOrden())
        );

        $this->assertSame('2024-12-31', $record->data['date']);
    }

    public function test_una_fecha_que_no_parsea_se_conserva_y_se_reporta(): void
    {
        $record = $this->normalizer()->normalize(
            ['31-02-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '0', '0'],
            $this->profile($this->mapaEnOrden())
        );

        $this->assertSame('31-02-2025', $record->data['date']);
        $this->assertFalse($record->isValid());
        $this->assertSame('fecha_invalida', $record->errors[0]['message']);
        $this->assertSame('date', $record->errors[0]['field']);
    }

    public function test_una_fecha_ya_en_formato_canonico_se_conserva_y_es_valida(): void
    {
        $record = $this->normalizer()->normalize(
            ['2025-03-15', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '0', '0'],
            $this->profile($this->mapaEnOrden())
        );

        $this->assertSame('2025-03-15', $record->data['date']);
        $this->assertTrue($record->isValid());
    }

    public function test_una_columna_requerida_ausente_produce_campo_requerido(): void
    {
        // La hoja no trae la columna 'document': el perfil no la mapea.
        $mapa = [
            0 => 'date',
            1 => 'account_code',
            2 => 'account_name',
            3 => 'identification',
            4 => 'branch',
            5 => 'contact_name',
            6 => 'debit',
            7 => 'credit',
        ];

        $fila = ['15-03-2025', '1105', 'Caja', '900123456', '01', 'ACME SAS', '1.000,00', '0'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertFalse($record->isValid());
        $this->assertCount(1, $record->errors);
        $this->assertSame('document', $record->errors[0]['field']);
        $this->assertSame('required', $record->errors[0]['rule']);
        $this->assertSame('campo_requerido', $record->errors[0]['message']);
        $this->assertNull($record->data['document']);
    }

    public function test_la_clave_natural_se_compone_con_los_canonicos_de_la_spec(): void
    {
        $record = $this->normalizer()->normalize(
            ['15-03-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '1.000,00', '0'],
            $this->profile($this->mapaEnOrden())
        );

        // date | account_code | document | identification | branch
        $this->assertSame('2025-03-15|1105|FV-001|900123456|01', $record->naturalKey);
    }

    public function test_la_clave_natural_es_null_si_falta_un_componente(): void
    {
        // 'identification' no aparece en la hoja: la clave no se puede armar.
        $mapa = [
            0 => 'date',
            1 => 'account_code',
            2 => 'account_name',
            3 => 'document',
            4 => 'branch',
            5 => 'contact_name',
            6 => 'debit',
            7 => 'credit',
        ];

        $fila = ['15-03-2025', '1105', 'Caja', 'FV-001', '01', 'ACME SAS', '1.000,00', '0'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertNull($record->naturalKey);
        $this->assertNull($record->data['identification']);
        // 'identification' no es requerido: la fila sigue siendo valida.
        $this->assertTrue($record->isValid());
    }

    public function test_una_fila_vacia_produce_el_error_fila_vacia(): void
    {
        $record = $this->normalizer()->normalize(
            ['', null, '   '],
            $this->profile($this->mapaEnOrden())
        );

        $this->assertFalse($record->isValid());
        $this->assertCount(1, $record->errors);
        $this->assertSame('fila_vacia', $record->errors[0]['rule']);
        $this->assertSame('fila_vacia', $record->errors[0]['message']);
        $this->assertNull($record->naturalKey);
        $this->assertSame([], $record->data);
    }

    public function test_una_fila_sin_celdas_es_vacia(): void
    {
        $record = $this->normalizer()->normalize([], $this->profile($this->mapaEnOrden()));

        $this->assertFalse($record->isValid());
        $this->assertSame('fila_vacia', $record->errors[0]['rule']);
    }

    public function test_las_columnas_sin_mapear_se_ignoran(): void
    {
        $mapa = $this->mapaEnOrden();

        $fila = ['15-03-2025', '1105', 'Caja', 'FV-001', '900123456', '01', 'ACME SAS', '1.000,00', '0', 'columna sin mapear'];

        $record = $this->normalizer()->normalize($fila, $this->profile($mapa));

        $this->assertTrue($record->isValid());
        $this->assertCount(9, $record->data);
    }

    public function test_canonical_record_es_valido_sin_errores(): void
    {
        $record = new CanonicalRecord(['account_code' => '1105'], '1105');

        $this->assertTrue($record->isValid());
        $this->assertSame([], $record->errors);

        $conErrores = new CanonicalRecord([], null, [
            ['field' => 'date', 'rule' => 'date', 'message' => 'fecha_invalida'],
        ]);

        $this->assertFalse($conErrores->isValid());
    }
}
