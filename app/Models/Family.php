<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'owner_id', 'monthly_budget'])]
class Family extends Model
{
    use HasFactory;

    public const ROLE_OWNER = 'owner';

    public const ROLE_MEMBER = 'member';

    protected static function booted(): void
    {
        static::creating(function (Family $family) {
            $family->invite_code ??= static::newInviteCode();
        });
    }

    protected function casts(): array
    {
        return [
            'monthly_budget' => 'decimal:2',
        ];
    }

    public static function newInviteCode(): string
    {
        // Sem letras e números que se confundem (0/O, 1/I/L), para ditar o código por telefone.
        $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (static::where('invite_code', $code)->exists());

        return $code;
    }

    public function regenerateInviteCode(): void
    {
        $this->forceFill(['invite_code' => static::newInviteCode()])->save();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    public function addMember(User $user, string $role = self::ROLE_MEMBER): void
    {
        $this->members()->syncWithoutDetaching([$user->id => ['role' => $role]]);
    }
}
