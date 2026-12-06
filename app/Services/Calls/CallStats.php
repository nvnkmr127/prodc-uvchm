<?php

namespace App\Services\Calls;

use App\Models\CallLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class CallStats
{
    public static function answerRate(int $answeredOutgoing, int $outgoing): ?int
    {
        if ($outgoing <= 0) {
            return null;
        }

        return (int) round(($answeredOutgoing / $outgoing) * 100);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{since: ?Carbon, until: ?Carbon}
     */
    public static function dateRangeBounds(array $filters, string $tz = 'Asia/Kolkata'): array
    {
        if (! empty($filters['from']) || ! empty($filters['to'])) {
            $since = ! empty($filters['from']) ? Carbon::parse((string) $filters['from'], $tz)->startOfDay()->utc() : null;
            $until = ! empty($filters['to']) ? Carbon::parse((string) $filters['to'], $tz)->endOfDay()->utc() : null;

            return ['since' => $since, 'until' => $until];
        }

        $range = (string) ($filters['range'] ?? 'all');

        return match ($range) {
            'today' => [
                'since' => now($tz)->startOfDay()->utc(),
                'until' => null,
            ],
            'yesterday' => [
                'since' => now($tz)->subDay()->startOfDay()->utc(),
                'until' => now($tz)->subDay()->endOfDay()->utc(),
            ],
            '7d' => [
                'since' => now($tz)->subDays(7)->startOfDay()->utc(),
                'until' => null,
            ],
            '30d' => [
                'since' => now($tz)->subDays(30)->startOfDay()->utc(),
                'until' => null,
            ],
            default => ['since' => null, 'until' => null],
        };
    }

    /**
     * @param  Builder<CallLog>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<CallLog>
     */
    public static function applyFilters(Builder $query, array $filters, string $tz = 'Asia/Kolkata'): Builder
    {
        $bounds = self::dateRangeBounds($filters, $tz);
        if ($bounds['since'] !== null) {
            $query->where('started_at', '>=', $bounds['since']);
        }
        if ($bounds['until'] !== null) {
            $query->where('started_at', '<=', $bounds['until']);
        }

        if (! empty($filters['staff_id'])) {
            $query->where('user_id', (int) $filters['staff_id']);
        }

        $status = (string) ($filters['status'] ?? 'all');
        match ($status) {
            'outgoing' => $query->where('direction', 'outgoing'),
            'incoming' => $query->where('direction', 'incoming'),
            'answered' => $query->where('duration_seconds', '>', 0),
            'missed' => $query->where('direction', 'incoming')->where('duration_seconds', 0),
            'no_answer' => $query->where('direction', 'outgoing')->where('duration_seconds', 0),
            default => null,
        };

        if (! empty($filters['q'])) {
            $q = '%'.trim((string) $filters['q']).'%';
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('phone_last4', 'like', $q)
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $q));
            });
        }

        return $query;
    }

    /**
     * @param  Builder<CallLog>  $query
     * @return array<string, int|null>
     */
    public static function kpis(Builder $query): array
    {
        $rows = (clone $query)->get(['direction', 'duration_seconds']);

        $total = $rows->count();
        $outgoing = $rows->where('direction', 'outgoing')->count();
        $incoming = $rows->where('direction', 'incoming')->count();
        $answered = $rows->where('duration_seconds', '>', 0)->count();
        $answeredOutgoing = $rows->where('direction', 'outgoing')->where('duration_seconds', '>', 0)->count();
        $missed = $rows->where('direction', 'incoming')->where('duration_seconds', 0)->count();
        $noAnswer = $rows->where('direction', 'outgoing')->where('duration_seconds', 0)->count();
        $totalDuration = (int) $rows->sum('duration_seconds');

        return [
            'total' => $total,
            'outgoing' => $outgoing,
            'incoming' => $incoming,
            'answered' => $answered,
            'missed' => $missed,
            'no_answer' => $noAnswer,
            'answer_rate' => self::answerRate($answeredOutgoing, $outgoing),
            'total_duration_seconds' => $totalDuration,
        ];
    }
}
