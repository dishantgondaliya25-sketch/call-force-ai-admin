import { useCallback, useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { Edit2, History, Plus, Search, Trash2 } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { PackageItem, PaginatedResponse, Payment } from '../types';
import { useToast } from '../contexts/ToastContext';
import { useAuth } from '../contexts/AuthContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { ConfirmDialog, Modal } from '../components/ui/Modal';

interface PackageFormValues {
  name: string;
  description: string;
  price: number;
  currency: string;
  credits: number;
  status: 'active' | 'inactive';
}

export function PackagesPage() {
  const { notify } = useToast();
  const { hasRole } = useAuth();
  const isSuperAdmin = hasRole('super_admin');

  const [data, setData] = useState<PaginatedResponse<PackageItem> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<PackageItem | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<PackageItem | null>(null);
  const [deleting, setDeleting] = useState(false);

  const [historyPkg, setHistoryPkg] = useState<PackageItem | null>(null);
  const [historyRows, setHistoryRows] = useState<Payment[]>([]);
  const [historyLoading, setHistoryLoading] = useState(false);

  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<PackageFormValues>();

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (search) params.search = search;
      if (statusFilter) params.status = statusFilter;
      const res = await api.get<PaginatedResponse<PackageItem>>('/packages', { params });
      setData(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load packages.'));
    } finally {
      setLoading(false);
    }
  }, [page, search, statusFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    reset({ name: '', description: '', price: 999, currency: 'INR', credits: 1000, status: 'active' });
    setModalOpen(true);
  };

  const openEdit = (pkg: PackageItem) => {
    setEditing(pkg);
    reset({
      name: pkg.name,
      description: pkg.description || '',
      price: Number(pkg.price),
      currency: pkg.currency,
      credits: pkg.credits,
      status: pkg.status,
    });
    setModalOpen(true);
  };

  const openHistory = async (pkg: PackageItem) => {
    setHistoryPkg(pkg);
    setHistoryLoading(true);
    try {
      const res = await api.get<{ purchase_history: PaginatedResponse<Payment> }>(`/packages/${pkg.id}`);
      setHistoryRows(res.data.purchase_history.data);
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to load purchase history.'), 'error');
    } finally {
      setHistoryLoading(false);
    }
  };

  const onSubmit = async (values: PackageFormValues) => {
    try {
      if (editing) {
        await api.put(`/packages/${editing.id}`, values);
        notify('Package updated.');
      } else {
        await api.post('/packages', values);
        notify('Package created.');
      }
      setModalOpen(false);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to save package.'), 'error');
    }
  };

  const toggleStatus = async (pkg: PackageItem) => {
    const next = pkg.status === 'active' ? 'inactive' : 'active';
    try {
      await api.patch(`/packages/${pkg.id}/status`, { status: next });
      notify(`Package ${next}.`);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to update package status.'), 'error');
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/packages/${deleteTarget.id}`);
      notify('Package deleted.');
      setDeleteTarget(null);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Cannot delete package.'), 'error');
      setDeleteTarget(null);
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Credit Packages</h2>
          <p className="text-sm text-slate-500">Manage calling credit tiers, pricing, and purchase history</p>
        </div>
        {isSuperAdmin && (
          <button onClick={openCreate} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">
            <Plus className="w-4 h-4" />
            New Package
          </button>
        )}
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Search packages..." className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm" />
        </div>
        <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={5} cols={6} />
          ) : !data || data.data.length === 0 ? (
            <EmptyState title="No packages found" description="Create a credit package to enable organization purchases." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Package</th>
                      <th className="px-4 py-3">Price</th>
                      <th className="px-4 py-3">Credits Given</th>
                      <th className="px-4 py-3">Purchases</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.data.map((pkg) => (
                      <tr key={pkg.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3">
                          <div className="font-semibold text-slate-900">{pkg.name}</div>
                          <div className="text-xs text-slate-500">{pkg.description || '—'}</div>
                        </td>
                        <td className="px-4 py-3 font-semibold text-slate-900">
                          {pkg.currency} {Number(pkg.price).toLocaleString('en-IN', { minimumFractionDigits: 2 })}
                        </td>
                        <td className="px-4 py-3">{pkg.credits.toLocaleString()} credits</td>
                        <td className="px-4 py-3">{pkg.payments_count ?? 0}</td>
                        <td className="px-4 py-3"><StatusBadge status={pkg.status} /></td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <button onClick={() => openHistory(pkg)} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100" title="Purchase History">
                              <History className="w-4 h-4" />
                            </button>
                            {isSuperAdmin && (
                              <>
                                <button onClick={() => openEdit(pkg)} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100">
                                  <Edit2 className="w-4 h-4" />
                                </button>
                                <button onClick={() => toggleStatus(pkg)} className="px-2 py-1 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                  {pkg.status === 'active' ? 'Deactivate' : 'Activate'}
                                </button>
                                <button onClick={() => setDeleteTarget(pkg)} className="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50">
                                  <Trash2 className="w-4 h-4" />
                                </button>
                              </>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination currentPage={data.current_page} lastPage={data.last_page} total={data.total} perPage={data.per_page} onPageChange={setPage} />
            </>
          )}
        </div>
      )}

      <Modal open={modalOpen} title={editing ? 'Edit Package' : 'Create Package'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Package Name</label>
            <input {...register('name', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Description</label>
            <textarea {...register('description')} rows={2} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <div className="grid grid-cols-3 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Price</label>
              <input type="number" step="0.01" {...register('price', { valueAsNumber: true, required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Currency</label>
              <input {...register('currency', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Credits</label>
              <input type="number" {...register('credits', { valueAsNumber: true, required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            </div>
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Status</label>
            <select {...register('status')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm">Cancel</button>
            <button type="submit" disabled={isSubmitting} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              {isSubmitting ? 'Saving...' : 'Save Package'}
            </button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(historyPkg)} title={`Purchase History — ${historyPkg?.name}`} onClose={() => setHistoryPkg(null)} maxWidth="max-w-2xl">
        {historyLoading ? (
          <TableSkeleton rows={4} cols={4} />
        ) : historyRows.length === 0 ? (
          <p className="text-sm text-slate-500 text-center py-6">No purchases recorded for this package yet.</p>
        ) : (
          <div className="divide-y divide-slate-100">
            {historyRows.map((p) => (
              <div key={p.id} className="py-3 flex items-center justify-between text-sm">
                <div>
                  <div className="font-medium text-slate-900">{p.organization?.name}</div>
                  <div className="text-xs text-slate-500">{p.reference} · {p.gateway}</div>
                </div>
                <div className="text-right">
                  <div className="font-semibold">{p.currency} {Number(p.amount).toLocaleString()}</div>
                  <StatusBadge status={p.status} />
                </div>
              </div>
            ))}
          </div>
        )}
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Delete Package"
        message={`Delete package "${deleteTarget?.name}"? Packages with existing purchase history cannot be deleted.`}
        loading={deleting}
        onConfirm={confirmDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
