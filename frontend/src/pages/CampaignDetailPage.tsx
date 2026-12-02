import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Download, Pause, Play, RefreshCw, Square } from 'lucide-react';
import { api, downloadCsv, extractErrorMessage } from '../lib/api';
import { Campaign, CampaignContact, CampaignProgress, PaginatedResponse } from '../types';
import { useToast } from '../contexts/ToastContext';
import { useAuth } from '../contexts/AuthContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { CardGridSkeleton, TableSkeleton } from '../components/ui/LoadingSkeleton';
import { ErrorState } from '../components/ui/EmptyState';

export function CampaignDetailPage() {
  const { id } = useParams<{ id: string }>();
  const { notify } = useToast();
  const { hasRole } = useAuth();
  const isSuperAdmin = hasRole('super_admin');

  const [campaign, setCampaign] = useState<Campaign | null>(null);
  const [progress, setProgress] = useState<CampaignProgress | null>(null);
  const [contacts, setContacts] = useState<PaginatedResponse<CampaignContact> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState('');

  const loadDetail = useCallback(async () => {
    try {
      const [detailRes, contactsRes] = await Promise.all([
        api.get<{ data: Campaign; progress: CampaignProgress }>(`/campaigns/${id}`),
        api.get<PaginatedResponse<CampaignContact>>(`/campaigns/${id}/contacts`, {
          params: { page, per_page: 20, ...(statusFilter ? { status: statusFilter } : {}) },
        }),
      ]);
      setCampaign(detailRes.data.data);
      setProgress(detailRes.data.progress);
      setContacts(contactsRes.data);
      setError(null);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load campaign details.'));
    } finally {
      setLoading(false);
    }
  }, [id, page, statusFilter]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  // Live progress polling while campaign is running
  useEffect(() => {
    if (campaign?.status !== 'running') return;
    const timer = setInterval(loadDetail, 3000);
    return () => clearInterval(timer);
  }, [campaign?.status, loadDetail]);

  const controlAction = async (action: 'start' | 'pause' | 'resume' | 'stop') => {
    try {
      await api.post(`/campaigns/${id}/${action}`);
      notify(`Campaign ${action}ed.`);
      loadDetail();
    } catch (err) {
      notify(extractErrorMessage(err, `Failed to ${action} campaign.`), 'error');
    }
  };

  if (loading) return <CardGridSkeleton count={4} />;
  if (error || !campaign || !progress) return <ErrorState message={error || 'Not found'} onRetry={loadDetail} />;

  const statTiles = [
    { label: 'Total', value: progress.total, cls: 'text-slate-900' },
    { label: 'Pending', value: progress.pending, cls: 'text-amber-600' },
    { label: 'Dialing', value: progress.dialing, cls: 'text-sky-600' },
    { label: 'In Progress', value: progress.in_progress, cls: 'text-indigo-600' },
    { label: 'Completed', value: progress.completed, cls: 'text-emerald-600' },
    { label: 'Declined', value: progress.declined, cls: 'text-rose-600' },
    { label: 'Unanswered', value: progress.unanswered, cls: 'text-amber-700' },
    { label: 'Failed', value: progress.failed, cls: 'text-rose-700' },
    { label: 'Cancelled', value: progress.cancelled, cls: 'text-slate-500' },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <Link to="/campaigns" className="p-2 rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50">
            <ArrowLeft className="w-4 h-4" />
          </Link>
          <div>
            <div className="flex items-center gap-2.5">
              <h2 className="text-xl font-bold text-slate-900">{campaign.name}</h2>
              <StatusBadge status={campaign.status} />
            </div>
            <p className="text-xs text-slate-500">
              {campaign.organization?.name} · Agent: {campaign.agent?.name} · Outbound: {campaign.outbound_phone_number}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button onClick={loadDetail} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-700 hover:bg-slate-50">
            <RefreshCw className="w-3.5 h-3.5" />
            Refresh
          </button>
          <button
            onClick={() => downloadCsv(`/campaigns/${id}/export`, {}, `campaign-${id}-report.csv`)}
            className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-700 hover:bg-slate-50"
          >
            <Download className="w-3.5 h-3.5" />
            Export Report
          </button>
          {isSuperAdmin && campaign.status === 'draft' && (
            <button onClick={() => controlAction('start')} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">
              <Play className="w-3.5 h-3.5" /> Start
            </button>
          )}
          {isSuperAdmin && campaign.status === 'running' && (
            <button onClick={() => controlAction('pause')} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-500 text-white text-xs font-semibold hover:bg-amber-600">
              <Pause className="w-3.5 h-3.5" /> Pause
            </button>
          )}
          {isSuperAdmin && campaign.status === 'paused' && (
            <button onClick={() => controlAction('resume')} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold hover:bg-indigo-700">
              <Play className="w-3.5 h-3.5" /> Resume
            </button>
          )}
          {isSuperAdmin && ['draft', 'running', 'paused'].includes(campaign.status) && (
            <button onClick={() => controlAction('stop')} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-600 text-white text-xs font-semibold hover:bg-rose-700">
              <Square className="w-3.5 h-3.5" /> Stop
            </button>
          )}
        </div>
      </div>

      <div className="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-9 gap-3">
        {statTiles.map((t) => (
          <div key={t.label} className="bg-white rounded-xl border border-slate-200 p-3.5 shadow-sm text-center">
            <div className="text-[11px] font-medium text-slate-500">{t.label}</div>
            <div className={`text-xl font-bold mt-1 ${t.cls}`}>{t.value}</div>
          </div>
        ))}
      </div>

      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <h3 className="text-sm font-semibold text-slate-900">Campaign Contacts</h3>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-3 py-1.5 rounded-xl border border-slate-200 text-xs">
            <option value="">All Contact Statuses</option>
            <option value="pending">Pending</option>
            <option value="dialing">Dialing</option>
            <option value="in_progress">In Progress</option>
            <option value="ended">Completed (Ended)</option>
            <option value="declined">Declined</option>
            <option value="unanswered">Unanswered</option>
            <option value="failed">Failed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>

        {!contacts ? (
          <TableSkeleton rows={6} cols={5} />
        ) : (
          <>
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                  <tr>
                    <th className="px-4 py-3">Contact</th>
                    <th className="px-4 py-3">Context / Custom</th>
                    <th className="px-4 py-3">Attempts</th>
                    <th className="px-4 py-3">Duration</th>
                    <th className="px-4 py-3">Status</th>
                    <th className="px-4 py-3">Details</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {contacts.data.map((c) => (
                    <tr key={c.id} className="hover:bg-slate-50/70">
                      <td className="px-4 py-3">
                        <div className="font-medium text-slate-900">{c.phone_number}</div>
                        <div className="text-xs text-slate-500">{c.name || '—'}</div>
                      </td>
                      <td className="px-4 py-3 text-xs text-slate-600">
                        <div>{c.context || '—'}</div>
                        {c.custom_columns && Object.keys(c.custom_columns).length > 0 && (
                          <div className="text-[11px] text-slate-400 mt-0.5">{JSON.stringify(c.custom_columns)}</div>
                        )}
                      </td>
                      <td className="px-4 py-3">{c.attempt_count}</td>
                      <td className="px-4 py-3">{c.call_duration}s</td>
                      <td className="px-4 py-3"><StatusBadge status={c.status} /></td>
                      <td className="px-4 py-3 text-xs text-slate-500">{c.error_details || '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination currentPage={contacts.current_page} lastPage={contacts.last_page} total={contacts.total} perPage={contacts.per_page} onPageChange={setPage} />
          </>
        )}
      </div>
    </div>
  );
}
