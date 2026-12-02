import { useCallback, useEffect, useState } from 'react';
import { Download, Search } from 'lucide-react';
import { api, downloadCsv, extractErrorMessage } from '../lib/api';
import { CallTransaction, PaginatedResponse } from '../types';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';

interface LedgerSummary {
  total_calls: number;
  total_duration: number;
  total_revenue: number;
  total_cost: number;
  total_profit: number;
  margin_percentage: number;
}

interface OrgFinanceRow {
  organization_id: number;
  organization_name: string;
  organization_slug: string;
  organization_status: string;
  total_calls: number;
  total_duration: number;
  total_revenue: number;
  total_cost: number;
  total_profit: number;
  margin_percentage: number;
}

interface FilterOptions {
  organizations: Array<{ id: number; name: string }>;
  agents: Array<{ id: number; organization_id: number; name: string }>;
}

export function FinancePage() {
  const [tab, setTab] = useState<'ledger' | 'org_report'>('ledger');
  const [ledgerData, setLedgerData] = useState<PaginatedResponse<CallTransaction> & { summary: LedgerSummary } | null>(null);
  const [orgReport, setOrgReport] = useState<PaginatedResponse<OrgFinanceRow> | null>(null);
  const [filters, setFilters] = useState<FilterOptions>({ organizations: [], agents: [] });

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [orgId, setOrgId] = useState('');
  const [agentId, setAgentId] = useState('');
  const [pnlFilter, setPnlFilter] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  useEffect(() => {
    api.get<FilterOptions>('/finance/filters').then((r) => setFilters(r.data)).catch(() => {});
  }, []);

  const buildParams = useCallback(() => {
    const params: Record<string, string | number> = { page, per_page: 20 };
    if (search) params.search = search;
    if (orgId) params.organization_id = orgId;
    if (agentId) params.agent_id = agentId;
    if (pnlFilter) params.pnl_filter = pnlFilter;
    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;
    return params;
  }, [page, search, orgId, agentId, pnlFilter, dateFrom, dateTo]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (tab === 'ledger') {
        const res = await api.get<PaginatedResponse<CallTransaction> & { summary: LedgerSummary }>('/finance/ledger', { params: buildParams() });
        setLedgerData(res.data);
      } else {
        const res = await api.get<PaginatedResponse<OrgFinanceRow>>('/finance/organizations', { params: buildParams() });
        setOrgReport(res.data);
      }
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load financial ledger.'));
    } finally {
      setLoading(false);
    }
  }, [tab, buildParams]);

  useEffect(() => {
    load();
  }, [load]);

  const summary = ledgerData?.summary;

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Finance & Calling Ledger</h2>
          <p className="text-sm text-slate-500">Server-side revenue, cost, profit/loss, and margin analytics</p>
        </div>
        <button
          onClick={() => downloadCsv('/finance/export', buildParams(), 'calling-ledger.csv')}
          className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 text-sm font-medium text-slate-700 hover:bg-slate-50"
        >
          <Download className="w-4 h-4" />
          Export Finance CSV
        </button>
      </div>

      {summary && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div className="text-xs text-slate-500 font-medium">Filtered Revenue</div>
            <div className="text-xl font-bold text-slate-900 mt-1">₹{summary.total_revenue.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div className="text-xs text-slate-500 font-medium">Filtered Cost</div>
            <div className="text-xl font-bold text-slate-900 mt-1">₹{summary.total_cost.toLocaleString('en-IN', { minimumFractionDigits: 2 })}</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div className="text-xs text-slate-500 font-medium">Filtered Profit</div>
            <div className={`text-xl font-bold mt-1 ${summary.total_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
              ₹{summary.total_profit.toLocaleString('en-IN', { minimumFractionDigits: 2 })}
            </div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
            <div className="text-xs text-slate-500 font-medium">Margin %</div>
            <div className="text-xl font-bold text-indigo-600 mt-1">{summary.margin_percentage.toFixed(2)}%</div>
          </div>
        </div>
      )}

      <div className="flex items-center gap-2">
        <button onClick={() => { setTab('ledger'); setPage(1); }} className={`px-4 py-2 rounded-xl text-sm font-medium ${tab === 'ledger' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}>
          Calling Ledger
        </button>
        <button onClick={() => { setTab('org_report'); setPage(1); }} className={`px-4 py-2 rounded-xl text-sm font-medium ${tab === 'org_report' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}>
          Organization-wise Totals
        </button>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <div className="relative lg:col-span-2">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Search Call ID, org, agent, phone..." className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm" />
        </div>
        {tab === 'ledger' && (
          <>
            <select value={orgId} onChange={(e) => { setOrgId(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
              <option value="">All Organizations</option>
              {filters.organizations.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
            </select>
            <select value={agentId} onChange={(e) => { setAgentId(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
              <option value="">All Agents</option>
              {filters.agents.filter((a) => !orgId || String(a.organization_id) === orgId).map((a) => (
                <option key={a.id} value={a.id}>{a.name}</option>
              ))}
            </select>
            <select value={pnlFilter} onChange={(e) => { setPnlFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
              <option value="">Profit & Loss: All</option>
              <option value="profit_only">Profit Only</option>
              <option value="loss_only">Loss Only</option>
            </select>
          </>
        )}
        <input type="date" value={dateFrom} onChange={(e) => { setDateFrom(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm" />
        <input type="date" value={dateTo} onChange={(e) => { setDateTo(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm" />
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={8} cols={7} />
          ) : tab === 'ledger' ? (
            !ledgerData || ledgerData.data.length === 0 ? (
              <EmptyState title="No call transactions" description="No calling ledger records match the active filters." />
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                      <tr>
                        <th className="px-4 py-3">Call ID</th>
                        <th className="px-4 py-3">Organization / Agent</th>
                        <th className="px-4 py-3">Duration</th>
                        <th className="px-4 py-3">Cost</th>
                        <th className="px-4 py-3">Revenue</th>
                        <th className="px-4 py-3">Profit/Loss</th>
                        <th className="px-4 py-3">Status</th>
                        <th className="px-4 py-3">Date</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {ledgerData.data.map((tx) => {
                        const profit = Number(tx.profit);
                        return (
                          <tr key={tx.id} className="hover:bg-slate-50/70">
                            <td className="px-4 py-3 font-mono text-xs text-slate-900">{tx.call_id}</td>
                            <td className="px-4 py-3">
                              <div className="font-medium text-slate-900">{tx.organization?.name}</div>
                              <div className="text-xs text-slate-500">{tx.agent?.name} · {tx.to_number}</div>
                            </td>
                            <td className="px-4 py-3">{tx.call_duration}s</td>
                            <td className="px-4 py-3">₹{Number(tx.cost).toFixed(2)}</td>
                            <td className="px-4 py-3">₹{Number(tx.revenue).toFixed(2)}</td>
                            <td className={`px-4 py-3 font-semibold ${profit >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                              ₹{profit.toFixed(2)}
                            </td>
                            <td className="px-4 py-3"><StatusBadge status={tx.status} /></td>
                            <td className="px-4 py-3 text-xs text-slate-500">{new Date(tx.transaction_date).toLocaleString()}</td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
                <Pagination currentPage={ledgerData.current_page} lastPage={ledgerData.last_page} total={ledgerData.total} perPage={ledgerData.per_page} onPageChange={setPage} />
              </>
            )
          ) : !orgReport || orgReport.data.length === 0 ? (
            <EmptyState title="No organization totals" description="No data available for the selected date range." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Organization</th>
                      <th className="px-4 py-3">Total Calls</th>
                      <th className="px-4 py-3">Duration</th>
                      <th className="px-4 py-3">Revenue</th>
                      <th className="px-4 py-3">Cost</th>
                      <th className="px-4 py-3">Profit</th>
                      <th className="px-4 py-3">Margin %</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {orgReport.data.map((row) => (
                      <tr key={row.organization_id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3 font-semibold text-slate-900">{row.organization_name}</td>
                        <td className="px-4 py-3">{row.total_calls.toLocaleString()}</td>
                        <td className="px-4 py-3">{row.total_duration.toLocaleString()}s</td>
                        <td className="px-4 py-3">₹{row.total_revenue.toFixed(2)}</td>
                        <td className="px-4 py-3">₹{row.total_cost.toFixed(2)}</td>
                        <td className={`px-4 py-3 font-semibold ${row.total_profit >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                          ₹{row.total_profit.toFixed(2)}
                        </td>
                        <td className="px-4 py-3 font-medium text-indigo-600">{row.margin_percentage.toFixed(2)}%</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination currentPage={orgReport.current_page} lastPage={orgReport.last_page} total={orgReport.total} perPage={orgReport.per_page} onPageChange={setPage} />
            </>
          )}
        </div>
      )}
    </div>
  );
}
