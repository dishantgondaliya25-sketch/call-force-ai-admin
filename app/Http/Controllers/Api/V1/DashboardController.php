<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\Organization;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $isSupport = $request->user()?->isSupport() ?? false;
        $monthStart = now()->startOfMonth();

        $orgCounts = Organization::query()
            ->selectRaw('
                COUNT(*) as total_organizations,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as active_organizations,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as inactive_organizations
            ', ['active', 'inactive'])
            ->first();

        $activeAgents = Agent::query()->where('status', 'active')->count();
        $callsThisMonth = CallTransaction::query()
            ->where('transaction_date', '>=', $monthStart)
            ->count();

        $callFinancials = $isSupport ? null : CallTransaction::query()
            ->selectRaw('
                COALESCE(SUM(revenue), 0) as total_revenue,
                COALESCE(SUM(cost), 0) as total_cost
            ')
            ->first();

        $totalRevenue = $callFinancials ? round((float) $callFinancials->total_revenue, 2) : null;
        $totalCost = $callFinancials ? round((float) $callFinancials->total_cost, 2) : null;
        $totalProfit = ($totalRevenue !== null && $totalCost !== null) ? round($totalRevenue - $totalCost, 2) : null;

        $driver = DB::connection()->getDriverName();
        $callMonthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', transaction_date)"
            : "DATE_FORMAT(transaction_date, '%Y-%m')";
        $orgMonthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";

        $sixMonthsAgo = now()->subMonths(5)->startOfMonth();

        $monthlyRevenueVsCost = $isSupport ? [] : CallTransaction::query()
            ->where('transaction_date', '>=', $sixMonthsAgo)
            ->selectRaw("{$callMonthExpr} as month, COALESCE(SUM(revenue), 0) as revenue, COALESCE(SUM(cost), 0) as cost, COALESCE(SUM(profit), 0) as profit")
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'revenue' => round((float) $row->revenue, 2),
                'cost' => round((float) $row->cost, 2),
                'profit' => round((float) $row->profit, 2),
            ]);

        $organizationGrowth = Organization::query()
            ->where('created_at', '>=', $sixMonthsAgo)
            ->selectRaw("{$orgMonthExpr} as month, COUNT(*) as count")
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'count' => (int) $row->count,
            ]);

        $recentTransactions = $isSupport ? [] : Payment::query()
            ->with(['organization:id,name', 'package:id,name'])
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $recentOrganizations = Organization::query()
            ->withCount('agents')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $recentCalls = CallTransaction::query()
            ->with(['organization:id,name', 'agent:id,name'])
            ->orderByDesc('transaction_date')
            ->limit(8)
            ->get();

        $campaignActivity = Campaign::query()
            ->with(['organization:id,name', 'agent:id,name'])
            ->withCount([
                'contacts as completed_contacts_count' => fn ($q) => $q->where('status', 'ended'),
            ])
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return response()->json([
            'kpis' => [
                'total_organizations' => (int) ($orgCounts->total_organizations ?? 0),
                'active_organizations' => (int) ($orgCounts->active_organizations ?? 0),
                'inactive_organizations' => (int) ($orgCounts->inactive_organizations ?? 0),
                'active_ai_agents' => $activeAgents,
                'total_calls_this_month' => $callsThisMonth,
                'total_revenue' => $totalRevenue,
                'total_cost' => $totalCost,
                'total_profit' => $totalProfit,
            ],
            'monthly_revenue_vs_cost' => $monthlyRevenueVsCost,
            'organization_growth' => $organizationGrowth,
            'recent_transactions' => $recentTransactions,
            'recent_organizations' => $recentOrganizations,
            'recent_calls' => $recentCalls,
            'campaign_activity' => $campaignActivity,
        ]);
    }
}
