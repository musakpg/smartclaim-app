<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\ClaimItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_price_comparison_uses_only_approved_company_receipts(): void
    {
        $manager = User::factory()->create(['role' => 'Manager', 'is_demo' => false]);
        $staff = User::factory()->create(['role' => 'Staff', 'is_demo' => false]);

        $approved = Claim::create([
            'user_id' => $staff->user_id,
            'claim_type' => 'Receipt',
            'title' => 'Approved receipt',
            'merchant_name' => 'Approved Vendor',
            'amount' => 12.50,
            'status' => 'Approved',
            'is_demo' => false,
        ]);
        ClaimItem::create([
            'claim_id' => $approved->claim_id,
            'item_name' => 'Approved item',
            'quantity' => 1,
            'unit_price' => 12.50,
            'subtotal' => 12.50,
        ]);

        $pending = Claim::create([
            'user_id' => $staff->user_id,
            'claim_type' => 'Receipt',
            'title' => 'Pending receipt',
            'merchant_name' => 'Unverified Vendor',
            'amount' => 99.00,
            'status' => 'Pending',
            'is_demo' => false,
        ]);
        ClaimItem::create([
            'claim_id' => $pending->claim_id,
            'item_name' => 'Pending item',
            'quantity' => 1,
            'unit_price' => 99.00,
            'subtotal' => 99.00,
        ]);

        $response = $this->actingAs($manager)->get(route('manager.price_intelligence'));

        $response->assertOk();
        $comparisonData = $response->viewData('comparisonData');
        $topItems = $response->viewData('topFrequentItems');
        $this->assertCount(1, $comparisonData);
        $this->assertSame('Approved item', $comparisonData[0]->item_name);
        $this->assertCount(1, $topItems);
        $this->assertSame('Approved item', $topItems[0]->item_name);
    }

    public function test_non_string_item_search_does_not_break_the_page(): void
    {
        $manager = User::factory()->create(['role' => 'Manager']);

        $response = $this->actingAs($manager)->get('/manager/price-intelligence?search%5B%5D=unsafe');

        $response->assertOk();
    }
}
