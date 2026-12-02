<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreOrganizationRequest;
use App\Http\Requests\Organization\UpdateOrganizationRequest;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Services\AuditLogger;
use App\Services\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->filteredQuery($request)
            ->withCount(['agents', 'campaigns'])
            ->orderByDesc('id');

        return response()->json(
            $query->paginate($request->integer('per_page', 15))
        );
    }

    public function store(StoreOrganizationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['slug'] = $this->generateUniqueSlug($data['slug'] ?? $data['name']);
        $data['status'] = $data['status'] ?? 'active';
        $data['sms_enabled'] = $data['sms_enabled'] ?? false;
        $data['call_transfer_enabled'] = $data['call_transfer_enabled'] ?? false;
        $data['caller_memory_enabled'] = $data['caller_memory_enabled'] ?? false;
        $data['wallet_balance'] = $data['wallet_balance'] ?? 0;
        $data['concurrency_limit'] = $data['concurrency_limit'] ?? 5;

        $organization = Organization::create($data);

        AuditLogger::log('organization.created', $organization, null, $organization->toArray());

        return response()->json(['data' => $organization], 201);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        $organization->load([
            'agents' => fn ($q) => $q->orderByDesc('id'),
        ]);

        $callingStats = CallTransaction::query()
            ->where('organization_id', $organization->id)
            ->selectRaw('
                COUNT(*) as total_calls,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as answered_calls,
                COALESCE(SUM(call_duration), 0) as total_duration,
                COALESCE(SUM(revenue), 0) as total_revenue,
                COALESCE(SUM(cost), 0) as total_cost,
                COALESCE(SUM(profit), 0) as total_profit
            ', ['answered'])
            ->first();

        $recentCalls = $organization->callTransactions()
            ->with('agent:id,name')
            ->orderByDesc('transaction_date')
            ->limit(10)
            ->get();

        $isSupport = $request->user()?->isSupport() ?? false;

        $recentPayments = $isSupport
            ? []
            : $organization->payments()
                ->with('package:id,name,credits')
                ->orderByDesc('id')
                ->limit(10)
                ->get();

        $recentWalletTransactions = $isSupport
            ? []
            : $organization->walletTransactions()
                ->orderByDesc('id')
                ->limit(10)
                ->get();

        return response()->json([
            'data' => $organization,
            'calling_statistics' => [
                'total_calls' => (int) ($callingStats->total_calls ?? 0),
                'answered_calls' => (int) ($callingStats->answered_calls ?? 0),
                'total_duration' => (int) ($callingStats->total_duration ?? 0),
                'total_revenue' => $isSupport ? null : round((float) ($callingStats->total_revenue ?? 0), 2),
                'total_cost' => $isSupport ? null : round((float) ($callingStats->total_cost ?? 0), 2),
                'total_profit' => $isSupport ? null : round((float) ($callingStats->total_profit ?? 0), 2),
            ],
            'recent_calls' => $recentCalls,
            'recent_payments' => $recentPayments,
            'recent_wallet_transactions' => $recentWalletTransactions,
        ]);
    }

    public function update(UpdateOrganizationRequest $request, Organization $organization): JsonResponse
    {
        $oldValues = $organization->only([
            'name', 'slug', 'email', 'phone_number', 'status',
            'sms_enabled', 'call_transfer_enabled', 'caller_memory_enabled', 'concurrency_limit',
        ]);

        $organization->update($request->validated());

        AuditLogger::log('organization.updated', $organization, $oldValues, $organization->only(array_keys($oldValues)));

        return response()->json(['data' => $organization]);
    }

    public function updateStatus(Request $request, Organization $organization): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $oldStatus = $organization->status;
        $organization->update(['status' => $validated['status']]);

        AuditLogger::log('organization.status_updated', $organization, ['status' => $oldStatus], ['status' => $organization->status]);

        return response()->json(['data' => $organization]);
    }

    public function destroy(Organization $organization): JsonResponse
    {
        $oldValues = $organization->only(['id', 'name', 'slug', 'status']);
        $organization->delete();

        AuditLogger::log('organization.deleted', $organization, $oldValues, null);

        return response()->json([
            'message' => 'Organization soft-deleted successfully.',
        ]);
    }

    public function bulkAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:organizations,id'],
        ]);

        if ($validated['action'] === 'delete' && ! $request->user()?->isSuperAdmin()) {
            return response()->json([
                'message' => 'Forbidden. Only Super Admins can bulk delete organizations.',
            ], 403);
        }

        $ids = $validated['ids'];
        $affected = match ($validated['action']) {
            'activate' => Organization::query()->whereIn('id', $ids)->update(['status' => 'active']),
            'deactivate' => Organization::query()->whereIn('id', $ids)->update(['status' => 'inactive']),
            'delete' => Organization::query()->whereIn('id', $ids)->delete(),
        };

        AuditLogger::log('organization.bulk_' . $validated['action'], null, null, [
            'ids' => $ids,
            'affected' => $affected,
        ]);

        return response()->json([
            'message' => "Bulk {$validated['action']} completed.",
            'affected' => $affected,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $organizations = $this->filteredQuery($request)
            ->withCount('agents')
            ->orderByDesc('id')
            ->cursor();

        $rows = (function () use ($organizations) {
            foreach ($organizations as $org) {
                yield [
                    $org->id,
                    $org->name,
                    $org->slug,
                    $org->email,
                    $org->phone_number,
                    $org->status,
                    $org->sms_enabled ? 'Yes' : 'No',
                    $org->call_transfer_enabled ? 'Yes' : 'No',
                    $org->caller_memory_enabled ? 'Yes' : 'No',
                    $org->wallet_balance,
                    $org->agents_count,
                    $org->created_at?->toDateTimeString(),
                ];
            }
        })();

        AuditLogger::log('organization.exported');

        return CsvExporter::stream(
            'organizations-' . now()->format('Y-m-d-His') . '.csv',
            ['ID', 'Name', 'Slug', 'Email', 'Phone Number', 'Status', 'SMS Enabled', 'Call Transfer', 'Caller Memory', 'Wallet Balance', 'Agents Count', 'Created At'],
            $rows
        );
    }

    private function filteredQuery(Request $request): Builder
    {
        $query = Organization::query();

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($request->filled('sms_enabled')) {
            $query->where('sms_enabled', filter_var($request->input('sms_enabled'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('call_transfer_enabled')) {
            $query->where('call_transfer_enabled', filter_var($request->input('call_transfer_enabled'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('caller_memory_enabled')) {
            $query->where('caller_memory_enabled', filter_var($request->input('caller_memory_enabled'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($from = $request->date('date_from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }

        if ($to = $request->date('date_to')) {
            $query->where('created_at', '<=', $to->endOfDay());
        }

        return $query;
    }

    private function generateUniqueSlug(string $source): string
    {
        $base = Str::slug($source) ?: 'organization';
        $slug = $base;
        $counter = 1;

        while (Organization::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
