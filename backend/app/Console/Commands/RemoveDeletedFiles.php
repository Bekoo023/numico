<?php

namespace App\Console\Commands;

use App\Services\FileDeletion;
use Illuminate\Console\Command;

/** Retries the removal of files from deleted accounts, so a storage failure never leaves them behind. */
class RemoveDeletedFiles extends Command
{
    protected $signature = 'receipts:remove-deleted-files';

    protected $description = 'Remove receipt files of deleted accounts that are still in storage';

    public function handle(): int
    {
        $left = FileDeletion::run();
        $this->info("$left deletion(s) still waiting for storage.");

        return self::SUCCESS;
    }
}
