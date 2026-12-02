import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { Download, Edit2, Eye, Plus, Search, Trash2 } from 'lucide-react';
import { api, downloadCsv, extractErrorMessage } from '../lib/api';
import { Organization, PaginatedResponse } from '../types';
import { useToast } from '../contexts/ToastContext';
import { useAuth } from '../contexts/AuthContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { ConfirmDialog, Modal } from '../components/ui/Modal';

interface OrgFormValues {
  name: string;
  slug: string;
  email: string;
  phone_number: string;
  status: 'active' | 'inactive';
  sms_enabled: boolean;
  call_transfer_enabled: boolean;
  caller_memory_enabled: boolean;
  concurrency_limit: number;
}

export function OrganizationsPage() {
  const { notify } = useToast();
  const { hasRole } = useAuth();
  const isSuperAdmin = hasRole('super_admin');

  const [data, setData] = useState<PaginatedResponse<Organization> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [smsFilter, setSmsFilter] = useState('');
  const [transferFilter, setTransferFilter] = useState('');
  const [memoryFilter, setMemoryFilter] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');

  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [modalOpen, setModalOpen] = useState(false);
  const [editingOrg, setEditingOrg] = useState<Organization | null>(null);
  const [confirmState, setConfirmState] = useState<{
    open: boolean;
    title: string;
    message: string;
    onConfirm: () => Promise<void>;
  }>({ open: false, title: '', message: '', onConfirm: async () => {} });
  const [confirmLoading, setConfirmLoading] = useState(false);

  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<OrgFormValues>();

  const buildParams = useCallback(() => {
    const params: Record<string, string | number> = { page, per_page: 15 };
    if (search) params.search = search;
    if (status) params.status = status;
    if (smsFilter !== '') params.sms_enabled = smsFilter;
    if (transferFilter !== '') params.call_transfer_enabled = transferFilter;
    if (memoryFilter !== '') params.caller_memory_enabled = memoryFilter;
    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;
    return params;
  }, [page, search, status, smsFilter, transferFilter, memoryFilter, dateFrom, dateTo]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<PaginatedResponse<Organization>>('/organizations', { params: buildParams() });
      setData(res.data);
      setSelectedIds([]);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load organizations.'));
    } finally {
      setLoading(false);
    }
  }, [buildParams]);

  useEffect(() => {
    load();
  }, [load]);

  const openCreate = () => {
    setEditingOrg(null);
    reset({
      name: '',
      slug: '',
      email: '',
      phone_number: '',
      status: 'active',
      sms_enabled: false,
      call_transfer_enabled: false,
      caller_memory_enabled: false,
      concurrency_limit: 5,
    });
    setModalOpen(true);
  };

  const openEdit = (org: Organization) => {
    setEditingOrg(org);
    reset({
      name: org.name,
      slug: org.slug,
      email: org.email,
      phone_number: org.phone_number,
      status: org.status,
      sms_enabled: org.sms_enabled,
      call_transfer_enabled: org.call_transfer_enabled,
      caller_memory_enabled: org.caller_memory_enabled,
      concurrency_limit: org.concurrency_limit,
    });
    setModalOpen(true);
  };

  const onSubmit = async (values: OrgFormValues) => {
    try {
      if (editingOrg) {
        await api.put(`/organizations/${editingOrg.id}`, values);
        notify('Organization updated successfully.');
      } else {
        await api.post('/organizations', values);
        notify('Organization created successfully.');
      }
      setModalOpen(false);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to save organization.'), 'error');
    }
  };

  const toggleStatus = async (org: Organization) => {
    const nextStatus = org.status === 'active' ? 'inactive' : 'active';
    try {
      await api.patch(`/organizations/${org.id}/status`, { status: nextStatus });
      notify(`Organization ${nextStatus === 'active' ? 'activated' : 'deactivated'}.`);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to update status.'), 'error');
    }
  };

  const handleBulkAction = (action: 'activate' | 'deactivate' | 'delete') => {
    if (selectedIds.length === 0) return;
    setConfirmState({
      open: true,
      title: `Confirm Bulk ${action.charAt(0).toUpperCase() + action.slice(1)}`,
      message: `Apply "${action}" to ${selectedIds.length} selected organization(s)?`,
      onConfirm: async () => {
        setConfirmLoading(true);
        try {
          await api.post('/organizations/bulk-action', { action, ids: selectedIds });
          notify(`Bulk ${action} completed.`);
          setConfirmState((s) => ({ ...s, open: false }));
          load();
        } catch (err) {
          notify(extractErrorMessage(err, 'Bulk action failed.'), 'error');
        } finally {
          setConfirmLoading(false);
        }
      },
    });
  };

  const handleDelete = (org: Organization) => {
    setConfirmState({
      open: true,
      title: 'Soft Delete Organization',
      message: `Are you sure you want to soft-delete "${org.name}"?`,
      onConfirm: async () => {
        setConfirmLoading(true);
        try {
          await api.delete(`/organizations/${org.id}`);
          notify('Organization soft-deleted.');
          setConfirmState((s) => ({ ...s, open: false }));
          load();
        } catch (err) {
          notify(extractErrorMessage(err, 'Failed to delete organization.'), 'error');
        } finally {
          setConfirmLoading(false);
        }
      },
    });
  };

  const toggleAll = (checked: boolean) => {
    if (!data) return;
    setSelectedIds(checked ? data.data.map((o) => o.id) : []);
  };

  const toggleOne = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Organizations</h2>
          <p className="text-sm text-slate-500">Manage tenant businesses, feature flags, and wallet balances</p>
        </div>
        <div className="flex items-center gap-2.5">
          <button
            onClick={() => downloadCsv('/organizations/export', buildParams(), 'organizations.csv')}
            className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50"
          >
            <Download className="w-4 h-4" />
            Export CSV
          </button>
          <button
            onClick={openCreate}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" />
            New Organization
          </button>
        </div>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-3">
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div className="relative">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
            <input
              value={search}
              onChange={(e) => { setSearch(e.target.value); setPage(1); }}
              placeholder="Search name, email, phone..."
              className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            />
          </div>
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
          <input type="date" value={dateFrom} onChange={(e) => { setDateFrom(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          <input type="date" value={dateTo} onChange={(e) => { setDateTo(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm" />
        </div>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <select value={smsFilter} onChange={(e) => { setSmsFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
            <option value="">SMS Feature: All</option>
            <option value="1">SMS Enabled</option>
            <option value="0">SMS Disabled</option>
          </select>
          <select value={transferFilter} onChange={(e) => { setTransferFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
            <option value="">Call Transfer: All</option>
            <option value="1">Call Transfer Enabled</option>
            <option value="0">Call Transfer Disabled</option>
          </select>
          <select value={memoryFilter} onChange={(e) => { setMemoryFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
            <option value="">Caller Memory: All</option>
            <option value="1">Caller Memory Enabled</option>
            <option value="0">Caller Memory Disabled</option>
          </select>
        </div>

        {isSuperAdmin && selectedIds.length > 0 && (
          <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
            <span className="text-xs font-semibold text-slate-700 mr-2">{selectedIds.length} selected</span>
            <button onClick={() => handleBulkAction('activate')} className="px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-medium hover:bg-emerald-100">
              Bulk Activate
            </button>
            <button onClick={() => handleBulkAction('deactivate')} className="px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 text-xs font-medium hover:bg-amber-100">
              Bulk Deactivate
            </button>
            <button onClick={() => handleBulkAction('delete')} className="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 text-xs font-medium hover:bg-rose-100">
              Bulk Delete
            </button>
          </div>
        )}
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={6} cols={7} />
          ) : !data || data.data.length === 0 ? (
            <EmptyState title="No organizations found" description="Try adjusting your search or feature filters, or create a new organization." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      {isSuperAdmin && (
                        <th className="px-4 py-3 w-10">
                          <input
                            type="checkbox"
                            checked={selectedIds.length === data.data.length && data.data.length > 0}
                            onChange={(e) => toggleAll(e.target.checked)}
                          />
                        </th>
                      )}
                      <th className="px-4 py-3">Organization</th>
                      <th className="px-4 py-3">Contact</th>
                      <th className="px-4 py-3">Features</th>
                      <th className="px-4 py-3">Wallet</th>
                      <th className="px-4 py-3">Agents</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.data.map((org) => (
                      <tr key={org.id} className="hover:bg-slate-50/70">
                        {isSuperAdmin && (
                          <td className="px-4 py-3">
                            <input
                              type="checkbox"
                              checked={selectedIds.includes(org.id)}
                              onChange={() => toggleOne(org.id)}
                            />
                          </td>
                        )}
                        <td className="px-4 py-3">
                          <Link to={`/organizations/${org.id}`} className="font-semibold text-slate-900 hover:text-indigo-600">
                            {org.name}
                          </Link>
                          <div className="text-xs text-slate-500">/{org.slug}</div>
                        </td>
                        <td className="px-4 py-3">
                          <div className="text-slate-800">{org.email}</div>
                          <div className="text-xs text-slate-500">{org.phone_number}</div>
                        </td>
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap gap-1">
                            {org.sms_enabled && <span className="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[11px] font-medium">SMS</span>}
                            {org.call_transfer_enabled && <span className="px-2 py-0.5 rounded bg-violet-50 text-violet-700 text-[11px] font-medium">Transfer</span>}
                            {org.caller_memory_enabled && <span className="px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-[11px] font-medium">Memory</span>}
                            {!org.sms_enabled && !org.call_transfer_enabled && !org.caller_memory_enabled && (
                              <span className="text-xs text-slate-400">Standard</span>
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3 font-medium text-slate-900">{Number(org.wallet_balance).toLocaleString()} cr</td>
                        <td className="px-4 py-3 text-slate-700">{org.agents_count ?? 0}</td>
                        <td className="px-4 py-3"><StatusBadge status={org.status} /></td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <Link to={`/organizations/${org.id}`} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100" title="View Details">
                              <Eye className="w-4 h-4" />
                            </Link>
                            <button onClick={() => openEdit(org)} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100" title="Edit">
                              <Edit2 className="w-4 h-4" />
                            </button>
                            <button
                              onClick={() => toggleStatus(org)}
                              className="px-2 py-1 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                              {org.status === 'active' ? 'Deactivate' : 'Activate'}
                            </button>
                            {isSuperAdmin && (
                              <button onClick={() => handleDelete(org)} className="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50" title="Soft Delete">
                                <Trash2 className="w-4 h-4" />
                              </button>
                            )}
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

      <Modal open={modalOpen} title={editingOrg ? 'Edit Organization' : 'Create Organization'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Organization Name</label>
              <input {...register('name', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Unique Slug (optional)</label>
              <input {...register('slug')} placeholder="auto-generated if empty" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
              <input type="email" {...register('email', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Phone Number</label>
              <input {...register('phone_number', { required: true })} placeholder="+919876543210" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Status</label>
              <select {...register('status')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Concurrency Limit</label>
              <input type="number" min={1} max={100} {...register('concurrency_limit', { valueAsNumber: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
          </div>

          <div className="space-y-2 pt-2 border-t border-slate-100">
            <label className="flex items-center gap-2 text-sm text-slate-700">
              <input type="checkbox" {...register('sms_enabled')} /> SMS Enabled
            </label>
            <label className="flex items-center gap-2 text-sm text-slate-700">
              <input type="checkbox" {...register('call_transfer_enabled')} /> Call Transfer Enabled
            </label>
            <label className="flex items-center gap-2 text-sm text-slate-700">
              <input type="checkbox" {...register('caller_memory_enabled')} /> Caller Memory Enabled
            </label>
          </div>

          <div className="flex justify-end gap-2 pt-3">
            <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm font-medium text-slate-700">
              Cancel
            </button>
            <button type="submit" disabled={isSubmitting} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50">
              {isSubmitting ? 'Saving...' : 'Save Organization'}
            </button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={confirmState.open}
        title={confirmState.title}
        message={confirmState.message}
        loading={confirmLoading}
        onConfirm={confirmState.onConfirm}
        onCancel={() => setConfirmState((s) => ({ ...s, open: false }))}
      />
    </div>
  );
}
