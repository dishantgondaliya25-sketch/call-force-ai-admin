interface StatusBadgeProps {
  status: string;
}

const STYLES: Record<string, string> = {
  active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  paid: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  answered: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  ended: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  completed: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  credit: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  running: 'bg-indigo-50 text-indigo-700 border-indigo-200',
  in_progress: 'bg-indigo-50 text-indigo-700 border-indigo-200',
  dialing: 'bg-sky-50 text-sky-700 border-sky-200',
  pending: 'bg-amber-50 text-amber-700 border-amber-200',
  paused: 'bg-amber-50 text-amber-700 border-amber-200',
  unanswered: 'bg-amber-50 text-amber-700 border-amber-200',
  draft: 'bg-slate-100 text-slate-700 border-slate-200',
  inactive: 'bg-slate-100 text-slate-600 border-slate-200',
  cancelled: 'bg-slate-100 text-slate-600 border-slate-200',
  stopped: 'bg-rose-50 text-rose-700 border-rose-200',
  failed: 'bg-rose-50 text-rose-700 border-rose-200',
  declined: 'bg-rose-50 text-rose-700 border-rose-200',
  refunded: 'bg-purple-50 text-purple-700 border-purple-200',
  debit: 'bg-rose-50 text-rose-700 border-rose-200',
  super_admin: 'bg-indigo-50 text-indigo-700 border-indigo-200',
  finance: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  support: 'bg-sky-50 text-sky-700 border-sky-200',
};

export function StatusBadge({ status }: StatusBadgeProps) {
  const key = status.toLowerCase();
  const cls = STYLES[key] ?? 'bg-slate-100 text-slate-700 border-slate-200';
  const label = status.replace(/_/g, ' ');

  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize ${cls}`}>
      {label}
    </span>
  );
}
