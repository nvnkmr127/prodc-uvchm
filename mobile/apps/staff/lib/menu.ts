export interface StaffMenuItem {
  key: string;
  title: string;
  route: string;
  requiredPermissions?: string[];
}

const ALL_MENU_ITEMS: StaffMenuItem[] = [
  { key: 'dashboard', title: 'Dashboard', route: '/' },
  {
    key: 'attendance',
    title: 'Attendance',
    route: '/attendance',
    requiredPermissions: ['take attendance', 'manage attendance', 'view attendance'],
  },
  {
    key: 'students',
    title: 'Students',
    route: '/students',
    requiredPermissions: ['view students', 'manage students'],
  },
  {
    key: 'admissions',
    title: 'Admissions & Enquiries',
    route: '/admissions',
    requiredPermissions: ['view enquiries', 'manage enquiries', 'manage admissions'],
  },
  {
    key: 'fees',
    title: 'Fees & Payments',
    route: '/fees',
    requiredPermissions: ['manage financials', 'view financials'],
  },
  {
    key: 'calls',
    title: 'Call Logs',
    route: '/call-logs',
    requiredPermissions: ['view call logs'],
  },
  {
    key: 'approvals',
    title: 'Approvals',
    route: '/approvals',
    requiredPermissions: ['manage leaves', 'manage students'],
  },
  {
    key: 'announcements',
    title: 'Announcements',
    route: '/announcements',
    requiredPermissions: ['send announcements'],
  },
  { key: 'notifications', title: 'Notifications', route: '/notifications' },
  { key: 'mentoring-slots', title: 'Mentoring Slots', route: '/mentoring-slots' },
  { key: 'notification-settings', title: 'Notification Settings', route: '/notification-settings' },
  { key: 'devices', title: 'My Devices', route: '/devices' },
];

export function buildMenuForPermissions(permissions: string[], roles: string[] = []): StaffMenuItem[] {
  if (roles.includes('super-admin')) {
    return ALL_MENU_ITEMS;
  }

  const owned = new Set(permissions);

  return ALL_MENU_ITEMS.filter((item) => {
    if (!item.requiredPermissions || item.requiredPermissions.length === 0) {
      return true;
    }

    return item.requiredPermissions.some((perm) => owned.has(perm));
  });
}
