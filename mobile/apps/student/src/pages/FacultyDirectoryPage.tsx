import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface FacultyMember {
  id: number;
  name: string;
  department: string | null;
  email: string | null;
  phone: string | null;
  is_available: boolean;
  subjects: Array<{ id: number; name: string; code: string | null }>;
}

interface FacultyDirectoryResponse {
  departments: string[];
  faculty: FacultyMember[];
}

export function FacultyDirectoryPage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const [search, setSearch] = useState('');
  const [department, setDepartment] = useState('');
  const prefix = role === 'parent' ? '/parent' : '';

  const { data } = useQuery({
    queryKey: ['faculty-directory', role, search, department],
    queryFn: () => {
      const params = new URLSearchParams();
      if (search.trim()) params.set('q', search.trim());
      if (department) params.set('department', department);
      const qs = params.toString();
      return api.get<FacultyDirectoryResponse>(`${prefix}/faculty${qs ? `?${qs}` : ''}`);
    },
  });

  const departments = data?.departments ?? [];
  const faculty = data?.faculty ?? [];

  return (
    <section className="space-y-4">
      <div className="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('faculty.title')}</h2>
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder={t('faculty.searchPlaceholder')}
          className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900"
        />
        {departments.length > 0 && (
          <select
            value={department}
            onChange={(e) => setDepartment(e.target.value)}
            className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900"
          >
            <option value="">{t('faculty.allDepartments')}</option>
            {departments.map((dept) => (
              <option key={dept} value={dept}>
                {dept}
              </option>
            ))}
          </select>
        )}
      </div>

      {faculty.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('faculty.empty')}
        </div>
      ) : (
        <div className="space-y-3">
          {faculty.map((member) => (
            <div key={member.id} className="rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{member.name}</h3>
                  {member.department && (
                    <p className="text-xs text-slate-500">{member.department}</p>
                  )}
                </div>
                <span
                  className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                    member.is_available
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-slate-100 text-slate-600'
                  }`}
                >
                  {member.is_available ? t('faculty.available') : t('faculty.unavailable')}
                </span>
              </div>
              {member.subjects.length > 0 && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                  {member.subjects.map((sub) => (
                    <span
                      key={sub.id}
                      className="rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-700"
                    >
                      {sub.name}
                    </span>
                  ))}
                </div>
              )}
              {(member.email || member.phone) && (
                <div className="mt-2 space-y-0.5 text-xs text-slate-600">
                  {member.phone && <p>{member.phone}</p>}
                  {member.email && <p>{member.email}</p>}
                </div>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
