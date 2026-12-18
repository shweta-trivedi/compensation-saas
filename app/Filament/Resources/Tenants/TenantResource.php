<?php

namespace App\Filament\Resources\Tenants;

use App\Domain\Tenancy\Countries;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantStatus;
use App\Filament\Resources\Tenants\Pages\ManageTenants;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Super-admin view of every customer company.
 */
class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $modelLabel = 'company';

    protected static ?string $pluralModelLabel = 'companies';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s) => [$s->value => $s->label()])->all();
    }

    private static function statusColor(TenantStatus $status): string
    {
        return match ($status) {
            TenantStatus::Active => 'success',
            TenantStatus::Trial => 'info',
            TenantStatus::Suspended => 'warning',
            TenantStatus::Cancelled => 'danger',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->maxLength(150),
                Select::make('status')->options(self::statusOptions())->required()->native(false),
                Select::make('country_code')->label('Country')->required()->searchable()
                    ->options(collect(Countries::options())->mapWithKeys(fn (array $c) => [$c['code'] => $c['name']])),
                Select::make('default_currency')->label('Currency')->required()
                    ->options(array_combine(Countries::currencies(), Countries::currencies())),
                TextInput::make('timezone')->required()->rules(['timezone:all']),
                DateTimePicker::make('trial_ends_at'),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name'),
                TextEntry::make('slug'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (TenantStatus $state) => $state->label())
                    ->color(fn (TenantStatus $state) => self::statusColor($state)),
                TextEntry::make('users_count')->label('Users')->state(fn (Tenant $record) => $record->users()->count()),
                TextEntry::make('country_code')->label('Country'),
                TextEntry::make('default_currency')->label('Currency'),
                TextEntry::make('timezone'),
                TextEntry::make('trial_ends_at')->dateTime()->placeholder('—'),
                TextEntry::make('created_at')->label('Signed up')->dateTime(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('users'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (TenantStatus $state) => $state->label())
                    ->color(fn (TenantStatus $state) => self::statusColor($state)),
                TextColumn::make('users_count')->label('Users')->sortable(),
                TextColumn::make('country_code')->label('Country')->sortable(),
                TextColumn::make('default_currency')->label('Currency'),
                TextColumn::make('trial_ends_at')->label('Trial ends')->date()->sortable()->placeholder('—'),
                TextColumn::make('created_at')->label('Signed up')->date()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::statusOptions()),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('suspend')
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('All users of this company will be logged out and blocked until it is reactivated.')
                    ->visible(fn (Tenant $record) => $record->isAccessible())
                    ->action(fn (Tenant $record) => $record->update(['status' => TenantStatus::Suspended])),
                Action::make('activate')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->color('success')
                    ->visible(fn (Tenant $record) => ! $record->isAccessible())
                    ->action(fn (Tenant $record) => $record->update(['status' => TenantStatus::Active])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // companies are created by sign-up
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTenants::route('/'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
