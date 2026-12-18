<?php

namespace App\Domain\Tenancy;

enum TenantStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    /**
     * Whether users of a company in this status may use the app.
     */
    public function isAccessible(): bool
    {
        return match ($this) {
            self::Trial, self::Active => true,
            self::Suspended, self::Cancelled => false,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
