<?php

namespace Tests\Unit;

use App\Services\Calls\CallStats;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CallStatsTest extends TestCase
{
    public function test_calculates_answer_rate_accurately_and_returns_null_on_zero_attempts(): void
    {
        $this->assertNull(CallStats::answerRate(0, 0));
        $this->assertSame(50, CallStats::answerRate(5, 10));
        $this->assertSame(33, CallStats::answerRate(1, 3));
        $this->assertSame(67, CallStats::answerRate(2, 3));
    }

    public function test_builds_date_bounds_for_all_today_yesterday_and_custom_range(): void
    {
        $all = CallStats::dateRangeBounds(['range' => 'all'], 'UTC');
        $this->assertNull($all['since']);
        $this->assertNull($all['until']);

        $today = CallStats::dateRangeBounds(['range' => 'today'], 'UTC');
        $this->assertInstanceOf(Carbon::class, $today['since']);
        $this->assertNull($today['until']);

        $yesterday = CallStats::dateRangeBounds(['range' => 'yesterday'], 'UTC');
        $this->assertInstanceOf(Carbon::class, $yesterday['since']);
        $this->assertInstanceOf(Carbon::class, $yesterday['until']);
        $this->assertTrue($yesterday['since']->lt($yesterday['until']));

        $custom = CallStats::dateRangeBounds(['from' => '2026-10-01', 'to' => '2026-10-15'], 'Asia/Kolkata');
        $this->assertInstanceOf(Carbon::class, $custom['since']);
        $this->assertInstanceOf(Carbon::class, $custom['until']);
        $this->assertTrue($custom['since']->lt($custom['until']));
    }
}
