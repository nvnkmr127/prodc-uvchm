import { useQuery } from '@tanstack/react-query';
import type { StudentMe } from '@uvchm/schemas';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

export function HomeScreen({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const { data } = useQuery({
    queryKey: ['me', role],
    queryFn: () => api.get<StudentMe>(role === 'parent' ? '/parent/me' : '/me'),
  });

  const readinessQuery = useQuery({
    queryKey: ['readiness-score'],
    queryFn: () => api.get<{ score: number }>('/readiness-score'),
    enabled: role === 'student',
  });

  return (
    <div className="space-y-4">
      <section className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">
          {t('home.welcome', { name: data?.name ?? '' })}
        </h2>
        {data?.enrollment_number && (
          <p className="mt-1 text-sm text-slate-500">{data.enrollment_number}</p>
        )}
      </section>

      {role === 'student' && readinessQuery.data && (
        <section className="rounded-xl bg-white p-4 shadow-sm">
          <div className="flex items-center justify-between">
            <h3 className="text-sm font-semibold text-slate-800">{t('home.readinessTitle')}</h3>
            <span className="text-base font-bold text-blue-600">
              {t('home.readinessScore', { score: readinessQuery.data.score })}
            </span>
          </div>
          <div className="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100">
            <div
              className="h-full rounded-full bg-blue-600"
              style={{ width: `${Math.min(100, readinessQuery.data.score)}%` }}
            />
          </div>
        </section>
      )}
    </div>
  );
}

export function PlaceholderTabScreen({ titleKey }: { titleKey: string }) {
  const { t } = useTranslation();

  return (
    <section className="rounded-xl bg-white p-4 shadow-sm">
      <h2 className="text-lg font-semibold text-slate-900">{t(titleKey)}</h2>
      <p className="mt-2 text-sm text-slate-600">{t('home.comingSoon')}</p>
    </section>
  );
}

export function MoreScreen({ onSignOut }: { onSignOut: () => void }) {
  const { t, i18n } = useTranslation();

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-sm font-semibold text-slate-700">{t('more.language')}</h2>
        <div className="mt-3 flex gap-2">
          <button
            type="button"
            onClick={() => void i18n.changeLanguage('en')}
            className={`rounded-lg px-3 py-1.5 text-sm ${
              i18n.language === 'en' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('more.english')}
          </button>
          <button
            type="button"
            onClick={() => void i18n.changeLanguage('te')}
            className={`rounded-lg px-3 py-1.5 text-sm ${
              i18n.language === 'te' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('more.telugu')}
          </button>
        </div>
      </div>

      <Link
        to="/profile"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.profileAndId')}
      </Link>

      <Link
        to="/documents"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.documents')}
      </Link>

      <Link
        to="/timetable"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.timetable')}
      </Link>

      <Link
        to="/academics"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.academics')}
      </Link>

      <Link
        to="/faculty"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.facultyDirectory')}
      </Link>

      <Link
        to="/daily-updates"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.dailyUpdates')}
      </Link>

      <Link
        to="/mentoring"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.mentoring')}
      </Link>

      <Link
        to="/ojt"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.ojt')}
      </Link>

      <Link
        to="/placements"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.placements')}
      </Link>

      <Link
        to="/resume"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.resume')}
      </Link>

      <Link
        to="/certificates"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.certificates')}
      </Link>

      <Link
        to="/alumni"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.alumni')}
      </Link>

      <Link
        to="/notification-settings"
        className="block rounded-xl bg-white p-4 text-sm font-medium text-slate-800 shadow-sm"
      >
        {t('more.notificationSettings')}
      </Link>

      <button
        type="button"
        onClick={onSignOut}
        className="w-full rounded-xl bg-red-600 py-3 text-sm font-medium text-white"
      >
        {t('auth.signOut')}
      </button>
    </section>
  );
}
