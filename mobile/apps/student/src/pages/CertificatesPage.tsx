import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface CertificateDto {
  id: number;
  course_title: string | null;
  kind: string;
  verify_code: string;
  issued_at: string;
}

export function CertificatesPage() {
  const { t } = useTranslation();

  const { data: certificates = [] } = useQuery({
    queryKey: ['student-certificates'],
    queryFn: () => api.get<CertificateDto[]>('/certificates'),
  });

  const handleOpen = async (id: number) => {
    const res = await api.get<{ url: string }>(`/certificates/${id}/url`);
    window.open(res.url, '_blank', 'noopener,noreferrer');
  };

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('certificates.title')}</h2>
      </div>

      {certificates.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('certificates.empty')}
        </div>
      ) : (
        <div className="space-y-3">
          {certificates.map((cert) => (
            <div key={cert.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{cert.course_title}</h3>
                  <p className="text-xs text-slate-500">
                    {t('certificates.verifyCode', { code: cert.verify_code })} ·{' '}
                    {new Date(cert.issued_at).toLocaleDateString()}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => void handleOpen(cert.id)}
                  className="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white"
                >
                  {t('certificates.download')}
                </button>
              </div>
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
