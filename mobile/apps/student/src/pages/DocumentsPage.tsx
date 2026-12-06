import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError } from '@uvchm/api-client';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface DocItem {
  id: number;
  type: string;
  size: number;
  status: string;
  remarks?: string | null;
}

const DOC_TYPES = ['10th', '12th', 'aadhaar', 'tc', 'photo', 'other'] as const;

export function DocumentsPage() {
  const { t } = useTranslation();
  const qc = useQueryClient();
  const [docType, setDocType] = useState<(typeof DOC_TYPES)[number]>('10th');
  const [file, setFile] = useState<File | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const { data = [] } = useQuery({
    queryKey: ['student-documents'],
    queryFn: () => api.get<DocItem[]>('/documents'),
  });

  const upload = useMutation({
    mutationFn: async () => {
      if (!file) return;
      const form = new FormData();
      form.append('type', docType);
      form.append('file', file);
      await api.post('/documents', form);
    },
    onSuccess: () => {
      setFile(null);
      setMessage(t('documents.uploaded'));
      void qc.invalidateQueries({ queryKey: ['student-documents'] });
    },
    onError: (err) => {
      setMessage(err instanceof ApiError ? err.message : t('documents.uploadFailed'));
    },
  });

  const openDocument = async (id: number) => {
    const res = await api.get<{ url: string }>(`/documents/${id}/url`);
    window.open(res.url, '_blank', 'noopener');
  };

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('documents.title')}</h2>
        {message && <p className="mt-2 text-xs text-blue-700">{message}</p>}

        <div className="mt-3 space-y-3">
          <select
            value={docType}
            onChange={(e) => setDocType(e.target.value as (typeof DOC_TYPES)[number])}
            className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
          >
            {DOC_TYPES.map((dt) => (
              <option key={dt} value={dt}>
                {dt.toUpperCase()}
              </option>
            ))}
          </select>

          <input
            type="file"
            accept=".pdf,.jpg,.jpeg,.png"
            onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            className="block w-full text-sm text-slate-600"
          />

          <button
            type="button"
            disabled={!file || upload.isPending}
            onClick={() => upload.mutate()}
            className="w-full rounded-lg bg-blue-600 py-2 text-sm font-medium text-white disabled:opacity-50"
          >
            {t('documents.upload')}
          </button>
        </div>
      </div>

      <ul className="space-y-2">
        {data.map((doc) => (
          <li
            key={doc.id}
            className="flex items-center justify-between rounded-xl bg-white p-4 shadow-sm"
          >
            <div>
              <div className="text-sm font-semibold uppercase text-slate-900">{doc.type}</div>
              <div className="text-xs text-slate-500">{doc.status}</div>
              {doc.remarks && <div className="text-xs text-red-600">{doc.remarks}</div>}
            </div>
            <button
              type="button"
              onClick={() => void openDocument(doc.id)}
              className="text-sm font-medium text-blue-600"
            >
              {t('documents.view')}
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}
