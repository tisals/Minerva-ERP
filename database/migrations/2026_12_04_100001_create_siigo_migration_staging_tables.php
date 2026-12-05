<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Area de staging de la migracion desde Siigo (ADD-SIIGO-001).
 *
 * El archivo crudo nunca escribe en las tablas de dominio: primero se
 * normaliza y valida aqui, y solo despues un loader carga al dominio.
 * Ver docs/design/ADD-SIIGO-001-migracion-sin-api.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* Perfil de columnas por archivo: el mapeo se resuelve por nombre (con alias),
           no por posicion, para que un cambio de formato de Siigo no sea un cambio de codigo. */
        Schema::create('siigo_import_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('entity', 40);                 // ledger | contacts | sales_docs | ...
            $table->string('file_name', 160);
            $table->char('file_sha256', 64);
            $table->unsignedSmallInteger('header_row')->default(1);
            $table->json('column_map');                   // {indice_hoja: nombre_canonico}
            $table->string('mapping_source', 20)->default('alias'); // alias | manual
            $table->timestamps();

            $table->unique(['company_id', 'entity', 'file_sha256'], 'siigo_profiles_entity_file_unique');
        });

        /* Staging: registros canonicos validos y filas descartadas con su motivo. */
        Schema::create('siigo_staging_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('entity', 40);
            $table->unsignedBigInteger('run_id')->nullable(); // corrida de migracion (no FK: sobrevive al purgue)
            $table->string('source_file', 160);
            $table->unsignedInteger('source_row');
            $table->string('natural_key', 191)->nullable();  // clave natural para el upsert
            $table->string('status', 16)->default('ok');    // ok | rejected
            $table->json('raw');                           // fila cruda del archivo
            $table->json('normalized')->nullable();         // fila canonica
            $table->json('errors')->nullable();             // [{field, rule, message}]
            $table->timestamps();

            $table->index(['company_id', 'entity', 'status'], 'siigo_staging_entity_status_index');
            $table->index(['company_id', 'entity', 'natural_key'], 'siigo_staging_entity_key_index');
            $table->index('run_id');
        });

        /* Trazabilidad de la corrida: que se cargo, de que archivos y con que conciliacion. */
        Schema::table('siigo_import_runs', function (Blueprint $table) {
            $table->string('mode', 16)->default('apply')->after('entity');   // dry_run | apply
            $table->json('manifest')->nullable();                            // [{file, sha256, entity, rows}]
            $table->json('reconciliation')->nullable();                       // saldos y diferencias
        });
    }

    public function down(): void
    {
        Schema::table('siigo_import_runs', function (Blueprint $table) {
            $table->dropColumn(['mode', 'manifest', 'reconciliation']);
        });

        Schema::dropIfExists('siigo_staging_records');
        Schema::dropIfExists('siigo_import_profiles');
    }
};
