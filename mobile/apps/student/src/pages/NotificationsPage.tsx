import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface InboxItem {
  id: string;
  read_at: string | null;
  created_at: string;
  data: {
    title?: string;
    body?: string;
  };
}

export function NotificationsPage() {
  const { t } = useTranslation();
  const qc = useQueryClient();

  const { data = [] } = useQuery({
    queryKey: ['notifications'],
    queryFn: () => api.get<InboxItem[]>('/notifications'),
  });

  const markRead = useMutation({
    mutationFn: (id: string) => api.post(`/notifications/${id}/read`),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['notifications'] });
      void qc.invalidateQueries({ queryKey: ['unread-count'] });
    },
  });

  const markAllRead = useMutation({
    mutationFn: () => api.post('/notifications/read-all'),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['notifications'] });
      void qc.invalidateQueries({ queryKey: ['unread-count'] });
    },
  });

  return (
    <section className="space-y-3">
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-semibold text-slate-900">{t('notifications.title')}</h2>
        <button
          type="button"
          onClick={() => markAllRead.mutate()}
          className="text-sm font-medium text-blue-600"
        >
          {t('notifications.markAllRead')}
        </button>
      </div>

      {data.length === 0 ? (
        <p className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('notifications.empty')}
        </p>
      ) : (
        <ul className="space-y-2">
          {data.map((item) => (
            <li key={item.id}>
              <button
                type="button"
                onClick={() => !item.read_at && markRead.mutate(item.id)}
                className={`w-full rounded-xl p-4 text-left shadow-sm ${
                  item.read_at ? 'bg-white' : 'bg-blue-50'
                }`}
              >
                <div className="text-sm font-semibold text-slate-900">
                  {item.data.title ?? t('notifications.title')}
                </div>
                {item.data.body && (
                  <p className="mt-1 text-xs text-slate-600">{item.data.body}</p>
                )}
              </button>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
