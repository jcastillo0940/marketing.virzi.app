<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** @property int $id */
#[Fillable(['code', 'name', 'active'])]
class Branch extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean', 'metadata' => 'array'];
    }
}
