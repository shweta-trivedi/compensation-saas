<?php

namespace Tests\Feature\Compensation;

use App\Domain\Compensation\BandPosition;
use App\Domain\Compensation\CurrencyConverter;
use App\Domain\Compensation\Models\ExchangeRate;
use App\Domain\Compensation\Models\SalaryBand;
use App\Domain\Compensation\PayStructure;
use App\Domain\Compensation\SaveSalaryBand;
use App\Domain\Employees\Models\Employee;
use App\Domain\Employees\Models\EmployeeCompensation;
use App\Domain\Organization\Models\Grade;
use App\Domain\Organization\Models\JobFamily;
use App\Domain\Organization\Models\Location;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Expected values below were worked out by hand (C-15).
 * Band: min 80,000 · mid 100,000 · max 120,000 USD (range width 40,000).
 */
class PayStructureTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Grade $grade;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create(['default_currency' => 'INR']);
        app(TenantContext::class)->set($this->tenant);
        $this->grade = Grade::create(['code' => 'G5', 'name' => 'G5', 'rank' => 5]);
    }

    private function band(array $attributes = []): SalaryBand
    {
        return app(SaveSalaryBand::class)->create([
            'grade_id' => $this->grade->id, 'country_code' => 'US', 'job_family_id' => null, 'currency' => 'USD',
            'min_salary' => '80000.00', 'mid_salary' => '100000.00', 'max_salary' => '120000.00',
            'effective_from' => '2026-01-01', ...$attributes,
        ]);
    }

    private function employee(string $salary, string $currency = 'USD', array $attributes = []): Employee
    {
        $employee = Employee::factory()->create(['grade_id' => $this->grade->id, 'country_code' => 'US', ...$attributes]);
        EmployeeCompensation::create([
            'employee_id' => $employee->id, 'effective_from' => '2025-01-01', 'base_salary' => $salary,
            'currency' => $currency, 'reason' => 'import',
        ]);

        return $employee->fresh(['currentCompensation', 'grade', 'location']) ?? $employee;
    }

    private function structure(): PayStructure
    {
        return PayStructure::forCompany('INR');
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function positions(): array
    {
        return [
            // salary => compa-ratio, penetration %, position
            'at midpoint' => ['100000', '1.00', '50.0', 'q3'],
            'exactly 25%' => ['90000', '0.90', '25.0', 'q2'],
            'just under 25%' => ['89999', '0.90', '25.0', 'q1'],   // 24.9975% rounds to 25.0 but is still Q1
            'at minimum' => ['80000', '0.80', '0.0', 'q1'],
            'at maximum' => ['120000', '1.20', '100.0', 'q4'],
            'below range' => ['70000', '0.70', '-25.0', BandPosition::BELOW],
            'above range' => ['130000', '1.30', '125.0', BandPosition::ABOVE],
            '75% exactly' => ['110000', '1.10', '75.0', 'q4'],
            'odd amount' => ['84999.50', '0.85', '12.5', 'q1'],  // 4999.50 / 40000 = 12.49875%
        ];
    }

    #[DataProvider('positions')]
    public function test_compa_ratio_penetration_and_quartile(string $salary, string $ratio, string $penetration, string $position)
    {
        $this->band();
        $result = $this->structure()->positionOf($this->employee($salary));

        $this->assertSame($ratio, $result->compaRatio);
        $this->assertSame($penetration, $result->penetration);
        $this->assertSame($position, $result->position);
    }

    public function test_salary_in_another_currency_is_converted_through_the_company_currency()
    {
        $this->band();
        ExchangeRate::create(['currency' => 'GBP', 'rate' => '107.25', 'effective_from' => '2026-01-01']);
        ExchangeRate::create(['currency' => 'USD', 'rate' => '85.50', 'effective_from' => '2026-01-01']);

        // 80,000 GBP × 107.25 ÷ 85.50 = 100,350.877… USD
        $result = $this->structure()->positionOf($this->employee('80000', 'GBP'));

        $this->assertSame('100350.88', $result->salaryInBandCurrency);
        $this->assertSame('1.00', $result->compaRatio);
        $this->assertSame('50.9', $result->penetration);   // 20,350.88 ÷ 40,000
        $this->assertSame('q3', $result->position);
    }

    public function test_the_latest_rate_on_or_before_today_is_used()
    {
        ExchangeRate::create(['currency' => 'USD', 'rate' => '80', 'effective_from' => '2025-01-01']);
        ExchangeRate::create(['currency' => 'USD', 'rate' => '85', 'effective_from' => '2026-01-01']);
        ExchangeRate::create(['currency' => 'USD', 'rate' => '99', 'effective_from' => now()->addYear()->toDateString()]);

        $this->assertSame('8500.00', (new CurrencyConverter('INR'))->convert('100', 'USD', 'INR'));
    }

    public function test_a_missing_rate_is_explained()
    {
        $this->band();
        $result = $this->structure()->positionOf($this->employee('80000', 'GBP'));

        $this->assertNull($result->compaRatio);
        $this->assertSame('No exchange rate for GBP', $result->reason);
    }

    public function test_a_job_family_band_beats_the_general_band()
    {
        $engineering = JobFamily::create(['name' => 'Engineering']);
        $this->band();
        $this->band(['job_family_id' => $engineering->id, 'min_salary' => '100000', 'mid_salary' => '125000', 'max_salary' => '150000']);

        $engineer = $this->employee('125000', 'USD', ['job_family_id' => $engineering->id]);
        $other = $this->employee('125000');

        $this->assertSame('1.00', $this->structure()->positionOf($engineer)->compaRatio);
        $this->assertSame(BandPosition::ABOVE, $this->structure()->positionOf($other)->position);
    }

    public function test_the_country_comes_from_the_location_when_the_employee_has_none()
    {
        $this->band();
        $office = Location::create(['name' => 'New York', 'country_code' => 'US']);

        $result = $this->structure()->positionOf($this->employee('100000', 'USD', ['country_code' => null, 'location_id' => $office->id]));

        $this->assertSame('1.00', $result->compaRatio);
    }

    public function test_reasons_when_no_band_applies()
    {
        $this->band();

        $this->assertSame('No grade', $this->structure()->positionOf($this->employee('100000', 'USD', ['grade_id' => null]))->reason);
        $this->assertSame('No country', $this->structure()->positionOf($this->employee('100000', 'USD', ['country_code' => null]))->reason);
        $this->assertSame('No band for G5 in IN', $this->structure()->positionOf($this->employee('100000', 'USD', ['country_code' => 'IN']))->reason);
    }

    public function test_a_new_version_closes_the_previous_one_and_today_uses_the_right_one()
    {
        $old = $this->band(['effective_from' => '2025-01-01']);
        $this->band(['effective_from' => '2026-01-01', 'mid_salary' => '110000', 'max_salary' => '130000']);
        $this->band(['effective_from' => now()->addYear()->toDateString(), 'mid_salary' => '120000', 'max_salary' => '140000']);

        $this->assertSame('2025-12-31', $old->fresh()?->effective_to?->toDateString());
        $this->assertSame('1.00', $this->structure()->positionOf($this->employee('110000'))->compaRatio);
    }

    public function test_a_version_cannot_be_added_before_an_existing_one()
    {
        $this->band(['effective_from' => '2026-01-01']);

        $this->expectException(ValidationException::class);
        $this->band(['effective_from' => '2025-06-01']);
    }

    public function test_amounts_must_be_in_order()
    {
        $this->expectException(ValidationException::class);
        $this->band(['mid_salary' => '70000']);
    }
}
