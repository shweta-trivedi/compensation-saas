<?php

namespace App\Domain\Tenancy;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: a fresh, empty context for every request and every queue job.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Keep the database's company lock (RowLevelSecurity) in step with TenantContext: on a new
        // connection, after a rollback (which undoes settings made inside the transaction), and
        // before each queue job (a fresh job starts with no company).
        $sync = function (Connection $connection): void {
            $context = $this->app->make(TenantContext::class);
            RowLevelSecurity::apply($context->id(), $context->bypassesRowSecurity(), $connection);
        };
        Event::listen(fn (ConnectionEstablished $event) => $sync($event->connection));
        Event::listen(fn (TransactionRolledBack $event) => $sync($event->connection));
        Queue::before(fn () => $this->app->make(TenantContext::class)->forget());

        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
