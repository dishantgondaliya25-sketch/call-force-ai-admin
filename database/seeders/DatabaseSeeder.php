<?php

namespace Database\Seeders;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('Password@123');

        $superAdmin = User::updateOrCreate(
            ['email' => 'admin@callforce.test'],
            [
                'name' => 'Super Admin',
                'password' => $password,
                'role' => UserRole::SUPER_ADMIN->value,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'finance@callforce.test'],
            [
                'name' => 'Finance Lead',
                'password' => $password,
                'role' => UserRole::FINANCE->value,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'support@callforce.test'],
            [
                'name' => 'Support Specialist',
                'password' => $password,
                'role' => UserRole::SUPPORT->value,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $defaultSettings = [
            ['key' => 'max_campaign_contacts', 'value' => 500, 'group' => 'campaigns', 'description' => 'Maximum contacts allowed per uploaded campaign file'],
            ['key' => 'default_org_concurrency_limit', 'value' => 5, 'group' => 'campaigns', 'description' => 'Default concurrent call slots per organization'],
            ['key' => 'call_revenue_per_minute', 'value' => 2.40, 'group' => 'pricing', 'description' => 'Default revenue per billed minute (INR)'],
            ['key' => 'call_cost_per_minute', 'value' => 0.95, 'group' => 'pricing', 'description' => 'Default carrier/LLM cost per minute (INR)'],
            ['key' => 'payment_default_gateway', 'value' => 'razorpay', 'group' => 'payments', 'description' => 'Default checkout gateway adapter (razorpay, stripe, demo)'],
        ];

        foreach ($defaultSettings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                [
                    'value' => $setting['value'],
                    'group' => $setting['group'],
                    'description' => $setting['description'],
                    'updated_by' => $superAdmin->id,
                ]
            );
        }

        $packages = collect([
            ['name' => 'Basic', 'description' => 'Starter credit pack for small voice teams', 'price' => 999.00, 'currency' => 'INR', 'credits' => 1000, 'status' => 'active'],
            ['name' => 'Standard', 'description' => 'Growth credit pack for active inbound & outbound teams', 'price' => 2499.00, 'currency' => 'INR', 'credits' => 3000, 'status' => 'active'],
            ['name' => 'Premium', 'description' => 'High-volume enterprise voice calling pack', 'price' => 4999.00, 'currency' => 'INR', 'credits' => 7000, 'status' => 'active'],
        ])->map(fn ($pkg) => Package::firstOrCreate(['name' => $pkg['name']], $pkg));

        if (Organization::query()->count() >= 50) {
            return;
        }

        $organizations = Organization::factory(50)->create();

        // Create 4 AI agents per organization = 200 AI agents total
        $agentsByOrg = [];
        $allAgentPairs = [];
        $now = now();

        $agentRows = [];
        foreach ($organizations as $orgIndex => $org) {
            // Distribute org created_at across past 6 months for realistic growth charts
            $orgCreatedAt = now()->subDays(random_int(0, 175));
            $org->update(['created_at' => $orgCreatedAt, 'updated_at' => $orgCreatedAt]);

            for ($i = 0; $i < 4; $i++) {
                $transferEnabled = ($i % 3 === 0);
                $agentRows[] = [
                    'organization_id' => $org->id,
                    'name' => ['Aria Sales AI', 'Rohan Support AI', 'Nova Booking AI', 'Kavya Follow-up AI'][$i] . " #{$org->id}",
                    'phone_number' => '+918' . str_pad((string) (($orgIndex * 4 + $i) + 100000000), 9, '0', STR_PAD_LEFT),
                    'voice' => ['Aria (Neural)', 'Rohan (Neural)', 'Maya (Studio)', 'Ananya (Neural)'][$i],
                    'supported_languages' => json_encode($i % 2 === 0 ? ['en-US', 'en-IN'] : ['en-IN', 'hi-IN']),
                    'direction' => $i % 2 === 0 ? 'outbound' : 'inbound',
                    'call_type' => $i === 3 ? 'web' : 'sip',
                    'status' => ($org->status === 'active' && $i < 3) ? 'active' : ($i === 0 ? 'active' : 'inactive'),
                    'call_transfer_enabled' => $transferEnabled,
                    'transfer_phone_number' => $transferEnabled ? '+917' . str_pad((string) ($org->id + 900000000), 9, '0', STR_PAD_LEFT) : null,
                    'created_at' => $orgCreatedAt,
                    'updated_at' => $orgCreatedAt,
                ];
            }
        }

        foreach (array_chunk($agentRows, 100) as $chunk) {
            Agent::insert($chunk);
        }

        $agents = Agent::query()->get(['id', 'organization_id', 'phone_number', 'direction']);
        foreach ($agents as $agent) {
            $agentsByOrg[$agent->organization_id][] = $agent;
            $allAgentPairs[] = $agent;
        }

        // Seed 60 package purchase payments + wallet transactions
        foreach ($organizations->take(30) as $org) {
            for ($p = 0; $p < 2; $p++) {
                $pkg = $packages->random();
                $paidAt = now()->subDays(random_int(1, 150));
                $gateway = $p % 2 === 0 ? 'razorpay' : 'stripe';

                $payment = Payment::create([
                    'organization_id' => $org->id,
                    'package_id' => $pkg->id,
                    'initiated_by' => $superAdmin->id,
                    'reference' => 'PAY-' . strtoupper(Str::random(10)),
                    'gateway' => $gateway,
                    'gateway_order_id' => $gateway . '_ord_' . Str::lower(Str::random(10)),
                    'gateway_payment_id' => $gateway . '_pay_' . Str::lower(Str::random(10)),
                    'amount' => $pkg->price,
                    'currency' => $pkg->currency,
                    'credits' => $pkg->credits,
                    'status' => PaymentStatus::PAID->value,
                    'paid_at' => $paidAt,
                    'created_at' => $paidAt,
                    'updated_at' => $paidAt,
                ]);

                $before = max(0, (float) $org->wallet_balance - $pkg->credits);
                WalletTransaction::create([
                    'organization_id' => $org->id,
                    'payment_id' => $payment->id,
                    'type' => 'credit',
                    'amount' => $pkg->credits,
                    'balance_before' => $before,
                    'balance_after' => $before + $pkg->credits,
                    'description' => "Credit purchase ({$pkg->name}) via {$gateway}",
                    'created_by' => $superAdmin->id,
                    'created_at' => $paidAt,
                    'updated_at' => $paidAt,
                ]);
            }
        }

        // Seed 5 realistic outbound campaigns + contacts
        $campaignTemplates = [
            ['name' => 'Q4 SaaS Renewal Outreach', 'status' => CampaignStatus::COMPLETED->value],
            ['name' => 'Enterprise Demo Follow-ups', 'status' => CampaignStatus::PAUSED->value],
            ['name' => 'Customer Feedback Pulse', 'status' => CampaignStatus::DRAFT->value],
            ['name' => 'Festival Offer Reminders', 'status' => CampaignStatus::STOPPED->value],
            ['name' => 'Onboarding Check-in Wave', 'status' => CampaignStatus::COMPLETED->value],
        ];

        $activeOrgs = $organizations->where('status', 'active')->values();
        foreach ($campaignTemplates as $idx => $tpl) {
            $org = $activeOrgs[$idx % $activeOrgs->count()];
            $agent = collect($agentsByOrg[$org->id])->first();

            $campaign = Campaign::create([
                'organization_id' => $org->id,
                'agent_id' => $agent->id,
                'created_by' => $superAdmin->id,
                'name' => $tpl['name'],
                'outbound_phone_number' => $agent->phone_number,
                'status' => $tpl['status'],
                'max_attempts' => 3,
                'concurrency_limit' => 3,
                'total_contacts' => 12,
                'started_at' => $tpl['status'] !== CampaignStatus::DRAFT->value ? now()->subDays(5 - $idx) : null,
                'paused_at' => $tpl['status'] === CampaignStatus::PAUSED->value ? now()->subHours(6) : null,
                'completed_at' => $tpl['status'] === CampaignStatus::COMPLETED->value ? now()->subDays(2) : null,
                'stopped_at' => $tpl['status'] === CampaignStatus::STOPPED->value ? now()->subDay() : null,
            ]);

            $contactRows = [];
            for ($c = 1; $c <= 12; $c++) {
                $status = match ($tpl['status']) {
                    CampaignStatus::COMPLETED->value => $c <= 8 ? CampaignContactStatus::ENDED->value : ($c <= 10 ? CampaignContactStatus::UNANSWERED->value : CampaignContactStatus::DECLINED->value),
                    CampaignStatus::PAUSED->value => $c <= 5 ? CampaignContactStatus::ENDED->value : CampaignContactStatus::PENDING->value,
                    CampaignStatus::STOPPED->value => $c <= 4 ? CampaignContactStatus::ENDED->value : CampaignContactStatus::CANCELLED->value,
                    default => CampaignContactStatus::PENDING->value,
                };

                $contactRows[] = [
                    'campaign_id' => $campaign->id,
                    'organization_id' => $org->id,
                    'phone_number' => '+919' . str_pad((string) ($idx * 100 + $c + 10000000), 9, '0', STR_PAD_LEFT),
                    'name' => "Contact {$idx}-{$c}",
                    'context' => 'Demo seeded outbound lead',
                    'custom_columns' => json_encode(['tier' => $c % 2 === 0 ? 'Enterprise' : 'Growth']),
                    'status' => $status,
                    'attempt_count' => $status === CampaignContactStatus::PENDING->value ? 0 : 1,
                    'call_duration' => $status === CampaignContactStatus::ENDED->value ? random_int(30, 180) : 0,
                    'last_attempt_at' => $status === CampaignContactStatus::PENDING->value ? null : now()->subDays(2),
                    'final_status' => $status === CampaignContactStatus::PENDING->value ? null : $status,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            CampaignContact::insert($contactRows);
        }

        // Bulk insert 20,000 realistic calling transactions in 1,000-row chunks
        $agentCount = count($allAgentPairs);
        $statuses = ['answered', 'answered', 'answered', 'unanswered', 'declined', 'failed'];
        $callBatch = [];

        for ($i = 1; $i <= 20000; $i++) {
            $agent = $allAgentPairs[($i - 1) % $agentCount];
            $status = $statuses[array_rand($statuses)];
            $duration = match ($status) {
                'answered' => random_int(25, 260),
                'declined' => random_int(1, 5),
                default => 0,
            };

            $minutes = $duration > 0 ? max(1, (int) ceil($duration / 60)) : 0;
            if ($status === 'answered') {
                $revenue = round($minutes * 2.40 + (random_int(0, 40) / 100), 4);
                $cost = round($minutes * 0.95 + (random_int(0, 20) / 100), 4);
            } elseif ($status === 'failed') {
                $revenue = 0.0;
                $cost = 0.1500;
            } else {
                $revenue = 0.0;
                $cost = 0.0500;
            }

            $txDate = now()
                ->subDays(random_int(0, 175))
                ->subMinutes(random_int(0, 1440))
                ->format('Y-m-d H:i:s');

            $callBatch[] = [
                'organization_id' => $agent->organization_id,
                'agent_id' => $agent->id,
                'campaign_id' => null,
                'campaign_contact_id' => null,
                'call_id' => 'CALL-' . str_pad((string) $i, 7, '0', STR_PAD_LEFT) . '-' . strtoupper(Str::random(4)),
                'direction' => $agent->direction,
                'from_number' => $agent->phone_number,
                'to_number' => '+919' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
                'call_duration' => $duration,
                'cost' => $cost,
                'revenue' => $revenue,
                'profit' => round($revenue - $cost, 4),
                'status' => $status,
                'transaction_date' => $txDate,
                'created_at' => $txDate,
                'updated_at' => $txDate,
            ];

            if (count($callBatch) === 1000) {
                CallTransaction::insert($callBatch);
                $callBatch = [];
            }
        }

        if (! empty($callBatch)) {
            CallTransaction::insert($callBatch);
        }

        AuditLog::create([
            'user_id' => $superAdmin->id,
            'action' => 'system.seeded',
            'auditable_type' => null,
            'auditable_id' => null,
            'old_values' => null,
            'new_values' => [
                'organizations' => 50,
                'agents' => 200,
                'call_transactions' => 20000,
            ],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'DatabaseSeeder',
            'created_at' => now(),
        ]);
    }
}
