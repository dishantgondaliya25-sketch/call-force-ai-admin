import { useCallback, useEffect, useState } from 'react';
import { Save } from 'lucide-react';
import { api, extractErrorMessage } from '../lib/api';
import { SettingItem } from '../types';
import { useToast } from '../contexts/ToastContext';
import { CardGridSkeleton } from '../components/ui/LoadingSkeleton';
import { ErrorState } from '../components/ui/EmptyState';

export function SettingsPage() {
  const { notify } = useToast();
  const [settings, setSettings] = useState<SettingItem[]>([]);
  const [draft, setDraft] = useState<Record<string, string>>({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<{ data: SettingItem[] }>('/settings');
      setSettings(res.data.data);
      const map: Record<string, string> = {};
      res.data.data.forEach((s) => {
        map[s.key] = String(s.value ?? '');
      });
      setDraft(map);
    } catch (err) {
      setError(extractErrorMessage(err, 'Failed to load settings.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const payload = settings.map((s) => {
        const raw = draft[s.key] ?? '';
        const parsed = raw !== '' && !Number.isNaN(Number(raw)) ? Number(raw) : raw;
        return { key: s.key, value: parsed, group: s.group, description: s.description };
      });
      await api.put('/settings', { settings: payload });
      notify('Platform settings saved.');
      load();
    } catch (err) {
      notify(extractErrorMessage(err, 'Failed to save settings.'), 'error');
    } finally {
      setSaving(false);
    }
  };

  if (loading) return <CardGridSkeleton count={4} />;
  if (error) return <ErrorState message={error} onRetry={load} />;

  return (
    <div className="max-w-3xl space-y-5">
      <div>
        <h2 className="text-lg font-semibold text-slate-900">Platform Settings</h2>
        <p className="text-sm text-slate-500">Configure campaign limits, dialer pricing parameters, and runtime defaults</p>
      </div>

      <form onSubmit={handleSave} className="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        {settings.length === 0 ? (
          <p className="text-sm text-slate-500">No settings seeded yet.</p>
        ) : (
          settings.map((item) => (
            <div key={item.key} className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center pb-4 border-b border-slate-100 last:border-b-0 last:pb-0">
              <div className="sm:col-span-2">
                <div className="text-sm font-semibold text-slate-900 font-mono">{item.key}</div>
                <div className="text-xs text-slate-500">{item.description || item.group}</div>
              </div>
              <input
                value={draft[item.key] ?? ''}
                onChange={(e) => setDraft((prev) => ({ ...prev, [item.key]: e.target.value }))}
                className="px-3 py-2 rounded-xl border border-slate-200 text-sm"
              />
            </div>
          ))
        )}

        {settings.length > 0 && (
          <div className="flex justify-end pt-2">
            <button
              type="submit"
              disabled={saving}
              className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50"
            >
              <Save className="w-4 h-4" />
              {saving ? 'Saving...' : 'Save Settings'}
            </button>
          </div>
        )}
      </form>
    </div>
  );
}
