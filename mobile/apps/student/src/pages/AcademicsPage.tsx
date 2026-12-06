import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface MarksBucket {
  count: number;
  obtained: number;
  max: number;
  percentage: number | null;
}

interface MarksSummary {
  theory: MarksBucket;
  practical: MarksBucket;
  overall: MarksBucket;
}

interface SyllabusItemDto {
  id: number;
  unit_number: number;
  title: string;
  description: string | null;
  hours: number | null;
  is_practical: boolean;
  is_completed: boolean;
  term_name: string | null;
}

interface SyllabusSubjectDto {
  subject_id: number;
  subject_name: string;
  subject_code: string | null;
  requires_lab: boolean;
  total_units: number;
  completed_units: number;
  progress_percent: number;
  marks_summary: MarksSummary;
  items: SyllabusItemDto[];
}

interface SyllabusResponse {
  course: { id: number; name: string; code: string | null } | null;
  summary: { total_units: number; completed_units: number; progress_percent: number };
  subjects: SyllabusSubjectDto[];
}

interface MarkRecordDto {
  id: number;
  subject_name: string;
  subject_code: string | null;
  term_name: string | null;
  assessment_type: string;
  exam_name: string;
  marks_obtained: number;
  max_marks: number;
  percentage: number;
  assessed_at: string | null;
}

interface MarksResponse {
  summary: MarksSummary;
  records: MarkRecordDto[];
}

export function AcademicsPage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const [tab, setTab] = useState<'syllabus' | 'marks'>('syllabus');
  const prefix = role === 'parent' ? '/parent' : '';

  const syllabusQuery = useQuery({
    queryKey: ['syllabus', role],
    queryFn: () => api.get<SyllabusResponse>(`${prefix}/syllabus`),
  });

  const marksQuery = useQuery({
    queryKey: ['marks', role],
    queryFn: () => api.get<MarksResponse>(`${prefix}/marks`),
  });

  const summary = syllabusQuery.data?.summary;
  const subjects = syllabusQuery.data?.subjects ?? [];
  const marksSummary = marksQuery.data?.summary;
  const markRecords = marksQuery.data?.records ?? [];

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('academics.title')}</h2>
        {syllabusQuery.data?.course && (
          <p className="mt-1 text-xs text-slate-500">{syllabusQuery.data.course.name}</p>
        )}
        <div className="mt-3 flex gap-2">
          <button
            type="button"
            onClick={() => setTab('syllabus')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'syllabus' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('academics.syllabusTab')}
          </button>
          <button
            type="button"
            onClick={() => setTab('marks')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'marks' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('academics.marksTab')}
          </button>
        </div>
      </div>

      {tab === 'syllabus' ? (
        <>
          {summary && summary.total_units > 0 && (
            <div className="rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-center justify-between text-xs font-medium text-slate-600">
                <span>
                  {t('academics.progress', {
                    completed: summary.completed_units,
                    total: summary.total_units,
                    percent: summary.progress_percent,
                  })}
                </span>
              </div>
              <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                <div
                  className="h-full rounded-full bg-blue-600"
                  style={{ width: `${Math.min(100, summary.progress_percent)}%` }}
                />
              </div>
            </div>
          )}

          {subjects.length === 0 ? (
            <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
              {t('academics.emptySyllabus')}
            </div>
          ) : (
            subjects.map((sub) => (
              <div key={sub.subject_id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
                <div className="flex items-center justify-between">
                  <div>
                    <h3 className="text-sm font-semibold text-slate-900">{sub.subject_name}</h3>
                    {sub.subject_code && (
                      <p className="text-xs text-slate-500">{sub.subject_code}</p>
                    )}
                  </div>
                  <span className="text-xs font-medium text-blue-600">
                    {sub.progress_percent}%
                  </span>
                </div>

                {(sub.marks_summary.theory.count > 0 || sub.marks_summary.practical.count > 0) && (
                  <div className="flex gap-3 text-xs text-slate-600">
                    {sub.marks_summary.theory.percentage !== null && (
                      <span>
                        {t('academics.theory')}: {sub.marks_summary.theory.percentage}%
                      </span>
                    )}
                    {sub.marks_summary.practical.percentage !== null && (
                      <span>
                        {t('academics.practical')}: {sub.marks_summary.practical.percentage}%
                      </span>
                    )}
                  </div>
                )}

                <ul className="divide-y divide-slate-100">
                  {sub.items.map((item) => (
                    <li key={item.id} className="flex items-start justify-between gap-2 py-2">
                      <div>
                        <p className="text-sm text-slate-800">
                          {item.unit_number}. {item.title}
                        </p>
                        <div className="mt-0.5 flex flex-wrap gap-2 text-xs text-slate-500">
                          <span>
                            {item.is_practical ? t('academics.practical') : t('academics.theory')}
                          </span>
                          {item.hours && <span>{t('academics.hours', { count: item.hours })}</span>}
                          {item.term_name && <span>{item.term_name}</span>}
                        </div>
                      </div>
                      <span
                        className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-medium ${
                          item.is_completed
                            ? 'bg-emerald-50 text-emerald-700'
                            : 'bg-slate-100 text-slate-600'
                        }`}
                      >
                        {item.is_completed ? t('academics.completed') : t('academics.pending')}
                      </span>
                    </li>
                  ))}
                </ul>
              </div>
            ))
          )}
        </>
      ) : (
        <>
          {marksSummary && (
            <div className="grid grid-cols-3 gap-2">
              {(['theory', 'practical', 'overall'] as const).map((key) => {
                const bucket = marksSummary[key];
                return (
                  <div key={key} className="rounded-xl bg-white p-3 text-center shadow-sm">
                    <p className="text-xs text-slate-500">{t(`academics.${key}`)}</p>
                    <p className="mt-1 text-base font-semibold text-slate-900">
                      {bucket.percentage !== null ? `${bucket.percentage}%` : '—'}
                    </p>
                  </div>
                );
              })}
            </div>
          )}

          {markRecords.length === 0 ? (
            <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
              {t('academics.emptyMarks')}
            </div>
          ) : (
            <div className="divide-y divide-slate-100 rounded-xl bg-white p-4 shadow-sm">
              {markRecords.map((rec) => (
                <div key={rec.id} className="flex items-center justify-between py-2.5">
                  <div>
                    <p className="text-sm font-medium text-slate-900">{rec.subject_name}</p>
                    <p className="text-xs text-slate-500">
                      {rec.exam_name} · {t(`academics.${rec.assessment_type === 'practical' ? 'practical' : 'theory'}`)}
                    </p>
                  </div>
                  <div className="text-right">
                    <p className="text-sm font-semibold text-slate-900">
                      {rec.marks_obtained} / {rec.max_marks}
                    </p>
                    <p className="text-xs text-slate-500">{rec.percentage}%</p>
                  </div>
                </div>
              ))}
            </div>
          )}
        </>
      )}
    </section>
  );
}
