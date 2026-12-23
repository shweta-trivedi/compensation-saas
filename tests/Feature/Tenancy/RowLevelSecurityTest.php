<?php

namespace Tests\Feature\Tenancy;

use App\Domain\Employees\Models\Employee;
use App\Domain\Organization\Models\Grade;
use App\Domain\Tenancy\Concerns\TenantScope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\RowLevelSecurity;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * The second lock (Q-02): PostgreSQL itself refuses other companies' rows, even when the app's
 * own company filter is skipped (raw queries, withoutGlobalScope, a forgotten where clause).
 *
 * Company A has 3 employees and a grade; company B has 2 employees and a grade.
 */
class RowLevelSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private Grade $gradeA;

    private Grade $gradeB;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->a, $this->b] = Tenant::factory()->count(2)->create();

        $this->gradeA = $this->context()->runAs($this->a, function (): Grade {
            Employee::factory()->count(3)->create();

            return Grade::create(['code' => 'A1', 'name' => 'A1', 'rank' => 1]);
        });
        $this->gradeB = $this->context()->runAs($this->b, function (): Grade {
            Employee::factory()->count(2)->create();

            return Grade::create(['code' => 'B1', 'name' => 'B1', 'rank' => 1]);
        });
    }

    private function context(): TenantContext
    {
        return app(TenantContext::class);
    }

    public function test_a_raw_query_only_sees_the_current_company()
    {
        $this->context()->runAs($this->a, function (): void {
            $this->assertSame(3, DB::table('employees')->count());
            $this->assertSame(0, DB::table('employees')->where('tenant_id', $this->b->id)->count());
            $this->assertSame(0, DB::table('employees')->whereRaw('1 = 1')->where('tenant_id', '!=', $this->a->id)->count());
        });
    }

    public function test_switching_off_the_app_filter_still_does_not_reveal_another_company()
    {
        $count = $this->context()->runAs($this->a, fn () => Employee::withoutGlobalScope(TenantScope::class)->count());

        $this->assertSame(3, $count);
    }

    public function test_writing_a_row_for_another_company_is_refused()
    {
        $this->expectException(QueryException::class);

        $this->context()->runAs($this->a, fn () => DB::table('grades')->insert([
            'tenant_id' => $this->b->id, 'code' => 'X', 'name' => 'X', 'rank' => 9,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    public function test_moving_a_row_to_another_company_is_refused()
    {
        $this->expectException(QueryException::class);

        $this->context()->runAs($this->a, fn () => DB::table('grades')
            ->where('id', $this->gradeA->id)->update(['tenant_id' => $this->b->id]));
    }

    public function test_another_companys_rows_cannot_be_changed_or_deleted()
    {
        $this->context()->runAs($this->a, function (): void {
            $this->assertSame(0, DB::table('grades')->where('id', $this->gradeB->id)->update(['name' => 'hacked']));
            $this->assertSame(0, DB::table('grades')->where('id', $this->gradeB->id)->delete());
        });

        $this->context()->runAsPlatform(fn () => $this->assertSame('B1', DB::table('grades')->where('id', $this->gradeB->id)->value('name')));
    }

    public function test_a_web_session_with_no_company_sees_nothing()
    {
        // What a web request without a logged-in company gets (bypass is only for server processes).
        RowLevelSecurity::apply(null, false);

        try {
            $this->assertSame(0, DB::table('employees')->count());
            $this->assertSame(0, DB::table('grades')->count());
        } finally {
            $this->context()->syncDatabase();
        }
    }

    public function test_platform_work_sees_every_company_and_then_locks_again()
    {
        $this->context()->runAs($this->a, function (): void {
            $all = $this->context()->runAsPlatform(fn () => DB::table('employees')->count());

            $this->assertSame(5, $all);
            $this->assertSame(3, DB::table('employees')->count());   // back to company A only
        });
    }

    public function test_a_failed_transaction_does_not_leave_another_company_open()
    {
        $this->context()->runAs($this->a, function (): void {
            try {
                DB::transaction(fn () => $this->context()->runAs($this->b, function (): void {
                    DB::table('grades')->insert(['tenant_id' => $this->a->id, 'code' => 'Z', 'name' => 'Z', 'rank' => 9, 'created_at' => now(), 'updated_at' => now()]);
                }));
                $this->fail('The insert for another company should have been refused.');
            } catch (QueryException) {
                // expected: B's session may not write A's rows
            }

            $this->assertSame(3, DB::table('employees')->count());
            $this->assertSame(0, DB::table('employees')->where('tenant_id', $this->b->id)->count());
        });
    }

    public function test_an_exception_inside_run_as_restores_the_previous_company()
    {
        $this->context()->runAs($this->a, function (): void {
            try {
                $this->context()->runAs($this->b, fn () => throw new RuntimeException('boom'));
            } catch (RuntimeException) {
            }

            $this->assertSame(3, DB::table('employees')->count());
        });
    }

    public function test_every_table_with_company_data_is_locked_or_listed_as_app_only()
    {
        $withTenant = collect(DB::select(
            "select table_name from information_schema.columns where column_name = 'tenant_id' and table_schema = current_schema()"
        ))->pluck('table_name')->all();

        foreach ($withTenant as $table) {
            $this->assertTrue(
                in_array($table, RowLevelSecurity::TABLES, true) || array_key_exists($table, RowLevelSecurity::NOT_PROTECTED),
                "Table {$table} has a tenant_id but no row-level security. Add a policy (and it to RowLevelSecurity::TABLES), or list it in NOT_PROTECTED with a reason.",
            );
        }

        foreach (RowLevelSecurity::TABLES as $table) {
            $row = DB::selectOne(
                'select c.relrowsecurity as enabled, c.relforcerowsecurity as forced,
                        exists (select 1 from pg_policies p where p.tablename = c.relname and p.policyname = ?) as has_policy
                   from pg_class c where c.relname = ? and c.relnamespace = current_schema()::regnamespace',
                ['tenant_isolation', $table],
            );
            $this->assertNotNull($row, "Table {$table} does not exist.");
            $this->assertTrue($row->enabled && $row->forced && $row->has_policy, "Row-level security is not fully on for {$table}.");
        }
    }
}
