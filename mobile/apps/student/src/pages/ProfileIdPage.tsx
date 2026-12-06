import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError } from '@uvchm/api-client';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';
import type { SessionRole } from '../lib/storage';

interface IdCardData {
  student_id: number;
  enrollment_number: string;
  name: string;
  batch?: string | null;
  course?: string | null;
  qr_payload: string;
}

const OFFLINE_ID_CARD_KEY = 'uvchm_offline_id_card';

export function ProfileIdPage({ role }: { role: SessionRole }) {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [address, setAddress] = useState('');
  const [message, setMessage] = useState<string | null>(null);
  const [cachedCard, setCachedCard] = useState<IdCardData | null>(() => {
    try {
      const raw = localStorage.getItem(OFFLINE_ID_CARD_KEY);
      return raw ? (JSON.parse(raw) as IdCardData) : null;
    } catch {
      return null;
    }
  });

  const endpoint = role === 'parent' ? '/parent/me/id-card' : '/me/id-card';
  const { data: liveCard } = useQuery({
    queryKey: ['id-card', role],
    queryFn: () => api.get<IdCardData>(endpoint),
  });

  useEffect(() => {
    if (liveCard) {
      setCachedCard(liveCard);
      try {
        localStorage.setItem(OFFLINE_ID_CARD_KEY, JSON.stringify(liveCard));
      } catch {
        // Ignore storage quota errors
      }
    }
  }, [liveCard]);

  const card = liveCard ?? cachedCard;

  const submitUpdate = useMutation({
    mutationFn: () =>
      api.post('/me/update-request', {
        field_group: 'address',
        address,
      }),
    onSuccess: () => {
      setAddress('');
      setMessage(t('profile.requestSubmitted'));
      void qc.invalidateQueries({ queryKey: ['update-requests'] });
    },
    onError: (err) => {
      setMessage(err instanceof ApiError ? err.message : t('profile.requestFailed'));
    },
  });

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('profile.idCardTitle')}</h2>
        {card ? (
          <div className="mt-3 space-y-1 text-sm text-slate-700">
            <div className="font-semibold text-slate-900">{card.name}</div>
            <div>{card.enrollment_number}</div>
            {card.course && <div>{card.course}</div>}
            {card.batch && <div>{card.batch}</div>}
            <pre className="mt-2 overflow-x-auto rounded bg-slate-100 p-2 text-xs">
              {card.qr_payload}
            </pre>
          </div>
        ) : (
          <p className="mt-2 text-sm text-slate-500">{t('profile.loadingIdCard')}</p>
        )}
      </div>

      {role === 'student' && (
        <div className="rounded-xl bg-white p-4 shadow-sm">
          <h3 className="text-base font-semibold text-slate-900">{t('profile.requestChange')}</h3>
          {message && <p className="mt-2 text-xs text-blue-700">{message}</p>}
          <textarea
            value={address}
            onChange={(e) => setAddress(e.target.value)}
            placeholder={t('profile.addressPlaceholder')}
            rows={3}
            className="mt-3 w-full rounded-lg border border-slate-300 p-2 text-sm"
          />
          <button
            type="button"
            disabled={submitUpdate.isPending || address.trim().length < 10}
            onClick={() => submitUpdate.mutate()}
            className="mt-3 w-full rounded-lg bg-blue-600 py-2 text-sm font-medium text-white disabled:opacity-50"
          >
            {t('profile.submitRequest')}
          </button>
        </div>
      )}
    </section>
  );
}
