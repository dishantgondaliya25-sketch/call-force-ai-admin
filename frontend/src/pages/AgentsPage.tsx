import { useCallback, useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { Edit2, Plus, Search, Trash2 } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { Agent, Organization, PaginatedResponse } from '../types';
import { useToast } from '../contexts/ToastContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { ConfirmDialog, Modal } from '../components/ui/Modal';

interface AgentFormValues {
  organization_id: number;
  name: string;
  phone_number: string;
  voice: string;
  languages_csv: string;
  direction: 'inbound' | 'outbound';
  call_type: 'sip' | 'web';
  status: 'active' | 'inactive';
  call_transfer_enabled: boolean;
  transfer_phone_number: string;
}

export function AgentsPage() {
  const { notify } = useToast();
  const [data, setData] = useState<PaginatedResponse<Agent> | null>(null);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [orgFilter, setOrgFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [directionFilter, setDirectionFilter] = useState('');
  const [callTypeFilter, setCallTypeFilter] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editingAgent, setEditingAgent] = useState<Agent | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Agent | null>(null);
  const [deleting, setDeleting] = useState(false);

  const { register, handleSubmit, reset, watch, formState: { isSubmitting } } = useForm<AgentFormValues>();
  const transferEnabled = watch('call_transfer_enabled');

  useEffect(() => {
    api.get<PaginatedResponse<Organization>>('/organizations', { params: { per_page: 100 } })
      .then((res) => setOrgs(res.data.data))
      .catch(() => {});
  }, []);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (search) params.search = search;
      if (orgFilter) params.organization_id = orgFilter;
      if (statusFilter) params.status = statusFilter;
      if (directionFilter) params.direction = directionFilter;
      if (callTypeFilter) params.call_type = callTypeFilter;

      const res = await api.get<PaginatedResponse<Agent>>('/agents', { params });
      setData(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load AI agents.'));
    } finally {
      setLoading(false);
    }
  }, [page, search, orgFilter, statusFilter, directionFilter, callTypeFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const openCreate = () => {
    setEditingAgent(null);
    reset({
      organization_id: orgs[0]?.id || 0,
      name: '',
      phone_number: '',
      voice: 'Aria (Neural)',
      languages_csv: 'en-US, hi-IN',
      direction: 'outbound',
      call_type: 'sip',
      status: 'active',
      call_transfer_enabled: false,
      transfer_phone_number: '',
    });
    setModalOpen(true);
  };

  const openEdit = (agent: Agent) => {
    setEditingAgent(agent);
    reset({
      organization_id: agent.organization_id,
      name: agent.name,
      phone_number: agent.phone_number,
      voice: agent.voice,
      languages_csv: agent.supported_languages.join(', '),
      direction: agent.direction,
      call_type: agent.call_type,
      status: agent.status,
      call_transfer_enabled: agent.call_transfer_enabled,
      transfer_phone_number: agent.transfer_phone_number || '',
    });
    setModalOpen(true);
  };

  const onSubmit = async (values: AgentFormValues) => {
    const payload = {
      organization_id: Number(values.organization_id),
      name: values.name,
      phone_number: values.phone_number,
      voice: values.voice,
      supported_languages: values.languages_csv.split(',').map((s) => s.trim()).filter(Boolean),
      direction: values.direction,
      call_type: values.call_type,
      status: values.status,
      call_transfer_enabled: values.call_transfer_enabled,
      transfer_phone_number: values.call_transfer_enabled ? values.transfer_phone_number : null,
    };

    try {
      if (editingAgent) {
        await api.put(`/agents/${editingAgent.id}`, payload);
        notify('AI Agent updated.');
      } else {
        await api.post('/agents', payload);
        notify('AI Agent created.');
      }
      setModalOpen(false);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to save AI Agent.'), 'error');
    }
  };

  const toggleStatus = async (agent: Agent) => {
    const nextStatus = agent.status === 'active' ? 'inactive' : 'active';
    try {
      await api.patch(`/agents/${agent.id}/status`, { status: nextStatus });
      notify(`Agent ${nextStatus}.`);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to update status.'), 'error');
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/agents/${deleteTarget.id}`);
      notify('AI Agent deleted.');
      setDeleteTarget(null);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to delete agent.'), 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">AI Voice Agents</h2>
          <p className="text-sm text-slate-500">Configure inbound/outbound voice agents, SIP/Web routing, and call transfer</p>
        </div>
        <button
          onClick={openCreate}
          className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
        >
          <Plus className="w-4 h-4" />
          New AI Agent
        </button>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <div className="relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input
            value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1); }}
            placeholder="Search agent, phone, org..."
            className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm"
          />
        </div>
        <select value={orgFilter} onChange={(e) => { setOrgFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Organizations</option>
          {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
        <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
        <select value={directionFilter} onChange={(e) => { setDirectionFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Directions</option>
          <option value="inbound">Inbound</option>
          <option value="outbound">Outbound</option>
        </select>
        <select value={callTypeFilter} onChange={(e) => { setCallTypeFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Call Types</option>
          <option value="sip">SIP</option>
          <option value="web">Web</option>
        </select>
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={6} cols={6} />
          ) : !data || data.data.length === 0 ? (
            <EmptyState title="No AI agents found" description="Adjust filters or create a new AI voice agent." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Agent</th>
                      <th className="px-4 py-3">Organization</th>
                      <th className="px-4 py-3">Routing</th>
                      <th className="px-4 py-3">Languages & Voice</th>
                      <th className="px-4 py-3">Call Transfer</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.data.map((agent) => (
                      <tr key={agent.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3">
                          <div className="font-semibold text-slate-900">{agent.name}</div>
                          <div className="text-xs text-slate-500">{agent.phone_number}</div>
                        </td>
                        <td className="px-4 py-3 text-slate-800">{agent.organization?.name}</td>
                        <td className="px-4 py-3 capitalize">
                          <span className="font-medium">{agent.direction}</span> ·{' '}
                          <span className="uppercase text-xs text-slate-500">{agent.call_type}</span>
                        </td>
                        <td className="px-4 py-3">
                          <div className="text-slate-800">{agent.voice}</div>
                          <div className="text-xs text-slate-500">{agent.supported_languages.join(', ')}</div>
                        </td>
                        <td className="px-4 py-3 text-xs">
                          {agent.call_transfer_enabled ? (
                            <span className="text-emerald-700 font-medium">{agent.transfer_phone_number}</span>
                          ) : (
                            <span className="text-slate-400">Disabled</span>
                          )}
                        </td>
                        <td className="px-4 py-3"><StatusBadge status={agent.status} /></td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <button onClick={() => openEdit(agent)} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100">
                              <Edit2 className="w-4 h-4" />
                            </button>
                            <button
                              onClick={() => toggleStatus(agent)}
                              className="px-2 py-1 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                              {agent.status === 'active' ? 'Deactivate' : 'Activate'}
                            </button>
                            <button onClick={() => setDeleteTarget(agent)} className="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50">
                              <Trash2 className="w-4 h-4" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination
                currentPage={data.current_page}
                lastPage={data.last_page}
                total={data.total}
                perPage={data.per_page}
                onPageChange={setPage}
              />
            </>
          )}
        </div>
      )}

      <Modal open={modalOpen} title={editingAgent ? 'Edit AI Agent' : 'Create AI Agent'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Organization</label>
              <select {...register('organization_id', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Agent Name</label>
              <input {...register('name', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Phone Number (E.164)</label>
              <input {...register('phone_number', { required: true })} placeholder="+919876543210" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Voice</label>
              <input {...register('voice', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Direction</label>
              <select {...register('direction')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                <option value="outbound">Outbound</option>
                <option value="inbound">Inbound</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Call Type</label>
              <select {...register('call_type')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                <option value="sip">SIP</option>
                <option value="web">Web</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Supported Languages (comma-separated)</label>
              <input {...register('languages_csv', { required: true })} placeholder="en-US, hi-IN" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Status</label>
              <select {...register('status')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
          </div>

          <div className="pt-2 border-t border-slate-100 space-y-3">
            <label className="flex items-center gap-2 text-sm text-slate-700">
              <input type="checkbox" {...register('call_transfer_enabled')} /> Enable Call Transfer
            </label>
            {transferEnabled && (
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Transfer Phone Number (E.164)</label>
                <input {...register('transfer_phone_number', { required: true })} placeholder="+919876543211" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
              </div>
            )}
          </div>

          <div className="flex justify-end gap-2 pt-3">
            <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm font-medium">Cancel</button>
            <button type="submit" disabled={isSubmitting} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">
              {isSubmitting ? 'Saving...' : 'Save Agent'}
            </button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Delete AI Agent"
        message={`Delete "${deleteTarget?.name}"?`}
        loading={deleting}
        onConfirm={confirmDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
