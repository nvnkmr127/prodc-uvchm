import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { StudentMe } from '@uvchm/schemas';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { api } from '../lib/api';
import { initStudentPush } from '../lib/push';
import { tokenStorage, type SessionRole } from '../lib/storage';

const TABS = [
  { to: '/', labelKey: 'tabs.home' },
  { to: '/attendance', labelKey: 'tabs.attendance' },
  { to: '/fees', labelKey: 'tabs.fees' },
  { to: '/learn', labelKey: 'tabs.learn' },
  { to: '/more', labelKey: 'tabs.more' },
] as const;

export function ShellLayout({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [activeChildId, setActiveChildId] = useState<number | null>(null);

  const { data: unread } = useQuery({
    queryKey: ['unread-count'],
    queryFn: () => api.get<{ unread_count: number }>('/notifications/unread-count'),
  });

  const { data: children = [] } = useQuery({
    queryKey: ['parent-children'],
    queryFn: () => api.get<StudentMe[]>('/parent/children'),
    enabled: role === 'parent',
  });

  useEffect(() => {
    if (role !== 'parent') return;
    void tokenStorage.getStudentId().then((id) => {
      if (id) setActiveChildId(Number.parseInt(id, 10));
      else if (children[0]) {
        setActiveChildId(children[0].id);
        void tokenStorage.setStudentId(children[0].id);
      }
    });
  }, [role, children]);

  useEffect(() => {
    void initStudentPush(
      (path) => navigate(path),
      () => {
        void qc.invalidateQueries({ queryKey: ['notifications'] });
        void qc.invalidateQueries({ queryKey: ['unread-count'] });
      },
    );
  }, [navigate, qc]);

  const handleSwitchChild = async (studentId: number) => {
    setActiveChildId(studentId);
    await tokenStorage.setStudentId(studentId);
    await qc.invalidateQueries();
  };

  const count = unread?.unread_count ?? 0;

  return (
    <div className="flex min-h-screen flex-col pb-16">
      <header className="border-b border-slate-200 bg-white px-4 py-3">
        <div className="flex items-center justify-between">
          <h1 className="text-base font-semibold text-slate-900">{t('appName')}</h1>
          <Link to="/notifications" className="relative text-sm font-medium text-blue-600">
            {t('notifications.title')}
            {count > 0 && (
              <span className="ml-1.5 rounded-full bg-red-600 px-1.5 py-0.5 text-xs text-white">
                {count}
              </span>
            )}
          </Link>
        </div>
        {role === 'parent' && children.length > 0 && (
          <div className="mt-2 flex items-center gap-2">
            <label className="text-xs font-medium text-slate-500">{t('parent.switchChild')}</label>
            <select
              value={activeChildId ?? children[0]?.id ?? ''}
              onChange={(e) => void handleSwitchChild(Number.parseInt(e.target.value, 10))}
              className="flex-1 rounded-md border border-slate-300 bg-slate-50 px-2 py-1 text-xs font-medium text-slate-800"
            >
              {children.map((child) => (
                <option key={child.id} value={child.id}>
                  {child.name} ({child.enrollment_number})
                </option>
              ))}
            </select>
          </div>
        )}
      </header>

      <main className="flex-1 p-4">
        <Outlet />
      </main>

      <nav className="fixed inset-x-0 bottom-0 grid grid-cols-5 border-t border-slate-200 bg-white">
        {TABS.map((tab) => (
          <NavLink
            key={tab.to}
            to={tab.to}
            end={tab.to === '/'}
            className={({ isActive }) =>
              `py-3 text-center text-xs font-medium ${
                isActive ? 'text-blue-600' : 'text-slate-500'
              }`
            }
          >
            {t(tab.labelKey)}
          </NavLink>
        ))}
      </nav>
    </div>
  );
}
