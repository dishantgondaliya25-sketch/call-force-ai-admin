<?php

namespace Tests\Feature;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Enums\UserRole;
use App\Jobs\DispatchCampaignBatchJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_pause_resume_and_stop_preserve_completed_calls(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN->value]);
        $org = Organization::factory()->create(['status' => 'active', 'concurrency_limit' => 3]);
        $agent = Agent::factory()->create(['organization_id' => $org->id, 'status' => 'active']);

        $csvContent = "phone_number,name,context\n+919876543210,Lead One,Demo\n+919876543210,Duplicate Lead,Dup\n+919876543211,Lead Two,Followup\n";
        $file = UploadedFile::fake()->createWithContent('contacts.csv', $csvContent);

        $createRes = $this->actingAs($admin, 'sanctum')->post('/api/v1/campaigns', [
            'name' => 'Spring Outreach',
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'outbound_phone_number' => '+919000000000',
            'max_attempts' => 3,
            'concurrency_limit' => 2,
            'contacts_file' => $file,
        ], ['Accept' => 'application/json']);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.total_contacts', 2)
            ->assertJsonPath('duplicates_removed', 1);

        $campaignId = $createRes->json('data.id');

        // Start
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/campaigns/{$campaignId}/start")
            ->assertOk()
            ->assertJsonPath('data.status', CampaignStatus::RUNNING->value);

        // Simulate one contact already completed while second remains pending
        $contacts = CampaignContact::query()->where('campaign_id', $campaignId)->orderBy('id')->get();
        $contacts[0]->update([
            'status' => CampaignContactStatus::ENDED->value,
            'attempt_count' => 1,
            'call_duration' => 90,
            'final_status' => 'answered',
        ]);

        // Pause
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/campaigns/{$campaignId}/pause")
            ->assertOk()
            ->assertJsonPath('data.status', CampaignStatus::PAUSED->value);

        // Resume
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/campaigns/{$campaignId}/resume")
            ->assertOk()
            ->assertJsonPath('data.status', CampaignStatus::RUNNING->value);

        // Stop cancels pending contact but preserves completed contact
        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/campaigns/{$campaignId}/stop")
            ->assertOk()
            ->assertJsonPath('data.status', CampaignStatus::STOPPED->value)
            ->assertJsonPath('progress.completed', 1)
            ->assertJsonPath('progress.cancelled', 1);

        $this->assertEquals(CampaignContactStatus::ENDED->value, $contacts[0]->fresh()->status);
        $this->assertEquals(CampaignContactStatus::CANCELLED->value, $contacts[1]->fresh()->status);
    }

    public function test_only_one_active_campaign_per_agent_and_org_concurrency_limit_enforced(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => UserRole::SUPER_ADMIN->value]);
        $org = Organization::factory()->create(['status' => 'active', 'concurrency_limit' => 2]);
        $agent1 = Agent::factory()->create(['organization_id' => $org->id, 'status' => 'active']);
        $agent2 = Agent::factory()->create(['organization_id' => $org->id, 'status' => 'active']);

        $campaign1 = Campaign::create([
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Campaign One',
            'outbound_phone_number' => '+919000000001',
            'status' => CampaignStatus::RUNNING->value,
            'max_attempts' => 3,
            'concurrency_limit' => 5,
            'total_contacts' => 4,
        ]);

        for ($i = 1; $i <= 4; $i++) {
            CampaignContact::create([
                'campaign_id' => $campaign1->id,
                'organization_id' => $org->id,
                'phone_number' => "+91987654320{$i}",
                'status' => CampaignContactStatus::PENDING->value,
            ]);
        }

        // Dispatch batch -> org concurrency_limit is 2, so only 2 contacts transition to dialing
        (new DispatchCampaignBatchJob($campaign1->id))->handle();

        $dialingCount = CampaignContact::query()
            ->where('campaign_id', $campaign1->id)
            ->where('status', CampaignContactStatus::DIALING->value)
            ->count();

        $this->assertEquals(2, $dialingCount);

        // Second campaign on SAME agent cannot start while campaign1 is active
        $campaignSameAgent = Campaign::create([
            'organization_id' => $org->id,
            'agent_id' => $agent1->id,
            'name' => 'Blocked Same Agent',
            'outbound_phone_number' => '+919000000002',
            'status' => CampaignStatus::DRAFT->value,
            'max_attempts' => 3,
            'concurrency_limit' => 2,
            'total_contacts' => 1,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/campaigns/{$campaignSameAgent->id}/start")
            ->assertStatus(422);

        // Creating a campaign with a phone number already active in campaign1 for same org is rejected
        $conflictCsv = UploadedFile::fake()->createWithContent('conflict.csv', "phone_number,name\n+919876543201,Conflict\n");

        $this->actingAs($admin, 'sanctum')->post('/api/v1/campaigns', [
            'name' => 'Phone Conflict Campaign',
            'organization_id' => $org->id,
            'agent_id' => $agent2->id,
            'outbound_phone_number' => '+919000000003',
            'contacts_file' => $conflictCsv,
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }
}
