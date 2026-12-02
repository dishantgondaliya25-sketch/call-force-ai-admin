<?php

namespace App\Services\Campaign;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Jobs\DispatchCampaignBatchJob;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CampaignControlService
{
    public function start(Campaign $campaign, ?int $userId = null): Campaign
    {
        $updated = DB::transaction(function () use ($campaign, $userId) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CampaignStatus::DRAFT->value) {
                throw new RuntimeException('Only draft campaigns can be started.');
            }

            $this->assertCanRun($locked);

            $locked->update([
                'status' => CampaignStatus::RUNNING->value,
                'started_at' => now(),
            ]);

            AuditLogger::log('campaign.started', $locked, ['status' => CampaignStatus::DRAFT->value], ['status' => CampaignStatus::RUNNING->value], $userId);

            return $locked;
        });

        DispatchCampaignBatchJob::dispatch($updated->id);

        return $updated->fresh();
    }

    public function pause(Campaign $campaign, ?int $userId = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $userId) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CampaignStatus::RUNNING->value) {
                throw new RuntimeException('Only running campaigns can be paused.');
            }

            $locked->update([
                'status' => CampaignStatus::PAUSED->value,
                'paused_at' => now(),
            ]);

            // Prevent dialing contacts that have not entered in_progress yet.
            CampaignContact::query()
                ->where('campaign_id', $locked->id)
                ->where('status', CampaignContactStatus::DIALING->value)
                ->update(['status' => CampaignContactStatus::PENDING->value]);

            AuditLogger::log('campaign.paused', $locked, ['status' => CampaignStatus::RUNNING->value], ['status' => CampaignStatus::PAUSED->value], $userId);

            return $locked->fresh();
        });
    }

    public function resume(Campaign $campaign, ?int $userId = null): Campaign
    {
        $updated = DB::transaction(function () use ($campaign, $userId) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== CampaignStatus::PAUSED->value) {
                throw new RuntimeException('Only paused campaigns can be resumed.');
            }

            $this->assertCanRun($locked);

            $locked->update([
                'status' => CampaignStatus::RUNNING->value,
            ]);

            AuditLogger::log('campaign.resumed', $locked, ['status' => CampaignStatus::PAUSED->value], ['status' => CampaignStatus::RUNNING->value], $userId);

            return $locked;
        });

        DispatchCampaignBatchJob::dispatch($updated->id);

        return $updated->fresh();
    }

    public function stop(Campaign $campaign, ?int $userId = null): Campaign
    {
        return DB::transaction(function () use ($campaign, $userId) {
            $locked = Campaign::query()->whereKey($campaign->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [CampaignStatus::COMPLETED->value, CampaignStatus::STOPPED->value], true)) {
                throw new RuntimeException('Campaign is already ' . $locked->status . '.');
            }

            $oldStatus = $locked->status;

            $locked->update([
                'status' => CampaignStatus::STOPPED->value,
                'stopped_at' => now(),
            ]);

            // Cancel pending and queued-dialing contacts; preserve completed/terminal call results.
            CampaignContact::query()
                ->where('campaign_id', $locked->id)
                ->whereIn('status', [
                    CampaignContactStatus::PENDING->value,
                    CampaignContactStatus::DIALING->value,
                ])
                ->update([
                    'status' => CampaignContactStatus::CANCELLED->value,
                    'final_status' => 'cancelled',
                ]);

            AuditLogger::log('campaign.stopped', $locked, ['status' => $oldStatus], ['status' => CampaignStatus::STOPPED->value], $userId);

            return $locked->fresh();
        });
    }

    private function assertCanRun(Campaign $campaign): void
    {
        $organization = $campaign->organization;
        $agent = $campaign->agent;

        if (! $organization || $organization->status !== 'active') {
            throw new RuntimeException('Organization must be active to run a campaign.');
        }

        if (! $agent || $agent->status !== 'active') {
            throw new RuntimeException('Assigned AI Agent must be active to run a campaign.');
        }

        $agentBusy = Campaign::query()
            ->where('agent_id', $campaign->agent_id)
            ->where('id', '!=', $campaign->id)
            ->whereIn('status', CampaignStatus::activeStatuses())
            ->exists();

        if ($agentBusy) {
            throw new RuntimeException('Only one active campaign is allowed per AI agent.');
        }
    }
}
