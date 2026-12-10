<?php

namespace Tests\Feature;

use App\Models\{User, Claim, Category, ExpensePolicy, AuditLog};
use App\Services\{ClaimReviewService, GeminiChatbotService, ChatbotActionService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClaimPhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $claimFields = [], array $policyFields = []): array
    {
        $staff = User::factory()->create(['role' => 'Staff']);
        $category = Category::create(['name' => 'Office supplies', 'code' => 'OFFICE']);
        $policy = ExpensePolicy::create(array_merge(['category_id' => $category->id, 'monthly_budget_cap' => 500, 'max_single_claim_limit' => 300, 'is_active' => true, 'validity_days' => 90, 'date_violation_action' => 'warn'], $policyFields));
        $claim = Claim::create(array_merge(['user_id' => $staff->user_id, 'category_id' => $category->id, 'predicted_category' => $category->name, 'title' => 'Office stationery', 'merchant_name' => 'Example Store', 'amount' => 25, 'status' => 'Pending', 'transaction_date' => today()->toDateString()], $claimFields));
        return [$staff, $claim, $policy];
    }

    public function test_configurable_validity_boundary_future_and_block_policy(): void
    {
        [$staff, $claim, $policy] = $this->fixture(['transaction_date' => today()->subDays(90)->toDateString()]);
        $service = app(ClaimReviewService::class);
        $service->apply($claim);
        $this->assertFalse(collect($claim->fraud_flags)->contains('flag_type', 'CLAIM_DATE_INVALID'));
        $claim->transaction_date = today()->subDays(91);
        $service->apply($claim);
        $this->assertTrue(collect($claim->fraud_flags)->contains('flag_type', 'CLAIM_DATE_INVALID'));
        $policy->update(['validity_days' => 120]);
        $service->apply($claim);
        $this->assertFalse(collect($claim->fraud_flags)->contains('flag_type', 'CLAIM_DATE_INVALID'));
        $policy->update(['date_violation_action' => 'block']);
        $claim->transaction_date = today()->addDay();
        $this->expectException(ValidationException::class);
        $service->apply($claim);
    }

    public function test_near_duplicate_creates_review_warning_without_rejecting_or_exposing_to_staff(): void
    {
        [$staff, $claim] = $this->fixture();
        $copy = $claim->replicate();
        $copy->user_id = User::factory()->create(['role' => 'Staff'])->user_id;
        $copy->merchant_name = 'EXAMPLE-STORE';
        $copy->amount = 25.04;
        $copy->save();
        app(ClaimReviewService::class)->apply($copy);
        $flag = collect($copy->fraud_flags)->firstWhere('flag_type', 'SOFT_DUPLICATE_CANDIDATE');
        $this->assertSame($claim->claim_id, $flag['matched_claim_id']);
        $this->assertSame('Pending', $copy->status);
        $this->actingAs($staff);
        $denied = app(ChatbotActionService::class)->executeAction('check_claim_status', ['claim_id' => $copy->claim_id]);
        $this->assertNotEquals('success', $denied['status']);
    }

    public function test_review_edits_and_status_are_atomic_and_audit_uses_actual_before_value(): void
    {
        [$staff, $claim] = $this->fixture();
        $finance = User::factory()->create(['role' => 'Finance']);
        $this->actingAs($finance)->post(route('finance.claims.status', $claim->claim_id), [
            'status' => 'Approved', 'remarks' => 'OCR correction checked',
            'review_edits' => ['merchant_name' => 'Corrected Store', 'amount' => 37.50, 'transaction_date' => today()->toDateString(), 'business_purpose' => 'Team supplies'],
        ])->assertRedirect();
        $this->assertSame('Pre-Approved', $claim->fresh()->status);
        $this->assertSame('37.50', $claim->fresh()->amount);
        $log = AuditLog::where('claim_id', $claim->claim_id)->where('action', 'CLAIM_Pre-Approved')->firstOrFail();
        $this->assertSame('Pending', $log->old_values['status']);
        $this->assertSame('25.00', $log->old_values['amount']);
        $this->assertSame('Finance', $log->new_values['actor_role']);
        $this->assertArrayHasKey('recorded_at', $log->new_values);
    }

    public function test_policy_block_rolls_back_reviewer_edits_and_approval(): void
    {
        [$staff, $claim] = $this->fixture([], ['date_violation_action' => 'block']);
        $manager = User::factory()->create(['role' => 'Manager']);
        $this->actingAs($manager)->postJson(route('manager.claims.status', $claim->claim_id), [
            'status' => 'Approved',
            'review_edits' => ['merchant_name' => 'Changed', 'amount' => 40, 'transaction_date' => today()->subDays(100)->toDateString()],
        ])->assertUnprocessable();
        $this->assertSame('Pending', $claim->fresh()->status);
        $this->assertSame('Example Store', $claim->fresh()->merchant_name);
        $this->assertSame(0, AuditLog::where('claim_id', $claim->claim_id)->where('action', 'CLAIM_Approved')->count());
    }

    public function test_staff_cannot_edit_decide_or_access_other_staff_files(): void
    {
        [$staff, $claim] = $this->fixture();
        $other = User::factory()->create(['role' => 'Staff']);
        $this->actingAs($other)->post(route('manager.claims.status', $claim->claim_id), ['status' => 'Approved'])->assertForbidden();
        $this->actingAs($other)->post(route('finance.claims.status', $claim->claim_id), ['status' => 'Approved'])->assertForbidden();
        $this->assertSame('Pending', $claim->fresh()->status);
    }

    public function test_structured_rejection_and_revision_keep_notes_and_before_after_status(): void
    {
        [$staff, $claim] = $this->fixture();
        $manager = User::factory()->create(['role' => 'Manager']);
        $this->actingAs($manager)->post(route('manager.claims.status', $claim->claim_id), ['status' => 'REVISION_REQUIRED', 'revision_reason' => 'Receipt unclear', 'remarks' => 'Please attach a readable copy'])->assertRedirect();
        $this->assertSame('REVISION_REQUIRED', $claim->fresh()->status);
        $log = AuditLog::where('claim_id', $claim->claim_id)->latest('id')->firstOrFail();
        $this->assertSame('Pending', $log->old_values['status']);
        $this->assertSame('Please attach a readable copy', $log->new_values['remarks']);
        $claim->refresh()->update(['status' => 'Pending']);
        $this->actingAs(User::factory()->create(['role' => 'Finance']))->post(route('finance.claims.status', $claim->claim_id), ['status' => 'Rejected', 'rejection_reason' => 'Not business expense', 'remarks' => 'Personal purchase confirmed'])->assertRedirect();
        $this->assertSame('Rejected', $claim->fresh()->status);
    }

    public function test_new_topic_invalidates_old_approval_and_expired_confirm_does_not_mutate(): void
    {
        [$staff, $claim] = $this->fixture();
        $manager = User::factory()->create(['role' => 'Manager']);
        $pending = ['tool' => 'final_approve_claim', 'args' => ['claim_id' => $claim->claim_id], 'claim_id' => $claim->claim_id, 'user_id' => $manager->user_id, 'created_at' => now()->timestamp];
        $mock = $this->createMock(GeminiChatbotService::class);
        $mock->method('chat')->willReturn(['reply' => 'Policy response', 'history' => [], 'action_executed' => null]);
        $this->app->instance(GeminiChatbotService::class, $mock);
        $this->actingAs($manager)->withSession(['chatbot_pending_approval' => $pending])->postJson(route('chatbot.message'), ['message' => 'What are the mileage rates?'])->assertOk();
        $this->assertNull(session('chatbot_pending_approval'));
        $pending['created_at'] = now()->subSeconds(config('claims.confirmation_timeout_seconds') + 1)->timestamp;
        $this->withSession(['chatbot_pending_approval' => $pending])->postJson(route('chatbot.message'), ['message' => 'Confirm', 'approval_confirmation' => 'confirm', 'approval_confirmation_id' => $claim->claim_id])->assertJsonPath('confirmation_status', 'expired');
        $this->assertSame('Pending', $claim->fresh()->status);
    }

    public function test_confirmation_detects_claim_change_since_preview(): void
    {
        [$staff, $claim] = $this->fixture();
        $manager = User::factory()->create(['role' => 'Manager']);
        $this->actingAs($manager);
        $preview = app(ChatbotActionService::class)->previewApprovalAction('final_approve_claim', ['claim_id' => $claim->claim_id]);
        $pending = ['tool' => 'final_approve_claim', 'args' => $preview['args'], 'claim_id' => $claim->claim_id, 'user_id' => $manager->user_id, 'fingerprint' => $preview['fingerprint'], 'created_at' => now()->timestamp];
        $claim->update(['amount' => 99]);
        $this->withSession(['chatbot_pending_approval' => $pending])->postJson(route('chatbot.message'), ['message' => 'Confirm', 'approval_confirmation' => 'confirm', 'approval_confirmation_id' => $claim->claim_id])->assertJsonPath('confirmation_status', 'expired');
        $this->assertSame('Pending', $claim->fresh()->status);
    }

    public function test_flag_formatter_reads_structured_reasons_and_ignores_check_only_flags(): void
    {
        $reply = app(GeminiChatbotService::class)->formatActionResponse('check_claim_status', ['status' => 'success', 'claims' => [['claim_id' => 10, 'amount' => 25, 'merchant_name' => 'Store', 'status' => 'Pending', 'fraud_flags' => [
            ['flag_type' => 'SOFT_DUPLICATE_CHECKED', 'severity' => 'INFO', 'description' => 'Check only'],
            ['flag_type' => 'SOFT_DUPLICATE_CANDIDATE', 'severity' => 'MEDIUM', 'description' => 'Possible duplicate / Kemungkinan pendua'],
        ]]]], 'kenapa tuntutan aku kena flag');
        $this->assertStringContainsString('Kemungkinan pendua', $reply);
        $this->assertStringNotContainsString('Array', $reply);
        $this->assertStringNotContainsString('Check only', $reply);
    }
}
