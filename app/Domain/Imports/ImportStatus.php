<?php

namespace App\Domain\Imports;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';      // file stored, waiting for column mapping
    case Validating = 'validating';  // background job reading + checking rows
    case Validated = 'validated';    // preview ready, waiting for the user to confirm
    case Committing = 'committing';  // background job writing to the database
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isProcessing(): bool
    {
        return $this === self::Validating || $this === self::Committing;
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Cancelled], true);
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
