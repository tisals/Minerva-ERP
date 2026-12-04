<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Tripwire: la suite solo puede correr contra una base descartable.
     *
     * RefreshDatabase hace migrate:fresh sobre la base configurada. Si el
     * entorno apunta a la base de trabajo, la suite borra y recrea los datos
     * (empresa, PUC, usuarios) sin avisar: un fallo asi no se ve, se nota
     * cuando falta todo. Por eso aca se frena antes de migrar.
     *
     * Nota: la suite NO puede usar sqlite :memory: porque hay migraciones con
     * SQL solo-MySQL (por ejemplo DATE_FORMAT en la de nomina electronica).
     * Por eso la base de pruebas es MySQL, pero una base propia cuyo usuario
     * solo tiene permisos sobre ella.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $connection = (string) config('database.default');
        $database = (string) config("database.connections.{$connection}.database");

        $descartable = ($connection === 'sqlite' && $database === ':memory:')
            || ($connection === 'mysql' && preg_match('/_test$/', $database) === 1);

        if (! $descartable) {
            $this->fail(
                "La suite solo puede correr contra una base descartable (sqlite :memory: o un MySQL cuyo nombre "
                ."termine en _test). La configuracion actual es '{$connection}' / '{$database}'. "
                .'Corre la suite con: docker compose run --rm test'
            );
        }
    }
}
