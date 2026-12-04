<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Perfil de columnas de un archivo de Siigo: como se resuelve cada columna canonica.
 * Se persiste para que un cambio de formato sea configuracion y no codigo.
 */
class SiigoImportProfile extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['column_map' => 'array'];
    }

    /** Perfil vigente de una entidad para un archivo concreto. */
    public static function forFile(int $companyId, string $entity, string $sha256): ?self
    {
        return static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('entity', $entity)
            ->where('file_sha256', $sha256)
            ->first();
    }
}
