<?php

namespace App\Console\Commands;

use App\Models\BankImport;
use Illuminate\Console\Command;

/** Removes previews that were never committed, so parsed bank rows are not kept longer than needed. */
class PruneBankImportPreviews extends Command
{
    protected $signature = 'bank-imports:prune-previews';

    protected $description = 'Delete bank import previews older than one day';

    public function handle(): int
    {
        $deleted = BankImport::where('status', 'preview')->where('created_at', '<', now()->subDay())->delete();
        $this->info("Deleted $deleted preview(s).");

        return self::SUCCESS;
    }
}
