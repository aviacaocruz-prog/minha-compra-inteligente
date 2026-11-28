<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['family_id', 'store_id', 'shopping_list_id', 'user_id', 'purchased_at', 'total', 'source', 'access_key'])]
class Purchase extends Model
{
    use BelongsToFamily;

    protected function casts(): array
    {
        return [
            'purchased_at' => 'datetime',
            'total' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeInMonth(Builder $query, ?\DateTimeInterface $date = null): Builder
    {
        $date = $date ? now()->setDateFrom($date) : now();

        return $query->whereBetween('purchased_at', [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()]);
    }
}
