export interface PushPayloadData {
  type?: string;
  notification_id?: string;
  recipient_id?: string;
  student_id?: string;
  target?: string;
}

export function staffNotificationRoute(data: PushPayloadData): string {
  switch (data.type) {
    case 'new_device_login':
    case 'device_signed_out':
      return '/notification-settings';
    case 'missed_call':
      return '/calls';
    case 'leave_request':
      return '/approvals';
    default:
      return '/notifications';
  }
}
