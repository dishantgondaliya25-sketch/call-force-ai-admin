<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\StoreCampaignRequest;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Campaign\CampaignControlService;
use App\Services\Campaign\ContactFileParser;
use App\Services\CsvExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function __construct(
        private readonly ContactFileParser $parser,
        private readonly CampaignControlService $controls,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query()
            ->with([
                'organization:id,name,slug,concurrency_limit',
                'agent:id,name,phone_number,status',
            ])
            ->withCount([
                'contacts as pending_count' => fn ($q) => $q->where('status', CampaignContactStatus::PENDING->value),
                'contacts as dialing_count' => fn ($q) => $q->where('status', CampaignContactStatus::DIALING->value),
                'contacts as in_progress_count' => fn ($q) => $q->where('status', CampaignContactStatus::IN_PROGRESS->value),
                'contacts as completed_count' => fn ($q) => $q->where('status', CampaignContactStatus::ENDED->value),
                'contacts as declined_count' => fn ($q) => $q->where('status', CampaignContactStatus::DECLINED->value),
                'contacts as unanswered_count' => fn ($q) => $q->where('status', CampaignContactStatus::UNANSWERED->value),
                'contacts as failed_count' => fn ($q) => $q->where('status', CampaignContactStatus::FAILED->value),
                'contacts as cancelled_count' => fn ($q) => $q->where('status', CampaignContactStatus::CANCELLED->value),
            ])
            ->orderByDesc('id');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('outbound_phone_number', 'like', "%{$search}%")
                    ->orWhereHas('organization', fn ($oq) => $oq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $organization = Organization::query()->findOrFail($request->integer('organization_id'));
        $agent = Agent::query()->findOrFail($request->integer('agent_id'));

        if ($agent->organization_id !== $organization->id) {
            return response()->json([
                'message' => 'Selected AI agent does not belong to the chosen organization.',
            ], 422);
        }

        if ($agent->status !== 'active') {
            return response()->json([
                'message' => 'Selected AI agent must be active.',
            ], 422);
        }

        $maxContacts = (int) Setting::getValue('max_campaign_contacts', 500);

        try {
            $parsed = $this->parser->parse($request->file('contacts_file'), $maxContacts);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['contacts_file' => [$e->getMessage()]],
            ], 422);
        }

        if (! empty($parsed['errors'])) {
            return response()->json([
                'message' => 'Contact file contains invalid phone numbers.',
                'invalid_rows' => $parsed['errors'],
                'errors' => ['contacts_file' => ['One or more rows contain invalid E.164 phone numbers.']],
            ], 422);
        }

        if (empty($parsed['contacts'])) {
            return response()->json([
                'message' => 'No valid contacts were found in the uploaded file.',
            ], 422);
        }

        $phones = array_column($parsed['contacts'], 'phone_number');
        $conflictingPhones = CampaignContact::query()
            ->join('campaigns', 'campaign_contacts.campaign_id', '=', 'campaigns.id')
            ->where('campaign_contacts.organization_id', $organization->id)
            ->whereIn('campaign_contacts.phone_number', $phones)
            ->whereIn('campaigns.status', CampaignStatus::activeStatuses())
            ->whereIn('campaign_contacts.status', [
                CampaignContactStatus::PENDING->value,
                CampaignContactStatus::DIALING->value,
                CampaignContactStatus::IN_PROGRESS->value,
            ])
            ->pluck('campaign_contacts.phone_number')
            ->unique()
            ->values()
            ->all();

        if (! empty($conflictingPhones)) {
            return response()->json([
                'message' => 'Some phone numbers are already active in another campaign for this organization.',
                'conflicting_phones' => $conflictingPhones,
            ], 422);
        }

        $requestedConcurrency = $request->integer('concurrency_limit', 3);
        $effectiveConcurrency = min($requestedConcurrency, max(1, (int) $organization->concurrency_limit));

        $campaign = DB::transaction(function () use ($request, $organization, $agent, $parsed, $effectiveConcurrency) {
            $campaign = Campaign::create([
                'organization_id' => $organization->id,
                'agent_id' => $agent->id,
                'created_by' => $request->user()->id,
                'name' => $request->string('name')->value(),
                'outbound_phone_number' => $request->string('outbound_phone_number')->value(),
                'status' => CampaignStatus::DRAFT->value,
                'max_attempts' => $request->integer('max_attempts', 3),
                'concurrency_limit' => $effectiveConcurrency,
                'settings' => $request->input('settings', []),
                'total_contacts' => count($parsed['contacts']),
            ]);

            $now = now();
            $rows = array_map(fn ($contact) => [
                'campaign_id' => $campaign->id,
                'organization_id' => $organization->id,
                'phone_number' => $contact['phone_number'],
                'name' => $contact['name'],
                'context' => $contact['context'],
                'custom_columns' => json_encode($contact['custom_columns']),
                'status' => CampaignContactStatus::PENDING->value,
                'attempt_count' => 0,
                'call_duration' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $parsed['contacts']);

            foreach (array_chunk($rows, 200) as $chunk) {
                CampaignContact::insert($chunk);
            }

            AuditLogger::log('campaign.created', $campaign, null, [
                'name' => $campaign->name,
                'total_contacts' => $campaign->total_contacts,
                'duplicates_removed' => $parsed['duplicates_removed'],
            ], $request->user()->id);

            return $campaign;
        });

        if ($request->boolean('start_immediately')) {
            try {
                $campaign = $this->controls->start($campaign, $request->user()->id);
            } catch (RuntimeException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'data' => $campaign->load(['organization:id,name', 'agent:id,name']),
                ], 422);
            }
        }

        return response()->json([
            'data' => $campaign->load(['organization:id,name', 'agent:id,name']),
            'duplicates_removed' => $parsed['duplicates_removed'],
        ], 201);
    }

    public function show(Campaign $campaign): JsonResponse
    {
        $campaign->load([
            'organization:id,name,slug,status,concurrency_limit',
            'agent:id,name,phone_number,voice,direction,call_type,status',
        ]);

        return response()->json([
            'data' => $campaign,
            'progress' => $this->progressCounts($campaign->id),
        ]);
    }

    public function contacts(Request $request, Campaign $campaign): JsonResponse
    {
        $query = $campaign->contacts()->orderBy('id');

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function ($q) use ($search) {
                $q->where('phone_number', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        return response()->json(
            $query->paginate($request->integer('per_page', 20))
        );
    }

    public function start(Request $request, Campaign $campaign): JsonResponse
    {
        try {
            $updated = $this->controls->start($campaign, $request->user()->id);

            return response()->json([
                'message' => 'Campaign started.',
                'data' => $updated,
                'progress' => $this->progressCounts($updated->id),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function pause(Request $request, Campaign $campaign): JsonResponse
    {
        try {
            $updated = $this->controls->pause($campaign, $request->user()->id);

            return response()->json([
                'message' => 'Campaign paused.',
                'data' => $updated,
                'progress' => $this->progressCounts($updated->id),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function resume(Request $request, Campaign $campaign): JsonResponse
    {
        try {
            $updated = $this->controls->resume($campaign, $request->user()->id);

            return response()->json([
                'message' => 'Campaign resumed.',
                'data' => $updated,
                'progress' => $this->progressCounts($updated->id),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function stop(Request $request, Campaign $campaign): JsonResponse
    {
        try {
            $updated = $this->controls->stop($campaign, $request->user()->id);

            return response()->json([
                'message' => 'Campaign stopped.',
                'data' => $updated,
                'progress' => $this->progressCounts($updated->id),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function export(Campaign $campaign): StreamedResponse
    {
        $contacts = $campaign->contacts()->orderBy('id')->cursor();

        $rows = (function () use ($contacts) {
            foreach ($contacts as $contact) {
                yield [
                    $contact->phone_number,
                    $contact->name ?? '',
                    $contact->context ?? '',
                    $contact->status,
                    $contact->attempt_count,
                    $contact->call_duration,
                    $contact->last_attempt_at?->toDateTimeString() ?? '',
                    $contact->final_status ?? '',
                    $contact->error_details ?? '',
                ];
            }
        })();

        AuditLogger::log('campaign.exported', $campaign);

        return CsvExporter::stream(
            'campaign-' . $campaign->id . '-report.csv',
            ['Phone Number', 'Name', 'Context', 'Status', 'Attempt Count', 'Call Duration (s)', 'Last Attempt', 'Final Status', 'Error Details'],
            $rows
        );
    }

    private function progressCounts(int $campaignId): array
    {
        $counts = CampaignContact::query()
            ->where('campaign_id', $campaignId)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();

        $total = array_sum(array_map('intval', $counts));

        return [
            'total' => $total,
            'pending' => (int) ($counts[CampaignContactStatus::PENDING->value] ?? 0),
            'dialing' => (int) ($counts[CampaignContactStatus::DIALING->value] ?? 0),
            'in_progress' => (int) ($counts[CampaignContactStatus::IN_PROGRESS->value] ?? 0),
            'completed' => (int) ($counts[CampaignContactStatus::ENDED->value] ?? 0),
            'declined' => (int) ($counts[CampaignContactStatus::DECLINED->value] ?? 0),
            'unanswered' => (int) ($counts[CampaignContactStatus::UNANSWERED->value] ?? 0),
            'failed' => (int) ($counts[CampaignContactStatus::FAILED->value] ?? 0),
            'cancelled' => (int) ($counts[CampaignContactStatus::CANCELLED->value] ?? 0),
        ];
    }
}
