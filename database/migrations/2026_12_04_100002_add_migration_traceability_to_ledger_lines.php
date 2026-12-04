<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad de las lineas del libro auxiliar: de que archivo y de que corrida
 * veio cada linea, para poder repetir la migracion sin duplicar (ADD-SIIGO-001, S6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('import_run_id')->nullable()->after('source');
            $table->string('source_file', 160)->nullable()->after('import_run_id');
            $table->unsignedInteger('source_row')->nullable()->after('source_file');
            $table->string('natural_key', 191)->nullable()->after('source_row');

            $table->index(['company_id', 'source', 'import_run_id'], 'ledger_lines_source_run_index');
            $table->index(['company_id', 'natural_key'], 'ledger_lines_natural_key_index');
        });
    }

    public function down(): void
    {
        Schema::table('ledger_lines', function (Blueprint $table) {
            $table->dropIndex('ledger_lines_source_run_index');
            $table->dropIndex('ledger_lines_natural_key_index');
            $table->dropColumn(['import_run_id', 'source_file', 'source_row', 'natural_key']);
        });
    }
};
