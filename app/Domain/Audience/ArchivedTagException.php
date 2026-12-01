<?php

namespace App\Domain\Audience;

use RuntimeException;

final class ArchivedTagException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('An import references an archived contact tag.');
    }
}
