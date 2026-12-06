import { useMutation, useQuery } from '@tanstack/react-query';
import type { StudentMe } from '@uvchm/schemas';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../lib/api';

interface PlaybackDto {
  lesson_id: number;
  type: 'video' | 'audio' | 'textbook';
  duration_seconds: number;
  stream_url: string | null;
}

interface TextbookKeyDto {
  key_b64: string;
  iv_b64: string;
}

const WATERMARK_POSITIONS = [
  'top-4 left-4',
  'top-4 right-4',
  'bottom-12 left-4',
  'bottom-12 right-4',
];

function b64ToBytes(b64: string): Uint8Array<ArrayBuffer> {
  const bin = atob(b64);
  const buf = new ArrayBuffer(bin.length);
  const out = new Uint8Array(buf);
  for (let i = 0; i < bin.length; i++) {
    out[i] = bin.charCodeAt(i);
  }
  return out;
}

export function LessonPlayerPage() {
  const { lessonId } = useParams<{ lessonId: string }>();
  const navigate = useNavigate();
  const { t } = useTranslation();
  const mediaRef = useRef<HTMLVideoElement | HTMLAudioElement | null>(null);
  const [wmIndex, setWmIndex] = useState(0);
  const [speed, setSpeed] = useState(1);
  const [pdfUrl, setPdfUrl] = useState<string | null>(null);

  const meQuery = useQuery({
    queryKey: ['me', 'student'],
    queryFn: () => api.get<StudentMe>('/me'),
  });

  const playbackQuery = useQuery({
    queryKey: ['lesson-playback', lessonId],
    queryFn: () => api.get<PlaybackDto>(`/lessons/${lessonId}/playback`),
    enabled: !!lessonId,
  });

  const progressMutation = useMutation({
    mutationFn: ({ watchedSeconds, completed }: { watchedSeconds: number; completed?: boolean }) =>
      api.post(`/lessons/${lessonId}/progress`, {
        watched_seconds: Math.floor(watchedSeconds),
        completed,
      }),
  });

  // Enable Android FLAG_SECURE while viewing protected content
  useEffect(() => {
    const cap = (window as unknown as { Capacitor?: { Plugins?: { PrivacyScreen?: { enable?: () => Promise<void>; disable?: () => Promise<void> } } } }).Capacitor;
    void cap?.Plugins?.PrivacyScreen?.enable?.();
    return () => {
      void cap?.Plugins?.PrivacyScreen?.disable?.();
    };
  }, []);

  // Move watermark every 12 seconds
  useEffect(() => {
    const id = setInterval(() => {
      setWmIndex((i) => (i + 1) % WATERMARK_POSITIONS.length);
    }, 12_000);
    return () => clearInterval(id);
  }, []);

  // In-memory AES-256-GCM decryption for encrypted textbooks
  useEffect(() => {
    const data = playbackQuery.data;
    if (!data || data.type !== 'textbook' || !data.stream_url || !lessonId) return;

    let objectUrl: string | null = null;
    let cancelled = false;

    void (async () => {
      const [keyDto, encRes] = await Promise.all([
        api.get<TextbookKeyDto>(`/lessons/${lessonId}/key`),
        fetch(data.stream_url!),
      ]);
      const cipherBuf = await encRes.arrayBuffer();
      const keyBytes = b64ToBytes(keyDto.key_b64);
      const ivBytes = b64ToBytes(keyDto.iv_b64);
      const cryptoKey = await crypto.subtle.importKey('raw', keyBytes, 'AES-GCM', false, ['decrypt']);
      const plainBuf = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: ivBytes }, cryptoKey, cipherBuf);
      if (cancelled) return;
      objectUrl = URL.createObjectURL(new Blob([plainBuf], { type: 'application/pdf' }));
      setPdfUrl(objectUrl);
    })();

    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [lessonId, playbackQuery.data]);

  const me = meQuery.data;
  const watermarkText = [me?.name, me?.enrollment_number, me?.student_mobile].filter(Boolean).join(' · ');
  const playback = playbackQuery.data;

  const syncProgress = (completed = false) => {
    const current = mediaRef.current?.currentTime ?? 0;
    progressMutation.mutate({ watchedSeconds: current, completed });
  };

  return (
    <section className="space-y-4 select-none" onContextMenu={(e) => e.preventDefault()}>
      <button type="button" onClick={() => navigate(-1)} className="text-xs font-medium text-blue-600">
        ← {t('learn.back')}
      </button>

      {playback && (
        <div className="relative overflow-hidden rounded-xl bg-slate-900 p-2 shadow-sm">
          {playback.type === 'video' && playback.stream_url && (
            <video
              ref={(el) => {
                mediaRef.current = el;
              }}
              src={playback.stream_url}
              controls
              controlsList="nodownload"
              disablePictureInPicture
              playsInline
              onPause={() => syncProgress(false)}
              onEnded={() => syncProgress(true)}
              className="w-full rounded-lg"
            />
          )}

          {playback.type === 'audio' && playback.stream_url && (
            <div className="space-y-3 p-4 text-white">
              <audio
                ref={(el) => {
                  mediaRef.current = el;
                }}
                src={playback.stream_url}
                controls
                controlsList="nodownload"
                onPause={() => syncProgress(false)}
                onEnded={() => syncProgress(true)}
                className="w-full"
              />
              <div className="flex gap-2">
                {[1, 1.25, 1.5, 2].map((rate) => (
                  <button
                    key={rate}
                    type="button"
                    onClick={() => {
                      setSpeed(rate);
                      if (mediaRef.current) mediaRef.current.playbackRate = rate;
                    }}
                    className={`rounded px-2.5 py-1 text-xs font-medium ${
                      speed === rate ? 'bg-blue-600 text-white' : 'bg-slate-700 text-slate-200'
                    }`}
                  >
                    {rate}x
                  </button>
                ))}
              </div>
            </div>
          )}

          {playback.type === 'textbook' && (
            <div className="space-y-2 bg-white p-2">
              {pdfUrl ? (
                <iframe
                  title="Textbook Reader"
                  src={`${pdfUrl}#toolbar=0&navpanes=0`}
                  className="h-[65vh] w-full border-0"
                />
              ) : (
                <p className="p-4 text-sm text-slate-500">{t('learn.decrypting')}</p>
              )}
              <button
                type="button"
                onClick={() => progressMutation.mutate({ watchedSeconds: 0, completed: true })}
                className="w-full rounded-lg bg-emerald-600 py-2 text-xs font-semibold text-white"
              >
                {t('learn.markCompleted')}
              </button>
            </div>
          )}

          {watermarkText && (
            <div
              className={`pointer-events-none absolute ${WATERMARK_POSITIONS[wmIndex]} rounded bg-black/40 px-2 py-0.5 text-[10px] font-medium text-white/75`}
            >
              {watermarkText}
            </div>
          )}
        </div>
      )}
    </section>
  );
}
