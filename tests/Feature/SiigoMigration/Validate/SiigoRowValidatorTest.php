<?php

namespace Tests\Feature\SiigoMigration\Validate;

use App\Services\SiigoMigration\Profile\EntitySpec;
use App\Services\SiigoMigration\Validate\SiigoRowValidator;
use Tests\TestCase;

/**
 * Validacion de una fila ya normalizada.
 *
 * La fila entra por canonico (no por posicion de hoja): el normalizador ya
 * resolvio los nombres y los tipos. Aca se decide si la fila entra a staging
 * o se registra como rechazo, y con que motivo.
 */
class SiigoRowValidatorTest extends TestCase
{
    private function validator(?EntitySpec $spec = null): SiigoRowValidator
    {
        return new SiigoRowValidator($spec ?? EntitySpec::ledger());
    }

    /** Fila valida del libro auxiliar. */
    private function fila(array $overrides = []): array
    {
        return array_merge([
            'date' => '2025-03-15',
            'account_code' => '1105',
            'account_name' => 'Caja',
            'document' => 'FV-001',
            'identification' => '900123456',
            'branch' => '01',
            'contact_name' => 'ACME SAS',
            'debit' => 1000.0,
            'credit' => 0.0,
        ], $overrides);
    }

    public function test_una_fila_valida_no_produce_errores(): void
    {
        $errors = $this->validator()->validate($this->fila());

        $this->assertSame([], $errors);
    }

    public function test_marca_campo_requerido_vacio(): void
    {
        $errors = $this->validator()->validate($this->fila(['account_code' => '']));

        $this->assertCount(1, $errors);
        $this->assertSame('account_code', $errors[0]['field']);
        $this->assertSame('required', $errors[0]['rule']);
        $this->assertSame('campo_requerido', $errors[0]['message']);
    }

    public function test_marca_campo_requerido_null(): void
    {
        $errors = $this->validator()->validate($this->fila(['document' => null]));

        $this->assertCount(1, $errors);
        $this->assertSame('document', $errors[0]['field']);
        $this->assertSame('campo_requerido', $errors[0]['message']);
    }

    public function test_detecta_fecha_invalida(): void
    {
        $errors = $this->validator()->validate($this->fila(['date' => '31-02-2025']));

        $this->assertCount(1, $errors);
        $this->assertSame('date', $errors[0]['field']);
        $this->assertSame('date', $errors[0]['rule']);
        $this->assertSame('fecha_invalida', $errors[0]['message']);
    }

    public function test_acepta_la_fecha_en_el_formato_del_export_y_en_el_canonico(): void
    {
        // El export de Siigo viene en d-m-Y y el registro normalizado en Y-m-d:
        // la regla tiene que entender los dos.
        $this->assertSame([], $this->validator()->validate($this->fila(['date' => '15-03-2025'])));
        $this->assertSame([], $this->validator()->validate($this->fila(['date' => '2025-03-15'])));
    }

    public function test_detecta_valor_no_numerico_en_dinero(): void
    {
        $errors = $this->validator()->validate($this->fila(['debit' => 'no es numero']));

        $this->assertCount(1, $errors);
        $this->assertSame('debit', $errors[0]['field']);
        $this->assertSame('decimal', $errors[0]['rule']);
        $this->assertSame('valor_no_numerico', $errors[0]['message']);
    }

    public function test_una_fila_con_varios_campos_mal_reporta_todos_los_motivos(): void
    {
        $errors = $this->validator()->validate($this->fila([
            'date' => '31-02-2025',
            'account_code' => '   ',
            'document' => 'FV-001',
            'debit' => 'x',
        ]));

        $this->assertCount(3, $errors);

        $this->assertSame(
            [
                ['field' => 'date', 'rule' => 'date', 'message' => 'fecha_invalida'],
                ['field' => 'account_code', 'rule' => 'required', 'message' => 'campo_requerido'],
                ['field' => 'debit', 'rule' => 'decimal', 'message' => 'valor_no_numerico'],
            ],
            $errors
        );
    }

    public function test_un_campo_no_requerido_vacio_no_es_error(): void
    {
        $errors = $this->validator()->validate($this->fila([
            'account_name' => '',
            'identification' => null,
            'branch' => '   ',
            'contact_name' => '',
        ]));

        $this->assertSame([], $errors);
    }

    public function test_las_columnas_desconocidas_se_ignoran(): void
    {
        $errors = $this->validator()->validate($this->fila(['columna_extra' => 'lo que sea']));

        $this->assertSame([], $errors);
    }

    public function test_el_tipo_number_usa_la_regla_decimal(): void
    {
        $spec = new EntitySpec('inventario', [
            'codigo' => ['type' => 'string', 'required' => true],
            'cantidad' => ['type' => 'number', 'required' => true],
            'precio' => ['type' => 'money', 'required' => false],
        ], ['codigo']);

        $errors = $this->validator($spec)->validate([
            'codigo' => 'P001',
            'cantidad' => 'mucho',
            'precio' => 10.5,
        ]);

        $this->assertCount(1, $errors);
        $this->assertSame('cantidad', $errors[0]['field']);
        $this->assertSame('decimal', $errors[0]['rule']);
        $this->assertSame('valor_no_numerico', $errors[0]['message']);
    }

    public function test_el_tipo_string_usa_la_longitud_maxima_por_defecto(): void
    {
        $spec = new EntitySpec('inventario', [
            'codigo' => ['type' => 'string', 'required' => true],
            'descripcion' => ['type' => 'string', 'required' => false],
        ], ['codigo']);

        $errors = $this->validator($spec)->validate([
            'codigo' => 'P001',
            'descripcion' => str_repeat('a', 256),
        ]);

        $this->assertCount(1, $errors);
        $this->assertSame('descripcion', $errors[0]['field']);
        $this->assertSame('max_length', $errors[0]['rule']);
        $this->assertSame('longitud_excedida', $errors[0]['message']);
    }
}
