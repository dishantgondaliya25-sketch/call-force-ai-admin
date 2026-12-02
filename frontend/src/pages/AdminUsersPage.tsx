import { useCallback, useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { Edit2, Plus, Search, Trash2 } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { PaginatedResponse, User, UserRole } from '../types';
import { useToast } from '../contexts/ToastContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { ConfirmDialog, Modal } from '../components/ui/Modal';

interface AdminUserForm {
  name: string;
  email: string;
  password: string;
  role: UserRole;
  is_active: boolean;
}

export function AdminUsersPage() {
  const { notify } = useToast();
  const [data, setData] = useState<PaginatedResponse<User> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [roleFilter, setRoleFilter] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<User | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<User | null>(null);
  const [deleting, setDeleting] = useState(false);

  const { register, handleSubmit, reset, formState: { isSubmitting } } = useForm<AdminUserForm>();

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params: Record<string, string | number> = { page, per_page: 15 };
      if (search) params.search = search;
      if (roleFilter) params.role = roleFilter;
      const res = await api.get<PaginatedResponse<User>>('/admin-users', { params });
      setData(res.data);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load admin users.'));
    } finally {
      setLoading(false);
    }
  }, [page, search, roleFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    reset({ name: '', email: '', password: '', role: 'support', is_active: true });
    setModalOpen(true);
  };

  const openEdit = (user: User) => {
    setEditing(user);
    reset({ name: user.name, email: user.email, password: '', role: user.role, is_active: user.is_active });
    setModalOpen(true);
  };

  const onSubmit = async (values: AdminUserForm) => {
    const payload: Record<string, unknown> = {
      name: values.name,
      email: values.email,
      role: values.role,
      is_active: values.is_active,
    };
    if (values.password) payload.password = values.password;

    try {
      if (editing) {
        await api.put(`/admin-users/${editing.id}`, payload);
        notify('Admin user updated.');
      } else {
        await api.post('/admin-users', payload);
        notify('Admin user created.');
      }
      setModalOpen(false);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to save admin user.'), 'error');
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/admin-users/${deleteTarget.id}`);
      notify('Admin user deleted.');
      setDeleteTarget(null);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to delete admin user.'), 'error');
      setDeleteTarget(null);
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Admin Users & Roles</h2>
          <p className="text-sm text-slate-500">Manage Super Admin, Finance, and Support team access</p>
        </div>
        <button onClick={openCreate} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700">
          <Plus className="w-4 h-4" />
          New Admin User
        </button>
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Search name or email..." className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm" />
        </div>
        <select value={roleFilter} onChange={(e) => { setRoleFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
          <option value="">All Roles</option>
          <option value="super_admin">Super Admin</option>
          <option value="finance">Finance</option>
          <option value="support">Support</option>
        </select>
      </div>

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={5} cols={5} />
          ) : !data || data.data.length === 0 ? (
            <EmptyState title="No admin users" description="Create an admin user to assign platform roles." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">User</th>
                      <th className="px-4 py-3">Role</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3">Last Login</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.data.map((u) => (
                      <tr key={u.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3">
                          <div className="font-semibold text-slate-900">{u.name}</div>
                          <div className="text-xs text-slate-500">{u.email}</div>
                        </td>
                        <td className="px-4 py-3"><StatusBadge status={u.role} /></td>
                        <td className="px-4 py-3"><StatusBadge status={u.is_active ? 'active' : 'inactive'} /></td>
                        <td className="px-4 py-3 text-xs text-slate-500">
                          {u.last_login_at ? new Date(u.last_login_at).toLocaleString() : 'Never'}
                        </td>
                        <td className="px-4 py-3 text-right">
                          <div className="inline-flex items-center gap-1.5">
                            <button onClick={() => openEdit(u)} className="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100">
                              <Edit2 className="w-4 h-4" />
                            </button>
                            <button onClick={() => setDeleteTarget(u)} className="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50">
                              <Trash2 className="w-4 h-4" />
                            </button>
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

      <Modal open={modalOpen} title={editing ? 'Edit Admin User' : 'Create Admin User'} onClose={() => setModalOpen(false)}>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Full Name</label>
            <input {...register('name', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Email</label>
            <input type="email" {...register('email', { required: true })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">
              Password {editing ? '(leave blank to keep unchanged)' : ''}
            </label>
            <input type="password" {...register('password', { required: !editing })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1">Role</label>
            <select {...register('role')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
              <option value="super_admin">Super Admin</option>
              <option value="finance">Finance</option>
              <option value="support">Support</option>
            </select>
          </div>
          <label className="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" {...register('is_active')} /> Active Account
          </label>
          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setModalOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm">Cancel</button>
            <button type="submit" disabled={isSubmitting} className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
              {isSubmitting ? 'Saving...' : 'Save Admin User'}
            </button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        title="Delete Admin User"
        message={`Remove admin account "${deleteTarget?.email}"?`}
        loading={deleting}
        onConfirm={confirmDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
