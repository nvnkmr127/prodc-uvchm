import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface OpportunityDto {
  id: number;
  title: string;
  employer: string;
  country: string;
  type: string;
  description: string | null;
  deadline: string | null;
  eligible: boolean;
  ineligible_reasons: string[];
  application_status: string | null;
}

interface ApplicationDto {
  id: number;
  title: string | null;
  employer: string | null;
  country: string | null;
  status: string;
  remarks: string | null;
  has_offer: boolean;
}

export function PlacementsPage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<'opportunities' | 'applications'>('opportunities');

  const oppsQuery = useQuery({
    queryKey: ['placement-opportunities'],
    queryFn: () => api.get<OpportunityDto[]>('/opportunities'),
  });

  const appsQuery = useQuery({
    queryKey: ['placement-applications'],
    queryFn: () => api.get<ApplicationDto[]>('/applications'),
  });

  const applyMutation = useMutation({
    mutationFn: (opportunityId: number) => api.post(`/opportunities/${opportunityId}/apply`),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['placement-opportunities'] });
      void queryClient.invalidateQueries({ queryKey: ['placement-applications'] });
    },
  });

  const handleOpenOffer = async (applicationId: number) => {
    const res = await api.get<{ url: string }>(`/applications/${applicationId}/offer`);
    window.open(res.url, '_blank', 'noopener,noreferrer');
  };

  const opportunities = oppsQuery.data ?? [];
  const applications = appsQuery.data ?? [];

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('placements.title')}</h2>
        <div className="mt-3 flex gap-2">
          <button
            type="button"
            onClick={() => setTab('opportunities')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'opportunities' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('placements.opportunitiesTab')}
          </button>
          <button
            type="button"
            onClick={() => setTab('applications')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'applications' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('placements.applicationsTab')}
          </button>
        </div>
      </div>

      {tab === 'opportunities' ? (
        opportunities.length === 0 ? (
          <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
            {t('placements.emptyOpportunities')}
          </div>
        ) : (
          <div className="space-y-3">
            {opportunities.map((opp) => (
              <div key={opp.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h3 className="text-sm font-semibold text-slate-900">{opp.title}</h3>
                    <p className="text-xs text-slate-500">
                      {opp.employer} · {opp.country} · {opp.type}
                    </p>
                  </div>
                  {opp.deadline && (
                    <span className="text-xs text-slate-500">
                      {t('placements.deadline', { date: opp.deadline })}
                    </span>
                  )}
                </div>

                {opp.description && (
                  <p className="text-sm text-slate-700">{opp.description}</p>
                )}

                {opp.application_status ? (
                  <span className="inline-block rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">
                    {t('placements.applied', { status: opp.application_status })}
                  </span>
                ) : opp.eligible ? (
                  <button
                    type="button"
                    disabled={applyMutation.isPending}
                    onClick={() => applyMutation.mutate(opp.id)}
                    className="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                  >
                    {t('placements.apply')}
                  </button>
                ) : (
                  <p className="text-xs font-medium text-amber-700">
                    {t('placements.ineligible')}: {opp.ineligible_reasons.join(', ')}
                  </p>
                )}
              </div>
            ))}
          </div>
        )
      ) : applications.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('placements.emptyApplications')}
        </div>
      ) : (
        <div className="space-y-3">
          {applications.map((app) => (
            <div key={app.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{app.title}</h3>
                  <p className="text-xs text-slate-500">
                    {app.employer} · {app.country}
                  </p>
                </div>
                <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                  {app.status}
                </span>
              </div>
              {app.remarks && <p className="text-xs text-slate-600">{app.remarks}</p>}
              {app.has_offer && (
                <button
                  type="button"
                  onClick={() => void handleOpenOffer(app.id)}
                  className="text-xs font-medium text-blue-600"
                >
                  {t('placements.downloadOffer')}
                </button>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
