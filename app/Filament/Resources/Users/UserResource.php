<?php

namespace App\Filament\Resources\Users;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\UserStatus;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Super-admin view of every user on the platform, across all companies.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Role label of a user in their own company (roles are stored per company).
     */
    public static function roleLabel(User $user): ?string
    {
        if ($user->tenant_id === null) {
            return null;
        }

        $role = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.tenant_id', $user->tenant_id)
            ->value('roles.name');

        return is_string($role) ? (Roles::labels()[$role] ?? $role) : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('email'),
                TextEntry::make('tenant.name')->label('Company')->placeholder('— (platform staff)'),
                TextEntry::make('role')->label('Role')->state(fn (User $record) => static::roleLabel($record))->placeholder('—'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (UserStatus $state) => $state->label())
                    ->color(fn (UserStatus $state) => $state === UserStatus::Active ? 'success' : 'danger'),
                IconEntry::make('is_super_admin')->label('Super admin')->boolean(),
                TextEntry::make('email_verified_at')->label('Email verified')->dateTime()->placeholder('Not verified'),
                TextEntry::make('two_factor_confirmed_at')->label('2FA enabled')->dateTime()->placeholder('No'),
                TextEntry::make('last_login_at')->dateTime()->placeholder('Never'),
                TextEntry::make('created_at')->label('Joined')->dateTime(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('tenant'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable()->copyable(),
                TextColumn::make('tenant.name')->label('Company')->searchable()->sortable()->placeholder('— (platform staff)'),
                TextColumn::make('role')->label('Role')->state(fn (User $record) => static::roleLabel($record))->placeholder('—'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (UserStatus $state) => $state->label())
                    ->color(fn (UserStatus $state) => $state === UserStatus::Active ? 'success' : 'danger'),
                IconColumn::make('email_verified_at')->label('Verified')->boolean()
                    ->state(fn (User $record) => $record->email_verified_at !== null),
                IconColumn::make('is_super_admin')->label('Super admin')->boolean()->toggleable(),
                TextColumn::make('last_login_at')->label('Last login')->since()->sortable()->placeholder('Never'),
                TextColumn::make('created_at')->label('Joined')->date()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('tenant')->label('Company')->relationship('tenant', 'name')->searchable()->preload(),
                SelectFilter::make('status')->options(collect(UserStatus::cases())->mapWithKeys(fn (UserStatus $s) => [$s->value => $s->label()])),
                TernaryFilter::make('is_super_admin')->label('Super admin'),
                TernaryFilter::make('email_verified_at')->label('Email verified')->nullable(),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('disable')
                    ->label('Disable')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The user will be logged out and cannot log in until re-enabled.')
                    ->visible(fn (User $record) => $record->isActive() && ! $record->is(auth()->user()))
                    ->action(fn (User $record) => $record->forceFill(['status' => UserStatus::Disabled])->save()),
                Action::make('enable')
                    ->label('Enable')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (User $record) => ! $record->isActive())
                    ->action(fn (User $record) => $record->forceFill(['status' => UserStatus::Active])->save()),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // users join via sign-up or invitation
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
