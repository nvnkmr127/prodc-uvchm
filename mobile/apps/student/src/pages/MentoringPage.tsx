import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { api } from '../lib/api';

interface MentorDto {
  id: number;
  name: string;
  department: string | null;
  upcoming_slots_count: number;
}

interface SlotDto {
  id: number;
  starts_at: string;
  ends_at: string;
  spots_remaining: number;
  mode: string;
  notes: string | null;
}

interface BookingDto {
  id: number;
  mentor_name: string | null;
  starts_at: string | null;
  mode: string | null;
  status: string;
  topic: string | null;
  feedback: { rating: number; comment: string | null } | null;
}

export function MentoringPage() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<'mentors' | 'bookings'>('mentors');
  const [selectedMentorId, setSelectedMentorId] = useState<number | null>(null);
  const [topic, setTopic] = useState('');

  const mentorsQuery = useQuery({
    queryKey: ['mentoring-mentors'],
    queryFn: () => api.get<MentorDto[]>('/mentors'),
  });

  const slotsQuery = useQuery({
    queryKey: ['mentoring-slots', selectedMentorId],
    queryFn: () => api.get<SlotDto[]>(`/mentors/${selectedMentorId}/slots`),
    enabled: selectedMentorId !== null,
  });

  const bookingsQuery = useQuery({
    queryKey: ['mentoring-bookings'],
    queryFn: () => api.get<BookingDto[]>('/bookings'),
  });

  const bookMutation = useMutation({
    mutationFn: (slotId: number) =>
      api.post('/bookings', { slot_id: slotId, topic: topic.trim() || undefined }),
    onSuccess: () => {
      setTopic('');
      void queryClient.invalidateQueries({ queryKey: ['mentoring-slots', selectedMentorId] });
      void queryClient.invalidateQueries({ queryKey: ['mentoring-bookings'] });
      setTab('bookings');
    },
  });

  const feedbackMutation = useMutation({
    mutationFn: ({ bookingId, rating }: { bookingId: number; rating: number }) =>
      api.post(`/bookings/${bookingId}/feedback`, { rating }),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['mentoring-bookings'] });
    },
  });

  const mentors = mentorsQuery.data ?? [];
  const slots = slotsQuery.data ?? [];
  const bookings = bookingsQuery.data ?? [];

  return (
    <section className="space-y-4">
      <div className="rounded-xl bg-white p-4 shadow-sm">
        <h2 className="text-lg font-semibold text-slate-900">{t('mentoring.title')}</h2>
        <div className="mt-3 flex gap-2">
          <button
            type="button"
            onClick={() => setTab('mentors')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'mentors' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('mentoring.mentorsTab')}
          </button>
          <button
            type="button"
            onClick={() => setTab('bookings')}
            className={`rounded-lg px-3 py-1.5 text-sm font-medium ${
              tab === 'bookings' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            {t('mentoring.bookingsTab')}
          </button>
        </div>
      </div>

      {tab === 'mentors' ? (
        <div className="space-y-3">
          {mentors.map((mentor) => (
            <div key={mentor.id} className="rounded-xl bg-white p-4 shadow-sm">
              <button
                type="button"
                onClick={() =>
                  setSelectedMentorId(selectedMentorId === mentor.id ? null : mentor.id)
                }
                className="flex w-full items-center justify-between text-left"
              >
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">{mentor.name}</h3>
                  {mentor.department && (
                    <p className="text-xs text-slate-500">{mentor.department}</p>
                  )}
                </div>
                <span className="text-xs font-medium text-blue-600">
                  {t('mentoring.availableSlots', { count: mentor.upcoming_slots_count })}
                </span>
              </button>

              {selectedMentorId === mentor.id && (
                <div className="mt-3 space-y-2 border-t border-slate-100 pt-3">
                  <input
                    type="text"
                    value={topic}
                    onChange={(e) => setTopic(e.target.value)}
                    placeholder={t('mentoring.topicPlaceholder')}
                    className="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-sm"
                  />
                  {slots.length === 0 ? (
                    <p className="text-xs text-slate-500">{t('mentoring.noSlots')}</p>
                  ) : (
                    slots.map((slot) => (
                      <div
                        key={slot.id}
                        className="flex items-center justify-between rounded-lg bg-slate-50 p-2.5"
                      >
                        <div>
                          <p className="text-xs font-medium text-slate-900">
                            {new Date(slot.starts_at).toLocaleString()}
                          </p>
                          <p className="text-xs text-slate-500">
                            {slot.mode} · {t('mentoring.spotsLeft', { count: slot.spots_remaining })}
                          </p>
                        </div>
                        <button
                          type="button"
                          disabled={slot.spots_remaining <= 0 || bookMutation.isPending}
                          onClick={() => bookMutation.mutate(slot.id)}
                          className="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                        >
                          {t('mentoring.bookSlot')}
                        </button>
                      </div>
                    ))
                  )}
                </div>
              )}
            </div>
          ))}
        </div>
      ) : bookings.length === 0 ? (
        <div className="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">
          {t('mentoring.noBookings')}
        </div>
      ) : (
        <div className="space-y-3">
          {bookings.map((booking) => (
            <div key={booking.id} className="space-y-2 rounded-xl bg-white p-4 shadow-sm">
              <div className="flex items-start justify-between">
                <div>
                  <h3 className="text-sm font-semibold text-slate-900">
                    {booking.mentor_name ?? 'Mentor'}
                  </h3>
                  {booking.starts_at && (
                    <p className="text-xs text-slate-500">
                      {new Date(booking.starts_at).toLocaleString()}
                    </p>
                  )}
                  {booking.topic && (
                    <p className="mt-1 text-xs text-slate-600">{booking.topic}</p>
                  )}
                </div>
                <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                  {booking.status}
                </span>
              </div>

              {booking.feedback ? (
                <p className="text-xs font-medium text-emerald-700">
                  {t('mentoring.feedbackSent', { rating: booking.feedback.rating })}
                </p>
              ) : (
                <div className="flex items-center gap-2 pt-1">
                  <span className="text-xs text-slate-500">{t('mentoring.submitFeedback')}:</span>
                  {[1, 2, 3, 4, 5].map((r) => (
                    <button
                      key={r}
                      type="button"
                      disabled={feedbackMutation.isPending}
                      onClick={() => feedbackMutation.mutate({ bookingId: booking.id, rating: r })}
                      className="rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                      {r}
                    </button>
                  ))}
                </div>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}
