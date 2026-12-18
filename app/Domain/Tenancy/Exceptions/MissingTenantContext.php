<?php

namespace App\Domain\Tenancy\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class MissingTenantContext extends LogicException
{
    public static function forModel(Model $model): self
    {
        return new self(sprintf(
            'Cannot create [%s] without a current company. Set one with TenantContext::set() or runAs().',
            $model::class,
        ));
    }
}
