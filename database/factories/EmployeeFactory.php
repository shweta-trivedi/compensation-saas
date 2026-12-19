<?php

namespace Database\Factories;

use App\Domain\Employees\EmployeeStatus;
use App\Domain\Employees\EmploymentType;
use App\Domain\Employees\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Employees are tenant-scoped: create them inside TenantContext::runAs().
 *
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_code' => 'E'.fake()->unique()->numerify('#####'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'job_title' => fake()->jobTitle(),
            'employment_type' => EmploymentType::FullTime,
            'status' => EmployeeStatus::Active,
            'hire_date' => fake()->dateTimeBetween('-8 years', '-1 month')->format('Y-m-d'),
        ];
    }
}
