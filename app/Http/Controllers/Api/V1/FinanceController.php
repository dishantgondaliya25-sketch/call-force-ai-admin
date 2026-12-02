<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use App\Services\AuditLogger;
use App\Services\CsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function ledger(Request $request): JsonResponse
    {
        $baseQuery = $this->filteredLedgerQuery($request);

        $summaryRow = (clone $baseQuery)
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(call_duration), 0) as total_duration,
                COALESCE(SUM(revenue), 0) as total_revenue,
                COALESCE(SUM(cost), 0) as total_cost,
                COALESCE(SUM(profit), 0) as total_profit
            ')
            ->first();

        $totalRevenue = round((float) ($summaryRow->total_revenue ?? 0), 2);
        $totalCost = round((float) ($summaryRow->total_cost ?? 0), 2);
        $totalProfit = round((float) ($summaryRow->total_profit ?? 0), 2);
        $marginPct = $totalRevenue > 0 ? round(($totalProfit / $totalRevenue) * 100, 2) : 0.0;

        $paginated = $baseQuery
            ->with([
                'organization:id,name,slug',
                'agent:id,name,direction,call_type',
            ])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'summary' => [
                'total_calls' => (int) ($summaryRow->total_calls ?? 0),
                'total_duration' => (int) ($summaryRow->total_duration ?? 0),
                'total_revenue' => $totalRevenue,
                'total_cost' => $totalCost,
                'total_profit' => $totalProfit,
                'margin_percentage' => $marginPct,
            ],
            'data' => $paginated->items(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
        ]);
    }

    public function organizations(Request $request): JsonResponse
    {
        $query = CallTransaction::query()
            ->join('organizations', 'call_transactions.organization_id', '=', 'organizations.id')
            ->whereNull('organizations.deleted_at')
            ->select([
                'organizations.id as organization_id',
                'organizations.name as organization_name',
                'organizations.slug as organization_slug',
                'organizations.status as organization_status',
                DB::raw('COUNT(call_transactions.id) as total_calls'),
                DB::raw('COALESCE(SUM(call_transactions.call_duration), 0) as total_duration'),
                DB::raw('COALESCE(SUM(call_transactions.revenue), 0) as total_revenue'),
                DB::raw('COALESCE(SUM(call_transactions.cost), 0) as total_cost'),
                DB::raw('COALESCE(SUM(call_transactions.profit), 0) as total_profit'),
            ])
            ->groupBy('organizations.id', 'organizations.name', 'organizations.slug', 'organizations.status');

        if ($search = $request->string('search')->trim()->value()) {
            $query->where('organizations.name', 'like', "%{$search}%");
        }

        if ($from = $request->date('date_from')) {
            $query->where('call_transactions.transaction_date', '>=', $from->startOfDay());
        }

        if ($to = $request->date('date_to')) {
            $query->where('call_transactions.transaction_date', '<=', $to->endOfDay());
        }

        $query->orderByDesc('total_revenue');

        $paginated = $query->paginate($request->integer('per_page', 15));
        $items = collect($paginated->items())->map(function ($row) {
            $revenue = round((float) $row->total_revenue, 2);
            $cost = round((float) $row->total_cost, 2);
            $profit = round((float) $row->total_profit, 2);

            return [
                'organization_id' => $row->organization_id,
                'organization_name' => $row->organization_name,
                'organization_slug' => $row->organization_slug,
                'organization_status' => $row->organization_status,
                'total_calls' => (int) $row->total_calls,
                'total_duration' => (int) $row->total_duration,
                'total_revenue' => $revenue,
                'total_cost' => $cost,
                'total_profit' => $profit,
                'margin_percentage' => $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0,
            ];
        });

        return response()->json([
            'data' => $items,
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
        ]);
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'agents' => Agent::query()->orderBy('name')->get(['id', 'organization_id', 'name']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $records = $this->filteredLedgerQuery($request)
            ->with(['organization:id,name', 'agent:id,name'])
            ->orderByDesc('transaction_date')
            ->cursor();

        $rows = (function () use ($records) {
            foreach ($records as $tx) {
                yield [
                    $tx->call_id,
                    $tx->organization?->name ?? 'N/A',
                    $tx->agent?->name ?? 'N/A',
                    $tx->direction,
                    $tx->from_number,
                    $tx->to_number,
                    $tx->call_duration,
                    $tx->cost,
                    $tx->revenue,
                    $tx->profit,
                    $tx->status,
                    $tx->transaction_date?->toDateTimeString(),
                ];
            }
        })();

        AuditLogger::log('finance.ledger_exported');

        return CsvExporter::stream(
            'calling-ledger-' . now()->format('Y-m-d-His') . '.csv',
            ['Call ID', 'Organization', 'Agent', 'Direction', 'From', 'To', 'Duration (s)', 'Cost', 'Revenue', 'Profit/Loss', 'Status', 'Transaction Date'],
            $rows
        );
    }

    private function filteredLedgerQuery(Request $request): Builder
    {
        $query = CallTransaction::query();

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($agentId = $request->integer('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($status = $request->string('status')->trim()->value()) {
            $query->where('status', $status);
        }

        if ($from = $request->date('date_from')) {
            $query->where('transaction_date', '>=', $from->startOfDay());
        }

        if ($to = $request->date('date_to')) {
            $query->where('transaction_date', '<=', $to->endOfDay());
        }

        $pnlFilter = $request->string('pnl_filter')->trim()->value();
        if ($pnlFilter === 'profit_only') {
            $query->where('profit', '>', 0);
        } elseif ($pnlFilter === 'loss_only') {
            $query->where('profit', '<', 0);
        }

        if ($search = $request->string('search')->trim()->value()) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('call_id', 'like', "%{$search}%")
                    ->orWhere('from_number', 'like', "%{$search}%")
                    ->orWhere('to_number', 'like', "%{$search}%")
                    ->orWhereHas('organization', fn (Builder $oq) => $oq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('agent', fn (Builder $aq) => $aq->where('name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }
}
