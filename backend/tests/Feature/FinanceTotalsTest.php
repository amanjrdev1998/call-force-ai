<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_totals_margin_and_profit_loss_filters(): void
    {
        (new RolePermissionSeeder)->run();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'Super Admin')->first());

        $org = Organization::factory()->create();
        $agent = Agent::factory()->create(['organization_id' => $org->id]);

        // Two profitable calls (revenue 5.00, cost 2.00) and one loss-making
        // call (revenue 1.00, cost 2.00). Profit is stored by the model hook.
        foreach ([['revenue' => 5.00, 'cost' => 2.00], ['revenue' => 5.00, 'cost' => 2.00]] as $row) {
            CallTransaction::create(array_merge($row, [
                'organization_id' => $org->id, 'agent_id' => $agent->id,
                'duration_seconds' => 100, 'status' => 'ended', 'called_at' => now(),
            ]));
        }
        CallTransaction::create([
            'organization_id' => $org->id, 'agent_id' => $agent->id,
            'duration_seconds' => 40, 'revenue' => 1.00, 'cost' => 2.00,
            'status' => 'ended', 'called_at' => now(),
        ]);

        $res = $this->actingAs($admin, 'sanctum')->getJson('/api/finance/totals');
        $res->assertOk();
        // revenue 11, cost 6, profit 5, margin 5/11*100 = 45.45
        $this->assertEquals(11.0, $res->json('totals.revenue'));
        $this->assertEquals(6.0, $res->json('totals.cost'));
        $this->assertEquals(5.0, $res->json('totals.profit'));
        $this->assertEquals(45.45, $res->json('totals.margin_percent'));
        $this->assertEquals(3, $res->json('totals.calls'));

        $profitOnly = $this->actingAs($admin, 'sanctum')->getJson('/api/finance/totals?profit_filter=profit');
        $this->assertEquals(2, $profitOnly->json('totals.calls'));
        $this->assertEquals(6.0, $profitOnly->json('totals.profit'));

        $lossOnly = $this->actingAs($admin, 'sanctum')->getJson('/api/finance/totals?profit_filter=loss');
        $this->assertEquals(1, $lossOnly->json('totals.calls'));
        $this->assertEquals(-1.0, $lossOnly->json('totals.profit'));

        $byOrg = $res->json('by_organization');
        $this->assertCount(1, $byOrg);
        $this->assertEquals(45.45, $byOrg[0]['margin_percent']);
    }
}
