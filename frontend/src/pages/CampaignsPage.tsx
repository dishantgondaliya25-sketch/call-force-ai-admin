import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Eye, Pause, Play, Plus, Search, Square, Upload } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { Agent, Campaign, Organization, PaginatedResponse } from '../types';
import { useToast } from '../contexts/ToastContext';
import { useAuth } from '../contexts/AuthContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { Modal } from '../components/ui/Modal';

export function CampaignsPage() {
  const { notify } = useToast();
  const { hasRole } = useAuth();
  const isSuperAdmin = hasRole('super_admin');

  const [data, setData] = useState<PaginatedResponse<Campaign> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [agents, setAgents] = useState<Agent[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [orgFilter, setOrgFilter] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [name, setName] = useState('');
  const [orgId, setOrgId] = useState<number>(0);
  const [agentId, setAgentId] = useState<number>(0);
  const [outboundPhone, setOutboundPhone] = useState('+919876543210');
  const [maxAttempts, setMaxAttempts] = useState(3);
  const [concurrencyLimit, setConcurrencyLimit] = useState(3);
  const [startImmediately, setStartImmediately] = useState(false);
  const [contactsFile, setContactsFile] = useState<File | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [invalidRows, setInvalidRows] = useState<Array<{ row: number; phone_number: string; reason: string }>>([]);

  useEffect(() => {
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { status: 'active', per_page: 100 } })
      .then((r) => {
        setOrgs(r.data.data);
        if (r.data.data[0]) setOrgId(r.data.data[0].id);
      })
      .catch(() => {});
    api.get<PaginatedResponse<Agent>>('/agents', { params: { status: 'active', per_page: 200 } })
      .then((r) => setAgents(r.data.data))
      .catch(() => {});
  }, []);

  const orgAgents = agents.filter((a) => a.organization_id === orgId);

  useEffect(() => {
    if (orgAgents.length > 0 && !orgAgents.some((a) => a.id === agentId)) {
      setAgentId(orgAgents[0].id);
    }
  }, [orgId, orgAgents, agentId]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (search) params.search = search;
      if (statusFilter) params.status = statusFilter;
      if (orgFilter) params.organization_id = orgFilter;
      const res = await api.get<PaginatedResponse<Campaign>>('/campaigns', { params });
      setData(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load campaigns.'));
    } finally {
      setLoading(false);
    }
  }, [page, search, statusFilter, orgFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!contactsFile) {
      notify('Please upload a CSV or XLSX contacts file.', 'error');
      return;
    }

    setSubmitting(true);
    setInvalidRows([]);

    const formData = new FormData();
    formData.append('name', name);
    formData.append('organization_id', String(orgId));
    formData.append('agent_id', String(agentId));
    formData.append('outbound_phone_number', outboundPhone);
    formData.append('max_attempts', String(maxAttempts));
    formData.append('concurrency_limit', String(concurrencyLimit));
    formData.append('start_immediately', startImmediately ? '1' : '0');
    formData.append('contacts_file', contactsFile);

    try {
      const res = await api.post<{ duplicates_removed: number }>('/campaigns', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      notify(`Campaign created (${res.data.duplicates_removed} duplicate numbers removed).`);
      setModalOpen(false);
      setName('');
      setContactsFile(null);
      load();
    } catch (err: unknown) {
      const anyErr = err as { response?: { data?: { invalid_rows?: Array<{ row: number; phone_number: string; reason: string }> } } };
      if (anyErr?.response?.data?.invalid_rows) {
        setInvalidRows(anyErr.response.data.invalid_rows);
      }
      notify(extractErrorMessage(err, 'Failed to create campaign.'), 'error');
    } finally {
      setSubmitting(false);
    }
  };

  const controlAction = async (id: number, action: 'start' | 'pause' | 'resume' | 'stop') => {
    try {
      await api.post(`/campaigns/${id}/${action}`);
      notify(`Campaign ${action}ed.`);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, `Unable to ${action} campaign.`), 'error');
    }
  };

  const downloadSampleCsv = () => {
    const csv = 'phone_number,name,context,city\n+919876543210,Aarav Sharma,Follow-up demo call,Mumbai\n+14155552671,Maya Patel,Renewal reminder,San Francisco\n';
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'sample-campaign-contacts.csv';
    link.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Outbound Calling Campaigns</h2>
          <p className="text-sm text-slate-500">Queue-driven campaign orchestration with simulated fake dialer execution</p>
        </div>
        {isSuperAdmin && (
          <button
            onClick={() => { setInvalidRows([]); setModalOpen(true); }}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" />
            New Campaign
          </button>
        )}
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div className="relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Search campaign, number, org..." className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm" />
        </div>
        <select value={orgFilter} onChange={(e) => { setOrgFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Organizations</option>
          {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
        <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Statuses</option>
          <option value="draft">Draft</option>
          <option value="running">Running</option>
          <option value="paused">Paused</option>
          <option value="completed">Completed</option>
          <option value="stopped">Stopped</option>
        </select>
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={6} cols={6} />
          ) : !data || data.data.length === 0 ? (
            <EmptyState title="No campaigns found" description="Create an outbound campaign by uploading a CSV or XLSX contact list." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Campaign</th>
                      <th className="px-4 py-3">Organization / Agent</th>
                      <th className="px-4 py-3">Progress</th>
                      <th className="px-4 py-3">Attempts / Concurrency</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Controls</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.data.map((camp) => {
                      const done = (camp.completed_count ?? 0) + (camp.declined_count ?? 0) + (camp.unanswered_count ?? 0) + (camp.failed_count ?? 0) + (camp.cancelled_count ?? 0);
                      return (
                        <tr key={camp.id} className="hover:bg-slate-50/70">
                          <td className="px-4 py-3">
                            <Link to={`/campaigns/${camp.id}`} className="font-semibold text-slate-900 hover:text-indigo-600">
                              {camp.name}
                            </Link>
                            <div className="text-xs text-slate-500">{camp.outbound_phone_number}</div>
                          </td>
                          <td className="px-4 py-3">
                            <div className="text-slate-800">{camp.organization?.name}</div>
                            <div className="text-xs text-slate-500">{camp.agent?.name}</div>
                          </td>
                          <td className="px-4 py-3">
                            <div className="text-xs font-medium text-slate-700">{done} / {camp.total_contacts} processed</div>
                            <div className="text-[11px] text-slate-500">
                              {camp.completed_count ?? 0} answered · {camp.pending_count ?? 0} pending
                            </div>
                          </td>
                          <td className="px-4 py-3 text-xs text-slate-600">
                            Max {camp.max_attempts} attempts · {camp.concurrency_limit} slots
                          </td>
                          <td className="px-4 py-3"><StatusBadge status={camp.status} /></td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1.5">
                              <Link to={`/campaigns/${camp.id}`} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100" title="View Details">
                                <Eye className="w-4 h-4" />
                              </Link>
                              {isSuperAdmin && camp.status === 'draft' && (
                                <button onClick={() => controlAction(camp.id, 'start')} className="p-1.5 rounded-lg text-emerald-600 hover:bg-emerald-50" title="Start">
                                  <Play className="w-4 h-4" />
                                </button>
                              )}
                              {isSuperAdmin && camp.status === 'running' && (
                                <button onClick={() => controlAction(camp.id, 'pause')} className="p-1.5 rounded-lg text-amber-600 hover:bg-amber-50" title="Pause">
                                  <Pause className="w-4 h-4" />
                                </button>
                              )}
                              {isSuperAdmin && camp.status === 'paused' && (
                                <button onClick={() => controlAction(camp.id, 'resume')} className="p-1.5 rounded-lg text-indigo-600 hover:bg-indigo-50" title="Resume">
                                  <Play className="w-4 h-4" />
                                </button>
                              )}
                              {isSuperAdmin && ['draft', 'running', 'paused'].includes(camp.status) && (
                                <button onClick={() => controlAction(camp.id, 'stop')} className="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50" title="Stop">
                                  <Square className="w-4 h-4" />
                                </button>
                              )}
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
              <Pagination currentPage={data.current_page} lastPage={data.last_page} total={data.total} perPage={data.per_page} onPageChange={setPage} />
            </>
          )}
        </div>
      )}

      <Modal open={modalOpen} title="Create Outbound Campaign" onClose={() => setModalOpen(false)} maxWidth="max-w-xl">
        <form onSubmit={handleCreate} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div className="sm:col-span-2">
              <label className="block text-xs font-semibold text-slate-700 mb-1">Campaign Name</label>
              <input value={name} onChange={(e) => setName(e.target.value)} required className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Organization</label>
              <select value={orgId} onChange={(e) => setOrgId(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">AI Agent</label>
              <select value={agentId} onChange={(e) => setAgentId(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                {orgAgents.length === 0 ? (
                  <option value={0}>No active agents for organization</option>
                ) : (
                  orgAgents.map((a) => <option key={a.id} value={a.id}>{a.name} ({a.phone_number})</option>)
                )}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Outbound Phone (E.164)</label>
              <input value={outboundPhone} onChange={(e) => setOutboundPhone(e.target.value)} required className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Max Attempts</label>
                <input type="number" min={1} max={10} value={maxAttempts} onChange={(e) => setMaxAttempts(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Concurrency</label>
                <input type="number" min={1} max={50} value={concurrencyLimit} onChange={(e) => setConcurrencyLimit(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
              </div>
            </div>
          </div>

          <div>
            <div className="flex items-center justify-between mb-1">
              <label className="block text-xs font-semibold text-slate-700">Contacts File (.csv or .xlsx)</label>
              <button type="button" onClick={downloadSampleCsv} className="text-xs font-medium text-indigo-600 hover:underline">
                Download Sample CSV
              </button>
            </div>
            <label className="flex items-center justify-center gap-2 p-4 rounded-xl border-2 border-dashed border-slate-200 hover:border-indigo-300 cursor-pointer text-sm text-slate-600">
              <Upload className="w-4 h-4 text-indigo-600" />
              <span>{contactsFile ? contactsFile.name : 'Choose CSV / XLSX file (E.164 phone_number, name, context, custom columns)'}</span>
              <input type="file" accept=".csv,.txt,.xlsx" className="hidden" onChange={(e) => setContactsFile(e.target.files?.[0] || null)} />
            </label>
          </div>

          {invalidRows.length > 0 && (
            <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 max-h-36 overflow-y-auto space-y-1">
              <div className="font-semibold">Invalid rows found:</div>
              {invalidRows.map((r, i) => (
                <div key={i}>Row {r.row} ({r.phone_number || 'blank'}): {r.reason}</div>
              ))}
            </div>
          )}

          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" checked={startImmediately} onChange={(e) => setStartImmediately(e.target.checked)} />
            Start campaign immediately after creation
          </label>

          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm">Cancel</button>
            <button type="submit" disabled={submitting} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50">
              {submitting ? 'Creating...' : 'Create Campaign'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
