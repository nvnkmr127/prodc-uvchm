import { useMutation, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { api } from '../lib/api';

interface CourseSummaryDto {
  id: number;
  title: string;
  description: string | null;
  price: number;
  is_enrolled: boolean;
}

interface LessonDto {
  id: number;
  title: string;
  type: 'video' | 'audio' | 'textbook';
  duration_seconds: number;
  is_free_preview: boolean;
  is_unlocked: boolean;
  watched_seconds: number;
  completed_at: string | null;
}

interface CourseDetailDto {
  id: number;
  title: string;
  description: string | null;
  price: number;
  is_enrolled: boolean;
  progress_percent: number;
  modules: Array<{
    id: number;
    title: string;
    lessons: LessonDto[];
  }>;
}

export function LearnPage() {
  const { t } = useTranslation();
  const [selectedCourseId, setSelectedCourseId] = useState<number | null>(null);

  const coursesQuery = useQuery({
    queryKey: ['learning-courses'],
    queryFn: () => api.get<CourseSummaryDto[]>('/courses'),
  });

  const detailQuery = useQuery({
    queryKey: ['learning-course', selectedCourseId],
    queryFn: () => api.get<CourseDetailDto>(`/courses/${selectedCourseId}`),
    enabled: selectedCourseId !== null,
  });

  const requestMutation = useMutation({
    mutationFn: (courseId: number) => api.post(`/courses/${courseId}/request`),
  });

  const courses = coursesQuery.data ?? [];
  const detail = detailQuery.data;

  if (selectedCourseId !== null && detail) {
    return (
      <section className="space-y-4">
        <div className="rounded-xl bg-white p-4 shadow-sm">
          <button
            type="button"
            onClick={() => setSelectedCourseId(null)}
            className="text-xs font-medium text-blue-600"
          >
            ← {t('learn.allCourses')}
          </button>
          <h2 className="mt-2 text-lg font-semibold text-slate-900">{detail.title}</h2>
          {detail.description && (
            <p className="mt-1 text-sm text-slate-600">{detail.description}</p>
          )}
          {detail.is_enrolled ? (
            <div className="mt-3">
              <div className="flex justify-between text-xs text-slate-600">
                <span>{t('learn.progress')}</span>
                <span>{detail.progress_percent}%</span>
              </div>
              <div className="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                <div
                  className="h-full rounded-full bg-blue-600"
                  style={{ width: `${Math.min(100, detail.progress_percent)}%` }}
                />
              </div>
            </div>
          ) : (
            <button
              type="button"
              disabled={requestMutation.isPending || requestMutation.isSuccess}
              onClick={() => requestMutation.mutate(detail.id)}
              className="mt-3 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white disabled:opacity-60"
            >
              {requestMutation.isSuccess
                ? t('learn.requested')
                : t('learn.requestCourse', { price: detail.price })}
            </button>
          )}
        </div>

        {detail.modules.map((mod) => (
          <div key={mod.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
            <h3 className="text-sm font-semibold text-slate-900">{mod.title}</h3>
            <ul className="divide-y divide-slate-100">
              {mod.lessons.map((lesson) => (
                <li key={lesson.id} className="flex items-center justify-between py-2.5">
                  <div>
                    <p className="text-sm font-medium text-slate-800">{lesson.title}</p>
                    <p className="text-xs text-slate-500">
                      {lesson.type}
                      {lesson.is_free_preview ? ` · ${t('learn.freePreview')}` : ''}
                      {lesson.completed_at ? ` · ${t('learn.completed')}` : ''}
                    </p>
                  </div>
                  {lesson.is_unlocked ? (
                    <Link
                      to={`/learn/lessons/${lesson.id}`}
                      className="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white"
                    >
                      {t('learn.open')}
                    </Link>
                  ) : (
                    <span className="text-xs font-medium text-slate-400">{t('learn.locked')}</span>
                  )}
                </li>
              ))}
            </ul>
          </div>
        ))}
      </section>
    );
  }

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('tabs.learn')}</h2>
      </div>

      {courses.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('learn.empty')}
        </div>
      ) : (
        <div className="space-y-3">
          {courses.map((course) => (
            <button
              key={course.id}
              type="button"
              onClick={() => setSelectedCourseId(course.id)}
              className="block w-full rounded-xl bg-white p-4 text-left shadow-sm"
            >
              <div className="flex items-start justify-between gap-2">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{course.title}</h3>
                  {course.description && (
                    <p className="mt-1 text-xs text-slate-600">{course.description}</p>
                  )}
                </div>
                <span
                  className={`shrink-0 rounded-full px-2 py-0.5 text-xs font-medium ${
                    course.is_enrolled
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-slate-100 text-slate-700'
                  }`}
                >
                  {course.is_enrolled ? t('learn.enrolled') : `₹${course.price}`}
                </span>
              </div>
            </button>
          ))}
        </div>
      )}
    </section>
  );
}
