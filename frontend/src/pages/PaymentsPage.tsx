import { useCallback, useEffect, useState } from 'react';
import { CreditCard, Plus, Search, ShieldAlert } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { Organization, PackageItem, PaginatedResponse, Payment, WalletTransaction } from '../types';
import { useToast } from '../contexts/ToastContext';
import { useAuth } from '../contexts/AuthContext';
import { StatusBadge } from '../components/ui/StatusBadge';
import { Pagination } from '../components/ui/Pagination';
import { TableSkeleton } from '../components/ui/LoadingSkeleton';
import { EmptyState, ErrorState } from '../components/ui/EmptyState';
import { Modal } from '../components/ui/Modal';

interface GatewayStatus {
  default_gateway: string;
  razorpay_configured: boolean;
  stripe_configured: boolean;
  local_demo_available: boolean;
}

export function PaymentsPage() {
  const { notify } = useToast();
  const { hasRole } = useAuth();
  const isSuperAdmin = hasRole('super_admin');

  const [tab, setTab] = useState<'payments' | 'wallets'>('payments');
  const [payments, setPayments] = useState<PaginatedResponse<Payment> | null>(null);
  const [walletTxs, setWalletTxs] = useState<PaginatedResponse<WalletTransaction> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');

  const [gatewayStatus, setGatewayStatus] = useState<GatewayStatus | null>(null);
  const [checkoutOpen, setCheckoutOpen] = useState(false);
  const [orgs, setOrgs] = useState<Organization[]>([]);
  const [packages, setPackages] = useState<PackageItem[]>([]);
  const [selectedOrg, setSelectedOrg] = useState<number>(0);
  const [selectedPkg, setSelectedPkg] = useState<number>(0);
  const [selectedGateway, setSelectedGateway] = useState<'razorpay' | 'stripe' | 'demo'>('razorpay');
  const [submitting, setSubmitting] = useState(false);
  const [activeOrder, setActiveOrder] = useState<{ payment: Payment; mode: string; checkout: Record<string, unknown> } | null>(null);

  useEffect(() => {
    api.get<GatewayStatus>('/payments/gateway-status').then((r) => setGatewayStatus(r.data)).catch(() => {});
    api.get<PaginatedResponse<PackageItem>>('/packages', { params: { status: 'active', per_page: 50 } })
      .then((r) => {
        setPackages(r.data.data);
        if (r.data.data[0]) setSelectedPkg(r.data.data[0].id);
      })
      .catch(() => {});
    if (isSuperAdmin) {
      api.get<PaginatedResponse<Organization>>('/organizations', { params: { status: 'active', per_page: 100 } })
        .then((r) => {
          setOrgs(r.data.data);
          if (r.data.data[0]) setSelectedOrg(r.data.data[0].id);
        })
        .catch(() => {});
    }
  }, [isSuperAdmin]);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      if (tab === 'payments') {
        const params: Record<string, string | number> = { page, per_page: 15 };
        if (search) params.search = search;
        if (statusFilter) params.status = statusFilter;
        const res = await api.get<PaginatedResponse<Payment>>('/payments', { params });
        setPayments(res.data);
      } else {
        const res = await api.get<PaginatedResponse<WalletTransaction>>('/wallet-transactions', { params: { page, per_page: 15 } });
        setWalletTxs(res.data);
      }
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load payment records.'));
    } finally {
      setLoading(false);
    }
  }, [tab, page, search, statusFilter]);

  useEffect(() => {
    load();
  }, [load]);

  const startCheckout = async () => {
    setSubmitting(true);
    try {
      const res = await api.post<{ payment: Payment; mode: string; checkout: Record<string, unknown> }>('/payments/checkout', {
        organization_id: selectedOrg,
        package_id: selectedPkg,
        gateway: selectedGateway,
      });
      setActiveOrder(res.data);
      notify(`Order ${res.data.payment.reference} created (${res.data.mode}).`);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to initiate checkout.'), 'error');
    } finally {
      setSubmitting(false);
    }
  };

  const completeDemoOrder = async () => {
    if (!activeOrder) return;
    setSubmitting(true);
    try {
      await api.post(`/payments/${activeOrder.payment.id}/demo-complete`);
      notify('Local demo payment completed and wallet credited.');
      setActiveOrder(null);
      setCheckoutOpen(false);
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to settle demo order.'), 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="space-y-5">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-900">Payments & Wallets</h2>
          <p className="text-sm text-slate-500">Package purchases, verified webhooks, and atomic wallet credit ledger</p>
        </div>
        {isSuperAdmin && (
          <button
            onClick={() => { setActiveOrder(null); setCheckoutOpen(true); }}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700"
          >
            <Plus className="w-4 h-4" />
            Purchase Credits
          </button>
        )}
      </div>

      {gatewayStatus && (
        <div className="bg-white rounded-2xl border border-slate-200 px-4 py-3 flex flex-wrap items-center gap-4 text-xs">
          <span className="font-semibold text-slate-700">Gateway Adapters:</span>
          <span className={`px-2.5 py-1 rounded-full border ${gatewayStatus.razorpay_configured ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-600 border-slate-200'}`}>
            Razorpay Test: {gatewayStatus.razorpay_configured ? 'Configured' : 'Keys Not Set (Falls back to Local Demo)'}
          </span>
          <span className={`px-2.5 py-1 rounded-full border ${gatewayStatus.stripe_configured ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-600 border-slate-200'}`}>
            Stripe Test: {gatewayStatus.stripe_configured ? 'Configured' : 'Keys Not Set'}
          </span>
          <span className="px-2.5 py-1 rounded-full border bg-indigo-50 text-indigo-700 border-indigo-200">
            Local Demo Adapter: Available
          </span>
        </div>
      )}

      <div className="flex items-center gap-2">
        <button
          onClick={() => { setTab('payments'); setPage(1); }}
          className={`px-4 py-2 rounded-xl text-sm font-medium ${tab === 'payments' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}
        >
          Payment Orders
        </button>
        <button
          onClick={() => { setTab('wallets'); setPage(1); }}
          className={`px-4 py-2 rounded-xl text-sm font-medium ${tab === 'wallets' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-200 text-slate-700'}`}
        >
          Wallet Transactions
        </button>
      </div>

      {tab === 'payments' && (
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
            <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Search reference, order ID, org..." className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-sm" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
            <option value="">All Statuses</option>
            <option value="pending">Pending</option>
            <option value="paid">Paid</option>
            <option value="failed">Failed</option>
          </select>
        </div>
      )}

      {error ? (
        <ErrorState message={error} onRetry={load} />
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          {loading ? (
            <TableSkeleton rows={6} cols={6} />
          ) : tab === 'payments' ? (
            !payments || payments.data.length === 0 ? (
              <EmptyState title="No payments found" description="Create a checkout order to purchase credits for an organization." />
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                      <tr>
                        <th className="px-4 py-3">Reference</th>
                        <th className="px-4 py-3">Organization</th>
                        <th className="px-4 py-3">Package</th>
                        <th className="px-4 py-3">Gateway</th>
                        <th className="px-4 py-3">Amount</th>
                        <th className="px-4 py-3">Status</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {payments.data.map((p) => (
                        <tr key={p.id} className="hover:bg-slate-50/70">
                          <td className="px-4 py-3">
                            <div className="font-mono text-xs font-semibold text-slate-900">{p.reference}</div>
                            <div className="text-[11px] text-slate-500">{p.gateway_order_id || '—'}</div>
                          </td>
                          <td className="px-4 py-3 font-medium text-slate-800">{p.organization?.name}</td>
                          <td className="px-4 py-3">{p.package?.name} ({p.credits.toLocaleString()} cr)</td>
                          <td className="px-4 py-3 uppercase text-xs font-medium text-slate-600">{p.gateway}</td>
                          <td className="px-4 py-3 font-semibold text-slate-900">{p.currency} {Number(p.amount).toLocaleString()}</td>
                          <td className="px-4 py-3"><StatusBadge status={p.status} /></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <Pagination currentPage={payments.current_page} lastPage={payments.last_page} total={payments.total} perPage={payments.per_page} onPageChange={setPage} />
              </>
            )
          ) : !walletTxs || walletTxs.data.length === 0 ? (
            <EmptyState title="No wallet transactions" description="Wallet credits and debits will appear here." />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                  <thead className="bg-slate-50 border-b border-slate-200 text-xs font-semibold text-slate-600">
                    <tr>
                      <th className="px-4 py-3">Organization</th>
                      <th className="px-4 py-3">Type</th>
                      <th className="px-4 py-3">Amount</th>
                      <th className="px-4 py-3">Balance Change</th>
                      <th className="px-4 py-3">Description</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {walletTxs.data.map((wt) => (
                      <tr key={wt.id} className="hover:bg-slate-50/70">
                        <td className="px-4 py-3 font-medium text-slate-900">{wt.organization?.name}</td>
                        <td className="px-4 py-3"><StatusBadge status={wt.type} /></td>
                        <td className="px-4 py-3 font-semibold">{Number(wt.amount).toLocaleString()} cr</td>
                        <td className="px-4 py-3 text-xs text-slate-600">{wt.balance_before} → {wt.balance_after}</td>
                        <td className="px-4 py-3 text-slate-600">{wt.description}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination currentPage={walletTxs.current_page} lastPage={walletTxs.last_page} total={walletTxs.total} perPage={walletTxs.per_page} onPageChange={setPage} />
            </>
          )}
        </div>
      )}

      <Modal open={checkoutOpen} title="Purchase Credit Package" onClose={() => setCheckoutOpen(false)}>
        {!activeOrder ? (
          <div className="space-y-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Organization</label>
              <select value={selectedOrg} onChange={(e) => setSelectedOrg(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                {orgs.map((o) => <option key={o.id} value={o.id}>{o.name} ({Number(o.wallet_balance).toLocaleString()} cr)</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Package</label>
              <select value={selectedPkg} onChange={(e) => setSelectedPkg(Number(e.target.value))} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                {packages.map((p) => <option key={p.id} value={p.id}>{p.name} — {p.currency} {Number(p.price).toLocaleString()} ({p.credits.toLocaleString()} cr)</option>)}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1">Gateway</label>
              <select value={selectedGateway} onChange={(e) => setSelectedGateway(e.target.value as 'razorpay' | 'stripe' | 'demo')} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm">
                <option value="razorpay">Razorpay Test Mode</option>
                <option value="stripe">Stripe Test Mode</option>
                <option value="demo">Local Demo Payment Adapter</option>
              </select>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button onClick={() => setCheckoutOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm">Cancel</button>
              <button onClick={startCheckout} disabled={submitting} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
                <CreditCard className="w-4 h-4" />
                {submitting ? 'Creating Order...' : 'Create Checkout Order'}
              </button>
            </div>
          </div>
        ) : (
          <div className="space-y-4">
            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 text-sm space-y-1.5">
              <div><strong>Reference:</strong> {activeOrder.payment.reference}</div>
              <div><strong>Mode:</strong> {activeOrder.mode}</div>
              <div><strong>Amount:</strong> {activeOrder.payment.currency} {Number(activeOrder.payment.amount).toLocaleString()}</div>
              <div><strong>Credits:</strong> {activeOrder.payment.credits.toLocaleString()}</div>
            </div>

            {activeOrder.mode === 'local_demo' ? (
              <div className="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex gap-2.5">
                <ShieldAlert className="w-4 h-4 shrink-0 mt-0.5 text-amber-600" />
                <div>
                  <strong>Local Demo Payment Adapter:</strong> No real gateway credentials are configured, so this order uses the isolated local demo flow (not a real Razorpay/Stripe webhook verification).
                </div>
              </div>
            ) : (
              <div className="text-xs text-slate-600">
                Gateway test order created ({String(activeOrder.checkout.order_id || activeOrder.checkout.session_id)}). Complete payment on the gateway checkout or trigger a signed webhook to settle.
              </div>
            )}

            <div className="flex justify-end gap-2">
              <button onClick={() => setCheckoutOpen(false)} className="px-4 py-2 rounded-xl border border-slate-200 text-sm">Close</button>
              {activeOrder.mode === 'local_demo' && (
                <button onClick={completeDemoOrder} disabled={submitting} className="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700">
                  {submitting ? 'Settling...' : 'Complete Local Demo Payment'}
                </button>
              )}
              {activeOrder.mode === 'stripe_test' && typeof activeOrder.checkout.checkout_url === 'string' && (
                <a href={activeOrder.checkout.checkout_url} target="_blank" rel="noreferrer" className="px-4 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">
                  Open Stripe Test Checkout
                </a>
              )}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
