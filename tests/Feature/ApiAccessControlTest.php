<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Control de acceso de la API publica /api/v1:
 *
 *  1. El directorio de usuarios solo puede exponer los usuarios de la empresa
 *     de la llave, nunca los de otras empresas que comparten la instalacion.
 *  2. La IP que se atribuye al cliente tiene que ser la real. Si se acepta
 *     X-Forwarded-For de cualquiera, un atacante miente su IP y evade los
 *     limites por IP (login, throttle) y la lista de IPs permitidas.
 */
class ApiAccessControlTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'token-de-prueba-nubicta-access-control';

    private Company $empresa;

    private Company $otraEmpresa;

    protected function setUp(): void
    {
        parent::setUp();

        // Sin empresa activa: el trait Auditable registra la creacion de la
        // empresa con company_id nulo (la columna admite null). Con el
        // override de otra prueba, la FK de audit_logs revienta.
        CurrentCompany::set(null);

        $this->empresa = Company::create([
            'nit' => '900123456', 'dv' => '1', 'business_name' => 'Empresa Alpha SAS',
            'municipality_code' => '73001', 'department_code' => '73',
        ]);
        $this->otraEmpresa = Company::create([
            'nit' => '900987654', 'dv' => '2', 'business_name' => 'Empresa Beta SAS',
            'municipality_code' => '11001', 'department_code' => '11',
        ]);

        $this->usuario($this->empresa, 'admin@alpha.test', 'Admin Alpha');
        $this->usuario($this->otraEmpresa, 'admin@beta.test', 'Admin Beta');

        CurrentCompany::set($this->empresa->id);

        DB::table('app_settings')->insert([
            'company_id' => $this->empresa->id,
            'key' => 'api',
            'value' => json_encode(['enabled' => true, 'allowed_ips' => '', 'scopes' => 'Lectura y escritura']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('api_tokens')->insert([
            'company_id' => $this->empresa->id,
            'user_id' => User::where('email', 'admin@alpha.test')->value('id'),
            'name' => 'Prueba',
            'token' => hash('sha256', self::TOKEN),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_el_directorio_de_usuarios_solo_expone_la_empresa_de_la_llave(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.self::TOKEN)->getJson('/api/v1/usuarios');

        $response->assertOk();

        $correos = collect($response->json('data'))->pluck('correo');

        $this->assertTrue($correos->contains('admin@alpha.test'), 'Debe devolver los usuarios de la empresa de la llave.');
        $this->assertFalse($correos->contains('admin@beta.test'), 'No debe devolver usuarios de otra empresa.');
    }

    public function test_la_ip_del_cliente_no_se_puede_falsar_con_x_forwarded_for(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('X-Forwarded-For', '9.9.9.9')
            ->withHeader('Authorization', 'Bearer '.self::TOKEN)
            ->getJson('/api/v1/usuarios')
            ->assertOk();

        $this->assertSame(
            '198.51.100.7',
            DB::table('api_tokens')->value('last_ip'),
            'La IP registrada debe ser la real del cliente, no la que declara X-Forwarded-For.'
        );
    }

    private function usuario(Company $empresa, string $correo, string $nombre): User
    {
        return User::create([
            'company_id' => $empresa->id,
            'name' => $nombre,
            'email' => $correo,
            'password' => 'contrasena-de-prueba',
            'active' => true,
        ]);
    }
}
