import { useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface TimetableEntry {
  id: number;
  date: string;
  start_time: string | null;
  end_time: string | null;
  subject: string;
  classroom: string | null;
  faculty: string | null;
  is_lab_session: boolean;
}

interface TimetableResponse {
  week_start: string;
  week_end: string;
  entries: TimetableEntry[];
}

const OFFLINE_TIMETABLE_KEY = 'uvchm_offline_timetable';

export function TimetablePage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const [cached, setCached] = useState<TimetableResponse | null>(() => {
    try {
      const raw = localStorage.getItem(OFFLINE_TIMETABLE_KEY);
      return raw ? (JSON.parse(raw) as TimetableResponse) : null;
    } catch {
      return null;
    }
  });

  const endpoint = role === 'parent' ? '/parent/timetable' : '/timetable';
  const { data: live } = useQuery({
    queryKey: ['timetable', role],
    queryFn: () => api.get<TimetableResponse>(endpoint),
  });

  useEffect(() => {
    if (live) {
      setCached(live);
      try {
        localStorage.setItem(OFFLINE_TIMETABLE_KEY, JSON.stringify(live));
      } catch {
        // Ignore storage errors
      }
    }
  }, [live]);

  const timetable = live ?? cached;

  return (
    <section className="space-y-3">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('timetable.title')}</h2>
        {timetable && (
          <p className="mt-1 text-xs text-slate-500">
            {timetable.week_start} – {timetable.week_end}
          </p>
        )}
      </div>

      {!timetable || timetable.entries.length === 0 ? (
        <p className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('timetable.empty')}
        </p>
      ) : (
        <ul className="space-y-2">
          {timetable.entries.map((item) => (
            <li key={item.id} className="rounded-xl bg-white p-4 shadow-sm">
              <div className="flex justify-between text-xs text-slate-500">
                <span>{item.date}</span>
                <span>
                  {item.start_time ?? ''} {item.end_time ? `– ${item.end_time}` : ''}
                </span>
              </div>
              <div className="mt-1 text-sm font-semibold text-slate-900">{item.subject}</div>
              <div className="mt-1 text-xs text-slate-600">
                {[item.faculty, item.classroom].filter(Boolean).join(' · ')}
              </div>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
