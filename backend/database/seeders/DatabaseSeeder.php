<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Package;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolePermissionSeeder::class, AdminUserSeeder::class]);

        // Packages
        $packages = [
            ['name' => 'Starter', 'price' => 49.00, 'credits' => 1000, 'status' => 'active'],
            ['name' => 'Growth', 'price' => 99.00, 'credits' => 2500, 'status' => 'active'],
            ['name' => 'Business', 'price' => 199.00, 'credits' => 6000, 'status' => 'active'],
            ['name' => 'Scale', 'price' => 499.00, 'credits' => 18000, 'status' => 'active'],
            ['name' => 'Legacy', 'price' => 29.00, 'credits' => 500, 'status' => 'inactive'],
        ];
        foreach ($packages as $p) {
            Package::firstOrCreate(['name' => $p['name']], $p);
        }

        // 50 organizations, 200 agents (4 per org, deterministic).
        $orgs = Organization::factory()->count(50)->create();
        $agents = collect();
        foreach ($orgs as $org) {
            $agents = $agents->merge(Agent::factory()->count(4)->create(['organization_id' => $org->id]));
        }

        // 20,000 call transactions, chunked raw inserts (fast, no 20k models).
        // Profit = revenue - cost, computed here to match the model hook.
        $agentIds = $agents->pluck('id')->all();
        $agentOrg = $agents->pluck('organization_id', 'id')->all();
        $now = now();
        for ($chunk = 0; $chunk < 40; $chunk++) {
            $rows = [];
            for ($i = 0; $i < 500; $i++) {
                $agentId = $agentIds[array_rand($agentIds)];
                $duration = random_int(20, 300);
                $cost = round($duration * 0.02, 2);
                $revenue = round($duration * 0.05, 2);
                $calledAt = now()->subDays(random_int(0, 330))->subHours(random_int(0, 23));
                $rows[] = [
                    'organization_id' => $agentOrg[$agentId],
                    'agent_id' => $agentId,
                    'campaign_id' => null,
                    'duration_seconds' => $duration,
                    'cost' => $cost,
                    'revenue' => $revenue,
                    'profit' => round($revenue - $cost, 2),
                    'status' => ['ended', 'ended', 'ended', 'declined', 'unanswered', 'failed'][array_rand([0, 1, 2, 3, 4, 5])],
                    'called_at' => $calledAt,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('call_transactions')->insert($rows);
        }

        // A demo campaign with contacts (completed).
        $firstOrg = $orgs->first();
        $firstAgent = $agents->where('organization_id', $firstOrg->id)->first();
        $campaign = Campaign::create([
            'organization_id' => $firstOrg->id,
            'agent_id' => $firstAgent->id,
            'name' => 'Demo Outreach — November',
            'outbound_number' => '+15550001001',
            'status' => 'completed',
            'concurrency_limit' => 5,
            'total_contacts' => 25,
            'processed_contacts' => 25,
        ]);
        $contacts = [];
        for ($i = 1; $i <= 25; $i++) {
            $contacts[] = [
                'campaign_id' => $campaign->id,
                'phone' => '+1555' . str_pad((string) (1000000 + $i), 7, '0', STR_PAD_LEFT),
                'name' => 'Contact ' . $i,
                'context' => json_encode(['context' => 'Demo lead']),
                'custom_fields' => json_encode(['source' => 'seed']),
                'status' => ['ended', 'declined', 'unanswered'][array_rand([0, 1, 2])],
                'attempts' => 1,
                'duration_seconds' => random_int(0, 120),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        CampaignContact::insert($contacts);
    }
}
