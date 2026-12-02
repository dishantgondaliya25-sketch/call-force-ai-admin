<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_ledger_calculates_totals_and_margin_correctly(): void
    {
        $finance = User::factory()->create(['role' => UserRole::FINANCE->value]);
        $org = Organization::factory()->create(['name' => 'Apex AI Corp']);
        $agent = Agent::factory()->create(['organization_id' => $org->id]);

        CallTransaction::create([
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'call_id' => 'CALL-FIN-1',
            'direction' => 'outbound',
            'from_number' => '+919000000001',
            'to_number' => '+919000000002',
            'call_duration' => 120,
            'cost' => 2.00,
            'revenue' => 10.00,
            'profit' => 8.00,
            'status' => 'answered',
            'transaction_date' => now(),
        ]);

        CallTransaction::create([
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'call_id' => 'CALL-FIN-2',
            'direction' => 'outbound',
            'from_number' => '+919000000001',
            'to_number' => '+919000000003',
            'call_duration' => 0,
            'cost' => 1.00,
            'revenue' => 0.00,
            'profit' => -1.00,
            'status' => 'failed',
            'transaction_date' => now(),
        ]);

        // Total revenue = 10.00, cost = 3.00, profit = 7.00, margin = 70%
        $res = $this->actingAs($finance, 'sanctum')->getJson('/api/v1/finance/ledger');
        $res->assertOk()
            ->assertJsonPath('summary.total_calls', 2)
            ->assertJsonPath('summary.total_revenue', 10)
            ->assertJsonPath('summary.total_cost', 3)
            ->assertJsonPath('summary.total_profit', 7)
            ->assertJsonPath('summary.margin_percentage', 70);

        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/v1/finance/ledger?pnl_filter=loss_only')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.call_id', 'CALL-FIN-2');

        $this->actingAs($finance, 'sanctum')
            ->getJson('/api/v1/finance/organizations')
            ->assertOk()
            ->assertJsonPath('data.0.total_profit', 7)
            ->assertJsonPath('data.0.margin_percentage', 70);
    }

    public function test_support_role_gets_403_on_finance_endpoints(): void
    {
        $support = User::factory()->create(['role' => UserRole::SUPPORT->value]);
        $this->actingAs($support, 'sanctum')->getJson('/api/v1/finance/ledger')->assertStatus(403);
        $this->actingAs($support, 'sanctum')->getJson('/api/v1/finance/organizations')->assertStatus(403);
        $this->actingAs($support, 'sanctum')->getJson('/api/v1/finance/export')->assertStatus(403);
    }
}
