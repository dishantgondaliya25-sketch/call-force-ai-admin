<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_with_valid_credentials(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@callforce.test',
            'password' => 'Password@123',
            'role' => UserRole::SUPER_ADMIN->value,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@callforce.test',
            'password' => 'Password@123',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.id', $admin->id)
            ->assertJsonPath('user.role', 'super_admin');
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'admin@callforce.test',
            'password' => 'Password@123',
            'role' => UserRole::SUPER_ADMIN->value,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@callforce.test',
            'password' => 'WrongPassword',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Invalid email or password.');
    }

    public function test_inactive_admin_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'inactive@callforce.test',
            'password' => 'Password@123',
            'role' => UserRole::SUPPORT->value,
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@callforce.test',
            'password' => 'Password@123',
        ]);

        $response->assertStatus(403);
    }

    public function test_non_super_admin_cannot_access_admin_users_audit_logs_or_settings(): void
    {
        $finance = User::factory()->create(['role' => UserRole::FINANCE->value]);
        $support = User::factory()->create(['role' => UserRole::SUPPORT->value]);

        foreach ([$finance, $support] as $user) {
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/admin-users')->assertStatus(403);
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/audit-logs')->assertStatus(403);
            $this->actingAs($user, 'sanctum')->getJson('/api/v1/settings')->assertStatus(403);
        }

        $superAdmin = User::factory()->create(['role' => UserRole::SUPER_ADMIN->value]);
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/admin-users')->assertOk();
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/audit-logs')->assertOk();
        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/settings')->assertOk();
    }
}
