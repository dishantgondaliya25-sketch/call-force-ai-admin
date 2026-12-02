<?php

namespace App\Services\Campaign;

use App\Enums\CampaignContactStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Setting;

/**
 * Simulated dialer for local/demo outbound campaign execution.
 * Never places real telephone calls.
 */
class FakeDialerService
{
    /**
     * @return array{
     *     outcome: string,
     *     contact_status: string,
     *     retryable: bool,
     *     duration: int,
     *     cost: float,
     *     revenue: float,
     *     profit: float,
     *     error_details: ?string
     * }
     */
    public function dial(Campaign $campaign, CampaignContact $contact): array
    {
        $roll = random_int(1, 100);

        $outcome = match (true) {
            $roll <= 55 => 'answered',
            $roll <= 75 => 'unanswered',
            $roll <= 90 => 'declined',
            default => 'failed',
        };

        $duration = match ($outcome) {
            'answered' => random_int(18, 240),
            'declined' => random_int(1, 5),
            default => 0,
        };

        $ratePerMin = (float) Setting::getValue('call_revenue_per_minute', 2.40);
        $costPerMin = (float) Setting::getValue('call_cost_per_minute', 0.95);

        $minutes = $duration > 0 ? max(1, (int) ceil($duration / 60)) : 0;

        if ($outcome === 'answered') {
            $revenue = round($minutes * $ratePerMin, 4);
            $cost = round($minutes * $costPerMin, 4);
        } elseif ($outcome === 'failed') {
            // Failed SIP setup carries a minor carrier attempt cost with zero revenue.
            $revenue = 0.0;
            $cost = 0.1500;
        } else {
            $revenue = 0.0;
            $cost = 0.0500;
        }

        $contactStatus = match ($outcome) {
            'answered' => CampaignContactStatus::ENDED->value,
            'declined' => CampaignContactStatus::DECLINED->value,
            'unanswered' => CampaignContactStatus::UNANSWERED->value,
            'failed' => CampaignContactStatus::FAILED->value,
        };

        $errorDetails = match ($outcome) {
            'failed' => 'Simulated SIP 503 carrier congestion (fake dialer)',
            'unanswered' => 'No answer within ring timeout',
            'declined' => 'Callee rejected incoming call',
            default => null,
        };

        return [
            'outcome' => $outcome,
            'contact_status' => $contactStatus,
            'retryable' => in_array($outcome, ['unanswered', 'failed'], true),
            'duration' => $duration,
            'cost' => $cost,
            'revenue' => $revenue,
            'profit' => round($revenue - $cost, 4),
            'error_details' => $errorDetails,
        ];
    }
}
