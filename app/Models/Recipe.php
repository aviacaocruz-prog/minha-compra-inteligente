<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFamily;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['family_id', 'created_by', 'title', 'minutes', 'servings', 'ingredients', 'steps', 'source'])]
class Recipe extends Model
{
    use BelongsToFamily;

    protected function casts(): array
    {
        return [
            'ingredients' => 'array',
            'steps' => 'array',
        ];
    }
}
