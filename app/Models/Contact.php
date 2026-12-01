<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** @property int $id */
#[Fillable([
    'email', 'email_key', 'first_name', 'last_name', 'phone', 'date_of_birth', 'province',
    'contact_type', 'company', 'origin', 'gender', 'archived', 'preferred_branch_id',
])]
class Contact extends Model
{
    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'contact_branches');
    }

    /** @return BelongsToMany<Tag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'contact_tags');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['archived' => 'boolean'];
    }
}
