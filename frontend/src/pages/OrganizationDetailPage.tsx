import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Bot, CreditCard, PhoneCall, Wallet } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { CallTransaction, Organization, Payment, WalletTransaction } from '../types';
import { CardGridSkeleton } from '../components/ui/LoadingSkeleton';
import { ErrorState } from '../components/ui/EmptyState';
import { StatusBadge } from '../components/ui/StatusBadge';
import { useAuth } from '../contexts/AuthContext';

interface OrgDetailResponse {
  data: Organization;
  calling_statistics: {
    total_calls: number;
    answered_calls: number;
    total_duration: number;
    total_revenue: number | null;
    total_cost: number | null;
    total_profit: number | null;
  };
  recent_calls: CallTransaction[];
  recent_payments: Payment[];
  recent_wallet_transactions: WalletTransaction[];
}

export function OrganizationDetailPage() {
  const { id } = useParams<{ id: string }>();
  const { hasRole } = useAuth();
  const canViewFinance = hasRole('super_admin', 'finance');

  const [detail, setDetail] = useState<OrgDetailResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<OrgDetailResponse>(`/organizations/${id}`);
      setDetail(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load organization details.'));
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    load();
  }, [load]);

  if (loading) return <CardGridSkeleton count={4} />;
  if (error || !detail) return <ErrorState message={error || 'Not found'} onRetry={load} />;

  const { data: org, calling_statistics: stats } = detail;

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between">
        <div className="flex items-center gap-3">
          <Link to="/organizations" className="p-2 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
            <ArrowLeft className="w-4 h-4" />
          </Link>
          <div>
            <div className="flex items-center gap-2.5">
              <h2 className="text-xl font-bold text-slate-900">{org.name}</h2>
              <StatusBadge status={org.status} />
            </div>
            <p className="text-xs text-slate-500">/{org.slug} · {org.email} · {org.phone_number}</p>
          </div>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
            <span>Wallet Balance</span>
            <Wallet className="w-4 h-4 text-indigo-600" />
          </div>
          <div className="mt-2 text-2xl font-bold text-slate-900">{Number(org.wallet_balance).toLocaleString()} cr</div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
            <span>Total Calls</span>
            <PhoneCall className="w-4 h-4 text-sky-600" />
          </div>
          <div className="mt-2 text-2xl font-bold text-slate-900">{stats.total_calls.toLocaleString()}</div>
          <div className="text-xs text-slate-500 mt-1">{stats.answered_calls.toLocaleString()} answered · {stats.total_duration.toLocaleString()}s</div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
            <span>AI Agents</span>
            <Bot className="w-4 h-4 text-violet-600" />
          </div>
          <div className="mt-2 text-2xl font-bold text-slate-900">{org.agents?.length ?? 0}</div>
          <div className="text-xs text-slate-500 mt-1">Concurrency limit: {org.concurrency_limit}</div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
          <div className="flex items-center justify-between text-xs text-slate-500 font-medium">
            <span>{canViewFinance ? 'Net Call Profit' : 'Enabled Features'}</span>
            <CreditCard className="w-4 h-4 text-emerald-600" />
          </div>
          {canViewFinance ? (
            <>
              <div className="mt-2 text-2xl font-bold text-slate-900">₹{(stats.total_profit ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2 })}</div>
              <div className="text-xs text-slate-500 mt-1">Rev ₹{(stats.total_revenue ?? 0).toFixed(2)} · Cost ₹{(stats.total_cost ?? 0).toFixed(2)}</div>
            </>
          ) : (
            <div className="mt-2 flex flex-wrap gap-1.5">
              <StatusBadge status={org.sms_enabled ? 'SMS On' : 'SMS Off'} />
              <StatusBadge status={org.call_transfer_enabled ? 'Transfer On' : 'Transfer Off'} />
              <StatusBadge status={org.caller_memory_enabled ? 'Memory On' : 'Memory Off'} />
            </div>
          )}
        </div>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
        <h3 className="text-sm font-semibold text-slate-900 mb-3">Feature Configuration</h3>
        <div className="flex flex-wrap gap-2 text-xs">
          <span className={`px-3 py-1 rounded-full border font-medium ${org.sms_enabled ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-500 border-slate-200'}`}>
            SMS: {org.sms_enabled ? 'Enabled' : 'Disabled'}
          </span>
          <span className={`px-3 py-1 rounded-full border font-medium ${org.call_transfer_enabled ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-500 border-slate-200'}`}>
            Call Transfer: {org.call_transfer_enabled ? 'Enabled' : 'Disabled'}
          </span>
          <span className={`px-3 py-1 rounded-full border font-medium ${org.caller_memory_enabled ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-500 border-slate-200'}`}>
            Caller Memory: {org.caller_memory_enabled ? 'Enabled' : 'Disabled'}
          </span>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 font-semibold text-sm text-slate-900">
            Associated AI Agents ({org.agents?.length ?? 0})
          </div>
          <div className="divide-y divide-slate-100">
            {!org.agents || org.agents.length === 0 ? (
              <div className="p-6 text-sm text-slate-500 text-center">No AI agents assigned yet.</div>
            ) : (
              org.agents.map((agent) => (
                <div key={agent.id} className="px-5 py-3 flex items-center justify-between text-sm">
                  <div>
                    <div className="font-medium text-slate-900">{agent.name}</div>
                    <div className="text-xs text-slate-500">
                      {agent.phone_number} · {agent.direction} · {agent.call_type.toUpperCase()} · {agent.voice}
                    </div>
                  </div>
                  <StatusBadge status={agent.status} />
                </div>
              ))
            )}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-100 font-semibold text-sm text-slate-900">
            Recent Calling Activity
          </div>
          <div className="divide-y divide-slate-100">
            {detail.recent_calls.length === 0 ? (
              <div className="p-6 text-sm text-slate-500 text-center">No calling transactions recorded.</div>
            ) : (
              detail.recent_calls.map((call) => (
                <div key={call.id} className="px-5 py-3 flex items-center justify-between text-sm">
                  <div>
                    <div className="font-medium text-slate-900">{call.call_id}</div>
                    <div className="text-xs text-slate-500">
                      {call.agent?.name} · {call.to_number} · {call.call_duration}s
                    </div>
                  </div>
                  <StatusBadge status={call.status} />
                </div>
              ))
            )}
          </div>
        </div>
      </div>

      {canViewFinance && (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 font-semibold text-sm text-slate-900">
              Recent Package Payments
            </div>
            <div className="divide-y divide-slate-100">
              {detail.recent_payments.length === 0 ? (
                <div className="p-6 text-sm text-slate-500 text-center">No payments recorded.</div>
              ) : (
                detail.recent_payments.map((pay) => (
                  <div key={pay.id} className="px-5 py-3 flex items-center justify-between text-sm">
                    <div>
                      <div className="font-medium text-slate-900">{pay.reference}</div>
                      <div className="text-xs text-slate-500">{pay.package?.name} · {pay.credits} credits · {pay.gateway}</div>
                    </div>
                    <div className="text-right">
                      <div className="font-semibold text-slate-900">₹{Number(pay.amount).toLocaleString()}</div>
                      <StatusBadge status={pay.status} />
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>

          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 font-semibold text-sm text-slate-900">
              Wallet Ledger
            </div>
            <div className="divide-y divide-slate-100">
              {detail.recent_wallet_transactions.length === 0 ? (
                <div className="p-6 text-sm text-slate-500 text-center">No wallet entries yet.</div>
              ) : (
                detail.recent_wallet_transactions.map((wt) => (
                  <div key={wt.id} className="px-5 py-3 flex items-center justify-between text-sm">
                    <div>
                      <div className="font-medium text-slate-900">{wt.description}</div>
                      <div className="text-xs text-slate-500">Bal: {wt.balance_before} → {wt.balance_after}</div>
                    </div>
                    <StatusBadge status={wt.type} />
                  </div>
                ))
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
