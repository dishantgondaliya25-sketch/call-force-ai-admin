<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_crud_and_soft_delete_organization(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN->value]);

        $createRes = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/organizations', [
            'name' => 'Acme Voice Labs',
            'email' => 'ops@acmevoice.test',
            'phone_number' => '+919876543210',
            'sms_enabled' => true,
            'call_transfer_enabled' => true,
            'caller_memory_enabled' => false,
            'concurrency_limit' => 8,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.slug', 'acme-voice-labs')
            ->assertJsonPath('data.sms_enabled', true);

        $orgId = $createRes->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/organizations/{$orgId}", [
                'name' => 'Acme Voice Labs Updated',
                'caller_memory_enabled' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Voice Labs Updated')
            ->assertJsonPath('data.caller_memory_enabled', true);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/organizations/{$orgId}")
            ->assertOk()
            ->assertJsonPath('data.id', $orgId);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/organizations/{$orgId}")
            ->assertOk();

        $this->assertSoftDeleted('organizations', ['id' => $orgId]);
    }

    public function test_organization_filtering_by_search_status_and_features(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN->value]);

        Organization::factory()->create([
            'name' => 'Alpha Telecom',
            'email' => 'alpha@tel.test',
            'phone_number' => '+919111111111',
            'status' => 'active',
            'sms_enabled' => true,
            'call_transfer_enabled' => false,
            'caller_memory_enabled' => true,
        ]);

        Organization::factory()->create([
            'name' => 'Beta Logistics',
            'email' => 'beta@log.test',
            'phone_number' => '+919222222222',
            'status' => 'inactive',
            'sms_enabled' => false,
            'call_transfer_enabled' => true,
            'caller_memory_enabled' => false,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/organizations?search=Alpha&status=active&sms_enabled=1&caller_memory_enabled=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Alpha Telecom');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/organizations?status=inactive&call_transfer_enabled=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Beta Logistics');
    }

    public function test_finance_cannot_manage_organizations_and_support_cannot_delete(): void
    {
        $finance = User::factory()->create(['role' => UserRole::FINANCE->value]);
        $support = User::factory()->create(['role' => UserRole::SUPPORT->value]);
        $org = Organization::factory()->create();

        $this->actingAs($finance, 'sanctum')->getJson('/api/v1/organizations')->assertStatus(403);
        $this->actingAs($finance, 'sanctum')->postJson('/api/v1/organizations', [])->assertStatus(403);

        $this->actingAs($support, 'sanctum')->getJson('/api/v1/organizations')->assertOk();
        $this->actingAs($support, 'sanctum')->deleteJson("/api/v1/organizations/{$org->id}")->assertStatus(403);
    }
}
