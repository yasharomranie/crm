<?php

namespace App\Enums;

enum SecretariatRole: string
{
    case Chair = 'chair';
    case InternalManager = 'internal_manager';
    case Executor = 'executor';
    case CommissionSecretary = 'commission_secretary';

    public function canIssue(): bool
    {
        return $this === self::Chair || $this === self::InternalManager;
    }
}
