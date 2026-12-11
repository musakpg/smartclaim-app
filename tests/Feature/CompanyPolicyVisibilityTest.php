<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExpensePolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyPolicyVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function addPolicy(): ExpensePolicy
    {
        $category = Category::create(['name' => 'Meals & Entertainment', 'code' => 'MEAL']);

        return ExpensePolicy::create([
            'category_id' => $category->id,
            'monthly_budget_cap' => 500,
            'max_single_claim_limit' => 300,
            'is_active' => true,
            'validity_days' => 90,
            'date_violation_action' => 'warn',
        ]);
    }

    public function test_staff_can_view_claim_date_rules_read_only_but_cannot_open_or_save_manager_settings(): void
    {
        $policy = $this->addPolicy();
        $staff = User::factory()->create(['role' => 'Staff']);

        $this->actingAs($staff)->get(route('policy.index'))
            ->assertOk()
            ->assertSee('Claim Date Validity & Handling', false)
            ->assertSee('90 days')
            ->assertSee('about 3 months')
            ->assertSee('Flag for review')
            ->assertSee('Read-only policy')
            ->assertDontSee('Configure policy settings');

        $this->actingAs($staff)->get(route('manager.expense_policies'))->assertForbidden();
        $this->actingAs($staff)->put(route('manager.expense_policies.update', $policy->id), [
            'monthly_budget_cap' => 700,
            'max_single_claim_limit' => 400,
            'is_active' => 1,
            'validity_days' => 120,
            'date_violation_action' => 'block',
        ])->assertForbidden();

        $this->assertSame(90, (int) $policy->fresh()->validity_days);
        $this->assertSame('warn', $policy->fresh()->date_violation_action);
    }

    public function test_manager_can_view_policy_rules_and_open_the_protected_settings_editor(): void
    {
        $this->addPolicy();
        $manager = User::factory()->create(['role' => 'Manager']);

        $this->actingAs($manager)->get(route('policy.index'))
            ->assertOk()
            ->assertSee('90 days')
            ->assertSee('Configure policy settings')
            ->assertSee('Company Policy & Date Rules', false)
            ->assertSee(route('manager.expense_policies'));

        $this->get(route('manager.expense_policies'))
            ->assertOk()
            ->assertSee('name="validity_days"', false)
            ->assertSee('name="date_violation_action"', false)
            ->assertSee('Block submission')
            ->assertSee('Do not flag');
    }
}
