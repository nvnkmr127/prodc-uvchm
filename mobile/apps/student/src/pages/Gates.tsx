import { useTranslation } from 'react-i18next';

export function MaintenanceScreen() {
  const { t } = useTranslation();

  return (
    <main className="flex min-h-screen flex-col items-center justify-center p-6 text-center">
      <h1 className="text-2xl font-bold text-slate-900">{t('gates.maintenanceTitle')}</h1>
      <p className="mt-3 max-w-sm text-sm text-slate-600">{t('gates.maintenanceBody')}</p>
    </main>
  );
}

export function ForceUpdateScreen() {
  const { t } = useTranslation();

  return (
    <main className="flex min-h-screen flex-col items-center justify-center p-6 text-center">
      <h1 className="text-2xl font-bold text-slate-900">{t('gates.updateTitle')}</h1>
      <p className="mt-3 max-w-sm text-sm text-slate-600">{t('gates.updateBody')}</p>
      <a
        href="https://play.google.com/store/apps/details?id=com.uvchm.student"
        className="mt-6 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white"
      >
        {t('gates.updateAction')}
      </a>
    </main>
  );
}
