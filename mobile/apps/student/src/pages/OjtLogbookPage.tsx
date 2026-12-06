import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface OjtLogDto {
  id: number;
  hotel: string;
  department: string;
  log_date: string;
  activities: string;
  has_signoff_photo: boolean;
  is_approved: boolean;
}

export function OjtLogbookPage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [hotel, setHotel] = useState('');
  const [department, setDepartment] = useState('');
  const [logDate, setLogDate] = useState(() => new Date().toISOString().slice(0, 10));
  const [activities, setActivities] = useState('');

  const { data: logs = [] } = useQuery({
    queryKey: ['ojt-logs'],
    queryFn: () => api.get<OjtLogDto[]>('/ojt/logs'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      api.post('/ojt/logs', {
        hotel: hotel.trim(),
        department: department.trim(),
        log_date: logDate,
        activities: activities.trim(),
      }),
    onSuccess: () => {
      setHotel('');
      setDepartment('');
      setActivities('');
      void queryClient.invalidateQueries({ queryKey: ['ojt-logs'] });
    },
  });

  const uploadPhotoMutation = useMutation({
    mutationFn: async ({ logId, file }: { logId: number; file: File }) => {
      const form = new FormData();
      form.append('photo', file);
      return api.post(`/ojt/logs/${logId}/signoff-photo`, form);
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['ojt-logs'] });
    },
  });

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault();
    if (!hotel.trim() || !department.trim() || !activities.trim()) return;
    createMutation.mutate();
  };

  return (
    <section className="space-y-4">
      <form onSubmit={handleSubmit} className="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('ojt.title')}</h2>
        <input
          type="text"
          value={hotel}
          onChange={(e) => setHotel(e.target.value)}
          placeholder={t('ojt.hotel')}
          className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
        />
        <div className="grid grid-cols-2 gap-2">
          <input
            type="text"
            value={department}
            onChange={(e) => setDepartment(e.target.value)}
            placeholder={t('ojt.department')}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
          <input
            type="date"
            value={logDate}
            onChange={(e) => setLogDate(e.target.value)}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
        </div>
        <textarea
          value={activities}
          onChange={(e) => setActivities(e.target.value)}
          placeholder={t('ojt.activities')}
          rows={3}
          className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
        />
        <button
          type="submit"
          disabled={createMutation.isPending}
          className="w-full rounded-lg bg-blue-600 py-2 text-sm font-medium text-white disabled:opacity-50"
        >
          {t('ojt.addLog')}
        </button>
      </form>

      {logs.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('ojt.empty')}
        </div>
      ) : (
        <div className="space-y-3">
          {logs.map((log) => (
            <div key={log.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{log.hotel}</h3>
                  <p className="text-xs text-slate-500">
                    {log.department} · {log.log_date}
                  </p>
                </div>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                    log.is_approved
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-slate-100 text-slate-600'
                  }`}
                >
                  {log.is_approved ? t('ojt.approved') : t('ojt.pending')}
                </span>
              </div>
              <p className="whitespace-pre-line text-sm text-slate-700">{log.activities}</p>
              <div className="flex items-center justify-between pt-1">
                <span className="text-xs text-slate-500">
                  {log.has_signoff_photo ? t('ojt.photoUploaded') : ''}
                </span>
                <label className="cursor-pointer text-xs font-medium text-blue-600">
                  {t('ojt.uploadPhoto')}
                  <input
                    type="file"
                    accept="image/*,.pdf"
                    className="hidden"
                    onChange={(e) => {
                      const file = e.target.files?.[0];
                      if (file) uploadPhotoMutation.mutate({ logId: log.id, file });
                    }}
                  />
                </label>
              </div>
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
