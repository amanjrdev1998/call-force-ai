<?php

namespace Tests\Feature;

use App\Jobs\DialCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignPauseStopTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        (new RolePermissionSeeder)->run();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'Super Admin')->first());

        return $admin;
    }

    private function csv(array $phones): UploadedFile
    {
        $content = "phone,name,context\n";
        foreach ($phones as $i => $phone) {
            $content .= "{$phone},Person {$i},hello\n";
        }

        return UploadedFile::fake()->createWithContent('contacts.csv', $content);
    }

    public function test_csv_upload_validates_dedupes_and_caps(): void
    {
        $admin = $this->admin();
        $org = Organization::factory()->create();
        $agent = Agent::factory()->create(['organization_id' => $org->id]);

        $res = $this->actingAs($admin, 'sanctum')->post('/api/campaigns', [
            'name' => 'Test Campaign',
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'outbound_number' => '+15550001000',
            'file' => $this->csv(['+15550001111', '+15550001111', 'not-a-phone', '+15550002222']),
        ]);
        $res->assertCreated();
        $this->assertEquals(2, $res->json('imported'));
        $this->assertCount(2, $res->json('rejected_rows')); // 1 duplicate + 1 invalid
        $this->assertEquals(2, CampaignContact::count());
    }

    public function test_one_active_campaign_per_agent_is_enforced(): void
    {
        // Fake the queue: with a sync queue the first campaign's job would
        // finish instantly and mark it completed, so the block would not trigger.
        Queue::fake();
        $admin = $this->admin();
        $org = Organization::factory()->create();
        $agent = Agent::factory()->create(['organization_id' => $org->id]);

        $this->actingAs($admin, 'sanctum')->post('/api/campaigns', [
            'name' => 'First', 'organization_id' => $org->id, 'agent_id' => $agent->id,
            'outbound_number' => '+15550001000',
            'file' => $this->csv(['+15550001111']),
        ])->assertCreated();

        $this->actingAs($admin, 'sanctum')->post('/api/campaigns', [
            'name' => 'Second', 'organization_id' => $org->id, 'agent_id' => $agent->id,
            'outbound_number' => '+15550001000',
            'file' => $this->csv(['+15550003333']),
        ])->assertStatus(422);
    }

    public function test_pause_stops_dialing_and_stop_cancels_pending(): void
    {
        $admin = $this->admin();
        $org = Organization::factory()->create();
        $agent = Agent::factory()->create(['organization_id' => $org->id]);
        $campaign = Campaign::create([
            'organization_id' => $org->id, 'agent_id' => $agent->id,
            'name' => 'Pause Test', 'outbound_number' => '+15550001000',
            'status' => 'active', 'total_contacts' => 3,
        ]);
        foreach (['+15550001111', '+15550002222', '+15550003333'] as $phone) {
            CampaignContact::create(['campaign_id' => $campaign->id, 'phone' => $phone, 'status' => 'pending']);
        }

        // Pause: job must not dial anything.
        $this->actingAs($admin, 'sanctum')->postJson('/api/campaigns/' . $campaign->id . '/pause')->assertOk();
        (new DialCampaignJob($campaign->id))->handle(new \App\Services\FakeDialer());
        $this->assertEquals(3, CampaignContact::where('campaign_id', $campaign->id)->where('status', 'pending')->count());

        // Resume + run the job synchronously: contacts leave pending.
        $this->actingAs($admin, 'sanctum')->postJson('/api/campaigns/' . $campaign->id . '/resume')->assertOk();
        // QUEUE_CONNECTION=sync in tests, so resume already dispatched once;
        // run the job directly to be deterministic.
        (new DialCampaignJob($campaign->id))->handle(new \App\Services\FakeDialer());
        $this->assertLessThan(3, CampaignContact::where('campaign_id', $campaign->id)->where('status', 'pending')->count());

        // Stop a fresh campaign: remaining pending contacts become cancelled.
        $campaign2 = Campaign::create([
            'organization_id' => $org->id, 'agent_id' => $agent->id,
            'name' => 'Stop Test', 'outbound_number' => '+15550001000',
            'status' => 'active', 'total_contacts' => 2,
        ]);
        foreach (['+15550004444', '+15550005555'] as $phone) {
            CampaignContact::create(['campaign_id' => $campaign2->id, 'phone' => $phone, 'status' => 'pending']);
        }
        $this->actingAs($admin, 'sanctum')->postJson('/api/campaigns/' . $campaign2->id . '/stop')->assertOk();
        $this->assertEquals('stopped', $campaign2->fresh()->status);
        $this->assertEquals(2, CampaignContact::where('campaign_id', $campaign2->id)->where('status', 'cancelled')->count());
        // Stopped campaign's job must not dial.
        (new DialCampaignJob($campaign2->id))->handle(new \App\Services\FakeDialer());
        $this->assertEquals(2, CampaignContact::where('campaign_id', $campaign2->id)->where('status', 'cancelled')->count());
    }
}
