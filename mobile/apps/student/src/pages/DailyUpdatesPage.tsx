import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface AttachmentDto {
  index: number;
  name: string;
  mime: string;
  size: number;
}

interface DailyUpdateDto {
  id: number;
  title: string;
  body: string;
  faculty_name: string | null;
  subject: { id: number; name: string; code: string | null } | null;
  attachments: AttachmentDto[];
  is_read: boolean;
  published_at: string | null;
}

export function DailyUpdatesPage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const prefix = role === 'parent' ? '/parent' : '';

  const { data: updates = [] } = useQuery({
    queryKey: ['daily-updates', role],
    queryFn: () => api.get<DailyUpdateDto[]>(`${prefix}/daily-updates`),
  });

  const markReadMutation = useMutation({
    mutationFn: (id: number) => api.post(`/daily-updates/${id}/read`),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['daily-updates', role] });
    },
  });

  const handleOpenAttachment = async (updateId: number, index: number) => {
    const res = await api.get<{ url: string }>(`${prefix}/daily-updates/${updateId}/attachments/${index}`);
    window.open(res.url, '_blank', 'noopener,noreferrer');
  };

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('dailyUpdates.title')}</h2>
      </div>

      {updates.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('dailyUpdates.empty')}
        </div>
      ) : (
        <div className="space-y-3">
          {updates.map((update) => (
            <article key={update.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{update.title}</h3>
                  <p className="text-xs text-slate-500">
                    {[update.subject?.name, update.faculty_name].filter(Boolean).join(' · ')}
                  </p>
                </div>
                <span
                  className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-medium ${
                    update.is_read
                      ? 'bg-slate-100 text-slate-600'
                      : 'bg-blue-50 text-blue-700'
                  }`}
                >
                  {update.is_read ? t('dailyUpdates.read') : t('dailyUpdates.unread')}
                </span>
              </div>

              <p className="whitespace-pre-line text-sm text-slate-700">{update.body}</p>

              {update.attachments.length > 0 && (
                <div className="flex flex-wrap gap-2 pt-1">
                  {update.attachments.map((att) => (
                    <button
                      key={att.index}
                      type="button"
                      onClick={() => void handleOpenAttachment(update.id, att.index)}
                      className="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-blue-700"
                    >
                      {t('dailyUpdates.openAttachment', { name: att.name })}
                    </button>
                  ))}
                </div>
              )}

              {role === 'student' && !update.is_read && (
                <div className="pt-1">
                  <button
                    type="button"
                    disabled={markReadMutation.isPending}
                    onClick={() => markReadMutation.mutate(update.id)}
                    className="text-xs font-medium text-blue-600"
                  >
                    {t('dailyUpdates.markRead')}
                  </button>
                </div>
              )}
            </article>
          ))}
        </div>
      )}
    </section>
  );
}
