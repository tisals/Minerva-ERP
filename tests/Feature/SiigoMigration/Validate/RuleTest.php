<?php

namespace Tests\Feature\SiigoMigration\Validate;

use App\Services\SiigoMigration\Validate\Rule;
use Tests\TestCase;

/**
 * Reglas de validacion de una celda de Siigo.
 *
 * Contrato: `check()` devuelve null cuando el valor pasa la regla, o el motivo
 * del rechazo en espanol sin acentos y snake_case. Un valor vacio NO falla las
 * reglas de formato: un vacio es "no informado" y lo decide la regla
 * `required`.
 */
class RuleTest extends TestCase
{
    public function test_requerido_rechaza_null_vacio_y_espacios(): void
    {
        $rule = Rule::required();

        $this->assertSame('campo_requerido', $rule->check(null));
        $this->assertSame('campo_requerido', $rule->check(''));
        $this->assertSame('campo_requerido', $rule->check('   '));
        $this->assertSame('campo_requerido', $rule->check("\t\n"));
    }

    public function test_requerido_acepta_cualquier_valor_informado(): void
    {
        $rule = Rule::required();

        $this->assertNull($rule->check('1105'));
        $this->assertNull($rule->check('0'));
        $this->assertNull($rule->check(0));
        $this->assertNull($rule->check(0.0));
        $this->assertNull($rule->check(false));
    }

    public function test_requerido_se_nombra_required(): void
    {
        $this->assertSame('required', Rule::required()->name());
    }

    public function test_fecha_acepta_el_formato_de_siigo(): void
    {
        $rule = Rule::date();

        $this->assertNull($rule->check('15-03-2025'));
        $this->assertNull($rule->check('31-12-2024'));
        $this->assertNull($rule->check('01-01-2025'));
    }

    public function test_fecha_rechaza_lo_que_no_parsea_en_d_m_y(): void
    {
        $rule = Rule::date();

        $this->assertSame('fecha_invalida', $rule->check('2025-03-15'));
        $this->assertSame('fecha_invalida', $rule->check('31-02-2025'));
        $this->assertSame('fecha_invalida', $rule->check('15/03/2025'));
        $this->assertSame('fecha_invalida', $rule->check('no es fecha'));
        $this->assertSame('fecha_invalida', $rule->check('15-03-2025 xyz'));
    }

    public function test_fecha_acepta_el_formato_indicado_en_la_fabrica(): void
    {
        $rule = Rule::date('Y-m-d');

        $this->assertNull($rule->check('2025-03-15'));
        $this->assertSame('fecha_invalida', $rule->check('15-03-2025'));
        $this->assertSame('date', $rule->name());
    }

    public function test_fecha_no_falla_con_valor_vacio(): void
    {
        $rule = Rule::date();

        $this->assertNull($rule->check(null));
        $this->assertNull($rule->check(''));
        $this->assertNull($rule->check('  '));
    }

    public function test_decimal_acepta_el_formato_colombiano_y_el_plano(): void
    {
        $rule = Rule::decimal();

        $this->assertNull($rule->check(1234.56));
        $this->assertNull($rule->check('1234.56'));
        $this->assertNull($rule->check('1.234,56'));
        $this->assertNull($rule->check('1,5'));
        $this->assertNull($rule->check('1.234.567,89'));
        $this->assertNull($rule->check('$1.234,56'));
    }

    public function test_decimal_rechaza_lo_que_no_es_numero(): void
    {
        $rule = Rule::decimal();

        $this->assertSame('valor_no_numerico', $rule->check('abc'));
        $this->assertSame('valor_no_numerico', $rule->check('12abc'));
        $this->assertSame('valor_no_numerico', $rule->check('1,2,3'));
        $this->assertSame('valor_no_numerico', $rule->check([]));
    }

    public function test_decimal_no_falla_con_valor_vacio(): void
    {
        $rule = Rule::decimal();

        $this->assertNull($rule->check(null));
        $this->assertNull($rule->check(''));
        $this->assertNull($rule->check('   '));
        $this->assertSame('decimal', $rule->name());
    }

    public function test_longitud_maxima_mide_el_valor(): void
    {
        $rule = Rule::maxLength(5);

        $this->assertNull($rule->check('12345'));
        $this->assertNull($rule->check('  1  '));
        $this->assertSame('longitud_excedida', $rule->check('123456'));
    }

    public function test_longitud_maxima_no_falla_con_valor_vacio(): void
    {
        $rule = Rule::maxLength(5);

        $this->assertNull($rule->check(null));
        $this->assertNull($rule->check(''));
        $this->assertSame('max_length', $rule->name());
    }

    public function test_valor_permitido_acepta_solo_la_lista(): void
    {
        $rule = Rule::oneOf(['A', 'B']);

        $this->assertNull($rule->check('A'));
        $this->assertNull($rule->check('B'));
        $this->assertSame('valor_no_permitido', $rule->check('C'));
        $this->assertSame('valor_no_permitido', $rule->check('a'));
    }

    public function test_valor_permitido_no_falla_con_valor_vacio(): void
    {
        $rule = Rule::oneOf(['A', 'B']);

        $this->assertNull($rule->check(null));
        $this->assertNull($rule->check(''));
        $this->assertSame('one_of', $rule->name());
    }

    public function test_los_motivos_son_snake_case_sin_acentos(): void
    {
        $motivos = [
            Rule::required()->check(''),
            Rule::date()->check('xx'),
            Rule::decimal()->check('abc'),
            Rule::maxLength(1)->check('xx'),
            Rule::oneOf(['A'])->check('B'),
        ];

        foreach ($motivos as $motivo) {
            $this->assertIsString($motivo);
            $this->assertMatchesRegularExpression('/^[a-z0-9_]+$/', $motivo);
        }
    }

    public function test_las_reglas_son_inmutables(): void
    {
        $regla = Rule::maxLength(10);

        $this->assertNull($regla->check('1234567890'));
        $this->assertSame('longitud_excedida', $regla->check('12345678901'));

        // La regla no cambia entre llamadas.
        $this->assertNull($regla->check('1234567890'));
        $this->assertSame('max_length', $regla->name());
    }
}
