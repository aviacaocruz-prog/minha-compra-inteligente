<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function families(): BelongsToMany
    {
        return $this->belongsToMany(Family::class)->withPivot('role')->withTimestamps();
    }

    public function currentFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'current_family_id');
    }

    /**
     * Família ativa, garantindo que o usuário ainda é membro dela.
     */
    public function activeFamily(): ?Family
    {
        $family = $this->currentFamily;

        if ($family && $family->hasMember($this)) {
            return $family;
        }

        $fallback = $this->families()->first();
        $this->forceFill(['current_family_id' => $fallback?->id])->save();
        $this->setRelation('currentFamily', $fallback);

        return $fallback;
    }

    public function switchFamily(Family $family): void
    {
        $this->forceFill(['current_family_id' => $family->id])->save();
        $this->setRelation('currentFamily', $family);
    }

    public function ownsFamily(Family $family): bool
    {
        return $family->owner_id === $this->id;
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }
}
