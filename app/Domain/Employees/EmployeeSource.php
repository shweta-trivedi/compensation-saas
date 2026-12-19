<?php

namespace App\Domain\Employees;

enum EmployeeSource: string
{
    case Manual = 'manual';
    case Import = 'import';
    case BambooHr = 'bamboohr';
    case Workday = 'workday';
}
