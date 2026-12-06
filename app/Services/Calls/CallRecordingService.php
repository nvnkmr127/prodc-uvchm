<?php

namespace App\Services\Calls;

use App\Models\CallLog;
use App\Models\CallRecording;
use App\Models\Setting;
use App\Models\User;
use App\Support\SignedFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CallRecordingService
{
    public function isUploadEnabled(): bool
    {
        return filter_var(Setting::get('call_recording_upload_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Parse external_ref from "call_<external_ref>__<original_name>".
     *
     * @return array{external_ref: string, original_name: string}|null
     */
    public static function parseFilename(string $filename): ?array
    {
        if (! str_starts_with($filename, 'call_')) {
            return null;
        }

        $rest = substr($filename, 5);
        $sepPos = strpos($rest, '__');
        if ($sepPos === false || $sepPos === 0) {
            return null;
        }

        $externalRef = substr($rest, 0, $sepPos);
        $originalName = substr($rest, $sepPos + 2);

        if ($originalName === '') {
            return null;
        }

        return [
            'external_ref' => $externalRef,
            'original_name' => $originalName,
        ];
    }

    public function upload(User $staff, UploadedFile $file, ?int $durationSeconds = null): CallRecording
    {
        if (! $this->isUploadEnabled()) {
            throw new InvalidArgumentException('Call recording upload is currently disabled pending management approval.');
        }

        $parsed = self::parseFilename($file->getClientOriginalName());
        if ($parsed === null) {
            throw new InvalidArgumentException('Recording filename must follow call_<external_ref>__<name>.');
        }

        $callLog = CallLog::query()
            ->where('user_id', $staff->id)
            ->where('external_ref', $parsed['external_ref'])
            ->first();

        if (! $callLog) {
            throw new InvalidArgumentException('Recording rejected: matching ERP call log not found.');
        }

        $ext = $file->getClientOriginalExtension() ?: 'm4a';
        $key = "staff-calls/{$staff->id}/".Str::uuid().".{$ext}";
        Storage::disk('r2')->put($key, $file->getContent());

        if ($callLog->recording && $callLog->recording->r2_key) {
            Storage::disk('r2')->delete($callLog->recording->r2_key);
        }

        return CallRecording::updateOrCreate(
            ['call_log_id' => $callLog->id],
            [
                'r2_key' => $key,
                'original_name' => $parsed['original_name'],
                'mime' => (string) ($file->getMimeType() ?: $file->getClientMimeType()),
                'size_bytes' => (int) $file->getSize(),
                'duration_seconds' => $durationSeconds,
                'uploaded_by' => $staff->id,
                'delete_after' => now()->addMonths(6),
            ],
        );
    }

    public function signedPlaybackUrl(User $viewer, CallLog $callLog): string
    {
        $canListen = (int) $callLog->user_id === (int) $viewer->id
            || $viewer->can('listen call recordings');

        if (! $canListen) {
            throw new AccessDeniedHttpException('You do not have permission to listen to this recording.');
        }

        $recording = $callLog->recording;
        if (! $recording) {
            throw new InvalidArgumentException('No recording attached to this call.');
        }

        activity('call_recordings')
            ->causedBy($viewer)
            ->performedOn($recording)
            ->withProperties([
                'call_log_id' => $callLog->id,
                'call_user_id' => $callLog->user_id,
            ])
            ->log('Played call recording');

        return SignedFile::url($recording->r2_key, 60);
    }

    public function purgeExpired(): int
    {
        $expired = CallRecording::query()
            ->whereNotNull('delete_after')
            ->where('delete_after', '<=', now())
            ->get();

        $deleted = 0;
        foreach ($expired as $recording) {
            if ($recording->r2_key) {
                Storage::disk('r2')->delete($recording->r2_key);
            }
            $recording->delete();
            $deleted++;
        }

        return $deleted;
    }
}
