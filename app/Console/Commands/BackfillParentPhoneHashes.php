<?php

namespace App\Console\Commands;

use App\Models\Attendance\ParentContact;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class BackfillParentPhoneHashes extends Command
{
    protected $signature = 'parents:backfill-phone-hashes';

    protected $description = 'Backfill primary_phone_hash on parent_contacts from decrypted primary_phone';

    public function handle(): int
    {
        $updated = 0;
        $failed = 0;

        ParentContact::query()
            ->whereNotNull('primary_phone')
            ->whereNull('primary_phone_hash')
            ->orderBy('id')
            ->chunkById(200, function ($contacts) use (&$updated, &$failed) {
                foreach ($contacts as $contact) {
                    try {
                        $hash = ParentContact::phoneHash($contact->primary_phone);
                        if ($hash !== null) {
                            DB::table('parent_contacts')
                                ->where('id', $contact->id)
                                ->update(['primary_phone_hash' => $hash]);
                            $updated++;
                        }
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });

        $this->info("Backfilled {$updated} parent contact(s); {$failed} failed.");

        return self::SUCCESS;
    }
}
