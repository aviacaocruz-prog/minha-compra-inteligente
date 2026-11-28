<?php

namespace App\Models\Concerns;

use App\Models\Family;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Isola os registros por família: toda consulta é filtrada pela família ativa
 * do usuário logado e todo registro novo recebe o family_id automaticamente.
 * Use em todos os modelos de dados domésticos (estoque, listas, despesas...).
 */
trait BelongsToFamily
{
    public static function bootBelongsToFamily(): void
    {
        static::addGlobalScope('family', function (Builder $query) {
            $familyId = Auth::user()?->current_family_id;

            if ($familyId !== null) {
                $query->where($query->qualifyColumn('family_id'), $familyId);
            } elseif (Auth::check()) {
                $query->whereRaw('1 = 0');
            }
        });

        static::creating(function ($model) {
            if (empty($model->family_id) && Auth::check()) {
                $model->family_id = Auth::user()->current_family_id;
            }
        });
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }
}
