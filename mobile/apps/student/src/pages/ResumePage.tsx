import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface ResumeDto {
  id: number;
  profile: {
    full_name?: string;
    headline?: string;
    skills?: string[];
    [key: string]: unknown;
  } | null;
  ai_summary: string | null;
  ai_generated_at: string | null;
  template_no: number;
}

export function ResumePage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [headline, setHeadline] = useState('');
  const [skillsText, setSkillsText] = useState('');
  const [templateNo, setTemplateNo] = useState(1);

  const { data: resume } = useQuery({
    queryKey: ['student-resume'],
    queryFn: () => api.get<ResumeDto>('/resume'),
  });

  useEffect(() => {
    if (!resume) return;
    setHeadline(resume.profile?.headline ?? '');
    setSkillsText((resume.profile?.skills ?? []).join(', '));
    setTemplateNo(resume.template_no || 1);
  }, [resume]);

  const saveMutation = useMutation({
    mutationFn: () =>
      api.put('/resume', {
        profile: {
          ...(resume?.profile ?? {}),
          headline: headline.trim(),
          skills: skillsText
            .split(',')
            .map((s) => s.trim())
            .filter(Boolean),
        },
        template_no: templateNo,
      }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['student-resume'] });
    },
  });

  const polishMutation = useMutation({
    mutationFn: () => api.post('/resume/polish'),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['student-resume'] });
    },
  });

  const renderMutation = useMutation({
    mutationFn: () => api.post<{ url: string }>(`/resume/render?template=${templateNo}`),
    onSuccess: (res) => {
      window.open(res.url, '_blank', 'noopener,noreferrer');
    },
  });

  return (
    <section className="space-y-4">
      <div className="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('resume.title')}</h2>

        <label className="block text-xs font-medium text-slate-600">
          {t('resume.headline')}
          <input
            type="text"
            value={headline}
            onChange={(e) => setHeadline(e.target.value)}
            className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900"
          />
        </label>

        <label className="block text-xs font-medium text-slate-600">
          {t('resume.skills')}
          <input
            type="text"
            value={skillsText}
            onChange={(e) => setSkillsText(e.target.value)}
            className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900"
          />
        </label>

        <label className="block text-xs font-medium text-slate-600">
          {t('resume.template')}
          <select
            value={templateNo}
            onChange={(e) => setTemplateNo(Number(e.target.value))}
            className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900"
          >
            {Array.from({ length: 12 }, (_, idx) => idx + 1).map((n) => (
              <option key={n} value={n}>
                ATS #{n}
              </option>
            ))}
          </select>
        </label>

        <button
          type="button"
          disabled={saveMutation.isPending}
          onClick={() => saveMutation.mutate()}
          className="w-full rounded-lg bg-slate-800 py-2 text-sm font-medium text-white disabled:opacity-50"
        >
          {t('resume.save')}
        </button>
      </div>

      <div className="space-y-3 rounded-xl bg-white p-4 shadow-sm">
        {resume?.ai_summary ? (
          <div>
            <p className="text-xs font-semibold text-emerald-700">{t('resume.polished')}</p>
            <p className="mt-1 whitespace-pre-line text-sm text-slate-700">{resume.ai_summary}</p>
          </div>
        ) : (
          <button
            type="button"
            disabled={polishMutation.isPending}
            onClick={() => polishMutation.mutate()}
            className="w-full rounded-lg bg-indigo-600 py-2 text-sm font-medium text-white disabled:opacity-50"
          >
            {t('resume.polishAi')}
          </button>
        )}

        <button
          type="button"
          disabled={renderMutation.isPending}
          onClick={() => renderMutation.mutate()}
          className="w-full rounded-lg bg-blue-600 py-2 text-sm font-medium text-white disabled:opacity-50"
        >
          {t('resume.renderPdf')}
        </button>
      </div>
    </section>
  );
}
