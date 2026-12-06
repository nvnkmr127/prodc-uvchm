export interface StudentPushData {
  type?: string;
  notification_id?: string;
  student_id?: string;
}

export function studentNotificationRoute(data: StudentPushData): string {
  switch (data.type) {
    case 'absent':
    case 'low_attendance':
      return '/attendance';
    case 'fee_due':
    case 'payment_receipt':
      return '/fees';
    case 'new_lesson':
    case 'quiz_ready':
      return '/learn';
    default:
      return '/notifications';
  }
}
