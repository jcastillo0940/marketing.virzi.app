<?php

namespace App\Domain\Identity;

enum Role: string
{
    case Admin = 'admin';
    case Marketing = 'marketing';
    case Approver = 'approver';
    case Analyst = 'analyst';
    case Branch = 'branch';

    public function allows(string $permission): bool
    {
        $permissions = match ($this) {
            self::Admin => ['identity.manage', 'campaign.approve', 'campaign.send'],
            self::Approver => ['campaign.approve', 'campaign.send'],
            default => [],
        };

        return in_array($permission, $permissions, true);
    }
}
