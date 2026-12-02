<?php

namespace App\Jobs;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Services\Campaign\FakeDialerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProcessCampaignContactJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $campaignId,
        public readonly int $contactId,
    ) {
    }

    public function handle(FakeDialerService $dialer): void
    {
        $campaignSnapshot = null;
        $contactSnapshot = null;

        $shouldDial = DB::transaction(function () use (&$campaignSnapshot, &$contactSnapshot) {
            $campaign = Campaign::query()->whereKey($this->campaignId)->lockForUpdate()->first();
            $contact = CampaignContact::query()->whereKey($this->contactId)->lockForUpdate()->first();

            if (! $campaign || ! $contact) {
                return false;
            }

            if ($campaign->status === CampaignStatus::STOPPED->value) {
                if (! in_array($contact->status, CampaignContactStatus::terminalStatuses(), true)) {
                    $contact->update([
                        'status' => CampaignContactStatus::CANCELLED->value,
                        'final_status' => 'cancelled',
                    ]);
                }

                return false;
            }

            if ($campaign->status !== CampaignStatus::RUNNING->value) {
                if ($contact->status === CampaignContactStatus::DIALING->value) {
                    $contact->update([
                        'status' => CampaignContactStatus::PENDING->value,
                    ]);
                }

                return false;
            }

            if (! in_array($contact->status, [CampaignContactStatus::PENDING->value, CampaignContactStatus::DIALING->value], true)) {
                return false;
            }

            $contact->update([
                'status' => CampaignContactStatus::IN_PROGRESS->value,
            ]);

            $campaignSnapshot = $campaign;
            $contactSnapshot = $contact;

            return true;
        });

        if (! $shouldDial || ! $campaignSnapshot || ! $contactSnapshot) {
            return;
        }

        $result = $dialer->dial($campaignSnapshot, $contactSnapshot);
        $shouldDispatchNext = false;

        DB::transaction(function () use ($result, &$shouldDispatchNext) {
            $campaign = Campaign::query()->whereKey($this->campaignId)->lockForUpdate()->first();
            $contact = CampaignContact::query()->whereKey($this->contactId)->lockForUpdate()->first();

            if (! $campaign || ! $contact) {
                return;
            }

            $attemptCount = $contact->attempt_count + 1;

            CallTransaction::create([
                'organization_id' => $campaign->organization_id,
                'agent_id' => $campaign->agent_id,
                'campaign_id' => $campaign->id,
                'campaign_contact_id' => $contact->id,
                'call_id' => 'CALL-' . strtoupper(Str::random(12)),
                'direction' => 'outbound',
                'from_number' => $campaign->outbound_phone_number,
                'to_number' => $contact->phone_number,
                'call_duration' => $result['duration'],
                'cost' => $result['cost'],
                'revenue' => $result['revenue'],
                'profit' => $result['profit'],
                'status' => $result['outcome'],
                'transaction_date' => now(),
            ]);

            if ($campaign->status === CampaignStatus::STOPPED->value) {
                $contact->update([
                    'attempt_count' => $attemptCount,
                    'call_duration' => $result['duration'],
                    'last_attempt_at' => now(),
                    'status' => $result['contact_status'],
                    'final_status' => $result['outcome'],
                    'error_details' => $result['error_details'],
                ]);

                return;
            }

            if ($result['retryable'] && $attemptCount < $campaign->max_attempts) {
                $contact->update([
                    'attempt_count' => $attemptCount,
                    'call_duration' => $result['duration'],
                    'last_attempt_at' => now(),
                    'status' => CampaignContactStatus::PENDING->value,
                    'final_status' => $result['outcome'],
                    'error_details' => $result['error_details'],
                ]);
            } else {
                $contact->update([
                    'attempt_count' => $attemptCount,
                    'call_duration' => $result['duration'],
                    'last_attempt_at' => now(),
                    'status' => $result['contact_status'],
                    'final_status' => $result['outcome'],
                    'error_details' => $result['error_details'],
                ]);
            }

            $hasRemaining = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('status', [
                    CampaignContactStatus::PENDING->value,
                    CampaignContactStatus::DIALING->value,
                    CampaignContactStatus::IN_PROGRESS->value,
                ])
                ->exists();

            if (! $hasRemaining && $campaign->status === CampaignStatus::RUNNING->value) {
                $campaign->update([
                    'status' => CampaignStatus::COMPLETED->value,
                    'completed_at' => now(),
                ]);
            } elseif ($campaign->status === CampaignStatus::RUNNING->value) {
                $shouldDispatchNext = true;
            }
        });

        if ($shouldDispatchNext) {
            DispatchCampaignBatchJob::dispatch($this->campaignId);
        }
    }
}
