<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Locales;
use App\Domain\Tenancy\TenantStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A customer company.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $country_code
 * @property string $default_currency
 * @property string $timezone
 * @property TenantStatus $status
 * @property CarbonImmutable|null $trial_ends_at
 * @property array<string, mixed> $settings
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['name', 'slug', 'country_code', 'default_currency', 'timezone', 'status', 'trial_ends_at', 'settings'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = [
        'settings' => '{}',
    ];

    protected static function newFactory(): TenantFactory
    {
        return TenantFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'trial_ends_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Number and date format, e.g. "en-US". Chosen in company settings, or the
     * country's usual format.
     */
    public function locale(): string
    {
        $locale = $this->settings['locale'] ?? null;

        return is_string($locale) && in_array($locale, Locales::codes(), true)
            ? $locale
            : Locales::defaultFor($this->country_code);
    }

    public function isAccessible(): bool
    {
        return $this->status->isAccessible();
    }

    /**
     * Build a unique URL-safe slug from a company name: "Acme Ltd" -> "acme-ltd", "acme-ltd-2", ...
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'company';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
