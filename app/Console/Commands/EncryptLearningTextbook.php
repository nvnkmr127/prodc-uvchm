<?php

namespace App\Console\Commands;

use App\Models\LearningLesson;
use App\Services\Learning\ContentKeyService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class EncryptLearningTextbook extends Command
{
    protected $signature = 'learning:encrypt-textbook {lesson : LearningLesson ID} {pdf : Path to source PDF}';

    protected $description = 'Encrypt a PDF textbook with AES-256-GCM, upload to R2, and store its key on the lesson';

    public function handle(): int
    {
        $lesson = LearningLesson::findOrFail((int) $this->argument('lesson'));
        $pdfPath = (string) $this->argument('pdf');

        if (! is_file($pdfPath)) {
            $this->error("File not found: {$pdfPath}");

            return self::FAILURE;
        }

        $plaintext = file_get_contents($pdfPath);
        if ($plaintext === false) {
            $this->error("Unable to read file: {$pdfPath}");

            return self::FAILURE;
        }

        $encrypted = ContentKeyService::encryptTextbookBytes($plaintext);
        $prefix = $lesson->r2_prefix ?: "textbooks/{$lesson->module?->course_id}/lesson-{$lesson->id}";
        $key = rtrim($prefix, '/').'/book.enc';

        Storage::disk('r2')->put($key, $encrypted['ciphertext']);

        $lesson->update([
            'type' => 'textbook',
            'r2_prefix' => $prefix,
            'encryption_key' => $encrypted['key_hex'],
            'encryption_iv' => $encrypted['iv_b64'],
            'packaging_status' => 'ready',
        ]);

        $this->info("Encrypted textbook uploaded to R2 key: {$key}");

        return self::SUCCESS;
    }
}
