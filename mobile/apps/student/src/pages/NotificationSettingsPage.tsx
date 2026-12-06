import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface PrefItem {
  category: string;
  enabled: boolean;
}

const MUTABLE_CATEGORIES = ['classes', 'learning', 'placements', 'announcements'] as const;

export function NotificationSettingsPage() {
  const { t } = useTranslation();
  const qc = useQueryClient();

  const { data = [] } = useQuery({
    queryKey: ['notification-preferences'],
    queryFn: () => api.get<PrefItem[]>('/notification-preferences'),
  });

  const updatePref = useMutation({
    mutationFn: (pref: PrefItem) =>
      api.put('/notification-preferences', { preferences: [pref] }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['notification-preferences'] });
    },
  });

  const enabledMap = new Map(data.map((p) => [p.category, p.enabled]));

  return (
    <section className="space-y-3">
      <h2 className="text-lg font-semibold text-slate-900">{t('notifications.settingsTitle')}</h2>
      <div className="divide-y divide-slate-100 rounded-xl bg-white shadow-sm">
        {MUTABLE_CATEGORIES.map((category) => {
          const checked = enabledMap.get(category) ?? true;
          return (
            <label
              key={category}
              className="flex items-center justify-between px-4 py-3 text-sm text-slate-800"
            >
              <span>{t(`notifications.categories.${category}`)}</span>
              <input
                type="checkbox"
                checked={checked}
                onChange={(e) =>
                  updatePref.mutate({ category, enabled: e.target.checked })
                }
              />
            </label>
          );
        })}
      </div>
    </section>
  );
}
