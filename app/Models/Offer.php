<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Oferta anunciada por uma loja (encarte ou cadastro manual), com o preço impresso.
 */
#[Fillable([
    'family_id', 'store_id', 'product_id', 'created_by', 'name', 'brand', 'size', 'price', 'unit',
    'conditions', 'valid_from', 'valid_until', 'source',
])]
class Offer extends Model
{
    use BelongsToFamily;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', today()));
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('valid_until')->whereDate('valid_until', '<', today());
    }

    public function validityLabel(): ?string
    {
        if (! $this->valid_until) {
            return $this->valid_from ? 'A partir de '.$this->valid_from->format('d/m') : null;
        }

        $dias = (int) today()->diffInDays($this->valid_until, false);

        return match (true) {
            $dias < 0 => 'Encerrada em '.$this->valid_until->format('d/m'),
            $dias === 0 => 'Termina hoje',
            $dias === 1 => 'Termina amanhã',
            default => 'Até '.$this->valid_until->format('d/m'),
        };
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->name, $this->brand, $this->size])));
    }
}
