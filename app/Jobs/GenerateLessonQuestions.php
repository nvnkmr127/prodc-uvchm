<?php

namespace App\Jobs;

use App\Models\LearningLesson;
use App\Services\AiPracticeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateLessonQuestions implements ShouldQueue, ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $lessonId) {}

    public function handle(AiPracticeService $service): void
    {
        $lesson = LearningLesson::find($this->lessonId);

        if ($lesson) {
            $service->generateQuestions($lesson);
        }
    }
}
