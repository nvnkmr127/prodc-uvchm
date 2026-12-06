<?php

namespace Tests\Feature;

use App\Support\SignedFile;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class R2StorageTest extends TestCase
{
    public function test_r2_disk_configuration_and_signed_file_url(): void
    {
        $this->assertSame('s3', config('filesystems.disks.r2.driver'));
        $this->assertSame('private', config('filesystems.disks.r2.visibility'));

        $disk = Storage::fake('r2');
        $disk->put('documents/test.pdf', 'pdf-bytes');
        $disk->assertExists('documents/test.pdf');

        $disk->buildTemporaryUrlsUsing(
            fn (string $path, DateTimeInterface $expiration) => "https://r2.example.test/{$path}?expires={$expiration->getTimestamp()}"
        );

        $url = SignedFile::url('documents/test.pdf', 120);

        $this->assertStringStartsWith('https://r2.example.test/documents/test.pdf?expires=', $url);
    }
}
