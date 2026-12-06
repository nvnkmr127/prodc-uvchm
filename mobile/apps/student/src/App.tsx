import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import type { AppConfig } from '@uvchm/schemas';
import { useEffect, useState } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { api } from './lib/api';
import { initCrashlytics } from './lib/crashlytics';
import { unregisterStudentPush } from './lib/push';
import { tokenStorage, type SessionRole } from './lib/storage';
import { APP_VERSION, isVersionLower } from './lib/version';
import { AcademicsPage } from './pages/AcademicsPage';
import { AlumniPage } from './pages/AlumniPage';
import { AttendancePage } from './pages/AttendancePage';
import { CertificatesPage } from './pages/CertificatesPage';
import { DailyUpdatesPage } from './pages/DailyUpdatesPage';
import { DocumentsPage } from './pages/DocumentsPage';
import { FacultyDirectoryPage } from './pages/FacultyDirectoryPage';
import { FeesPage } from './pages/FeesPage';
import { ForceUpdateScreen, MaintenanceScreen } from './pages/Gates';
import { LearnPage } from './pages/LearnPage';
import { LessonPlayerPage } from './pages/LessonPlayerPage';
import { LoginPage } from './pages/LoginPage';
import { MentoringPage } from './pages/MentoringPage';
import { NotificationSettingsPage } from './pages/NotificationSettingsPage';
import { NotificationsPage } from './pages/NotificationsPage';
import { OjtLogbookPage } from './pages/OjtLogbookPage';
import { PlacementsPage } from './pages/PlacementsPage';
import { ProfileIdPage } from './pages/ProfileIdPage';
import { ResumePage } from './pages/ResumePage';
import { ShellLayout } from './pages/ShellLayout';
import { HomeScreen, MoreScreen } from './pages/TabScreens';
import { TimetablePage } from './pages/TimetablePage';

const queryClient = new QueryClient();

function AppRoot() {
  const [role, setRole] = useState<SessionRole | null>(null);
  const [authReady, setAuthReady] = useState(false);

  const { data: appConfig } = useQuery({
    queryKey: ['app-config'],
    queryFn: () => api.get<AppConfig>('/app-config'),
    retry: 1,
  });

  useEffect(() => {
    void initCrashlytics();
    void (async () => {
      const [token, savedRole] = await Promise.all([
        tokenStorage.getToken(),
        tokenStorage.getRole(),
      ]);
      if (token && savedRole) {
        setRole(savedRole);
      }
      setAuthReady(true);
    })();
  }, []);

  if (appConfig?.maintenance_mode) {
    return <MaintenanceScreen />;
  }

  if (appConfig && isVersionLower(APP_VERSION, appConfig.student.min_version)) {
    return <ForceUpdateScreen />;
  }

  if (!authReady) {
    return null;
  }

  if (!role) {
    return <LoginPage onLoggedIn={(nextRole) => setRole(nextRole)} />;
  }

  const handleSignOut = async () => {
    await unregisterStudentPush();
    try {
      const deviceId = await tokenStorage.getOrCreateDeviceId();
      await api.post('/auth/logout', { device_id: deviceId });
    } catch {
      // Clear local session even if server call fails
    }
    await tokenStorage.clearSession();
    setRole(null);
  };

  return (
    <BrowserRouter>
      <Routes>
        <Route element={<ShellLayout role={role} />}>
          <Route path="/" element={<HomeScreen role={role} />} />
          <Route path="/attendance" element={<AttendancePage role={role} />} />
          <Route path="/fees" element={<FeesPage role={role} />} />
          <Route path="/learn" element={<LearnPage />} />
          <Route path="/learn/lessons/:lessonId" element={<LessonPlayerPage />} />
          <Route path="/more" element={<MoreScreen onSignOut={() => void handleSignOut()} />} />
          <Route path="/profile" element={<ProfileIdPage role={role} />} />
          <Route path="/documents" element={<DocumentsPage />} />
          <Route path="/timetable" element={<TimetablePage role={role} />} />
          <Route path="/academics" element={<AcademicsPage role={role} />} />
          <Route path="/faculty" element={<FacultyDirectoryPage role={role} />} />
          <Route path="/daily-updates" element={<DailyUpdatesPage role={role} />} />
          <Route path="/mentoring" element={<MentoringPage />} />
          <Route path="/ojt" element={<OjtLogbookPage />} />
          <Route path="/placements" element={<PlacementsPage />} />
          <Route path="/resume" element={<ResumePage />} />
          <Route path="/certificates" element={<CertificatesPage />} />
          <Route path="/alumni" element={<AlumniPage />} />
          <Route path="/notifications" element={<NotificationsPage />} />
          <Route path="/notification-settings" element={<NotificationSettingsPage />} />
          <Route path="*" element={<Navigate to="/" replace />} />
        </Route>
      </Routes>
    </BrowserRouter>
  );
}

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <AppRoot />
    </QueryClientProvider>
  );
}
