<?php

namespace App\Domain\Employees;

enum CompensationReason: string
{
    case Hire = 'hire';
    case Import = 'import';
    case Merit = 'merit';
    case Promotion = 'promotion';
    case Adjustment = 'adjustment';
    case Correction = 'correction';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
