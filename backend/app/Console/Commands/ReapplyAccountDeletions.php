<?php

namespace App\Console\Commands;

use App\Services\AccountDeletion;
use Illuminate\Console\Command;

/** For after restoring a database backup: deletes the accounts that users had already deleted. */
class ReapplyAccountDeletions extends Command
{
    protected $signature = 'accounts:reapply-deletions {--force : Really delete them} {--prune : Only remove old markers}';

    protected $description = 'Delete accounts again that came back with a restored database backup';

    public function handle(): int
    {
        if ($this->option('prune')) {
            AccountDeletion::pruneMarkers();

            return self::SUCCESS;
        }
        $accounts = AccountDeletion::returned();
        if ($this->option('force')) {
            $accounts->each(fn ($user) => AccountDeletion::delete($user));
            $this->info("Deleted {$accounts->count()} account(s) again.");
        } else {
            $this->info("{$accounts->count()} deleted account(s) came back. Run again with --force to delete them.");
        }

        return self::SUCCESS;
    }
}
