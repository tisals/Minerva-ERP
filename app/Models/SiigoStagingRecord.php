<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Registro canonico en staging: una fila del archivo de Siigo ya normalizada y validada.
 * Las que no pasaron la validacion quedan con status `rejected` y su motivo.
 */
class SiigoStagingRecord extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'raw' => 'array',
            'normalized' => 'array',
            'errors' => 'array',
        ];
    }

    public function scopeAccepted($query)
    {
        return $query->where('status', 'ok');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
