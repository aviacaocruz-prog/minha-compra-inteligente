<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'cnpj', 'family_id'])]
class Store extends Model
{
    use BelongsToFamily, HasFactory;

    public const TYPES = [
        'supermercado' => 'Supermercado',
        'atacarejo' => 'Atacarejo',
        'sacolao' => 'Sacolão / Hortifrúti',
        'acougue' => 'Açougue',
        'padaria' => 'Padaria',
        'farmacia' => 'Farmácia',
        'online' => 'Loja online / entrega',
        'outro' => 'Outro',
    ];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Outro';
    }

    /**
     * Encontra o estabelecimento pelo nome (sem diferenciar maiúsculas) ou cria um novo.
     */
    public static function findOrCreateByName(?string $name, string $type = 'supermercado'): ?self
    {
        $name = trim((string) $name);

        if ($name === '') {
            return null;
        }

        return static::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? static::create(['name' => $name, 'type' => $type]);
    }
}
