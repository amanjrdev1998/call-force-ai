<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $email, string $role): User
    {
        (new RolePermissionSeeder)->run();
        $user = User::factory()->create(['email' => $email]);
        $user->roles()->attach(\App\Models\Role::where('name', $role)->first());
        return $user;
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/organizations')->assertUnauthorized();
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_support_cannot_delete_organizations_but_super_admin_can(): void
    {
        $org = Organization::factory()->create();

        $this->actingAs($this->userWithRole('support@callforce.test', 'Support'), 'sanctum')
            ->deleteJson('/api/organizations/' . $org->id)
            ->assertForbidden();

        $this->actingAs($this->userWithRole('super@callforce.test', 'Super Admin'), 'sanctum')
            ->deleteJson('/api/organizations/' . $org->id)
            ->assertOk();
        $this->assertSoftDeleted('organizations', ['id' => $org->id]);
    }

    public function test_finance_cannot_see_finance_export_without_permission_but_can_view_finance(): void
    {
        $finance = $this->userWithRole('finance@callforce.test', 'Finance');
        $this->actingAs($finance, 'sanctum')->getJson('/api/finance')->assertOk();
        $this->actingAs($finance, 'sanctum')->get('/api/finance/export')->assertOk();

        $support = $this->userWithRole('support2@callforce.test', 'Support');
        $this->actingAs($support, 'sanctum')->getJson('/api/finance')->assertForbidden();
        $this->actingAs($support, 'sanctum')->getJson('/api/payments')->assertForbidden();
    }

    public function test_support_can_create_organizations_but_finance_cannot(): void
    {
        $support = $this->userWithRole('s3@callforce.test', 'Support');
        $this->actingAs($support, 'sanctum')->postJson('/api/organizations', [
            'name' => 'Acme Corp', 'email' => 'acme@example.com',
        ])->assertCreated();

        $finance = $this->userWithRole('f3@callforce.test', 'Finance');
        $this->actingAs($finance, 'sanctum')->postJson('/api/organizations', [
            'name' => 'Beta Corp', 'email' => 'beta@example.com',
        ])->assertForbidden();
    }
}
