<?php

namespace App\Domain\Compensation\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * History log of a review cycle: launch, refresh, edits, submissions, approvals, close.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $review_cycle_id
 * @property int|null $participant_id
 * @property int|null $user_id
 * @property string $action
 * @property array<string, mixed> $details
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
#[Fillable(['review_cycle_id', 'participant_id', 'user_id', 'action', 'details'])]
class CycleEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'review_cycle_events';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
