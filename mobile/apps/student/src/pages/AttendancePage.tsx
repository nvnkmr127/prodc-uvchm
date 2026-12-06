import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface AttendanceSummary {
  total_classes: number;
  present_classes: number;
  absent_classes: number;
  percentage: number;
}

interface MonthlyAttendance {
  month: string;
  attendance_records: Array<{
    date: string;
    status: string;
    faculty: string;
    batch: string;
  }>;
}

export function AttendancePage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const [month, setMonth] = useState(() => new Date().toISOString().slice(0, 7));

  const prefix = role === 'parent' ? '/parent/attendance' : '/attendance';

  const { data: summary } = useQuery({
    queryKey: ['attendance-summary', role],
    queryFn: () => api.get<AttendanceSummary>(`${prefix}/summary`),
  });

  const { data: monthly } = useQuery({
    queryKey: ['attendance-monthly', role, month],
    queryFn: () => api.get<MonthlyAttendance>(`${prefix}?month=${month}`),
  });

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <div className="flex items-center justify-between">
          <h2 className="text-lg font-semibold text-slate-900">{t('tabs.attendance')}</h2>
          <span className="text-xl font-bold text-blue-600">
            {summary ? `${summary.percentage}%` : '—'}
          </span>
        </div>
        {summary && (
          <p className="mt-1 text-xs text-slate-500">
            {t('attendance.counts', {
              present: summary.present_classes,
              absent: summary.absent_classes,
              total: summary.total_classes,
            })}
          </p>
        )}
      </div>

      <div className="rounded-xl bg-white p-4 shadow-sm">
        <input
          type="month"
          value={month}
          onChange={(e) => setMonth(e.target.value)}
          className="mb-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
        />

        <ul className="divide-y divide-slate-100">
          {(monthly?.attendance_records ?? []).map((row, idx) => (
            <li key={`${row.date}-${idx}`} className="flex items-center justify-between py-2 text-sm">
              <div>
                <div className="font-medium text-slate-900">{row.date}</div>
                <div className="text-xs text-slate-500">{row.faculty}</div>
              </div>
              <span
                className={`rounded-full px-2 py-0.5 text-xs font-medium capitalize ${
                  row.status === 'present'
                    ? 'bg-emerald-100 text-emerald-700'
                    : 'bg-red-100 text-red-700'
                }`}
              >
                {row.status}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
