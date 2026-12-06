import { zodResolver } from '@hookform/resolvers/zod';
import { ApiError } from '@uvchm/api-client';
import {
  parentRequestOtpSchema,
  studentRequestOtpSchema,
  type StudentMe,
} from '@uvchm/schemas';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { api } from '../lib/api';
import { tokenStorage, type SessionRole } from '../lib/storage';

interface LoginPageProps {
  onLoggedIn: (role: SessionRole) => void;
}

const otpOnlySchema = z.object({
  otp: z.string().regex(/^\d{6}$/, 'Enter the 6-digit OTP'),
});

export function LoginPage({ onLoggedIn }: LoginPageProps) {
  const { t } = useTranslation();
  const [mode, setMode] = useState<SessionRole>('student');
  const [otpSent, setOtpSent] = useState(false);
  const [pendingEnrollment, setPendingEnrollment] = useState('');
  const [pendingMobile, setPendingMobile] = useState('');
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const studentForm = useForm<z.infer<typeof studentRequestOtpSchema>>({
    resolver: zodResolver(studentRequestOtpSchema),
    defaultValues: { enrollment_number: '', mobile: '' },
  });

  const parentForm = useForm<z.infer<typeof parentRequestOtpSchema>>({
    resolver: zodResolver(parentRequestOtpSchema),
    defaultValues: { mobile: '' },
  });

  const otpForm = useForm<z.infer<typeof otpOnlySchema>>({
    resolver: zodResolver(otpOnlySchema),
    defaultValues: { otp: '' },
  });

  const handleRequestStudentOtp = studentForm.handleSubmit(async (values) => {
    setErrorMsg(null);
    try {
      await api.post('/auth/student/request-otp', values);
      setPendingEnrollment(values.enrollment_number);
      setPendingMobile(values.mobile);
      setOtpSent(true);
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.message : 'Request failed');
    }
  });

  const handleRequestParentOtp = parentForm.handleSubmit(async (values) => {
    setErrorMsg(null);
    try {
      await api.post('/auth/parent/request-otp', values);
      setPendingMobile(values.mobile);
      setOtpSent(true);
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.message : 'Request failed');
    }
  });

  const handleVerifyOtp = otpForm.handleSubmit(async ({ otp }) => {
    setErrorMsg(null);
    try {
      const deviceId = await tokenStorage.getOrCreateDeviceId();
      if (mode === 'student') {
        const res = await api.post<{ token: string; student: StudentMe }>(
          '/auth/student/verify-otp',
          {
            enrollment_number: pendingEnrollment,
            otp,
            device_id: deviceId,
            device_name: 'Android Student App',
          },
        );
        await tokenStorage.setToken(res.token);
        await tokenStorage.setRole('student');
        onLoggedIn('student');
      } else {
        const res = await api.post<{ token: string; children: StudentMe[] }>(
          '/auth/parent/verify-otp',
          {
            mobile: pendingMobile,
            otp,
            device_name: 'Android Parent App',
          },
        );
        await tokenStorage.setToken(res.token);
        await tokenStorage.setRole('parent');
        if (res.children[0]) {
          await tokenStorage.setStudentId(res.children[0].id);
        }
        onLoggedIn('parent');
      }
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.message : 'Verification failed');
    }
  });

  return (
    <main className="mx-auto flex min-h-screen max-w-md flex-col justify-center p-6">
      <h1 className="mb-6 text-center text-2xl font-bold text-slate-900">{t('appName')}</h1>

      <div className="mb-6 grid grid-cols-2 rounded-lg bg-slate-200 p-1">
        {(['student', 'parent'] as const).map((tab) => (
          <button
            key={tab}
            type="button"
            onClick={() => {
              setMode(tab);
              setOtpSent(false);
              setErrorMsg(null);
            }}
            className={`rounded-md py-2 text-sm font-medium ${
              mode === tab ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600'
            }`}
          >
            {t(tab === 'student' ? 'auth.studentTab' : 'auth.parentTab')}
          </button>
        ))}
      </div>

      {errorMsg && (
        <div className="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{errorMsg}</div>
      )}

      {!otpSent && mode === 'student' && (
        <form onSubmit={handleRequestStudentOtp} className="space-y-4">
          <div>
            <label className="mb-1 block text-sm font-medium">{t('auth.enrollmentNumber')}</label>
            <input
              {...studentForm.register('enrollment_number')}
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="mb-1 block text-sm font-medium">{t('auth.mobile')}</label>
            <input
              {...studentForm.register('mobile')}
              inputMode="numeric"
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            />
          </div>
          <button
            type="submit"
            disabled={studentForm.formState.isSubmitting}
            className="w-full rounded-lg bg-blue-600 py-2.5 text-sm font-medium text-white"
          >
            {t('auth.requestOtp')}
          </button>
        </form>
      )}

      {!otpSent && mode === 'parent' && (
        <form onSubmit={handleRequestParentOtp} className="space-y-4">
          <div>
            <label className="mb-1 block text-sm font-medium">{t('auth.mobile')}</label>
            <input
              {...parentForm.register('mobile')}
              inputMode="numeric"
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            />
          </div>
          <button
            type="submit"
            disabled={parentForm.formState.isSubmitting}
            className="w-full rounded-lg bg-blue-600 py-2.5 text-sm font-medium text-white"
          >
            {t('auth.requestOtp')}
          </button>
        </form>
      )}

      {otpSent && (
        <form onSubmit={handleVerifyOtp} className="space-y-4">
          <div>
            <label className="mb-1 block text-sm font-medium">{t('auth.otp')}</label>
            <input
              {...otpForm.register('otp')}
              inputMode="numeric"
              maxLength={6}
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-center text-lg tracking-widest"
            />
          </div>
          <button
            type="submit"
            disabled={otpForm.formState.isSubmitting}
            className="w-full rounded-lg bg-blue-600 py-2.5 text-sm font-medium text-white"
          >
            {t('auth.verifyOtp')}
          </button>
          <button
            type="button"
            onClick={() => setOtpSent(false)}
            className="w-full py-2 text-sm text-slate-600"
          >
            {t('auth.changeDetails')}
          </button>
        </form>
      )}
    </main>
  );
}
