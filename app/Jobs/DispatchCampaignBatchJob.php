<?php

namespace App\Jobs;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class DispatchCampaignBatchJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $campaignId)
    {
    }

    public function handle(): void
    {
        $contactIdsToDispatch = [];

        DB::transaction(function () use (&$contactIdsToDispatch) {
            $campaign = Campaign::query()->whereKey($this->campaignId)->lockForUpdate()->first();
            if (! $campaign || $campaign->status !== CampaignStatus::RUNNING->value) {
                return;
            }

            $organization = Organization::query()->whereKey($campaign->organization_id)->lockForUpdate()->first();
            if (! $organization || $organization->status !== 'active') {
                return;
            }

            $inFlightCount = CampaignContact::query()
                ->where('organization_id', $organization->id)
                ->whereIn('status', CampaignContactStatus::inFlightStatuses())
                ->count();

            $effectiveLimit = min((int) $organization->concurrency_limit, (int) $campaign->concurrency_limit);
            $availableSlots = max(0, $effectiveLimit - $inFlightCount);

            if ($availableSlots === 0) {
                return;
            }

            $pendingContacts = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', CampaignContactStatus::PENDING->value)
                ->orderBy('id')
                ->limit($availableSlots)
                ->lockForUpdate()
                ->get();

            if ($pendingContacts->isEmpty()) {
                $remainingActive = CampaignContact::query()
                    ->where('campaign_id', $campaign->id)
                    ->whereIn('status', [
                        CampaignContactStatus::PENDING->value,
                        CampaignContactStatus::DIALING->value,
                        CampaignContactStatus::IN_PROGRESS->value,
                    ])
                    ->exists();

                if (! $remainingActive) {
                    $campaign->update([
                        'status' => CampaignStatus::COMPLETED->value,
                        'completed_at' => now(),
                    ]);
                }

                return;
            }

            foreach ($pendingContacts as $contact) {
                $conflictExists = CampaignContact::query()
                    ->join('campaigns', 'campaign_contacts.campaign_id', '=', 'campaigns.id')
                    ->where('campaign_contacts.organization_id', $organization->id)
                    ->where('campaign_contacts.phone_number', $contact->phone_number)
                    ->where('campaign_contacts.campaign_id', '!=', $campaign->id)
                    ->whereIn('campaigns.status', CampaignStatus::activeStatuses())
                    ->whereIn('campaign_contacts.status', [
                        CampaignContactStatus::PENDING->value,
                        CampaignContactStatus::DIALING->value,
                        CampaignContactStatus::IN_PROGRESS->value,
                    ])
                    ->exists();

                if ($conflictExists) {
                    $contact->update([
                        'status' => CampaignContactStatus::CANCELLED->value,
                        'final_status' => 'cancelled',
                        'error_details' => 'Phone number already active in another campaign for this organization.',
                    ]);
                    continue;
                }

                $contact->update([
                    'status' => CampaignContactStatus::DIALING->value,
                ]);
                $contactIdsToDispatch[] = $contact->id;
            }
        });

        foreach ($contactIdsToDispatch as $contactId) {
            ProcessCampaignContactJob::dispatch($this->campaignId, $contactId);
        }
    }
}
