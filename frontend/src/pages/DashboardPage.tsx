import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Activity,
  Bot,
  Building2,
  CheckCircle2,
  DollarSign,
  PhoneCall,
  TrendingDown,
  TrendingUp,
  XCircle,
} from 'lucide-react';
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts';
import { api, extractErrorMessage } from '../lib/api';
import { DashboardData } from '../types';
import { CardGridSkeleton } from '../components/ui/LoadingSkeleton';
import { ErrorState } from '../components/ui/EmptyState';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useAuth } from '../contexts/AuthContext';

function formatCurrency(val: number | null) {
  if (val === null) return 'Restricted';
  return `₹${val.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export function DashboardPage() {
  const { hasRole } = useAuth();
  const canViewFinance = hasRole('super_admin', 'finance');
  const [data, setData] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<DashboardData>('/dashboard');
      setData(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load dashboard analytics.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) {
    return (
      <div className="space-y-6">
        <CardGridSkeleton count={8} />
      </div>
    );
  }

  if (error || !data) {
    return <ErrorState message={error || 'Unable to load dashboard.'} onRetry={load} />;
  }

  const kpis = [
    { label: 'Total Organizations', value: data.kpis.total_organizations.toLocaleString(), icon: Building2, color: 'text-indigo-600 bg-indigo-50' },
    { label: 'Active Organizations', value: data.kpis.active_organizations.toLocaleString(), icon: CheckCircle2, color: 'text-emerald-600 bg-emerald-50' },
    { label: 'Inactive Organizations', value: data.kpis.inactive_organizations.toLocaleString(), icon: XCircle, color: 'text-slate-600 bg-slate-100' },
    { label: 'Active AI Agents', value: data.kpis.active_ai_agents.toLocaleString(), icon: Bot, color: 'text-violet-600 bg-violet-50' },
    { label: 'Calls This Month', value: data.kpis.total_calls_this_month.toLocaleString(), icon: PhoneCall, color: 'text-sky-600 bg-sky-50' },
    { label: 'Total Revenue', value: formatCurrency(data.kpis.total_revenue), icon: DollarSign, color: 'text-emerald-600 bg-emerald-50' },
    { label: 'Total Cost', value: formatCurrency(data.kpis.total_cost), icon: TrendingDown, color: 'text-amber-600 bg-amber-50' },
    { label: 'Total Profit', value: formatCurrency(data.kpis.total_profit), icon: TrendingUp, color: 'text-indigo-600 bg-indigo-50' },
  ];

  return (
    <div className="space-y-6">
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {kpis.map((item) => {
          const Icon = item.icon;
          return (
            <div key={item.label} className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <div className="flex items-center justify-between">
                <span className="text-xs font-medium text-slate-500">{item.label}</span>
                <div className={`w-9 h-9 rounded-xl flex items-center justify-center ${item.color}`}>
                  <Icon className="w-4 h-4" />
                </div>
              </div>
              <div className="mt-3 text-2xl font-bold text-slate-900">{item.value}</div>
            </div>
          );
        })}
      </div>

      <div className="grid grid-cols-1 xl:grid-cols-3 gap-6">
        {canViewFinance && (
          <div className="xl:col-span-2 bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
            <div className="flex items-center justify-between mb-4">
              <div>
                <h2 className="text-sm font-semibold text-slate-900">Monthly Revenue vs Cost</h2>
                <p className="text-xs text-slate-500">Aggregated from calling transactions (last 6 months)</p>
              </div>
            </div>
            <div className="h-72">
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={data.monthly_revenue_vs_cost}>
                  <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                  <XAxis dataKey="month" tick={{ fontSize: 12 }} />
                  <YAxis tick={{ fontSize: 12 }} />
                  <Tooltip />
                  <Legend />
                  <Bar dataKey="revenue" name="Revenue (₹)" fill="#4f46e5" radius={[6, 6, 0, 0]} />
                  <Bar dataKey="cost" name="Cost (₹)" fill="#f59e0b" radius={[6, 6, 0, 0]} />
                </BarChart>
              </ResponsiveContainer>
            </div>
          </div>
        )}

        <div className={`${canViewFinance ? '' : 'xl:col-span-3'} bg-white rounded-2xl border border-slate-200 p-5 shadow-sm`}>
          <div className="mb-4">
            <h2 className="text-sm font-semibold text-slate-900">Organization Growth</h2>
            <p className="text-xs text-slate-500">Monthly onboarded businesses</p>
          </div>
          <div className="h-72">
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={data.organization_growth}>
                <CartesianGrid strokeDasharray="3 3" stroke="#e2e8f0" />
                <XAxis dataKey="month" tick={{ fontSize: 12 }} />
                <YAxis allowDecimals={false} tick={{ fontSize: 12 }} />
                <Tooltip />
                <Line type="monotone" dataKey="count" name="New Organizations" stroke="#4f46e5" strokeWidth={2.5} dot={{ r: 4 }} />
              </LineChart>
            </ResponsiveContainer>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {canViewFinance && (
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
              <h2 className="text-sm font-semibold text-slate-900">Recent Transactions</h2>
              <Link to="/payments" className="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                View all
              </Link>
            </div>
            <div className="divide-y divide-slate-100">
              {data.recent_transactions.length === 0 ? (
                <div className="p-6 text-sm text-slate-500 text-center">No recent payment transactions.</div>
              ) : (
                data.recent_transactions.map((tx) => (
                  <div key={tx.id} className="px-5 py-3 flex items-center justify-between text-sm">
                    <div>
                      <div className="font-medium text-slate-900">{tx.organization?.name}</div>
                      <div className="text-xs text-slate-500">
                        {tx.reference} · {tx.package?.name} ({tx.credits.toLocaleString()} credits)
                      </div>
                    </div>
                    <div className="text-right">
                      <div className="font-semibold text-slate-900">₹{Number(tx.amount).toLocaleString()}</div>
                      <StatusBadge status={tx.status} />
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        )}

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 className="text-sm font-semibold text-slate-900">Recent Organizations</h2>
            {hasRole('super_admin', 'support') && (
              <Link to="/organizations" className="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                Manage
              </Link>
            )}
          </div>
          <div className="divide-y divide-slate-100">
            {data.recent_organizations.map((org) => (
              <div key={org.id} className="px-5 py-3 flex items-center justify-between text-sm">
                <div>
                  <div className="font-medium text-slate-900">{org.name}</div>
                  <div className="text-xs text-slate-500">
                    {org.email} · {org.agents_count ?? 0} agents
                  </div>
                </div>
                <StatusBadge status={org.status} />
              </div>
            ))}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 className="text-sm font-semibold text-slate-900">Recent Calls</h2>
            {canViewFinance && (
              <Link to="/finance" className="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                Open Ledger
              </Link>
            )}
          </div>
          <div className="divide-y divide-slate-100">
            {data.recent_calls.map((call) => (
              <div key={call.id} className="px-5 py-3 flex items-center justify-between text-sm">
                <div>
                  <div className="font-medium text-slate-900">
                    {call.organization?.name} · <span className="text-slate-500 font-normal">{call.agent?.name}</span>
                  </div>
                  <div className="text-xs text-slate-500">
                    {call.call_id} · {call.to_number} · {call.call_duration}s
                  </div>
                </div>
                <StatusBadge status={call.status} />
              </div>
            ))}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div className="flex items-center gap-2">
              <Activity className="w-4 h-4 text-indigo-600" />
              <h2 className="text-sm font-semibold text-slate-900">Campaign Activity</h2>
            </div>
            {hasRole('super_admin', 'support') && (
              <Link to="/campaigns" className="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                All Campaigns
              </Link>
            )}
          </div>
          <div className="divide-y divide-slate-100">
            {data.campaign_activity.length === 0 ? (
              <div className="p-6 text-sm text-slate-500 text-center">No campaigns created yet.</div>
            ) : (
              data.campaign_activity.map((camp) => (
                <div key={camp.id} className="px-5 py-3 flex items-center justify-between text-sm">
                  <div>
                    <div className="font-medium text-slate-900">{camp.name}</div>
                    <div className="text-xs text-slate-500">
                      {camp.organization?.name} · {camp.completed_contacts_count ?? 0}/{camp.total_contacts} completed
                    </div>
                  </div>
                  <StatusBadge status={camp.status} />
                </div>
              ))
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
