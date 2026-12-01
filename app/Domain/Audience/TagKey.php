<?php

namespace App\Domain\Audience;

use Illuminate\Support\Str;

final class TagKey
{
    public static function name(string $name): string
    {
        return Str::of($name)->squish()->toString();
    }

    public static function fromName(string $name): string
    {
        return Str::of($name)->squish()->lower()->toString();
    }
}
