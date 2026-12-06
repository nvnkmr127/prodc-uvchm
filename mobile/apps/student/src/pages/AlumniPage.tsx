import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface AlumniEntry {
  id: number;
  name: string;
  batch: string | null;
  course: string | null;
  current_employer: string | null;
  job_title: string | null;
  city: string | null;
  country: string | null;
  achievements: Array<{
    id: number;
    title: string;
    description: string | null;
    achieved_on: string | null;
  }>;
}

export function AlumniPage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [batchFilter, setBatchFilter] = useState('');
  const [countryFilter, setCountryFilter] = useState('');
  const [employer, setEmployer] = useState('');
  const [jobTitle, setJobTitle] = useState('');
  const [city, setCity] = useState('');
  const [country, setCountry] = useState('');
  const [achTitle, setAchTitle] = useState('');
  const [careerSaved, setCareerSaved] = useState(false);

  const params = new URLSearchParams();
  if (batchFilter.trim()) params.set('batch', batchFilter.trim());
  if (countryFilter.trim()) params.set('country', countryFilter.trim());
  const qs = params.toString();

  const { data: alumni = [], isLoading } = useQuery({
    queryKey: ['alumni-directory', qs],
    queryFn: () => api.get<AlumniEntry[]>(`/alumni${qs ? `?${qs}` : ''}`),
  });

  const updateCareer = useMutation({
    mutationFn: () =>
      api.put('/me/career', {
        current_employer: employer.trim() || null,
        job_title: jobTitle.trim() || null,
        alumni_city: city.trim() || null,
        alumni_country: country.trim() || null,
      }),
    onSuccess: () => {
      setCareerSaved(true);
      void queryClient.invalidateQueries({ queryKey: ['alumni-directory'] });
    },
  });

  const addAchievement = useMutation({
    mutationFn: () =>
      api.post('/me/achievements', {
        title: achTitle.trim(),
        is_public: true,
      }),
    onSuccess: () => {
      setAchTitle('');
      void queryClient.invalidateQueries({ queryKey: ['alumni-directory'] });
    },
  });

  return (
    <section className="space-y-4">
      <h1 className="text-lg font-semibold text-slate-900">{t('alumni.title')}</h1>

      <div className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-sm font-semibold text-slate-700">{t('alumni.updateCareer')}</h2>
        <div className="grid grid-cols-2 gap-2">
          <input
            value={employer}
            onChange={(e) => setEmployer(e.target.value)}
            placeholder={t('alumni.employer')}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
          <input
            value={jobTitle}
            onChange={(e) => setJobTitle(e.target.value)}
            placeholder={t('alumni.jobTitle')}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
          <input
            value={city}
            onChange={(e) => setCity(e.target.value)}
            placeholder={t('alumni.city')}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
          <input
            value={country}
            onChange={(e) => setCountry(e.target.value)}
            placeholder={t('alumni.country')}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
        </div>
        <button
          type="button"
          onClick={() => updateCareer.mutate()}
          disabled={updateCareer.isPending}
          className="rounded-lg bg-blue-600 px-3 py-2 text-sm font-medium text-white"
        >
          {t('alumni.saveCareer')}
        </button>
        {careerSaved && <p className="text-xs text-emerald-600">{t('alumni.savedNotice')}</p>}

        <div className="flex gap-2 pt-2">
          <input
            value={achTitle}
            onChange={(e) => setAchTitle(e.target.value)}
            placeholder={t('alumni.achievementPlaceholder')}
            className="flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm"
          />
          <button
            type="button"
            onClick={() => addAchievement.mutate()}
            disabled={addAchievement.isPending || achTitle.trim() === ''}
            className="rounded-lg bg-slate-800 px-3 py-2 text-sm font-medium text-white"
          >
            {t('alumni.addAchievement')}
          </button>
        </div>
      </div>

      <div className="flex gap-2">
        <input
          value={batchFilter}
          onChange={(e) => setBatchFilter(e.target.value)}
          placeholder={t('alumni.filterBatch')}
          className="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"
        />
        <input
          value={countryFilter}
          onChange={(e) => setCountryFilter(e.target.value)}
          placeholder={t('alumni.filterCountry')}
          className="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"
        />
      </div>

      {isLoading ? (
        <p className="text-sm text-slate-500">{t('common.loading')}</p>
      ) : alumni.length === 0 ? (
        <p className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">{t('alumni.empty')}</p>
      ) : (
        <div className="space-y-3">
          {alumni.map((entry) => (
            <div key={entry.id} className="rounded-xl bg-white p-4 shadow-sm">
              <div className="font-semibold text-slate-900">{entry.name}</div>
              <div className="text-xs text-slate-500">
                {[entry.course, entry.batch].filter(Boolean).join(' · ')}
              </div>
              {(entry.job_title || entry.current_employer) && (
                <div className="mt-1 text-sm text-slate-700">
                  {[entry.job_title, entry.current_employer].filter(Boolean).join(' @ ')}
                </div>
              )}
              {(entry.city || entry.country) && (
                <div className="text-xs text-slate-500">
                  {[entry.city, entry.country].filter(Boolean).join(', ')}
                </div>
              )}
              {entry.achievements.length > 0 && (
                <ul className="mt-2 list-disc pl-4 text-xs text-slate-600">
                  {entry.achievements.map((a) => (
                    <li key={a.id}>{a.title}</li>
                  ))}
                </ul>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
