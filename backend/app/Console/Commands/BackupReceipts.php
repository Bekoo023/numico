<?php

namespace App\Console\Commands;

use App\Services\ReceiptBackup;
use Illuminate\Console\Command;

class BackupReceipts extends Command
{
    protected $signature = 'receipts:backup {--restore : Put files back that are gone from the main storage}';

    protected $description = 'Copy original receipt files to the backup storage';

    public function handle(): int
    {
        if (! ReceiptBackup::enabled()) {
            $this->warn('No backup storage: RECEIPTS_BACKUP_DISK is empty.');

            return self::SUCCESS;
        }
        $result = $this->option('restore') ? ReceiptBackup::restore() : ReceiptBackup::run();
        $this->info(json_encode($result));

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
