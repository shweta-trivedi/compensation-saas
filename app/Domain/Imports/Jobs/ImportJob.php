<?php

namespace App\Domain\Imports\Jobs;

use App\Domain\Imports\ImportStatus;
use App\Domain\Imports\Models\ImportBatch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Base for import jobs. Jobs carry plain ids and run inside the batch's company,
 * so tenant scoping works the same as in a web request.
 */
abstract class ImportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $batchId, public readonly int $tenantId) {}

    abstract protected function process(ImportBatch $batch, Tenant $tenant): void;

    public function handle(TenantContext $context): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $context->runAs($tenant, function () use ($tenant): void {
            $batch = ImportBatch::query()->find($this->batchId);

            if ($batch !== null && ! $batch->status->isFinished()) {
                $this->process($batch, $tenant);
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        app(TenantContext::class)->runAs($tenant, function () use ($e): void {
            ImportBatch::query()->whereKey($this->batchId)->update([
                'status' => ImportStatus::Failed,
                'error_message' => 'Something went wrong while processing the file. No employees were changed.'.($e && app()->hasDebugModeEnabled() ? ' ('.$e->getMessage().')' : ''),
            ]);
        });

        if ($e !== null) {
            report($e);
        }
    }
}
