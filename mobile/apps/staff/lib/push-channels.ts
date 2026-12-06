export const STAFF_PUSH_CHANNELS = [
  { id: 'calls', name: 'Calls', description: 'Missed calls and call alerts', high: true },
  { id: 'approvals', name: 'Approvals', description: 'Leave, profile, and document approvals', high: true },
  { id: 'admissions', name: 'Admissions', description: 'New enquiries and due follow-ups', high: true },
  { id: 'faculty', name: 'Faculty', description: 'Class attendance and mentee alerts', high: false },
  { id: 'alerts', name: 'Alerts', description: 'System and security alerts', high: true },
  { id: 'updates', name: 'Updates', description: 'Daily summaries', high: false },
] as const;

export const STAFF_PREFERENCE_CATEGORIES = [
  { category: 'calls', label: 'Calls' },
  { category: 'approvals', label: 'Approvals' },
  { category: 'admissions', label: 'Admissions & Follow-ups' },
  { category: 'faculty', label: 'Faculty & Mentee Alerts' },
  { category: 'updates', label: 'Daily Summaries' },
] as const;
