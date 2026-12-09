<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoResetCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_reset_removes_only_known_qa_account_and_preserves_core_users_and_history(): void
    {
        foreach ([
            'manager@aeroart.com' => 'Manager',
            'finance@aeroart.com' => 'Finance',
            'staff@aeroart.com' => 'Staff',
        ] as $email => $role) {
            User::factory()->create(['email' => $email, 'role' => $role]);
        }

        $staff = User::where('email', 'staff@aeroart.com')->firstOrFail();
        for ($i = 1; $i <= 12; $i++) {
            Claim::create([
                'user_id' => $staff->user_id,
                'title' => "Historical claim {$i}",
                'claim_type' => 'Receipt',
                'amount' => 25 + $i,
                'status' => 'Reimbursed',
            ]);
        }

        $qaUser = User::factory()->create(['email' => 'newstaff.demo@aeroart.com', 'role' => 'Staff']);
        Claim::create([
            'user_id' => $qaUser->user_id,
            'title' => 'QA claim',
            'claim_type' => 'Receipt',
            'amount' => 10,
            'status' => 'Pending',
        ]);

        $this->artisan('smartclaim:demo-reset', ['--force' => true])->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['email' => 'newstaff.demo@aeroart.com']);
        $this->assertDatabaseHas('users', ['email' => 'manager@aeroart.com']);
        $this->assertDatabaseHas('users', ['email' => 'finance@aeroart.com']);
        $this->assertDatabaseHas('users', ['email' => 'staff@aeroart.com']);
        $this->assertSame(10, Claim::count());
    }
}
