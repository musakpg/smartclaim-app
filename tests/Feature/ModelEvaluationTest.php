<?php

namespace Tests\Feature;

use App\Models\AiFeedback;
use App\Models\Category;
use App\Models\Claim;
use App\Models\ModelBenchmark;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelEvaluationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_manager_can_access_model_evaluation_dashboard_successfully()
    {
        $manager = User::factory()->create(['role' => 'Manager']);

        $response = $this->actingAs($manager)->get(route('manager.model-evaluation'));

        $response->assertStatus(200);
        $response->assertViewIs('manager.model-evaluation');
        $response->assertSee('Model Evaluation Dashboard');
        $response->assertSee('Category Accuracy');
        $response->assertSee('Confusion Matrix');
        $response->assertSee('Continuous Active Learning Feedback Ledger');
    }

    public function test_benchmark_run_does_not_claim_success_without_labeled_samples()
    {
        $manager = User::factory()->create(['role' => 'Manager']);

        $response = $this->actingAs($manager)->post(route('manager.model-evaluation.run'));

        $response->assertRedirect(route('manager.model-evaluation'))
            ->assertSessionHasErrors('benchmark');
        $this->assertSame(0, ModelBenchmark::count());
    }

    public function test_health_metrics_include_live_claim_and_correction_telemetry()
    {
        $manager = User::factory()->create(['role' => 'Manager']);
        $staff = User::factory()->create(['role' => 'Staff']);
        $claim = Claim::create([
            'user_id' => $staff->user_id,
            'claim_type' => 'Receipt',
            'title' => 'Test receipt',
            'amount' => 20,
            'status' => 'Pending',
        ]);
        AiFeedback::recordDiscrepancy($claim->claim_id, null, $staff->user_id, 'category', 'Fuel', 'Meals', 90, 'OCR text');

        $response = $this->actingAs($manager)->get(route('manager.api.benchmark.metrics'));
        $response->assertOk()->assertJsonPath('live_telemetry.claims_processed', 1)
            ->assertJsonPath('live_telemetry.category_corrections', 1)
            ->assertJsonPath('live_telemetry.amount_corrections', 0);
    }

    public function test_model_evaluation_dataset_can_be_exported_as_csv_and_json()
    {
        $manager = User::factory()->create(['role' => 'Manager']);

        // Test CSV export
        $csvResponse = $this->actingAs($manager)->get(route('manager.model-evaluation.export', ['format' => 'csv']));
        $csvResponse->assertStatus(200);
        $this->assertTrue(str_contains($csvResponse->headers->get('content-type'), 'text/csv'));

        // Test JSON export
        $jsonResponse = $this->actingAs($manager)->get(route('manager.model-evaluation.export', ['format' => 'json']));
        $jsonResponse->assertStatus(200);
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $jsonResponse->baseResponse);
        ob_start();
        $jsonResponse->baseResponse->sendContent();
        $jsonBody = ob_get_clean();
        $this->assertSame(['exported_at', 'total_samples', 'dataset'], array_keys(json_decode($jsonBody, true)));
        $this->assertStringNotContainsString('Staff User', $jsonBody);
    }

    public function test_claim_submission_discrepancy_is_recorded_in_ai_feedback()
    {
        $staff = User::firstOrCreate(
            ['email' => 'staff_eval@aeroart.com'],
            ['name' => 'Staff Eval', 'password' => bcrypt('password'), 'role' => 'Staff']
        );

        $category = Category::firstOrCreate(
            ['name' => 'Meals & Entertainment'],
            ['code' => 'meals', 'is_active' => true]
        );

        // Simulate discrepancy: OCR predicted 'Office Supplies' but user selected 'Meals & Entertainment',
        // and OCR amount predicted 50.00 but user corrected to 55.00
        $discrepancy = AiFeedback::recordDiscrepancy(
            null,
            'INV-TEST-001',
            $staff->user_id,
            'category',
            'Office Supplies',
            'Meals & Entertainment',
            85.00,
            'Sample raw OCR text from receipt'
        );

        $this->assertNotNull($discrepancy);
        $this->assertDatabaseHas('ai_feedback', [
            'field_name' => 'category',
            'predicted_value' => 'Office Supplies',
            'actual_value' => 'Meals & Entertainment',
            'correction_status' => 'corrected_by_staff',
        ]);
    }
}
