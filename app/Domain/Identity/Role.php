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
            self::Admin => ['identity.manage', 'campaign.approve', 'campaign.send', 'contacts.view', 'contacts.manage', 'newsletter.edit', 'reports.view'],
            self::Marketing => ['contacts.view', 'contacts.manage', 'newsletter.edit', 'reports.view'],
            self::Branch => ['contacts.view', 'reports.view'],
            self::Approver => ['campaign.approve', 'campaign.send', 'contacts.view', 'reports.view'],
            self::Analyst => ['reports.view'],
        };

        return in_array($permission, $permissions, true);
    }
}
